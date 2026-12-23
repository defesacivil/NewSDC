<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Models\Municipio;
use App\Modules\Pae\Enums\NivelEmergencia;
use App\Modules\Pae\Enums\SituacaoPrazo;
use App\Modules\Pae\Enums\TipoItemChecklist;
use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeDilacao;
use App\Modules\Pae\Models\PaeMunicipioImpactado;
use App\Modules\Pae\Models\PaeNotificacao;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\LeitorChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Emissao do protocolo PAE: o que ele tem preenchido, pronto para ler. Fonte unica
 * da impressao (completa) e do e-mail da notificacao (basica): rotulo, ordem e
 * formato das datas saem daqui, e campo vazio nao aparece.
 *
 * Le as relacoes com loadMissing: quem ja as trouxe (como o pae:testar-email, com
 * um protocolo de exemplo montado em memoria) nao vai ao banco.
 *
 * @phpstan-type Campo array{rotulo: string, valor: string}
 */
final class EmissaoProtocolo
{
    private const SEM_FEAM = 'Não calculado: falta a data da notificação da FEAM';

    /** Marca do item com resposta desfavoravel que o empreendedor corrige: a que vai na notificacao. */
    private const PENDENCIA = 'PENDÊNCIA';

    /** Marca da resposta desfavoravel que nao se corrige (J.3, entrega fora do prazo): pesa, mas nao se cobra. */
    private const RESSALVA = 'RESSALVA';

    /**
     * Dados do protocolo e informacoes basicas.
     *
     * @return array{numero: string, protocolo: list<Campo>, informacoes: list<Campo>}
     */
    public static function basica(PaeProtocolo $protocolo): array
    {
        $protocolo->loadMissing([
            'analistaAtual:id,name',
            'municipio:id,nome,uf',
            'empreendimento:id,pae_empdor_id,nome,email_coord',
            'empreendimento.empdor:id,nome',
            'analise.notificacoes.dilacoes.aprovador:id,name',
        ]);

        return [
            'numero' => (string) $protocolo->num_protocolo,
            'protocolo' => self::dadosDoProtocolo($protocolo),
            'informacoes' => self::informacoes($protocolo),
        ];
    }

    /**
     * Tudo o que o protocolo tem preenchido, para a impressao.
     *
     * @return array<string, mixed>
     */
    public static function completa(PaeProtocolo $protocolo): array
    {
        $protocolo->loadMissing(['municipiosImpactados.municipio:id,nome,uf', 'ccpaeVigente']);

        return [
            ...self::basica($protocolo),
            'criado_em' => $protocolo->created_at?->toIso8601String(),
            'observacoes' => self::texto($protocolo->obs),
            'municipios' => self::municipios($protocolo),
            'checklist' => self::checklist($protocolo),
            'notificacoes' => self::notificacoes($protocolo),
            'ccpae' => self::ccpae($protocolo),
        ];
    }

    /** @return list<Campo> */
    private static function dadosDoProtocolo(PaeProtocolo $protocolo): array
    {
        $feam = self::data($protocolo->dt_notificacao_feam);
        $intervalos = PrazoAnalise::intervalosDeNotificacoes(self::notificacoesDe($protocolo)->map(
            static fn (PaeNotificacao $n): array => $n->only(['dt_notificacao', 'dt_devolutiva', 'dt_encerramento']),
        )->all());
        // O gravado pelo PaePrazoService; sem ele, a mesma conta: com a data da FEAM ha sempre limite.
        $limite = Datas::dia($protocolo->limite_analise) ?? PrazoAnalise::limite($protocolo->dt_notificacao_feam, $intervalos);

        return self::campos([
            'Número do protocolo' => $protocolo->num_protocolo,
            'Processo SEI' => $protocolo->sei_numero,
            'SIGIBAR' => $protocolo->sigibar,
            'Situação' => $protocolo->status?->getLabel().($protocolo->arquivado ? ' (arquivado)' : ''),
            'Data de entrada' => self::data($protocolo->dt_entrada),
            'Notificação da FEAM' => $feam === null ? null : $feam.($protocolo->dt_notificacao_feam_estimada ? ' (estimada)' : ''),
            'Limite da análise' => self::limiteDaAnalise($protocolo, $limite),
            'Prazo da análise' => self::prazoDaAnalise($protocolo, $limite, $intervalos),
            'Ciclos automáticos esgotados em' => self::data($protocolo->ciclos_esgotados_em),
            'Analista responsável' => $protocolo->analistaAtual?->name,
        ]);
    }

    /**
     * O limite conta da notificacao da FEAM (PrazoAnalise). Protocolo aberto depois
     * da estimativa de 02/10/2026 (EstimativaNotificacaoFeam) so tem essa data quando
     * a CEDEC a informa no painel de prazos; ate la nao ha limite, e a emissao diz o
     * que falta em vez de deixar o campo em branco.
     */
    private static function limiteDaAnalise(PaeProtocolo $protocolo, ?CarbonImmutable $limite): ?string
    {
        if ($limite !== null) {
            return $limite->format('d/m/Y');
        }

        return self::analiseEncerrada($protocolo) ? null : self::SEM_FEAM;
    }

    /**
     * A mesma conta do PaePrazoService::situacao, sobre as notificacoes ja carregadas.
     *
     * @param  list<array{inicio: CarbonImmutable, fim: ?CarbonImmutable}>  $intervalos
     */
    private static function prazoDaAnalise(PaeProtocolo $protocolo, ?CarbonImmutable $limite, array $intervalos): ?string
    {
        if ($protocolo->status === null || self::analiseEncerrada($protocolo)) {
            return null;
        }

        $situacao = PrazoAnalise::situacao($protocolo->status, $limite, PrazoAnalise::estaPausado($intervalos));

        // Sem a data da FEAM o limite ja diz o que falta.
        return $situacao === SituacaoPrazo::SEM_DATA ? null : $situacao->rotulo();
    }

    private static function analiseEncerrada(PaeProtocolo $protocolo): bool
    {
        return in_array($protocolo->status, PrazoAnalise::STATUS_ENCERRADOS, true);
    }

    /**
     * Os rotulos da tela de Informacoes basicas.
     *
     * @return list<Campo>
     */
    private static function informacoes(PaeProtocolo $protocolo): array
    {
        $empreendimento = $protocolo->empreendimento;
        $nivel = $protocolo->nivel_emergencia;

        return self::campos([
            // Protocolo de antes das Informacoes basicas: vale o cadastro do empreendimento, como na lista.
            'Empreendedor responsável' => self::texto($protocolo->empreendedor_nome) ?? $empreendimento?->empdor?->nome,
            'Barragem' => self::texto($protocolo->barragem_nome) ?? $empreendimento?->nome,
            'Município da barragem' => self::municipio($protocolo->municipio),
            'Método construtivo' => $protocolo->metodo_construtivo,
            // Zero e valor: "Sem emergencia" e nenhuma ZAS tambem sao informacao.
            'Nível de emergência' => $nivel === null ? null : (NivelEmergencia::tryFrom($nivel)?->rotulo() ?? (string) $nivel),
            'Número de ZAS' => $protocolo->num_zas,
            'Coordenador do PAE' => $protocolo->coord_pae_nome,
            // O endereco para onde vao as notificacoes (PaeNotificacaoService::enviarEmail).
            'E-mail do coordenador do PAE' => self::texto($protocolo->coord_pae_email) ?? $empreendimento?->email_coord,
            'Coordenador municipal de Defesa Civil' => $protocolo->coord_mun_def_civ,
        ]);
    }

    /** @return list<array{municipio: string, zona: ?string}> */
    private static function municipios(PaeProtocolo $protocolo): array
    {
        return $protocolo->municipiosImpactados
            ->map(static fn (PaeMunicipioImpactado $m): array => [
                'municipio' => self::municipio($m->municipio) ?? "Município {$m->municipio_id}",
                'zona' => self::texto(implode(' e ', array_keys(array_filter(['ZAS' => $m->na_zas, 'ZSS' => $m->na_zss])))),
            ])
            ->sortBy(static fn (array $m): string => Str::lower(Str::ascii($m['municipio'])))
            ->values()
            ->all();
    }

    /**
     * O checklist GMG 83 como esta gravado: o andamento, as pendencias a corrigir e
     * cada pasta com todos os itens. Pendencia a corrigir e so a cobravel
     * (AvaliacaoChecklist::cobraveis), a mesma que vai na notificacao.
     *
     * @return array<string, mixed>|null  null: nada respondido nem escrito
     */
    private static function checklist(PaeProtocolo $protocolo): ?array
    {
        $pastas = LeitorChecklist::pastas($protocolo, comAutor: true);
        if (! $pastas->contains(static fn (PaeChecklistPasta $pasta): bool => $pasta->itens->contains(self::preenchido(...)))) {
            return null;
        }

        $avaliacao = LeitorChecklist::avaliacao($pastas);
        $cobraveis = $avaliacao->cobraveis();
        // A mesma regra da contagem: so a cobravel e pendencia; o resto da resposta desfavoravel e ressalva.
        $marcas = array_fill_keys(array_column($cobraveis, 'codigo'), self::PENDENCIA)
            + array_fill_keys(array_column($avaliacao->pendencias(), 'codigo'), self::RESSALVA);

        return [
            ...$avaliacao->progresso(),
            'pendencias' => array_map(static fn (array $i): array => [
                'codigo' => $i['codigo'],
                'pasta' => $i['pasta'],
                'texto' => $i['texto'],
                'artigos' => self::texto($i['artigos']),
                'observacao' => self::texto($i['observacao']),
            ], $cobraveis),
            'pastas' => $pastas->map(static fn (PaeChecklistPasta $pasta): array => self::pastaDoChecklist($pasta, $marcas))->values()->all(),
        ];
    }

    /**
     * Uma pasta com todos os itens visiveis no protocolo, na ordem e nos grupos da
     * tela (PaeChecklistService::pasta). Pasta sem nada gravado vai sem os itens:
     * a impressao diz so que nada foi preenchido nela.
     *
     * @param  array<string, string>  $marcas  codigo => PENDENCIA ou RESSALVA
     * @return array<string, mixed>
     */
    private static function pastaDoChecklist(PaeChecklistPasta $pasta, array $marcas): array
    {
        $perguntas = $pasta->itens->filter(static fn (PaeChecklistItem $item): bool => $item->tipo === TipoItemChecklist::Resposta);
        $preenchida = $pasta->itens->contains(self::preenchido(...));

        return [
            'nome' => $pasta->nome,
            'titulo' => $pasta->titulo,
            'respondidos' => $perguntas->filter(static fn (PaeChecklistItem $item): bool => $item->respostas->first()?->resposta !== null)->count(),
            'total' => $perguntas->count(),
            'preenchida' => $preenchida,
            'grupos' => ! $preenchida ? [] : $pasta->itens
                ->groupBy(static fn (PaeChecklistItem $item): string => (string) $item->grupo)
                ->map(static fn (\Illuminate\Support\Collection $itens, string $titulo): array => [
                    'titulo' => $titulo,
                    'itens' => $itens->map(static fn (PaeChecklistItem $item): array => self::itemDoChecklist($item, $marcas))->values()->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Um item como esta no banco: a resposta, a observacao e quem a gravou por ultimo
     * (o banco guarda so a ultima gravacao de cada item).
     *
     * @param  array<string, string>  $marcas  codigo => PENDENCIA ou RESSALVA
     * @return array<string, mixed>
     */
    private static function itemDoChecklist(PaeChecklistItem $item, array $marcas): array
    {
        $gravada = $item->respostas->first();
        $pergunta = $item->tipo === TipoItemChecklist::Resposta;

        return [
            'codigo' => $item->codigo,
            'texto' => $item->texto,
            'pergunta' => $pergunta,
            'resposta' => $pergunta ? ($gravada?->resposta?->rotulo() ?? 'Sem resposta') : null,
            // A resposta que a tela pinta de vermelho, separada entre o que se corrige e o que nao.
            'marca' => $marcas[$item->codigo] ?? null,
            'observacao' => self::texto($gravada?->observacao),
            'registro' => ! self::preenchido($item) ? null : self::texto(implode(' · ', array_filter([
                self::texto($gravada?->atualizador?->name),
                $gravada?->updated_at?->format('d/m/Y H:i'),
            ]))),
        ];
    }

    private static function preenchido(PaeChecklistItem $item): bool
    {
        $gravada = $item->respostas->first();

        return $gravada !== null && ($gravada->resposta !== null || self::texto($gravada->observacao) !== null);
    }

    /**
     * Os ciclos na ordem da tela (PaeNotificacaoService::listarPorProtocolo).
     *
     * @return list<array<string, mixed>>
     */
    private static function notificacoes(PaeProtocolo $protocolo): array
    {
        return self::notificacoesDe($protocolo)->values()->map(static function (PaeNotificacao $n, int $i): array {
            $dias = $n->diasDilacao();
            $prazo = $n->dt_notificacao === null ? null : PrazoNotificacao::vencimento($n->dt_notificacao, $dias)->format('d/m/Y');

            return [
                'ciclo' => $i + 1,
                'num_sei' => self::texto($n->num_sei),
                'emissao' => self::data($n->dt_notificacao),
                'prazo_final' => $prazo === null ? null : $prazo.($dias > 0 ? " (+{$dias} dias de dilação)" : ''),
                'situacao' => self::situacaoDaNotificacao($n, $dias),
                'pendencias' => self::texto(implode(', ', array_column($n->pendencias ?? [], 'codigo'))),
                // So as aprovadas contam no prazo (PaeNotificacao::diasDilacao).
                'dilacoes' => $n->dilacoes->where('status', PaeDilacao::STATUS_APROVADA)->map(static fn (PaeDilacao $d): string => sprintf(
                    '+%d dias em %s (%s): %s',
                    (int) $d->dias_adicionais,
                    self::data($d->created_at) ?? 'data não registrada',
                    $d->aprovador?->name ?? 'Sistema',
                    trim((string) $d->justificativa),
                ))->values()->all(),
                'obs' => self::texto($n->obs),
            ];
        })->all();
    }

    /** O texto do painel de notificacoes (PaeNotificacoesPainel). */
    private static function situacaoDaNotificacao(PaeNotificacao $n, int $dias): string
    {
        if ($n->dt_devolutiva !== null) {
            return 'Respondida: devolutiva em '.self::data($n->dt_devolutiva);
        }
        if ($n->dt_encerramento !== null) {
            return 'Sem resposta: ciclo encerrado em '.self::data($n->dt_encerramento);
        }

        return $n->dt_notificacao !== null && PrazoNotificacao::vencida($n->dt_notificacao, $dias, null)
            ? 'Vencida: aguardando devolutiva'
            : 'Em prazo: aguardando devolutiva';
    }

    /** @return list<Campo> */
    private static function ccpae(PaeProtocolo $protocolo): array
    {
        $ccpae = $protocolo->ccpaeVigente;
        if ($ccpae !== null) {
            return self::campos([
                'Código' => $ccpae->codigo,
                'Emissão' => self::data($ccpae->dt_emissao),
                'Vigente até' => self::data($ccpae->dt_vencimento),
                'Licença de Operação' => self::data($ccpae->dt_licenca_operacao),
            ]);
        }

        // Protocolo antigo: o certificado ficou so nas colunas do proprio protocolo.
        return self::campos([
            'Código' => $protocolo->ccpae,
            'Vigente até' => self::data($protocolo->ccpae_venc),
        ]);
    }

    /** @return Collection<int, PaeNotificacao> */
    private static function notificacoesDe(PaeProtocolo $protocolo): Collection
    {
        return $protocolo->analise?->notificacoes ?? new Collection();
    }

    private static function municipio(?Municipio $municipio): ?string
    {
        $nome = self::texto($municipio?->nome);
        $uf = self::texto($municipio?->uf);

        return $nome === null ? null : ($uf === null ? $nome : "{$nome} / {$uf}");
    }

    /**
     * Rotulo => valor, sem os vazios.
     *
     * @param  array<string, mixed>  $valores
     * @return list<Campo>
     */
    private static function campos(array $valores): array
    {
        $campos = [];
        foreach ($valores as $rotulo => $valor) {
            $texto = self::texto($valor);
            if ($texto !== null) {
                $campos[] = ['rotulo' => (string) $rotulo, 'valor' => $texto];
            }
        }

        return $campos;
    }

    private static function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    private static function data(mixed $valor): ?string
    {
        return Datas::dia($valor)?->format('d/m/Y');
    }
}
