<?php

declare(strict_types=1);

namespace App\Modules\Tdap\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Municipio;
use App\Modules\Tdap\DTOs\CronogramaDTO;
use App\Modules\Tdap\Models\Ata;
use App\Modules\Pmda\Models\Comunidade;
use App\Modules\Tdap\Models\Cronograma;
use App\Modules\Tdap\Models\Lote;
use App\Modules\Tdap\Models\Prestador;
use App\Modules\Tdap\Requests\StoreCronogramaRequest;
use App\Modules\Tdap\Requests\UpdateCronogramaRequest;
use App\Modules\Tdap\Resources\CronogramaIndexResource;
use App\Modules\Tdap\Resources\CronogramaResource;
use App\Modules\Tdap\Services\CronogramaRelatorioService;
use App\Modules\Tdap\Enums\AcaoTramite;
use App\Modules\Tdap\Services\CronogramaService;
use App\Modules\Tdap\Services\TramitacaoCronogramaService;
use App\Modules\Tdap\Support\EscopoDeLeitura;
use App\Modules\Tdap\Support\ExportadorCsv;
use App\Modules\Tdap\Support\PoliticaPontoCaptacao;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CronogramaController extends Controller
{
    public function __construct(
        private readonly CronogramaService $service,
        private readonly PoliticaPontoCaptacao $politicaPontos,
        private readonly TramitacaoCronogramaService $tramitacao,
    ) {}

    public function index(Request $request): Response
    {
        $perPage = (int) $request->integer('per_page', 15);
        $filtros = $request->only(['estado', 'ata_id', 'prestador_id', 'municipio_id', 'search']);
        $escopo = EscopoDeLeitura::municipioId($request->user());

        $cronogramas = $this->service->listar($perPage, $filtros, $escopo);

        return Inertia::render('Tdap/Cronogramas/Index', [
            'cronogramas'  => CronogramaIndexResource::collection($cronogramas),
            'estatisticas' => fn () => $this->service->obterEstatisticas($escopo),
            'atas'         => fn () => Ata::ativo()->orderByDesc('dt_inicio')->get(['id', 'numero']),
            'prestadores'  => fn () => Prestador::ativo()->orderBy('nome')->get(['id', 'nome', 'cnpj']),
            'municipios'   => fn () => $this->service->municipiosDosLotes($escopo),
            'filtros'      => $filtros,
            'canCreate'    => $request->user()?->can('tdap.cronogramas.create') ?? false,
            'canEdit'      => $request->user()?->can('tdap.cronogramas.edit') ?? false,
            'canAtivar'    => $request->user()?->can('tdap.cronogramas.ativar') ?? false,
            'canDelete'    => $request->user()?->can('tdap.cronogramas.delete') ?? false,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filtros = $request->only(['estado', 'ata_id', 'prestador_id', 'municipio_id', 'search', 'data_inicio', 'data_fim']);
        $data = $this->service->exportar($filtros, EscopoDeLeitura::municipioId($request->user()));

        return ExportadorCsv::baixar($data, 'cronogramas');
    }

    public function create(): Response
    {
        return Inertia::render('Tdap/Cronogramas/Create', $this->propsDoFormulario());
    }

    /**
     * Opcoes do formulario de cadastro/edicao.
     *
     * `pontosCaptacao` vem agrupado por municipio e ja filtrado pela
     * PoliticaPontoCaptacao (PMDA aprovado), so para os municipios dos lotes
     * ativos -- antes ia o estado inteiro e o filtro era so no navegador.
     *
     * @return array<string, mixed>
     */
    private function propsDoFormulario(?Cronograma $cronograma = null): array
    {
        $lotes = Lote::ativo()->with(['ata:id,numero', 'municipios:id,nome,uf', 'prestador:id,nome,cnpj'])->get();

        $municipioIds = $lotes->flatMap(fn (Lote $l) => $l->municipios->pluck('id'))
            ->push($cronograma?->municipio_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $vinculados = $cronograma?->pontosCaptacao()->allRelatedIds()->map(fn ($id) => (int) $id)->all() ?? [];

        return [
            'atas'           => Ata::ativo()->orderByDesc('dt_inicio')->get(['id', 'numero', 'dt_inicio', 'dt_final']),
            'lotes'          => $lotes,
            'municipios'     => Municipio::catalogo(),
            'prestadores'    => Prestador::ativo()->orderBy('nome')->get(['id', 'nome', 'cnpj']),
            'pontosCaptacao' => $this->politicaPontos->opcoesPorMunicipio($municipioIds, $vinculados),
            'exigePmda'      => $this->politicaPontos->exigePmda(),
        ];
    }

    public function store(StoreCronogramaRequest $request): RedirectResponse
    {
        // Quem e lotado num municipio so cria cronograma para ele.
        EscopoDeLeitura::garantir($request->user(), (int) $request->validated('municipio_id'));

        $cronograma = $this->service->criar(CronogramaDTO::fromRequest($request->validated()));

        return redirect()
            ->route('tdap.cronogramas.show', $cronograma->id)
            ->with('success', "Cronograma {$cronograma->numero} criado em rascunho. Aloque caminhoes para ativar.");
    }

    public function show(Cronograma $cronograma, Request $request): Response
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        $cronograma = $this->service->obter($cronograma->id);
        [$podeAtivar, $motivoBloqueio] = $this->service->podeAtivar($cronograma);

        return Inertia::render('Tdap/Cronogramas/Show', [
            'cronograma'       => CronogramaResource::make($cronograma),
            'pontosCaptacao'   => $this->pontosParaExibir($cronograma),
            // As comunidades do municipio atendido, com a populacao que a
            // alocacao usa para calcular agua prevista e viagens. Sem elas o
            // modal so aceitaria os dois numeros digitados a mao.
            'comunidades'      => Comunidade::query()
                ->where('municipio_id', $cronograma->municipio_id)
                ->where('ativo', true)
                ->whereNull('deleted_at')
                ->orderBy('nome')
                ->get(['id', 'nome', 'pop_atendida']),
            'podeAtivar'       => $podeAtivar,
            'motivoBloqueio'   => $motivoBloqueio,
            'canEdit'          => $request->user()?->can('tdap.cronogramas.edit') ?? false,
            'canDelete'        => $request->user()?->can('tdap.cronogramas.delete') ?? false,
            'canAtivar'        => $request->user()?->can('tdap.cronogramas.ativar') ?? false,
            'canEncerrar'      => $request->user()?->can('tdap.cronogramas.encerrar') ?? false,
            'canProrrogar'     => $request->user()?->can('tdap.cronogramas.prorrogar') ?? false,
            'canAlocarCaminhao' => $request->user()?->can('tdap.cronogramas.edit') ?? false,
            'canValidarViagem' => $request->user()?->can('tdap.viagens.validar') ?? false,
            'canVerViagens'    => $request->user()?->can('tdap.viagens.view') ?? false,
            'canRegistrarViagem' => $request->user()?->can('tdap.viagens.create') ?? false,
        ]);
    }

    /**
     * Dados do documento impresso do cronograma (BasePrintModal no front).
     *
     * JSON sob demanda, no mesmo molde da ficha do PMDA (pmda.planos.ficha): a
     * listagem nao carrega caminhoes nem pontos, e buscar so ao clicar evita
     * pesar a paginacao inteira por causa de um botao.
     */
    public function impressao(Cronograma $cronograma, Request $request): JsonResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        $cronograma = $this->service->obter($cronograma->id);

        return response()->json([
            'cronograma'      => CronogramaResource::make($cronograma)->resolve(),
            'pontos_captacao' => $this->pontosParaExibir($cronograma),
        ]);
    }

    /**
     * Relatorio (PDF pela impressao do navegador) em tres perspectivas:
     * cedec, prestador (Prestador/COMPDEC) e copasa (#62).
     */
    public function relatorio(Cronograma $cronograma, Request $request, CronogramaRelatorioService $relatorios): JsonResponse
    {
        $perspectiva = $request->validate([
            'perspectiva' => ['nullable', Rule::in(CronogramaRelatorioService::PERSPECTIVAS)],
        ])['perspectiva'] ?? $relatorios->perspectivaPadrao($request->user());

        // Quem le so o proprio municipio (COMPDEC) nao tira relatorio de outro.
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        $cronograma = $this->service->obter($cronograma->id);

        return response()->json([
            'cronograma'      => CronogramaResource::make($cronograma)->resolve(),
            'pontos_captacao' => $this->pontosParaExibir($cronograma),
            'relatorio'       => $relatorios->montar($cronograma, $perspectiva),
        ]);
    }

    /**
     * Ativado (ativo ou ja encerrado): o retrato gravado na ativacao.
     * Rascunho, ou ativado antes do retrato existir: os vinculos de agora,
     * cada um com o PMDA que o autorizou (nulo = legado).
     *
     * @return list<array<string, mixed>>
     */
    private function pontosParaExibir(Cronograma $cronograma): array
    {
        return $cronograma->stored_pmda_ponto !== null
            ? $cronograma->stored_pmda_ponto
            : $this->politicaPontos->apresentarVinculados($cronograma->pontosCaptacao);
    }

    public function edit(Cronograma $cronograma, Request $request): Response
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        return Inertia::render('Tdap/Cronogramas/Edit', [
            'cronograma' => CronogramaResource::make($cronograma->load(['ata', 'lote', 'municipio', 'prestador', 'pontosCaptacao'])),
            ...$this->propsDoFormulario($cronograma),
        ]);
    }

    public function update(UpdateCronogramaRequest $request, Cronograma $cronograma): RedirectResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);
        // E o municipio de destino: sem isto o cronograma proprio podia ser
        // "mudado" para outro municipio.
        EscopoDeLeitura::garantir($request->user(), (int) $request->validated('municipio_id'));

        try {
            $atualizado = $this->service->atualizar($cronograma->id, CronogramaDTO::fromRequest($request->validated()));

            return redirect()
                ->route('tdap.cronogramas.show', $atualizado->id)
                ->with('success', "Cronograma {$atualizado->numero} atualizado.");
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function ativar(Cronograma $cronograma, Request $request): RedirectResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        try {
            // Pela tramitacao, e nao direto no service: a ficha passa pelas
            // mesmas regras do Acompanhamento (permissao da acao e segregacao
            // de funcoes -- quem aprovou nao ativa).
            if (config('tdap.cronogramas.exige_tramite', true)) {
                $this->tramitacao->tramitar($cronograma->id, AcaoTramite::Ativar, $request->user());
            } else {
                $this->service->ativar($cronograma->id);
            }

            return redirect()
                ->route('tdap.cronogramas.show', $cronograma->id)
                ->with('success', "Cronograma {$cronograma->numero} ativado.");
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function encerrar(Request $request, Cronograma $cronograma): RedirectResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        try {
            $obs = (string) $request->input('observacao', '');
            $this->service->encerrar($cronograma->id, $obs !== '' ? $obs : null);

            return redirect()
                ->route('tdap.cronogramas.show', $cronograma->id)
                ->with('success', "Cronograma {$cronograma->numero} encerrado.");
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function prorrogar(Request $request, Cronograma $cronograma): RedirectResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        $request->validate([
            'dt_inicio_prorrogacao' => ['required', 'date'],
            'dt_final_prorrogacao'  => ['required', 'date', 'after_or_equal:dt_inicio_prorrogacao'],
            'justificativa'         => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->service->prorrogar(
                $cronograma->id,
                (string) $request->input('dt_inicio_prorrogacao'),
                (string) $request->input('dt_final_prorrogacao'),
                $request->input('justificativa'),
            );

            return redirect()
                ->route('tdap.cronogramas.show', $cronograma->id)
                ->with('success', "Cronograma {$cronograma->numero} prorrogado.");
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function arquivar(Cronograma $cronograma, Request $request): RedirectResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        try {
            $this->service->arquivar($cronograma->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Cronograma {$cronograma->numero} arquivado.");
    }

    public function desarquivar(Cronograma $cronograma, Request $request): RedirectResponse
    {
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        try {
            $this->service->desarquivar($cronograma->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Cronograma {$cronograma->numero} desarquivado.");
    }

    public function destroy(Cronograma $cronograma, Request $request): RedirectResponse
    {
        if (! $request->user()?->can('tdap.cronogramas.delete')) {
            abort(403);
        }
        EscopoDeLeitura::garantir($request->user(), $cronograma->municipio_id);

        try {
            $numero = $cronograma->numero;
            $this->service->deletar($cronograma->id);

            return redirect()
                ->route('tdap.cronogramas.index')
                ->with('success', "Cronograma {$numero} excluido.");
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
