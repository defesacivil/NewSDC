<?php

declare(strict_types=1);

namespace App\Modules\Tdap\Services;

use App\Core\Events\DomainEvent;
use App\Core\Outbox\OutboxDispatcher;
use App\Models\User;
use App\Support\Perfil\OrgaoDeLotacao;
use App\Modules\Tdap\Domain\Events\ViagemValidadaV1;
use App\Modules\Tdap\DTOs\CronoViagemDTO;
use App\Modules\Tdap\Models\CronoCaminhao;
use App\Modules\Tdap\Models\Cronograma;
use App\Modules\Tdap\Models\CronoViagem;
use App\Modules\Tdap\Domain\Exceptions\ViagemForaDoLimiteException;
use App\Modules\Tdap\Support\EscopoDeLeitura;
use App\Modules\Tdap\Support\LimiteDoCronograma;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CronoViagemService
{
    public function __construct(
        private readonly CronoCaminhaoService $cronoCaminhaoService,
        private readonly OutboxDispatcher $outbox,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listarDoCaminhao(int $cronoCaminhaoId, array $filtros = []): Collection
    {
        return CronoViagem::query()
            ->comSinalDeDuplicada()
            ->doCaminhao($cronoCaminhaoId)
            ->with(['validador:id,name'])
            ->when($filtros['status'] ?? null, function ($q, $status) {
                match ($status) {
                    'pendente'  => $q->pendente(),
                    'aprovada'  => $q->aprovada(),
                    'rejeitada' => $q->rejeitada(),
                    default     => null,
                };
            })
            ->orderByDesc('data_registro')
            ->get();
    }

    /**
     * Aviso para quem esta prestes a repetir uma viagem; null = nada parecido.
     *
     * AVISO, NUNCA BLOQUEIO: fica fora de registrar() de proposito. Quem
     * registra pela tela confirma e segue.
     */
    public function avisoDeDuplicidade(CronoCaminhao $alocacao, string $dataRegistro): ?string
    {
        $instante = Carbon::parse($dataRegistro);

        if (! CronoViagem::temHora($instante)) {
            return null;
        }

        $existente = CronoViagem::query()
            ->doCaminhaoNoInstante((int) $alocacao->caminhao_id, $instante)
            ->with('cronoCaminhao:id,cronograma_id')
            ->first();

        if ($existente === null) {
            return null;
        }

        // Sem o numero do outro cronograma: pode ser de um municipio que quem
        // registra nao enxerga.
        $onde = (int) $existente->cronoCaminhao?->cronograma_id === (int) $alocacao->cronograma_id
            ? 'neste cronograma'
            : 'em outro cronograma';

        return "Este caminhão já tem uma viagem registrada em {$instante->format('d/m/Y')} às {$instante->format('H:i')}, {$onde}.";
    }

    /**
     * Municipio de quem DECIDE no fluxo do COMPDEC (confirmar/reprovar), ou
     * null quando e estadual. A leitura da fila de validacao usa
     * EscopoDeLeitura, que deixa o administrador do modulo ver o estado todo.
     *
     * Reusa OrgaoDeLotacao, a mesma regra que AjudaHumanitaria, PMDA e a
     * PedidoAhPolicy ja usam -- inclusive a cadeia de fallback (orgao
     * principal -> pivot is_principal -> unico orgao vinculado). Escrever uma
     * consulta propria aqui criaria uma segunda definicao de "de qual municipio
     * esta pessoa e".
     *
     * Null significa CEDEC: opera em ambito estadual e ve a fila inteira.
     */
    private function municipioDoUsuario(?User $user): ?int
    {
        return $user !== null ? OrgaoDeLotacao::municipioId($user) : null;
    }

    /**
     * Viagens aguardando validacao no escopo de quem olha (null = estadual):
     * unica definicao da fila, para lista, cards e dashboard contarem a mesma
     * coisa.
     */
    public function filaDeValidacao(?int $municipioId): Builder
    {
        return CronoViagem::query()
            ->pendenteDeValidacao()
            ->when($municipioId !== null, fn ($q) => $q->doMunicipio($municipioId));
    }

    /**
     * Fila de viagens aguardando decisao.
     *
     * O eager load carrega o cronograma INTEIRO (e nao `id,numero`) porque a
     * tela passou a mostrar prazo, municipio, prestador e valor: os accessors
     * `estado`, `dt_final_efetiva` e `dias_restantes` dependem de colunas que a
     * projecao enxuta deixava de fora, e cada uma delas viraria uma consulta
     * extra por linha.
     *
     * Quem NAO e estadual so enxerga o proprio municipio, mesmo com permissao
     * de validar: a permissao diz o que a pessoa pode fazer, o escopo diz sobre
     * o que. Antes desta linha um coordenador municipal com `validar` via a
     * fila do estado inteiro.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function listarPendentesValidacao(int $perPage = 25, array $filtros = [], ?User $usuario = null): LengthAwarePaginator
    {
        return $this->filaDeValidacao(EscopoDeLeitura::municipioId($usuario))
            ->comSinalDeDuplicada()
            ->with([
                'cronoCaminhao.cronograma.municipio:id,nome,uf',
                'cronoCaminhao.cronograma.prestador:id,nome',
                'cronoCaminhao.cronograma.lote:id,numero,valor_m3',
                'cronoCaminhao.caminhao:id,placa,marca,modelo,capacidade_m3,ativo',
            ])
            ->when($filtros['search'] ?? null, function ($q, $termo): void {
                $termo = '%'.mb_strtoupper((string) $termo).'%';

                $q->whereHas('cronoCaminhao', function ($sub) use ($termo): void {
                    $sub->whereHas('caminhao', fn ($c) => $c->whereRaw('upper(placa) like ?', [$termo]))
                        ->orWhereHas('cronograma', fn ($c) => $c->whereRaw('upper(numero) like ?', [$termo]));
                });
            })
            ->when($filtros['municipio_id'] ?? null, fn ($q, $id) => $q->whereHas(
                'cronoCaminhao.cronograma',
                fn ($c) => $c->where('municipio_id', (int) $id),
            ))
            ->when($filtros['prestador_id'] ?? null, fn ($q, $id) => $q->whereHas(
                'cronoCaminhao.cronograma',
                fn ($c) => $c->where('prestador_id', (int) $id),
            ))
            ->when($filtros['cronograma_id'] ?? null, fn ($q, $id) => $q->whereHas(
                'cronoCaminhao',
                fn ($c) => $c->where('cronograma_id', (int) $id),
            ))
            // Fila velha primeiro: quem espera ha mais tempo decide antes.
            ->orderBy('data_registro')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Fila do COMPDEC: viagens do municipio do usuario ainda sem confirmacao.
     *
     * O municipio e OBRIGATORIO e vem do usuario, nunca do request -- aceitar
     * `municipio_id` de fora daria a qualquer COMPDEC a fila de qualquer outro
     * com uma troca de querystring.
     *
     * Usuario sem municipio de lotacao recebe fila VAZIA, e nao a fila inteira:
     * cadastro incompleto nao pode virar acesso total. Falha fechada.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function listarParaConfirmacao(User $usuario, int $perPage = 25, array $filtros = []): LengthAwarePaginator
    {
        $municipioId = $this->municipioDoUsuario($usuario);

        return CronoViagem::query()
            ->comSinalDeDuplicada()
            ->when(
                $municipioId !== null,
                fn ($q) => $q->doMunicipio($municipioId),
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->naoConfirmada()
            // A CEDEC ja decidiu: a palavra do municipio chegaria tarde e
            // nao desfaria o pagamento.
            ->when(CronoViagem::exigeConfirmacaoDoMunicipio(), fn ($q) => $q->pendente())
            ->whereHas('cronoCaminhao')
            ->with([
                'cronoCaminhao.cronograma.municipio:id,nome,uf',
                'cronoCaminhao.cronograma.prestador:id,nome',
                'cronoCaminhao.cronograma.lote:id,numero,valor_m3',
                'cronoCaminhao.caminhao:id,placa,marca,modelo,capacidade_m3,ativo',
            ])
            ->when($filtros['cronograma_id'] ?? null, fn ($q, $id) => $q->whereHas(
                'cronoCaminhao',
                fn ($c) => $c->where('cronograma_id', (int) $id),
            ))
            ->orderBy('data_registro')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Confirma em lote as viagens que o municipio reconhece ter recebido.
     *
     * Duas checagens que NAO podem viver so na tela:
     *
     * 1. cada viagem tem de pertencer ao municipio do usuario -- os ids chegam
     *    do navegador e podem ser trocados a mao;
     * 2. a data final do cronograma tem de estar valida -- e o limite que a
     *    issue #62 pede ("Compdec so poder aceitar ou reprovar as viagens
     *    dentro do limite do cronograma").
     *
     * Confirmar NAO mexe em `validado`: o aceite para pagamento continua sendo
     * ato da CEDEC.
     *
     * @param  list<int>  $ids
     * @return array{confirmadas: int, recusadas: list<array{id: int, motivo: string}>}
     */
    public function confirmarEmLote(User $usuario, array $ids, ?string $observacao = null): array
    {
        $resultado = $this->decidirEmLote($usuario, $ids, CronoViagem::CONFIRMACAO_CONFIRMADA, $observacao);

        return ['confirmadas' => $resultado['decididas'], 'recusadas' => $resultado['recusadas']];
    }

    /**
     * Reprova em lote: o municipio atesta que a agua NAO chegou.
     *
     * Mesmas travas da confirmacao -- municipio do usuario e limite do
     * cronograma. Reprovar tambem nao mexe em `validado`; o que muda e que a
     * CEDEC deixa de poder aprovar a viagem para pagamento (ver validar()).
     *
     * @param  list<int>  $ids
     * @return array{reprovadas: int, recusadas: list<array{id: int, motivo: string}>}
     */
    public function reprovarEmLote(User $usuario, array $ids, string $motivo): array
    {
        $resultado = $this->decidirEmLote($usuario, $ids, CronoViagem::CONFIRMACAO_REPROVADA, $motivo);

        return ['reprovadas' => $resultado['decididas'], 'recusadas' => $resultado['recusadas']];
    }

    /**
     * @param  list<int>  $ids
     * @return array{decididas: int, recusadas: list<array{id: int, motivo: string}>}
     */
    private function decidirEmLote(User $usuario, array $ids, int $decisao, ?string $observacao): array
    {
        $municipioId = $this->municipioDoUsuario($usuario);

        if ($municipioId === null || $ids === []) {
            return ['decididas' => 0, 'recusadas' => []];
        }

        $recusadas = [];
        $decididas = 0;
        DB::transaction(function () use ($ids, $municipioId, $usuario, $decisao, $observacao, &$recusadas, &$decididas): void {
            // lockForUpdate: dois cliques (ou duas abas) nao decidem a mesma
            // viagem duas vezes -- a segunda transacao ja a encontra decidida.
            $viagens = CronoViagem::query()
                ->whereIn('id', $ids)
                ->doMunicipio($municipioId)
                ->naoConfirmada()
                // Sempre so pendente: com a chave de confirmacao desligada, a
                // fila pegava viagem que a CEDEC ja aprovou/rejeitou e o
                // municipio "reprovava" viagem paga (M2, auditoria 2026-11-05).
                ->pendente()
                ->with('cronoCaminhao.cronograma')
                ->lockForUpdate()
                ->get();

            foreach ($viagens as $viagem) {
                $cronograma = $viagem->cronoCaminhao?->cronograma;

                if (! LimiteDoCronograma::permiteDecisao($cronograma, $viagem->data_registro)) {
                    $recusadas[] = [
                        'id'     => (int) $viagem->id,
                        'motivo' => 'Fora do limite do cronograma (encerra em '
                            .LimiteDoCronograma::limite($cronograma)?->format('d/m/Y').').',
                    ];

                    continue;
                }

                $viagem->forceFill([
                    'confirmado'      => $decisao,
                    'confirmado_em'   => now(),
                    'confirmado_por'  => $usuario->id,
                    'obs_confirmacao' => $observacao,
                ])->save();

                $decididas++;
            }
        });

        return ['decididas' => $decididas, 'recusadas' => $recusadas];
    }

    /**
     * Contadores da fila, em UMA consulta.
     *
     * Mesmo padrao de CronogramaService::obterEstatisticas: COUNT(*) FILTER do
     * PostgreSQL em vez de uma consulta por card.
     *
     * RECEBE O MESMO USUARIO da listagem, e nao e detalhe: sem o recorte, o
     * card anunciava 12 pendentes acima de uma tabela vazia -- os numeros
     * contavam o estado inteiro enquanto a lista ja mostrava so o municipio de
     * quem olhava.
     *
     * @return array<string, int>
     */
    public function obterEstatisticas(?User $usuario = null): array
    {
        // Mesma fila da listagem: antes o join cru nao olhava alocacao nem
        // cronograma excluidos, e o card podia contar viagem que a tabela abaixo
        // nao mostrava.
        $linha = $this->filaDeValidacao(EscopoDeLeitura::municipioId($usuario))
            ->join('tdap_crono_caminhoes as cc', 'cc.id', '=', 'tdap_crono_viagens.crono_caminhao_id')
            ->join('tdap_cronogramas as c', 'c.id', '=', 'cc.cronograma_id')
            ->selectRaw('count(*) as pendentes')
            ->selectRaw("count(*) FILTER (WHERE tdap_crono_viagens.data_registro < now() - interval '7 days') as aguardando_mais_de_7d")
            ->selectRaw('count(*) FILTER (WHERE c.encerrado_em is not null) as de_cronograma_encerrado')
            ->selectRaw('count(DISTINCT c.municipio_id) as municipios')
            ->selectRaw('count(*) FILTER (WHERE tdap_crono_viagens.confirmado IS NULL) as aguardando_municipio')
            ->toBase()
            ->first();

        return [
            'pendentes'               => (int) ($linha->pendentes ?? 0),
            // So conta como trava quando a regra esta ligada; desligada, a
            // CEDEC aprova sem esperar e o card nao tem o que explicar.
            'aguardando_municipio'    => CronoViagem::exigeConfirmacaoDoMunicipio()
                ? (int) ($linha->aguardando_municipio ?? 0)
                : 0,
            'aguardando_mais_de_7d'   => (int) ($linha->aguardando_mais_de_7d ?? 0),
            'de_cronograma_encerrado' => (int) ($linha->de_cronograma_encerrado ?? 0),
            'municipios'              => (int) ($linha->municipios ?? 0),
        ];
    }

    public function registrar(CronoViagemDTO $dto): CronoViagem
    {
        return DB::transaction(function () use ($dto): CronoViagem {
            /*
             * Trava cronograma e alocacao antes de conferir, NESTA ORDEM
             * (cronograma -> alocacao), a mesma de CronoCaminhaoService
             * (alocar/atualizar/remover). Sem a trava a viagem entrava num
             * cronograma encerrado ou numa alocacao removida no mesmo instante.
             *
             * Sem deadlock com validar()/remover(): eles travam viagem ->
             * alocacao (recalcularEntregas) e nunca o cronograma; aqui nenhuma
             * viagem existente e travada, so a nova e inserida.
             */
            $cronogramaId = CronoCaminhao::query()->whereKey($dto->crono_caminhao_id)->value('cronograma_id');
            if ($cronogramaId === null) {
                throw new \DomainException('Alocação de caminhão não encontrada ou removida.');
            }

            $cronograma = Cronograma::query()->lockForUpdate()->find($cronogramaId);
            $cc = CronoCaminhao::query()->lockForUpdate()->find($dto->crono_caminhao_id);

            // Revalida depois da trava: alocacao ou cronograma removidos entre
            // a leitura acima e o lock.
            if ($cc === null || $cronograma === null || (int) $cc->cronograma_id !== (int) $cronograma->id) {
                throw new \DomainException('Alocação de caminhão não encontrada ou removida.');
            }
            $cc->setRelation('cronograma', $cronograma);

            if (! $cronograma->ativo) {
                throw new \DomainException('Só é possível registrar viagens em cronogramas ativos.');
            }
            if ($cronograma->encerrado_em) {
                throw new \DomainException('Cronograma encerrado não aceita novas viagens.');
            }

            // So o limite FINAL e barrado: 31% do acervo tem data anterior ao
            // dt_inicio e o significado disso segue em aberto com a area.
            // Depois do fim efetivo (ja com prorrogacao) nao ha contrato.
            if (LimiteDoCronograma::ultrapassa($cronograma, $dto->data_registro)) {
                throw new ViagemForaDoLimiteException(
                    'A data da viagem ultrapassa a vigência do cronograma (encerra em '
                    .LimiteDoCronograma::limite($cronograma)?->format('d/m/Y').').'
                );
            }

            // Viagem e fato consumado: data futura e agua que ainda nao saiu.
            // Compara por dia, como o limite acima (o campo e data e hora).
            if (Carbon::parse($dto->data_registro)->startOfDay()->greaterThan(today())) {
                throw new ViagemForaDoLimiteException('A data da viagem não pode ser futura.');
            }

            return CronoViagem::create([
                'crono_caminhao_id' => $dto->crono_caminhao_id,
                'data_registro'     => $dto->data_registro,
                'obs'               => $dto->obs,
                'validado'          => CronoViagem::STATUS_PENDENTE,
            ]);
        });
    }

    /**
     * Aprova ou rejeita uma viagem pendente.
     *
     * Na APROVACAO emite ViagemValidadaV1 no outbox, na mesma transacao do
     * update. Hoje o unico consumidor e o registro em tdap_historicos -- a
     * projecao do read-model e a EncerramentoSaga sairam com o modulo Processos.
     *
     * Rejeicao nao emite: nada foi entregue, nao ha execucao a acumular.
     */
    public function validar(int $id, bool $aprovada, ?string $obsAprovacao = null, ?User $usuario = null): CronoViagem
    {
        return DB::transaction(function () use ($id, $aprovada, $obsAprovacao, $usuario): CronoViagem {
            $viagem = CronoViagem::query()->lockForUpdate()->findOrFail($id);

            // Mesma fila que a tela de pendentes mostra: o id vem do navegador,
            // e sem isto um coordenador municipal decidia viagem de outro
            // municipio trocando o numero na URL.
            $escopo = EscopoDeLeitura::municipioId($usuario);
            if ($escopo !== null && ! CronoViagem::query()->whereKey($viagem->id)->doMunicipio($escopo)->exists()) {
                throw new \DomainException('Viagem fora do seu município.');
            }

            if ($viagem->validado !== null) {
                throw new \DomainException('Viagem já foi validada anteriormente.');
            }

            if ($aprovada && ($motivo = $viagem->motivoParaNaoAprovar()) !== null) {
                throw new \DomainException($motivo);
            }

            $viagem->fill([
                'validado'          => $aprovada ? CronoViagem::STATUS_APROVADA : CronoViagem::STATUS_REJEITADA,
                'data_aprovacao'    => now(),
                'obs_aprovacao'     => $obsAprovacao,
                'user_validacao_id' => Auth::id(),
            ]);

            // A aprovacao grava capacidade e preco do m3 daquele momento: o que
            // foi aprovado nao muda se o cadastro do caminhao ou do lote mudar
            // depois (reajuste vale so dali para frente).
            if ($aprovada) {
                $viagem->forceFill($this->valoresDaAprovacao($viagem->crono_caminhao_id));
            }

            $viagem->save();

            // Recalcula agregados do CronoCaminhao parent
            $this->cronoCaminhaoService->recalcularEntregas($viagem->crono_caminhao_id);

            if ($aprovada) {
                $this->publicarViagemValidada($viagem);
            }

            return $viagem->fresh();
        });
    }

    /**
     * Capacidade do caminhao (mesmo excluido) e valor do m3 do lote do
     * cronograma, como estao agora.
     *
     * @return array{capacidade_m3: float, valor_m3: float}
     */
    private function valoresDaAprovacao(int $cronoCaminhaoId): array
    {
        $cc = CronoCaminhao::query()
            ->with(CronoCaminhaoService::relacoesDaEntrega())
            ->find($cronoCaminhaoId);

        return [
            'capacidade_m3' => (float) ($cc?->caminhao?->capacidade_m3 ?? 0),
            'valor_m3'      => (float) ($cc?->cronograma?->lote?->valor_m3 ?? 0),
        ];
    }

    public function remover(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            // Lock na viagem (mesma ordem de validar: viagem -> alocacao): sem
            // ele, excluir corria com a aprovacao e apagava viagem ja paga.
            $viagem = CronoViagem::query()->lockForUpdate()->findOrFail($id);

            $cronogramaId = CronoCaminhao::withTrashed()->whereKey($viagem->crono_caminhao_id)->value('cronograma_id');
            $encerrado = $cronogramaId !== null
                && Cronograma::withTrashed()->whereKey($cronogramaId)->whereNotNull('encerrado_em')->exists();

            $motivo = $viagem->motivoParaNaoExcluir($encerrado);
            if ($motivo !== null) {
                throw new \DomainException($motivo);
            }

            $cronoCaminhaoId = $viagem->crono_caminhao_id;
            $ok = (bool) $viagem->delete();
            $this->cronoCaminhaoService->recalcularEntregas($cronoCaminhaoId);

            return $ok;
        });
    }

    /**
     * Monta e persiste ViagemValidadaV1 com o contexto que os consumidores
     * esperam (ver ViagemValidadaV1::payload()).
     *
     * `processo_id` saiu do payload junto com o modulo Processos: o unico
     * consumidor era a EncerramentoSaga, e a chave chegava sempre nula porque
     * nenhuma tela jamais preencheu `processo_tdap_id`.
     */
    private function publicarViagemValidada(CronoViagem $viagem): void
    {
        $contexto = CronoCaminhao::query()->find($viagem->crono_caminhao_id);

        $this->outbox->persist(new ViagemValidadaV1(
            eventId:       DomainEvent::newId(),
            aggregateType: 'crono_viagem',
            aggregateId:   (string) $viagem->id,
            occurredAt:    new \DateTimeImmutable(),
            metadata: [
                'viagem_id'         => $viagem->id,
                'crono_caminhao_id' => $viagem->crono_caminhao_id,
                'cronograma_id'     => $contexto?->cronograma_id,
                'capacidade_m3'     => (float) ($viagem->capacidade_m3 ?? 0),
                'user_id'           => Auth::id(),
                'actor_user_id'     => $viagem->user_validacao_id,
                'validador_user_id' => $viagem->user_validacao_id,
                'validada_em'       => $viagem->data_aprovacao?->toIso8601String(),
                'credited_user_id'  => null,
            ],
        ));
    }
}
