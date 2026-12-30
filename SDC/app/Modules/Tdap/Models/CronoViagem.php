<?php

declare(strict_types=1);

namespace App\Modules\Tdap\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int             $id
 * @property int             $crono_caminhao_id
 * @property \Carbon\Carbon  $data_registro
 * @property ?\Carbon\Carbon $data_aprovacao
 * @property ?string         $obs
 * @property ?string         $obs_aprovacao
 * @property ?int            $validado  NULL=pendente, 1=aprovada, 0=rejeitada
 * @property ?int            $user_validacao_id
 */
class CronoViagem extends Model
{
    use SoftDeletes;

    protected $table = 'tdap_crono_viagens';

    public const STATUS_PENDENTE = null;
    public const STATUS_APROVADA = 1;
    public const STATUS_REJEITADA = 0;

    /* Decisao do municipio (coluna `confirmado`), no mesmo contrato de `validado`. */
    public const CONFIRMACAO_PENDENTE = null;
    public const CONFIRMACAO_CONFIRMADA = 1;
    public const CONFIRMACAO_REPROVADA = 0;

    protected $fillable = [
        'crono_caminhao_id',
        'data_registro',
        'data_aprovacao',
        'obs',
        'obs_aprovacao',
        'validado',
        'user_validacao_id',
        'confirmado_em',
        'confirmado_por',
        'confirmado',
        'obs_confirmacao',
    ];

    protected $casts = [
        'crono_caminhao_id' => 'integer',
        'data_registro'     => 'datetime',
        'data_aprovacao'    => 'datetime',
        'validado'          => 'integer',
        'user_validacao_id' => 'integer',
        'confirmado_em'     => 'datetime',
        'confirmado_por'    => 'integer',
        'confirmado'        => 'integer',
        // Gravados na aprovacao (CronoViagemService::validar); fora de
        // $fillable de proposito. NULL = ainda nao aprovada.
        'capacidade_m3'     => 'decimal:2',
        'valor_m3'          => 'decimal:2',
    ];

    public function cronoCaminhao(): BelongsTo
    {
        return $this->belongsTo(CronoCaminhao::class, 'crono_caminhao_id');
    }

    public function validador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_validacao_id');
    }

    /** Quem, no municipio, atestou que a agua chegou. */
    public function confirmador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmado_por');
    }

    public function getStatusAttribute(): string
    {
        return match (true) {
            $this->validado === 1 => 'aprovada',
            $this->validado === 0 => 'rejeitada',
            default               => 'pendente',
        };
    }

    public function scopePendente(Builder $query): Builder
    {
        return $query->whereNull('validado');
    }

    public function scopeAprovada(Builder $query): Builder
    {
        return $query->where('validado', 1);
    }

    public function scopeRejeitada(Builder $query): Builder
    {
        return $query->where('validado', 0);
    }

    /**
     * Viagem que ainda pertence a uma alocacao e a um cronograma nao excluidos.
     *
     * O SoftDeletes so filtra a tabela do proprio model: sem esta checagem,
     * viagem de alocacao ou cronograma excluido continuava somando em fila,
     * contagem e m3 -- e cada tela filtrava um pedaco diferente.
     */
    public function scopeVinculada(Builder $query): Builder
    {
        return $query->whereHas('cronoCaminhao.cronograma');
    }

    /** Fila de validacao: o que a tela "Viagens pendentes" lista e conta. */
    public function scopePendenteDeValidacao(Builder $query): Builder
    {
        return $query->pendente()->vinculada();
    }

    /** Agua entregue: aprovada e vinculada (a confirmacao do municipio nao entra). */
    public function scopeEntregue(Builder $query): Builder
    {
        return $query->aprovada()->vinculada();
    }

    public function scopeDoCaminhao(Builder $query, int $cronoCaminhaoId): Builder
    {
        return $query->where('crono_caminhao_id', $cronoCaminhaoId);
    }

    /**
     * Viagens que ocupam aquele caminhao naquele instante exato.
     *
     * Mesmo DIA nao serve de criterio: um caminhao faz varias viagens por dia
     * (1.115 grupos na base). Rejeitada nao conta, porque lancar de novo a
     * viagem corrigida e o caminho normal. O caminhao vale em qualquer
     * cronograma: ele nao esta em dois lugares ao mesmo tempo.
     */
    public function scopeDoCaminhaoNoInstante(Builder $query, int $caminhaoId, \DateTimeInterface $instante): Builder
    {
        return $query
            ->where('data_registro', $instante)
            ->whereRaw('tdap_crono_viagens.validado IS DISTINCT FROM 0')
            ->vinculada()
            ->whereHas('cronoCaminhao', fn (Builder $cc) => $cc->where('caminhao_id', $caminhaoId));
    }

    /**
     * 00:00 e "sem hora": 792 viagens importadas so tinham o dia, e duas delas
     * no mesmo dia nao provam nada.
     */
    public static function temHora(\DateTimeInterface $instante): bool
    {
        return $instante->format('H:i') !== '00:00';
    }

    /**
     * Acrescenta `possivel_duplicada` a cada linha, em subconsulta unica: a
     * mesma regra de doCaminhaoNoInstante, sem uma consulta por viagem.
     */
    public function scopeComSinalDeDuplicada(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('tdap_crono_viagens.*');
        }

        return $query->selectRaw(<<<'SQL'
            (tdap_crono_viagens.validado IS DISTINCT FROM 0
             AND to_char(tdap_crono_viagens.data_registro, 'HH24:MI') <> '00:00'
             AND EXISTS (
                SELECT 1
                FROM tdap_crono_caminhoes minha
                JOIN tdap_crono_caminhoes dela ON dela.caminhao_id = minha.caminhao_id AND dela.deleted_at IS NULL
                JOIN tdap_cronogramas crono ON crono.id = dela.cronograma_id AND crono.deleted_at IS NULL
                JOIN tdap_crono_viagens outra ON outra.crono_caminhao_id = dela.id
                WHERE minha.id = tdap_crono_viagens.crono_caminhao_id
                  AND outra.data_registro = tdap_crono_viagens.data_registro
                  AND outra.id <> tdap_crono_viagens.id
                  AND outra.validado IS DISTINCT FROM 0
                  AND outra.deleted_at IS NULL
             )) AS possivel_duplicada
            SQL);
    }

    /** So e verdadeiro em consulta feita com comSinalDeDuplicada(). */
    public function getPossivelDuplicadaAttribute(): bool
    {
        return (bool) ($this->attributes['possivel_duplicada'] ?? false);
    }

    /** `pendente` | `confirmada` | `reprovada` -- a decisao do municipio. */
    public function getStatusConfirmacaoAttribute(): string
    {
        return match (true) {
            $this->confirmado === self::CONFIRMACAO_CONFIRMADA => 'confirmada',
            $this->confirmado === self::CONFIRMACAO_REPROVADA  => 'reprovada',
            default                                            => 'pendente',
        };
    }

    public static function exigeConfirmacaoDoMunicipio(): bool
    {
        return (bool) config('tdap.viagens.exige_confirmacao_municipio', true);
    }

    /**
     * Por que a CEDEC nao pode aprovar esta viagem para pagamento; null = pode.
     *
     * Fonte unica para CronoViagemService::validar e CronoViagemResource: a
     * tela desabilita exatamente o que o servidor recusaria.
     */
    public function motivoParaNaoAprovar(): ?string
    {
        if ($this->validado !== self::STATUS_PENDENTE) {
            return 'Viagem já foi validada anteriormente.';
        }

        // O municipio atestou que a agua nao chegou: aprovar para pagamento
        // pagaria entrega que nao houve. Rejeitar continua permitido.
        if ($this->confirmado === self::CONFIRMACAO_REPROVADA) {
            return 'O município reprovou esta viagem; ela não pode ser aprovada para pagamento.';
        }

        if ($this->confirmado === self::CONFIRMACAO_PENDENTE && self::exigeConfirmacaoDoMunicipio()) {
            return 'Aguardando confirmação do município.';
        }

        return null;
    }

    /**
     * Por que esta viagem nao pode ser excluida; null = pode.
     *
     * Fonte unica para CronoViagemService::remover e a lista de viagens da
     * ficha: a tela desabilita exatamente o que o servidor recusaria.
     */
    public function motivoParaNaoExcluir(bool $cronogramaEncerrado): ?string
    {
        // validar() so decide viagem pendente: aprovada nao volta a ser
        // rejeitada, entao "rejeite primeiro" mandava a um beco sem saida.
        if ($this->validado === self::STATUS_APROVADA) {
            return 'Viagem aprovada não pode ser excluída: ela já conta na água entregue e no valor do cronograma.';
        }

        // M1 (auditoria 2026-11-05): o municipio ja atestou (confirmou ou
        // reprovou). Excluir apagava esse ato sem trilha; a CEDEC rejeita.
        if ($this->confirmado_em !== null) {
            return 'Viagem já atestada pelo município não pode ser excluída. Rejeite-a na validação.';
        }

        // Cronograma encerrado e registro fechado (mesma regra das alocacoes).
        if ($cronogramaEncerrado) {
            return 'Cronograma encerrado não aceita exclusão de viagens. Rejeite-a na validação.';
        }

        return null;
    }

    /** Ainda sem decisao do municipio (nem confirmada, nem reprovada). */
    public function scopeNaoConfirmada(Builder $query): Builder
    {
        return $query->whereNull('confirmado_em');
    }

    /**
     * Confirmada pelo municipio. Le `confirmado`, e nao `confirmado_em`: com a
     * reprovacao, `confirmado_em` preenchido deixou de significar "confirmada".
     */
    public function scopeConfirmada(Builder $query): Builder
    {
        return $query->where('confirmado', self::CONFIRMACAO_CONFIRMADA);
    }

    public function scopeReprovadaPeloMunicipio(Builder $query): Builder
    {
        return $query->where('confirmado', self::CONFIRMACAO_REPROVADA);
    }

    /**
     * Viagens do municipio indicado, pelo cronograma a que pertencem.
     *
     * O recorte e feito no BANCO, e nao na tela: e o que impede um COMPDEC de
     * alcancar viagem de outro municipio trocando um id na URL.
     */
    public function scopeDoMunicipio(Builder $query, int $municipioId): Builder
    {
        return $query->whereHas(
            'cronoCaminhao.cronograma',
            fn (Builder $c) => $c->where('municipio_id', $municipioId),
        );
    }
}
