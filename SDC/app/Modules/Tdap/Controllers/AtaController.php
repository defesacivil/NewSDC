<?php

declare(strict_types=1);

namespace App\Modules\Tdap\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tdap\DTOs\AtaDTO;
use App\Modules\Tdap\Enums\SituacaoAta;
use App\Modules\Tdap\Models\Ata;
use App\Modules\Tdap\Requests\StoreAtaRequest;
use App\Modules\Tdap\Requests\UpdateAtaRequest;
use App\Modules\Tdap\Resources\AtaIndexResource;
use App\Modules\Tdap\Resources\AtaResource;
use App\Modules\Tdap\Services\AtaService;
use App\Modules\Tdap\Support\ExportadorCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AtaController extends Controller
{
    public function __construct(
        private readonly AtaService $service,
    ) {}

    public function index(Request $request): Response
    {
        $perPage = (int) $request->integer('per_page', 15);
        // `only()` e allowlist: filtro ausente desta lista e ignorado em silencio.
        $filtros = $request->only(['ativo', 'vigente', 'situacao', 'search']);

        $atas = $this->service->listar($perPage, $filtros);

        return Inertia::render('Tdap/Atas/Index', [
            'atas'             => AtaIndexResource::collection($atas),
            'estatisticas'     => fn () => $this->service->obterEstatisticas(),
            'filtros'          => $filtros,
            // Opcoes vindas do enum: a lista de situacoes nao e duplicada no JS.
            'situacaoOptions'  => SituacaoAta::options(),
            'canCreate'        => $request->user()?->can('tdap.atas.create') ?? false,
            'canEdit'          => $request->user()?->can('tdap.atas.edit') ?? false,
            'canDelete'        => $request->user()?->can('tdap.atas.delete') ?? false,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filtros = $request->only(['ativo', 'vigente', 'situacao', 'search']);
        $data = $this->service->exportar($filtros);

        return ExportadorCsv::baixar($data, 'atas');
    }

    public function create(): Response
    {
        return Inertia::render('Tdap/Atas/Create');
    }

    public function store(StoreAtaRequest $request): RedirectResponse
    {
        $ata = $this->service->criar(AtaDTO::fromRequest($request->validated()));

        return redirect()
            ->route('tdap.atas.show', $ata->id)
            ->with('success', "Ata {$ata->numero} cadastrada.");
    }

    public function show(Ata $ata, Request $request): Response
    {
        $ata = $this->service->obter($ata->id);

        return Inertia::render('Tdap/Atas/Show', [
            'ata'       => AtaResource::make($ata),
            'canEdit'   => $request->user()?->can('tdap.atas.edit') ?? false,
            'canDelete' => $request->user()?->can('tdap.atas.delete') ?? false,
            'canLote'   => $request->user()?->can('tdap.lotes.create') ?? false,
        ]);
    }

    public function edit(Ata $ata): Response
    {
        return Inertia::render('Tdap/Atas/Edit', [
            'ata' => AtaResource::make($ata),
        ]);
    }

    public function update(UpdateAtaRequest $request, Ata $ata): RedirectResponse
    {
        $atualizada = $this->service->atualizar($ata->id, AtaDTO::fromRequest($request->validated()));

        return redirect()
            ->route('tdap.atas.show', $atualizada->id)
            ->with('success', "Ata {$atualizada->numero} atualizada.");
    }

    public function destroy(Ata $ata, Request $request): RedirectResponse
    {
        if (! $request->user()?->can('tdap.atas.delete')) {
            abort(403);
        }

        try {
            $numero = $ata->numero;
            $this->service->deletar($ata->id);

            return redirect()
                ->route('tdap.atas.index')
                ->with('success', "Ata {$numero} excluída.");
        } catch (\DomainException $e) {
            return redirect()
                ->route('tdap.atas.show', $ata->id)
                ->with('error', $e->getMessage());
        }
    }
}
