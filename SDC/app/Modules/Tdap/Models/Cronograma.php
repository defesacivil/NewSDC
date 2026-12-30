<?php

declare(strict_types=1);

namespace App\Modules\Tdap\Models;

use App\Models\Municipio;
use App\Models\User;
use App\Modules\Tdap\Enums\FaseCronograma;
use App\Modules\Tdap\Models\CronoViagem;
use App\Modules\Tdap\Support\VigenciaAta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int             $id
 * @property string          $numero
 * @property ?string         $empenho
 * @property int             $ata_id
 * @property int             $lote_id
 * @property int             $municipio_id
 * @property int             $prestador_id
 * @property ?string         $cnpj
 * @property float           $consumo_diario
 * @property int             $dias
 * @property float           $fator
 * @property bool            $usar_fator_manual
 * @property \Carbon\Carbon  $dt_inicio
 * @property \Carbon\Carbon  $dt_final
 * @property ?\Carbon\Carbon $dt_inicio_prorrogacao
 * @property ?\Carbon\Carbon $dt_final_prorrogacao
 * @property ?string         $justificativa
 * @property ?string         $nota_empenho
 * @property ?int            $ponto_captacao_id  @deprecated substituido pelo pivot tdap_cronograma_ponto
 *                                               (pontosCaptacao()); a coluna so fica para rollback
 * @property ?int            $user_id
 * @property bool            $ativo
 * @property ?\Carbon\Carbon $ativado_em
 * @property ?\Carbon\Carbon $encerrado_em
 * @property ?string         $observacao
 * @property ?array          $stored_caminhoes
 * @property ?array          $stored_pmda_ponto
 * @property ?array          $stored_municipio
 * @property ?array          $stored_prestador
 * @property ?string         $processo_tdap_id
 * @property FaseCronograma  $fase_tramite  com quem o cronograma esta (Acompanhamento)
 */
class Cronograma extends Model
{
    use SoftDeletes;

    protected $table = 'tdap_cronogramas';

    protected $fillable = [
        'numero',
        'empenho',
        'ata_id',
        'lote_id',
        'municipio_id',
        'prestador_id',
        'cnpj',
        'consumo_diario',
        'dias',
        'fator',
        'usar_fator_manual',
        'dt_inicio',
        'dt_final',
        'dt_inicio_prorrogacao',
        'dt_final_prorrogacao',
        'justificativa',
        'nota_empenho',
        'user_id',
        'ativo',
        'ativado_em',
        'encerrado_em',
        'arquivado_em',
        'observacao',
        'stored_caminhoes',
        'stored_pmda_ponto',
        'stored_municipio',
        'stored_prestador',
        'processo_tdap_id',
        // `fase_tramite` fica FORA de proposito: so a tramitacao (e ativar /
        // encerrar) muda a fase, sempre com tramite gravado. Um
        // update($request->all()) futuro nao pode pular a analise.
    ];

    protected $casts = [
        'ata_id'                 => 'integer',
        'lote_id'                => 'integer',
        'municipio_id'           => 'integer',
        'prestador_id'           => 'integer',
        'consumo_diario'         => 'decimal:2',
        'dias'                   => 'integer',
        'fator'                  => 'decimal:2',
        'usar_fator_manual'      => 'boolean',
        'dt_inicio'              => 'date',
        'dt_final'               => 'date',
        'dt_inicio_prorrogacao'  => 'date',
        'dt_final_prorrogacao'   => 'date',
        'ativo'                  => 'boolean',
        'ativado_em'             => 'datetime',
        'encerrado_em'           => 'datetime',
        'arquivado_em'           => 'datetime',
        'stored_caminhoes'       => 'array',
        'stored_pmda_ponto'      => 'array',
        'stored_municipio'       => 'array',
        'stored_prestador'       => 'array',
        'fase_tramite'           => FaseCronograma::class,
    ];

    public function ata(): BelongsTo
    {
        return $this->belongsTo(Ata::class, 'ata_id');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class, 'lote_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function prestador(): BelongsTo
    {
        return $this->belongsTo(Prestador::class, 'prestador_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Pontos de onde os caminhoes tiram a agua. `pmda_plano_id` no pivot e o
     * PMDA aprovado que autorizou o ponto; nulo = legado (ver
     * PoliticaPontoCaptacao).
     */
    public function pontosCaptacao(): BelongsToMany
    {
        return $this->belongsToMany(PontoCaptacao::class, 'tdap_cronograma_ponto', 'cronograma_id', 'ponto_id')
            ->withPivot('pmda_plano_id')
            ->withTimestamps()
            ->orderBy('pip_pmda_ponto.nome');
    }

    public function caminhoes(): HasMany
    {
        return $this->hasMany(CronoCaminhao::class, 'cronograma_id')->orderBy('ordem');
    }

    public function comprovantes(): HasMany
    {
        return $this->hasMany(CronogramaComprovante::class, 'cronograma_id')->latest();
    }

    /** Passos da tramitacao, do mais recente para o mais antigo. */
    public function tramites(): HasMany
    {
        return $this->hasMany(CronogramaTramite::class, 'cronograma_id')->latest('id');
    }

    /**
     * Todas as viagens do cronograma, atravessando os caminhoes alocados.
     *
     * Era um `hasMany(CronoViagem, 'crono_caminhao_id')`, que compara
     * `crono_caminhao_id` com o ID DO CRONOGRAMA -- chaves de tabelas
     * diferentes. O `whereIn` extra estreitava o resultado errado em vez de
     * corrigi-lo: o cronograma 7 devolvia as viagens do crono_caminhao 7.
     */
    public function viagens(): HasManyThrough
    {
        return $this->hasManyThrough(
            CronoViagem::class,
            CronoCaminhao::class,
            'cronograma_id',      // FK em tdap_crono_caminhoes -> este cronograma
            'crono_caminhao_id',  // FK em tdap_crono_viagens    -> crono_caminhao
            'id',
            'id',
        );
    }

    /* Computed */

    public function getEstadoAttribute(): string
    {
        if ($this->encerrado_em) return 'encerrado';
        if ($this->ativo)        return 'ativo';
        return 'rascunho';
    }

    /**
     * Em analise ou aprovado: a CEDEC esta olhando (ou ja olhou) uma versao
     * especifica do cronograma. Mexer nele agora faria o gestor ativar algo que
     * a analise nunca viu -- para alterar, devolva para a elaboracao antes.
     *
     * Vale so com a tramitacao exigida (config tdap.cronogramas.exige_tramite) e
     * so para rascunho: o ativo segue o proprio regime (locacao de frota).
     */
    public function getTramitacaoTravadaAttribute(): bool
    {
        return (bool) config('tdap.cronogramas.exige_tramite', true)
            && ! $this->ativo
            && $this->encerrado_em === null
            && in_array($this->fase_tramite, [FaseCronograma::EmAnalise, FaseCronograma::Aprovado], true);
    }

    public function getDtInicioEfetivaAttribute(): ?\Carbon\Carbon
    {
        // Prorrogar ESTENDE o prazo: o cronograma continua comecando na data
        // original. Devolver o inicio da prorrogacao punha todas as viagens do
        // primeiro periodo "fora da vigencia" e o relatorio perdia o comeco.
        return $this->dt_inicio ?? $this->dt_inicio_prorrogacao;
    }

    /**
     * O dia cai no periodo original ou no da prorrogacao?
     *
     * Sao dois periodos, e nao um intervalo unico: 27 das 30 prorrogacoes do
     * acervo comecam dias depois do fim original, e esses dias ficaram sem
     * contrato. Data ausente nao limita.
     */
    public function vigenteEm(\Carbon\CarbonInterface $data): bool
    {
        $dia = $data->toDateString();
        $dentro = static fn (?\Carbon\Carbon $de, ?\Carbon\Carbon $ate): bool => ($de === null || $dia >= $de->toDateString())
            && ($ate === null || $dia <= $ate->toDateString());

        return $dentro($this->dt_inicio, $this->dt_final)
            || ($this->dt_inicio_prorrogacao !== null && $dentro($this->dt_inicio_prorrogacao, $this->dt_final_prorrogacao));
    }

    public function getDtFinalEfetivaAttribute(): ?\Carbon\Carbon
    {
        return $this->dt_final_prorrogacao ?? $this->dt_final;
    }

    /**
     * O cronograma extrapola a vigencia da Ata que o autoriza?
     *
     * SINALIZACAO, NUNCA BLOQUEIO -- mesma escolha de
     * CronoViagemResource::foraDaVigencia. Medido na base antes de decidir: 85
     * dos 92 cronogramas (92%) terminam depois do fim da ata, 71 deles ativos, e
     * NENHUM comeca antes. Nao e acervo legado sujo: e o padrao corrente de
     * operacao. Como FormRequest tambem roda no update, transformar isso em
     * regra inviabilizaria editar quase todo cronograma em producao.
     *
     * A pergunta de fundo -- a ata deveria ter sido prorrogada, ou o cronograma
     * pode ultrapassa-la? -- e de negocio, nao de implementacao. Ate ela ser
     * respondida, a tela mostra e a pessoa decide.
     *
     * Exige a relacao `ata` carregada; sem ela devolve false (nao ha o que
     * comparar) em vez de disparar consulta por linha na listagem.
     */
    public function getForaDaVigenciaDaAtaAttribute(): bool
    {
        if (! $this->relationLoaded('ata')) {
            return false;
        }

        $fimDaAta = $this->ata?->dt_final?->copy()->startOfDay();
        $inicioDaAta = $this->ata?->dt_inicio?->copy()->startOfDay();
        $inicio = $this->dt_inicio_efetiva?->copy()->startOfDay();
        $fim = $this->dt_final_efetiva?->copy()->startOfDay();

        return ($inicioDaAta !== null && $inicio !== null && $inicio->lessThan($inicioDaAta))
            || ($fimDaAta !== null && $fim !== null && $fim->greaterThan($fimDaAta));
    }

    /**
     * Aviso sobre a ata, pronto para a tela; null = nada a avisar.
     *
     * Dois casos, nesta ordem: a ata ja venceu, ou ainda vale mas o cronograma
     * a ultrapassa. Tambem e so aviso, nunca bloqueio (ver acima). Cronograma
     * encerrado nao avisa: nao ha mais o que fazer com ele. Exige `ata` com
     * `dt_inicio` e `dt_final` carregados.
     *
     * @return array{rotulo: string, mensagem: string}|null
     */
    public function getAvisoAtaAttribute(): ?array
    {
        if (! $this->relationLoaded('ata') || $this->ata === null || $this->encerrado_em !== null) {
            return null;
        }

        $fimDaAta = $this->ata->dt_final;
        $vencida = (VigenciaAta::diasRestantes($fimDaAta) ?? 0) < 0;

        if (! $vencida && ! $this->fora_da_vigencia_da_ata) {
            return null;
        }

        $frases = $vencida
            ? ["A ata {$this->ata->numero} venceu em {$fimDaAta->format('d/m/Y')}."]
            : [];

        if ($this->fora_da_vigencia_da_ata) {
            $fim = $this->dt_final_efetiva;
            $frases[] = $fimDaAta !== null && $fim !== null && $fim->copy()->startOfDay()->greaterThan($fimDaAta->copy()->startOfDay())
                ? "A vigência do cronograma vai até {$fim->format('d/m/Y')}, depois do fim da ata".($vencida ? '.' : " {$this->ata->numero} ({$fimDaAta->format('d/m/Y')}).")
                : "A vigência do cronograma começa antes do início da ata {$this->ata->numero} ({$this->ata->dt_inicio->format('d/m/Y')}).";
        }

        return [
            'rotulo'   => $vencida ? 'Ata vencida' : 'Fora da vigência da ata',
            'mensagem' => implode(' ', $frases),
        ];
    }

    /**
     * Dias ate o fim da vigencia, assinado: negativo = ja passou, 0 = termina
     * hoje, null = cronograma sem data final.
     *
     * Delega em VigenciaAta, a mesma classe que a Ata usa, em vez de um
     * diffInDays proprio -- ter duas contas de prazo no modulo e como o sistema
     * acaba dizendo "vence em 3 dias" numa tela e "vencido" na outra.
     *
     * A data de entrada e a EFETIVA, ja resolvida a prorrogacao: um cronograma
     * prorrogado nao esta vencido so porque a data original passou.
     */
    public function getDiasRestantesAttribute(): ?int
    {
        return VigenciaAta::diasRestantes($this->dt_final_efetiva);
    }

    /**
     * Cronograma em curso que termina dentro da janela de alerta (30 dias).
     *
     * So vale para cronograma ATIVO: rascunho ainda nao comecou e encerrado ja
     * acabou -- nenhum dos dois merece aviso de prazo.
     */
    public function getProximaVencerAttribute(): bool
    {
        return VigenciaAta::isProximaVencer(
            (bool) $this->ativo && ! $this->encerrado_em,
            $this->dt_inicio_efetiva,
            $this->dt_final_efetiva,
        );
    }

    /**
     * Volume contratado em m3: a soma da agua prevista dos caminhoes alocados.
     *
     * NAO e o `fator`. O fator vale no maximo 0,60 em toda a base -- ele e o
     * resultado de (consumo_diario x dias) / 1000, uma grandeza POR PESSOA --
     * enquanto os caminhoes do mesmo cronograma somam de 90 a 3.653 m3. Enquanto
     * este accessor devolvia `fator`, o card "Volume ativo" do dashboard e a
     * coluna "Volume Contratado (m3)" do CSV anunciavam 0,60 m3 para operacoes
     * de centenas de metros cubicos.
     *
     * Ordem de preferencia (evita N+1 na listagem): `withSum` -> relacao ja
     * carregada -> agregacao propria. A ultima existe so para o accessor nunca
     * mentir por falta de eager loading.
     */
    public function getVolumeContratadoAttribute(): float
    {
        return $this->somaDosCaminhoes('agua_prevista');
    }

    /** Volume efetivamente entregue em m3 (viagens validadas x capacidade). */
    public function getVolumeEntregueAttribute(): float
    {
        return $this->somaDosCaminhoes('agua_entregue');
    }

    /** Percentual entregue sobre o contratado; 0 quando nao ha nada previsto. */
    public function getPercentualEntregueAttribute(): float
    {
        $previsto = $this->volume_contratado;

        return $previsto > 0 ? round(($this->volume_entregue / $previsto) * 100, 2) : 0.0;
    }

    /**
     * Viagens previstas: soma de `num_viagens` dos caminhoes alocados.
     *
     * Mesmo contrato de somaDosCaminhoes -- withSum -> relacao carregada ->
     * agregacao propria -- para a listagem nao pagar um SELECT por linha.
     */
    public function getViagensPrevistasAttribute(): int
    {
        return (int) $this->somaDosCaminhoes('num_viagens');
    }

    /**
     * Viagens realizadas: contagem de CronoViagem APROVADA atraves dos
     * caminhoes alocados (`viagens()`, hasManyThrough).
     *
     * Ordem de preferencia igual a somaDosCaminhoes: `withCount` -> relacao ja
     * carregada -> agregacao propria. So conta APROVADA -- pendente e
     * rejeitada nao viraram entrega, mesmo criterio de
     * CronoCaminhaoService::recalcularEntregas.
     */
    public function getViagensRealizadasAttribute(): int
    {
        $comWithCount = $this->getAttributes()['viagens_realizadas_count'] ?? null;
        if ($comWithCount !== null) {
            return (int) $comWithCount;
        }

        if ($this->relationLoaded('viagens')) {
            return $this->viagens->where('validado', CronoViagem::STATUS_APROVADA)->count();
        }

        return (int) $this->viagens()->where('validado', CronoViagem::STATUS_APROVADA)->count();
    }

    /** Percentual de viagens realizadas sobre as previstas; 0 quando nao ha nada previsto. */
    public function getPercentualViagensAttribute(): float
    {
        $previsto = $this->viagens_previstas;

        return $previsto > 0 ? round(($this->viagens_realizadas / $previsto) * 100, 2) : 0.0;
    }

    private function somaDosCaminhoes(string $coluna): float
    {
        $comWithSum = $this->getAttributes()['caminhoes_sum_'.$coluna] ?? null;
        if ($comWithSum !== null) {
            return round((float) $comWithSum, 2);
        }

        if ($this->relationLoaded('caminhoes')) {
            return round((float) $this->caminhoes->sum(fn (CronoCaminhao $cc) => (float) $cc->{$coluna}), 2);
        }

        return round((float) $this->caminhoes()->sum($coluna), 2);
    }

    /**
     * Fator recalculado a partir de consumo_diario e dias.
     *
     * Espelha exatamente a conta do CronogramaDTO, e serve para detectar linha
     * dessincronizada: 35 cronogramas do acervo legado tem `fator` 0,00 com
     * `usar_fator_manual = false`, ou seja, nunca passaram pela conta.
     */
    public function getFatorCalculadoAttribute(): float
    {
        return round(((float) $this->consumo_diario * (int) $this->dias) / 1000, 2);
    }

    /* Scopes */

    public function scopeRascunho(Builder $query): Builder
    {
        return $query->where('ativo', false)->whereNull('encerrado_em');
    }

    public function scopeAtivo(Builder $query): Builder
    {
        return $query->where('ativo', true)->whereNull('encerrado_em');
    }

    public function scopeEncerrado(Builder $query): Builder
    {
        return $query->whereNotNull('encerrado_em');
    }

    /**
     * Filtro "Acompanhamento" da listagem: aceita as fases (FaseCronograma) e
     * os estados antigos, que os cards de estatistica ainda mandam.
     *
     * As fases anteriores a execucao sao rascunho; `em_execucao` e o ativo nao
     * encerrado, e `encerrado` e o Concluido -- o mesmo corte do badge.
     */
    public function scopeNoEstadoOuFase(Builder $query, string $valor): Builder
    {
        return match ($valor) {
            'rascunho'    => $query->rascunho(),
            'ativo', FaseCronograma::EmExecucao->value => $query->ativo(),
            'encerrado', FaseCronograma::Entregue->value => $query->encerrado(),
            FaseCronograma::Elaboracao->value,
            FaseCronograma::EmAnalise->value,
            FaseCronograma::Aprovado->value => $query->rascunho()->where('fase_tramite', $valor),
            default       => $query,
        };
    }

    public function scopeArquivado(Builder $query): Builder
    {
        return $query->whereNotNull('arquivado_em');
    }

    public function scopeNaoArquivado(Builder $query): Builder
    {
        return $query->whereNull('arquivado_em');
    }

    /** Mesmo recorte de CronoViagem::scopeDoMunicipio, a partir do cronograma. */
    public function scopeDoMunicipio(Builder $query, int $municipioId): Builder
    {
        return $query->where('tdap_cronogramas.municipio_id', $municipioId);
    }

    public function scopeDoPrestador(Builder $query, int $prestadorId): Builder
    {
        return $query->where('prestador_id', $prestadorId);
    }

    /**
     * Agregados de viagens_previstas/viagens_realizadas: sem eles os accessors
     * fariam 2 SELECTs extras por linha em qualquer listagem.
     */
    public function scopeComExecucaoDeViagens(Builder $query): Builder
    {
        return $query
            ->withSum('caminhoes', 'num_viagens')
            ->withCount(['viagens as viagens_realizadas_count' => fn ($q) => $q->where('validado', CronoViagem::STATUS_APROVADA)]);
    }

    public function scopeBuscar(Builder $query, ?string $termo): Builder
    {
        if (! $termo) return $query;
        $like = '%'.mb_strtoupper($termo).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('UPPER(numero) LIKE ?', [$like])
              ->orWhereRaw('UPPER(empenho) LIKE ?', [$like])
              ->orWhereRaw('UPPER(nota_empenho) LIKE ?', [$like]);
        });
    }

    /*
     * A trilha de acoes no protocolo pai saiu junto com o modulo Processos.
     *
     * O trait TrilhaNoProtocoloPai reportava cada save do cronograma ao
     * ProcessoTdap, e `protocoloDaTrilhaChave()` devolvia `processo_tdap_id` --
     * campo que nenhuma tela jamais preencheu. Ou seja: o gancho disparava em
     * todo created/updated para, no fim, nao ter a quem reportar.
     *
     * A coluna `processo_tdap_id` continua na tabela, com a FK, para o caso de
     * o fluxo de processo voltar.
     */
}
