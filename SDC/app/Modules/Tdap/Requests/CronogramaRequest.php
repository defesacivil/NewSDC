<?php

declare(strict_types=1);

namespace App\Modules\Tdap\Requests;

use App\Modules\Tdap\Models\CronoCaminhao;
use App\Modules\Tdap\Models\Cronograma;
use App\Modules\Tdap\Models\Lote;
use App\Modules\Tdap\Support\PoliticaPontoCaptacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/*
|--------------------------------------------------------------------------
| Requests centralizados do dominio Cronograma (TDAP)
|--------------------------------------------------------------------------
| Arquivo unico mapeado via classmap (composer.json). As classes estao
| organizadas por segmento. IMPORTANTE: cada classe abstrata vem ANTES de
| suas subclasses, pois o PHP declara as classes deste arquivo na ordem em
| que aparecem; uma subclasse declarada antes da pai causa fatal error.
*/

/*
|--------------------------------------------------------------------------
| Segmento: Cronograma
|--------------------------------------------------------------------------
*/

abstract class AbstractCronogramaRequest extends FormRequest
{
    abstract protected function numeroUniqueRule(): Unique;

    protected function prepareForValidation(): void
    {
        if ($this->input('numero')) {
            $this->merge(['numero' => mb_strtoupper(trim((string) $this->input('numero')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'numero'                => ['required', 'string', 'max:20', $this->numeroUniqueRule()],
            'empenho'               => ['nullable', 'string', 'max:30'],
            'ata_id'                => ['required', 'integer', Rule::exists('tdap_atas', 'id')->whereNull('deleted_at')],
            'lote_id'               => ['required', 'integer', Rule::exists('tdap_lotes', 'id')->whereNull('deleted_at')],
            'municipio_id'          => ['required', 'integer', Rule::exists('municipios', 'id')],
            'prestador_id'          => ['required', 'integer', Rule::exists('tdap_prestadores', 'id')->whereNull('deleted_at')],
            'cnpj'                  => ['nullable', 'string', 'max:18'],
            'consumo_diario'        => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'dias'                  => ['required', 'integer', 'min:1', 'max:1000'],
            'usar_fator_manual'     => ['nullable', 'boolean'],
            'fator'                 => ['nullable', 'numeric', 'min:0.01', 'max:9999999.99', 'required_if:usar_fator_manual,1,true'],
            'dt_inicio'             => ['required', 'date'],
            'dt_final'              => ['required', 'date', 'after_or_equal:dt_inicio'],
            'dt_inicio_prorrogacao' => ['nullable', 'date', 'after_or_equal:dt_final'],
            'dt_final_prorrogacao'  => ['nullable', 'date', 'after_or_equal:dt_inicio_prorrogacao', 'required_with:dt_inicio_prorrogacao'],
            'justificativa'         => ['nullable', 'string', 'max:5000'],
            'nota_empenho'          => ['nullable', 'string', 'max:50'],
            'ponto_captacao_ids'    => ['required', 'array', 'min:1'],
            'ponto_captacao_ids.*'  => ['integer', 'distinct', Rule::exists('pip_pmda_ponto', 'id')->whereNull('deleted_at')],
            'observacao'            => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Coerencia referencial: Lote -> Ata/Municipio/Prestador.
     * Garante que o lote escolhido pertence ao mesmo contexto declarado.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $loteId = (int) $this->input('lote_id');
            if ($loteId === 0) {
                return;
            }

            $lote = Lote::find($loteId);
            if (! $lote) {
                return;
            }

            if ((int) $lote->ata_id !== (int) $this->input('ata_id')) {
                $v->errors()->add('lote_id', 'O Lote selecionado não pertence à Ata escolhida.');
            }
            // O lote atende varios municipios: basta o escolhido estar entre
            // eles (antes comparava com o municipio_id unico do lote).
            $municipioId = (int) $this->input('municipio_id');
            if ($municipioId > 0 && ! $lote->municipios()->whereKey($municipioId)->exists()) {
                $v->errors()->add('municipio_id', 'O Município não pertence ao Lote escolhido.');
            }
            if ((int) $lote->prestador_id !== (int) $this->input('prestador_id')) {
                $v->errors()->add('prestador_id', 'O Prestador não confere com o Lote escolhido.');
            }

            // Municipio e PMDA aprovado: a regra inteira mora na politica, a
            // mesma que monta as opcoes do formulario.
            if ($municipioId > 0 && ! $v->errors()->has('ponto_captacao_ids*')) {
                $recusas = app(PoliticaPontoCaptacao::class)->recusas(
                    $municipioId,
                    array_map('intval', (array) $this->input('ponto_captacao_ids', [])),
                    $this->pontosJaVinculados(),
                );
                foreach ($recusas as $posicao => $mensagem) {
                    $v->errors()->add("ponto_captacao_ids.{$posicao}", $mensagem);
                }
            }
        });
    }

    /**
     * Pontos que o cronograma ja tem. Continuam aceitos mesmo fora do PMDA
     * aprovado (acervo legado); no cadastro nao ha nenhum.
     *
     * @return list<int>
     */
    protected function pontosJaVinculados(): array
    {
        return [];
    }
}

class StoreCronogramaRequest extends AbstractCronogramaRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tdap.cronogramas.create') ?? false;
    }

    protected function numeroUniqueRule(): Unique
    {
        return Rule::unique('tdap_cronogramas', 'numero')->whereNull('deleted_at');
    }
}

class UpdateCronogramaRequest extends AbstractCronogramaRequest
{
    // `route('cronograma')` e o Model apos SubstituteBindings; o `(int)` de
    // antes lancava Error e o PUT respondia 500 sem nem validar.
    use \App\Modules\Tdap\Requests\Concerns\ResolveIdDaRota;

    public function authorize(): bool
    {
        return $this->user()?->can('tdap.cronogramas.edit') ?? false;
    }

    protected function numeroUniqueRule(): Unique
    {
        return Rule::unique('tdap_cronogramas', 'numero')
            ->ignore($this->idDaRota('cronograma'))
            ->whereNull('deleted_at');
    }

    protected function pontosJaVinculados(): array
    {
        $id = $this->idDaRota('cronograma');
        if ($id === null) {
            return [];
        }

        return Cronograma::query()->find($id)?->pontosCaptacao()->allRelatedIds()
            ->map(fn ($pontoId) => (int) $pontoId)
            ->all() ?? [];
    }
}

/*
|--------------------------------------------------------------------------
| Segmento: CronoCaminhao (alocacao de caminhao no cronograma)
|--------------------------------------------------------------------------
*/

/**
 * Base SOLID para alocacao de Caminhao em Cronograma.
 *
 * Diferenca contextual entre Store e Update:
 *   - Store: usuario informa cronograma_id + caminhao_id (alocacao nova).
 *   - Update: cronograma_id e caminhao_id NAO podem mudar (sao a chave da
 *             alocacao); apenas comunidade_id/agua_prevista/num_viagens/ordem
 *             sao editaveis. Subclasses controlam via includeVinculo().
 */
abstract class AbstractCronoCaminhaoRequest extends FormRequest
{
    /**
     * Inclui validacao de cronograma_id + caminhao_id no payload?
     * Store: true (requer ambos).
     * Update: false (chave da alocacao e imutavel).
     */
    abstract protected function includeVinculo(): bool;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'comunidade_id' => ['nullable', 'integer'],
            'agua_prevista' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'num_viagens'   => ['required', 'integer', 'min:1', 'max:10000'],
            // true: o servidor recalcula num_viagens (CalculoDeViagens).
            'num_viagens_calculado' => ['sometimes', 'boolean'],
            'ordem'         => ['nullable', 'integer', 'min:0', 'max:255'],
        ];

        if ($this->includeVinculo()) {
            $rules['cronograma_id'] = ['required', 'integer', Rule::exists('tdap_cronogramas', 'id')->whereNull('deleted_at')];
            $rules['caminhao_id']   = ['required', 'integer', Rule::exists('tdap_caminhoes', 'id')->whereNull('deleted_at')];
        }

        return $rules;
    }

    /** Cronograma da alocacao (Store: o do payload; Update: o da alocacao da rota). */
    abstract protected function cronogramaDaAlocacao(): ?Cronograma;

    /** Comunidade que a alocacao ja tem (Update); null no Store. */
    abstract protected function comunidadeAtual(): ?int;

    /**
     * A comunidade tem de existir e ser do municipio do cronograma.
     *
     * `comunidade_id` era so `integer`: aceitava id inexistente ou de outro
     * municipio. A comunidade que a alocacao JA TEM continua aceita: o acervo
     * importado guarda ids do legado (pip_comunidade) que nao existem em
     * `comunidades`, e sem a excecao nenhuma alocacao antiga seria editada.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($v->errors()->has('comunidade_id')) {
                return;
            }

            $comunidadeId = $this->input('comunidade_id');
            if ($comunidadeId === null || $comunidadeId === '' || (int) $comunidadeId === $this->comunidadeAtual()) {
                return;
            }

            $municipioDaComunidade = DB::table('comunidades')
                ->where('id', (int) $comunidadeId)
                ->whereNull('deleted_at')
                ->value('municipio_id');

            if ($municipioDaComunidade === null) {
                $v->errors()->add('comunidade_id', 'A comunidade selecionada não existe.');

                return;
            }

            $cronograma = $this->cronogramaDaAlocacao();
            if ($cronograma !== null && (int) $municipioDaComunidade !== (int) $cronograma->municipio_id) {
                $v->errors()->add('comunidade_id', 'A comunidade não pertence ao Município do cronograma.');
            }
        });
    }
}

class StoreCronoCaminhaoRequest extends AbstractCronoCaminhaoRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tdap.cronogramas.edit') ?? false;
    }

    protected function includeVinculo(): bool
    {
        return true;
    }

    protected function cronogramaDaAlocacao(): ?Cronograma
    {
        $id = (int) $this->input('cronograma_id');

        return $id > 0 ? Cronograma::query()->find($id, ['id', 'municipio_id']) : null;
    }

    protected function comunidadeAtual(): ?int
    {
        return null;
    }
}

class UpdateCronoCaminhaoRequest extends AbstractCronoCaminhaoRequest
{
    use \App\Modules\Tdap\Requests\Concerns\ResolveIdDaRota;

    private ?CronoCaminhao $alocacao = null;

    public function authorize(): bool
    {
        return $this->user()?->can('tdap.cronogramas.edit') ?? false;
    }

    protected function includeVinculo(): bool
    {
        return false;
    }

    private function alocacao(): ?CronoCaminhao
    {
        $id = $this->idDaRota('cronoCaminhao');

        return $this->alocacao ??= ($id !== null ? CronoCaminhao::query()->find($id) : null);
    }

    protected function cronogramaDaAlocacao(): ?Cronograma
    {
        $cronogramaId = $this->alocacao()?->cronograma_id;

        return $cronogramaId !== null ? Cronograma::query()->find($cronogramaId, ['id', 'municipio_id']) : null;
    }

    protected function comunidadeAtual(): ?int
    {
        $atual = $this->alocacao()?->comunidade_id;

        return $atual !== null ? (int) $atual : null;
    }
}

/*
|--------------------------------------------------------------------------
| Segmento: CronoViagem (registro e validacao de viagens)
|--------------------------------------------------------------------------
*/

class StoreCronoViagemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tdap.viagens.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'crono_caminhao_id' => ['required', 'integer', Rule::exists('tdap_crono_caminhoes', 'id')->whereNull('deleted_at')],
            // `before:tomorrow` e nao `before_or_equal:today`: o campo e data E
            // hora, e "hoje 14:00" seria posterior a "hoje 00:00". Compara por
            // dia, como CronoViagemService::registrar.
            'data_registro'     => ['required', 'date', 'before:tomorrow'],
            'obs'               => ['nullable', 'string', 'max:1000'],
            // Quem ja viu o aviso de viagem repetida e quer registrar mesmo assim.
            'confirmar_duplicada' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_registro.before' => 'A data da viagem não pode ser futura.',
        ];
    }
}

class ValidarCronoViagemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tdap.viagens.validar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'aprovada' => ['required', 'boolean'],
            'obs_aprovacao' => ['nullable', 'string', 'max:1000', 'required_if:aprovada,false'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'obs_aprovacao.required_if' => 'Ao rejeitar a viagem, informe o motivo.',
        ];
    }
}
