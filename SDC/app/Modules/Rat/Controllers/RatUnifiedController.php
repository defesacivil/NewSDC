<?php

declare(strict_types=1);

namespace App\Modules\Rat\Controllers;

use App\Modules\Rat\DTOs\RatBoDTO;
use App\Modules\Rat\DTOs\RatDadosGeraisDTO;
use App\Modules\Rat\DTOs\RatEnvolvidoDTO;
use App\Modules\Rat\DTOs\RatHistoricoDTO;
use App\Modules\Rat\DTOs\RatRecursoDTO;
use App\Modules\Rat\DTOs\RatRelatosDTO;
use App\Modules\Rat\DTOs\RatVistoriaDTO;
use App\Modules\Rat\Http\Requests\RatDadosGeraisRequest;
use App\Modules\Rat\Http\Requests\RatEnvolvidoRequest;
use App\Modules\Rat\Http\Requests\RatHistoricoRequest;
use App\Modules\Rat\Http\Requests\RatRecursoRequest;
use App\Modules\Rat\Http\Requests\RatVistoriaRequest;
use App\Modules\Rat\Http\Resources\RatListResource;
use App\Modules\Rat\Http\Resources\RatResource as RatOcorrenciaResource;
use App\Modules\Rat\Models\RatAnexo;
use App\Modules\Rat\Models\RatOcorrencia;
use App\Modules\Rat\Models\RatOcorrenciaHistorico;
use App\Modules\Rat\Models\RatOcorrenciaRelato;
use App\Modules\Rat\Models\Relatos\RatRelatoDadosGerais;
use App\Modules\Rat\Models\Relatos\RatRelatoEnvolvidos;
use App\Modules\Rat\Models\Relatos\RatRelatoRecurso;
use App\Modules\Rat\Models\Relatos\RatRelatoVistoria;
use App\Modules\Rat\Support\RastroDoRat;
use App\Http\Controllers\Traits\AsynchronousResponse;
use App\Jobs\Rat\ExportRatToCsvJob;
use App\Modules\Rat\Services\RatAttachmentService;
use App\Modules\Rat\Services\RatExportService;
use App\Modules\Rat\Services\RatHistoricoService;
use App\Modules\Rat\Services\RatOcorrenciaService;
use App\Modules\Rat\Services\RatRelatoService;
use App\Modules\Rat\Services\RatTermoInterdicaoService;
use App\Modules\Rat\Services\RatWriteService;
use App\Support\Cobrade;
use App\Support\Concurrency\Concurrency;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use PDO;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RatUnifiedController extends BaseController
{
    use AuthorizesRequests;
    use AsynchronousResponse;
    use ValidatesRequests;

    public function __construct(
        private readonly RatWriteService      $writeService,
        private readonly RatAttachmentService $attachmentService,
        private readonly RatExportService     $exportService,
        private readonly RatOcorrenciaService $ocorrenciaService,
        private readonly RatRelatoService     $relatoService,
        private readonly RatHistoricoService  $historicoService,
    ) {}

    // =========================================================================
    // WEB — Inertia
    // =========================================================================

    /**
     * Colunas que a listagem pode ordenar, mapeadas para a coluna real.
     *
     * Whitelist obrigatoria: `sort` vem da URL e iria direto para o ORDER BY.
     * Municipio e "Criado por" ficam de fora porque vivem em relacao (relato de
     * dados gerais e users), e ordenar por elas exigiria join.
     */
    private const ORDENACAO_PERMITIDA = [
        // A chave e o nome usado pela interface; o valor e a coluna real. Os dois
        // divergem porque a tabela exibe rotulos ("Numero RAT", "Ano") que nao
        // correspondem ao nome no banco.
        'numero_rat' => 'numero_bos',
        'data_hora'  => 'created_at',
        'ano'        => 'sequencial_ano',
        'status'     => 'status',
    ];

    /**
     * Secoes do formulario RAT (criar, editar e rascunho). Cada secao chega ao
     * RatRelatosDTO, que converte e controla a presenca campo a campo.
     */
    private const REGRAS_RELATOS = [
        'dadosGerais' => 'nullable|array',
        'comunicacao' => 'nullable|array',
        'local'       => 'nullable|array',
        'endereco'    => 'nullable|array',
        'recursos'    => 'nullable|array',
        'envolvidos'  => 'nullable|array',
        'vistoria'    => 'nullable|array',
        'historico'   => 'nullable',
    ];

    public function index(Request $request): Response
    {
        // Eager load apenas dados_gerais (conteudo_type específico) para evitar N+1.
        // Carrega creator + relatos de dados gerais em 3 queries totais em vez de 15+.
        $query = RatOcorrencia::with([
            'creator',
            'relatosMorph' => fn ($q) => $q
                ->where('conteudo_type', \App\Modules\Rat\Models\Relatos\RatRelatoDadosGerais::class)
                ->with('conteudo'),
        ]);

        // Ordenacao no banco, e nao no cliente: a listagem e paginada, e
        // reordenar no front reordenaria apenas a pagina visivel.
        $coluna = self::ORDENACAO_PERMITIDA[$request->input('sort')] ?? 'created_at';
        $direcao = strtolower((string) $request->input('direction')) === 'asc' ? 'asc' : 'desc';

        // Nulos por ultimo nos dois sentidos: o Postgres os coloca primeiro no
        // DESC, e um RAT sem numero encabecava a lista ao ordenar por numero.
        //
        // Desempate por id mantem a paginacao estavel: sem ele, linhas com o
        // mesmo valor na coluna ordenada trocam de pagina entre requests e o
        // mesmo RAT aparece duas vezes (ou nenhuma).
        $rats = $query
            ->orderByRaw("{$coluna} IS NULL")
            ->orderBy($coluna, $direcao)
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Estatisticas cacheadas por 5 minutos; os 4 counts sao independentes.
        $statistics = Cache::remember('rat:statistics', 300, static fn () => self::ratStatistics());

        return Inertia::render('RatIndex', [
            // RatListResource: ~10 campos × 15 registros (antes: 200+ campos × 15)
            'rats'       => RatListResource::collection($rats),
            'statistics' => $statistics,
            'filters'    => [],
            // Devolve a ordenacao efetiva (ja normalizada pela whitelist), e nao
            // o que veio na URL: assim o cabecalho destaca a coluna certa mesmo
            // quando o parametro chegou invalido e caiu no padrao.
            'sort'       => array_search($coluna, self::ORDENACAO_PERMITIDA, true) ?: 'data_hora',
            'direction'  => $direcao,
        ]);
    }

    /**
     * @return array{total:int, hoje:int, esteMes:int, esteAno:int}
     */
    private static function ratStatistics(): array
    {
        $now = now();

        $startOfToday = $now->copy()->startOfDay()->toDateTimeString();
        $startOfTomorrow = $now->copy()->addDay()->startOfDay()->toDateTimeString();
        $startOfMonth = $now->copy()->startOfMonth()->toDateTimeString();
        $startOfNextMonth = $now->copy()->addMonthNoOverflow()->startOfMonth()->toDateTimeString();
        $startOfYear = $now->copy()->startOfYear()->toDateTimeString();
        $startOfNextYear = $now->copy()->addYear()->startOfYear()->toDateTimeString();

        if (Concurrency::databaseParallelAvailable()) {
            return Concurrency::parallel([
                'total' => static fn (PDO $pdo): int => self::ratCount($pdo),
                'hoje' => static fn (PDO $pdo): int => self::ratCount($pdo, 'created_at >= :inicio AND created_at < :fim', [
                    'inicio' => $startOfToday,
                    'fim' => $startOfTomorrow,
                ]),
                'esteMes' => static fn (PDO $pdo): int => self::ratCount($pdo, 'created_at >= :inicio AND created_at < :fim', [
                    'inicio' => $startOfMonth,
                    'fim' => $startOfNextMonth,
                ]),
                'esteAno' => static fn (PDO $pdo): int => self::ratCount($pdo, 'created_at >= :inicio AND created_at < :fim', [
                    'inicio' => $startOfYear,
                    'fim' => $startOfNextYear,
                ]),
            ]);
        }

        return Concurrency::tasks([
            'total' => static fn (): int => RatOcorrencia::count(),
            'hoje' => static fn (): int => RatOcorrencia::whereDate('created_at', today())->count(),
            'esteMes' => static fn (): int => RatOcorrencia::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            'esteAno' => static fn (): int => RatOcorrencia::whereYear('created_at', now()->year)->count(),
        ]);
    }

    /**
     * @param array<string, string> $bindings
     */
    private static function ratCount(PDO $pdo, ?string $where = null, array $bindings = []): int
    {
        $sql = 'SELECT COUNT(*) FROM rat_ocorrencias WHERE deleted_at IS NULL';

        if ($where !== null) {
            $sql .= ' AND '.$where;
        }

        $stmt = $pdo->prepare($sql);

        foreach ($bindings as $name => $value) {
            $stmt->bindValue(':'.$name, $value);
        }

        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Botao "Novo RAT": cria o RAT vazio ja numerado e abre a tela de criacao
     * nele. O numero sai aqui, no servidor e na fila da trava da numeracao
     * (RatProtocoloService), e nao ao abrir a tela por GET: GET se repete ao
     * recarregar e pre-carregar, e cada repeticao gastaria um numero.
     */
    public function iniciar(Request $request): RedirectResponse
    {
        $inicio = hrtime(true);
        // A tela sem RAT (menus, busca) chama este POST mandando o seu rastro.
        $rastro = RastroDoRat::atual() ?? RastroDoRat::novo();
        RastroDoRat::usar($rastro);

        try {
            $ocorrencia = $this->writeService->create();
        } catch (\Throwable $e) {
            Log::error('Erro ao iniciar RAT: '.$e->getMessage(), ['exception' => $e]);
            RastroDoRat::registrar('erro', ['erro' => $e::class.': '.Str::limit($e->getMessage(), 300)]);

            return redirect()->route('rat.index')->with('error', 'Não foi possível gerar o número do RAT. Tente novamente.');
        }

        RastroDoRat::registrar('iniciado', [
            'rat_id'     => $ocorrencia->id,
            'numero'     => $ocorrencia->numero_bos,
            'duracao_ms' => round((hrtime(true) - $inicio) / 1e6, 1),
        ]);

        return redirect()
            ->route('rat.create', ['rat' => $ocorrencia->id])
            ->with(RastroDoRat::SESSAO, $rastro);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        // A unica leitura de referencia aqui e o COBRADE (66 linhas): sem ela o
        // select da aba Dados Gerais nao teria o que exibir.
        $ratId = $request->query('rat');

        // Sem RAT (menus, busca, pagina inicial, link salvo): a tela chama
        // rat/iniciar ao montar e volta aqui com o RAT numerado.
        if ($ratId === null) {
            return Inertia::render('Rat/RatCreate', [
                'cobrades' => Cobrade::opcoes(),
                'rat'      => null,
                'rastro'   => RastroDoRat::novo(),
            ]);
        }

        $ocorrencia = is_string($ratId) && Str::isUuid($ratId) ? RatOcorrencia::find($ratId) : null;
        if (! $ocorrencia) {
            return redirect()->route('rat.index')->with('error', 'RAT não encontrado.');
        }

        // A tela de criacao comeca em branco: aberta num RAT que ja tem
        // conteudo, o primeiro salvamento sobrescreveria o que existe. Recarregar
        // depois de salvar, RAT de outro autor ou finalizado vao para a edicao.
        if ($ocorrencia->isFinalizada()
            || (int) $ocorrencia->created_by !== (int) Auth::id()
            || $this->writeService->temRelatos((string) $ocorrencia->id)) {
            return redirect()->to($this->boUrl((string) $ocorrencia->id));
        }

        // Rastro do POST rat/iniciar (flash); recarregando a tela, um novo.
        $rastro = RastroDoRat::valido($request->session()->get(RastroDoRat::SESSAO)) ?? RastroDoRat::novo();
        RastroDoRat::registrar('tela.aberta', [
            'rastro' => $rastro,
            'rat_id' => $ocorrencia->id,
            'numero' => $ocorrencia->numero_bos,
        ]);

        return Inertia::render('Rat/RatCreate', [
            'cobrades' => Cobrade::opcoes(),
            'rat'      => [
                'id'         => $ocorrencia->id,
                'numero_bos' => $ocorrencia->numero_bos,
                'protocolo'  => $ocorrencia->numero_bos,
                'status'     => 'rascunho',
            ],
            'rastro'   => $rastro,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $inicio = hrtime(true);
        $traceId = $this->ratDebugTraceId($request);

        try {
            $this->ratDebug($request, $traceId, 'controller.store.received', [
                'route' => 'rat.store',
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'expects_json' => $request->expectsJson() || $request->wantsJson(),
                'input_keys' => array_keys($request->all()),
                'payload' => $this->ratDebugPayload($request->all()),
            ]);

            $validated = $request->validate(self::REGRAS_RELATOS + [
                'finalize'    => 'nullable|boolean',
            ]);

            $this->ratDebug($request, $traceId, 'controller.store.validated', [
                'validated_keys' => array_keys($validated),
                'payload' => $this->ratDebugPayload($validated),
            ]);

            $ocorrencia = $this->writeService->createWithData(RatRelatosDTO::fromArray($validated));

            $this->ratDebug($request, $traceId, 'controller.store.persisted', [
                'rat_id' => $ocorrencia->id,
                'numero_bos' => $ocorrencia->numero_bos,
                'status' => $ocorrencia->status,
                'created_by' => $ocorrencia->created_by,
                'updated_by' => $ocorrencia->updated_by,
                'created_at' => $ocorrencia->created_at?->toISOString(),
                'db_counts' => [
                    'rat_ocorrencias' => RatOcorrencia::whereKey($ocorrencia->id)->count(),
                    'rat_ocorrencia_relatos' => RatOcorrenciaRelato::where('ocorrencia_id', $ocorrencia->id)->count(),
                    'rat_relato_dados_gerais' => RatRelatoDadosGerais::where('ocorrencia_id', $ocorrencia->id)->count(),
                    'rat_relato_recursos' => RatRelatoRecurso::where('ocorrencia_id', $ocorrencia->id)->count(),
                    'rat_relato_envolvidos' => RatRelatoEnvolvidos::where('ocorrencia_id', $ocorrencia->id)->count(),
                    'rat_relato_vistoria' => RatRelatoVistoria::where('ocorrencia_id', $ocorrencia->id)->count(),
                ],
            ]);

            RastroDoRat::registrar('criado', [
                'rat_id'     => $ocorrencia->id,
                'numero'     => $ocorrencia->numero_bos,
                'duracao_ms' => round((hrtime(true) - $inicio) / 1e6, 1),
            ]);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success'    => true,
                    'id'         => $ocorrencia->id,
                    'numero_bos' => $ocorrencia->numero_bos,
                    'message'    => 'RAT criado com sucesso.',
                ], 201);
            }

            return redirect()
                ->to($this->boUrl($ocorrencia->id))
                ->with('success', 'Ocorrência RAT criada com sucesso!');
        } catch (\Exception $e) {
            Log::error('Erro ao criar RAT: ' . $e->getMessage(), ['exception' => $e]);
            RastroDoRat::registrar('erro', ['erro' => $e::class.': '.Str::limit($e->getMessage(), 300)]);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()
                ->back()
                ->withErrors(['error' => 'Erro ao criar RAT: ' . $e->getMessage()])
                ->withInput();
        }
    }

    private function boUrl(string $id, ?string $aba = null): string
    {
        $url = route('rat.edit', $id);
        if ($aba) {
            $url .= '?aba=' . $aba;
        }
        return $url;
    }

    private function ratDebugTraceId(Request $request): string
    {
        return (string) ($request->headers->get('X-Request-Id') ?: str()->uuid());
    }

    private function ratDebug(Request $request, string $traceId, string $stage, array $context = []): void
    {
        if (!$this->ratDebugEnabled($request)) {
            return;
        }

        Log::debug('[RAT_DEBUG_CREATE] ' . $stage, array_merge([
            'trace_id' => $traceId,
            'user_id' => Auth::id(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
        ], $context));
    }

    private function ratDebugEnabled(Request $request): bool
    {
        return (bool) config('app.debug') || $request->input('_debug') === 'rat' || $request->query('debug') === 'rat';
    }

    private function ratDebugPayload(array $payload): array
    {
        return Arr::except($payload, [
            '_token',
            'password',
            'password_confirmation',
            'current_password',
        ]);
    }

    public function show(string $id): Response
    {
        $ocorrencia = $this->writeService->findById($id);
        abort_if(!$ocorrencia, 404, 'Ocorrência não encontrada.');

        return Inertia::render('Rat', [
            'rat'      => (new RatOcorrenciaResource($ocorrencia))->resolve(),
            'viewOnly' => true,
            'cobrades' => Cobrade::opcoes(),
        ]);
    }

    public function edit(string $id): Response
    {
        // Autoriza com a linha so, antes de montar o agregado (relatos, historico):
        // quem nao pode recebe 403 sem o custo de carregar tudo.
        $this->authorize('update', RatOcorrencia::findOrFail($id));
        $ocorrencia = $this->writeService->findById($id);
        abort_if(!$ocorrencia, 404, 'Ocorrência não encontrada.');

        try {
            $ratData = (new RatOcorrenciaResource($ocorrencia))->resolve();
        } catch (\Throwable $e) {
            Log::error('Error resolving RatOcorrenciaResource in edit()', [
                'ocorrencia_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            // Fallback to minimal data if resource resolution fails
            $ratData = [
                'id' => $ocorrencia->id,
                'status' => $ocorrencia->status,
                'numero_bos' => $ocorrencia->numero_bos ?? null,
                'protocolo' => $ocorrencia->protocolo ?? null,
            ];
        }

        return Inertia::render('Rat/RatEdit', [
            'rat'        => $ratData,
            'lastUpdate' => $ocorrencia->updated_at?->toIso8601String(),
            'cobrades'   => Cobrade::opcoes(),
            'termoInterdicao' => app(RatTermoInterdicaoService::class)->contexto($ocorrencia, Auth::user()),
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $ocorrencia = RatOcorrencia::findOrFail($id);
        $this->authorize('update', $ocorrencia);
        if ($this->writeService->prazoEdicaoEncerrado($ocorrencia)) {
            $msg = RatWriteService::MSG_PRAZO_EDICAO_ENCERRADO;
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->withErrors(['error' => $msg]);
        }

        $this->writeService->atualizar($id, RatRelatosDTO::fromArray($request->validate(self::REGRAS_RELATOS)));

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Ocorrência atualizada com sucesso.']);
        }

        return redirect()
            ->to($this->boUrl($id))
            ->with('success', 'Ocorrência atualizada com sucesso!');
    }

    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        try {
            RatOcorrencia::findOrFail($id)->delete();
        } catch (\Throwable $e) {
            Log::error('Erro ao excluir RAT', ['id' => $id, 'error' => $e->getMessage()]);
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Erro ao excluir: ' . $e->getMessage()], 500);
            }
            return redirect()->route('rat.index')->with('error', 'Erro ao excluir RAT.');
        }

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Ocorrência excluída com sucesso.']);
        }

        return redirect()
            ->route('rat.index')
            ->with('success', 'Ocorrência excluída com sucesso!');
    }

    public function finalize(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $this->writeService->finalize($id);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'RAT finalizado com sucesso.']);
        }

        return redirect()
            ->route('rat.show', $id)
            ->with('success', 'Ocorrência finalizada com sucesso!');
    }

    public function draft(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $inicio = hrtime(true);
        // Antes da validacao: sem permissao e 403, nao 422. RatPolicy::update deixa
        // o autor salvar o proprio rascunho mesmo sem rat.protocolos.edit.
        $this->authorize('update', RatOcorrencia::findOrFail($id));
        // Fora do try: o catch(\Throwable) abaixo transformaria o 422 da
        // validacao em 500 generico.
        $relatos = RatRelatosDTO::fromArray($request->validate(self::REGRAS_RELATOS));

        $abas = array_keys(array_filter([
            'dados_gerais' => $relatos->dadosGerais !== null,
            'recursos'     => $relatos->recursos !== null,
            'envolvidos'   => $relatos->envolvidos !== null,
            'vistoria'     => $relatos->vistoria !== null,
        ]));

        try {
            $ocorrencia = $this->writeService->saveDraft($id, $relatos);
        } catch (\Throwable $e) {
            Log::error('Erro ao salvar rascunho RAT', ['id' => $id, 'error' => $e->getMessage()]);
            RastroDoRat::registrar('rascunho.erro', [
                'rat_id' => $id,
                'abas'   => $abas,
                'erro'   => $e::class.': '.Str::limit($e->getMessage(), 300),
            ]);
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Erro ao salvar: ' . $e->getMessage()], 500);
            }
            return redirect()->to($this->boUrl($id))->with('error', 'Erro ao salvar rascunho.');
        }

        RastroDoRat::registrar('rascunho.salvo', [
            'rat_id'     => $id,
            'numero'     => $ocorrencia?->numero_bos,
            'abas'       => $abas,
            'duracao_ms' => round((hrtime(true) - $inicio) / 1e6, 1),
        ]);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success'    => true,
                'message'    => 'Rascunho salvo com sucesso!',
                'numero_bos' => $ocorrencia?->numero_bos,
                'protocolo'  => $ocorrencia?->protocolo,
            ]);
        }

        return redirect()
            ->to($this->boUrl($id))
            ->with('success', 'Rascunho salvo com sucesso!');
    }

    // =========================================================================
    // API — Boletim de Ocorrência
    // =========================================================================

    public function indexBo(Request $request): Response
    {
        $ocorrenciaId = $request->query('ocorrencia_id');

        if ($ocorrenciaId) {
            $ocorrencia = $this->writeService->findById($ocorrenciaId);
            abort_if(!$ocorrencia, 404, 'Ocorrência não encontrada.');

            $isNew = !RatRelatoDadosGerais::where('ocorrencia_id', $ocorrenciaId)->exists();

            return Inertia::render('Rat', [
                'rat'      => (new RatOcorrenciaResource($ocorrencia))->resolve(),
                'viewOnly' => false,
                'isCreate' => $isNew,
                'cobrades' => Cobrade::opcoes(),
            ]);
        }

        $bos = RatRelatoDadosGerais::with(['ocorrencia'])->paginate(15);

        return Inertia::render('Rat/BoIndex', ['bos' => $bos]);
    }

    public function storeBo(Request $request): JsonResponse
    {
        // numero_bos segue aceito por compatibilidade, mas e ignorado: o protocolo
        // e gerado no servidor (RatOcorrenciaService::manageOcorrencia).
        $validated = $request->validate([
            'numero_bos'   => 'nullable|string|max:50',
            'prazo_edicao' => 'nullable|date',
            'status'       => 'nullable|integer',
        ]);

        $ocorrencia = $this->ocorrenciaService->manageOcorrencia(RatBoDTO::fromArray($validated));

        return response()->json([
            'success' => true,
            'message' => "BO {$ocorrencia->numero_bos} registrado com sucesso!",
            'data'    => $ocorrencia,
        ], 201);
    }

    public function showBo(string $id): JsonResponse
    {
        $ocorrencia = $this->ocorrenciaService->findOrFail((int) $id);

        return response()->json(['success' => true, 'data' => $ocorrencia]);
    }

    // =========================================================================
    // API — Relatos
    // =========================================================================

    public function showDadosGerais(string $ocorrenciaId): JsonResponse
    {
        $dadosGerais = RatRelatoDadosGerais::where('ocorrencia_id', $ocorrenciaId)->first();

        return response()->json(['success' => true, 'data' => $dadosGerais]);
    }

    public function storeDadosGerais(RatDadosGeraisRequest $request, string $ocorrenciaId): JsonResponse
    {
        $dadosGerais = $this->writeService->saveDadosGerais(
            $ocorrenciaId,
            RatDadosGeraisDTO::fromArray($request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Dados gerais salvos.', 'data' => $dadosGerais], 201);
    }

    public function updateDadosGerais(RatDadosGeraisRequest $request, string $ocorrenciaId, string $id): JsonResponse
    {
        return $this->storeDadosGerais($request, $ocorrenciaId);
    }

    public function indexEnvolvidos(string $ocorrenciaId): JsonResponse
    {
        $envolvidos = RatRelatoEnvolvidos::where('ocorrencia_id', $ocorrenciaId)->get();

        return response()->json(['success' => true, 'data' => $envolvidos, 'count' => $envolvidos->count()]);
    }

    public function storeEnvolvidos(RatEnvolvidoRequest $request, string $ocorrenciaId): JsonResponse
    {
        $envolvido = $this->writeService->saveEnvolvido(
            $ocorrenciaId,
            RatEnvolvidoDTO::fromArray($request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Envolvido salvo.', 'data' => $envolvido], 201);
    }

    public function updateEnvolvidos(RatEnvolvidoRequest $request, string $ocorrenciaId, string $id): JsonResponse
    {
        // O id vem da rota direto ao DTO. O antigo merge(['id']) acontecia
        // depois da validacao, validated() nao o via e o "update" criava um
        // envolvido novo, deixando o original intacto.
        $envolvido = $this->writeService->saveEnvolvido(
            $ocorrenciaId,
            RatEnvolvidoDTO::fromArray(['id' => $id] + $request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Envolvido salvo.', 'data' => $envolvido]);
    }

    public function destroyEnvolvidos(string $ocorrenciaId, string $id): JsonResponse
    {
        RatRelatoEnvolvidos::where('ocorrencia_id', $ocorrenciaId)->findOrFail($id)->delete();

        return response()->json(['success' => true, 'message' => 'Envolvido removido.']);
    }

    public function indexRecursos(string $ocorrenciaId): JsonResponse
    {
        $recursos = RatRelatoRecurso::where('ocorrencia_id', $ocorrenciaId)->with('agentes')->get();

        return response()->json(['success' => true, 'data' => $recursos, 'count' => $recursos->count()]);
    }

    public function storeRecursos(RatRecursoRequest $request, string $ocorrenciaId): JsonResponse
    {
        $recurso = $this->writeService->saveRecurso(
            $ocorrenciaId,
            RatRecursoDTO::fromArray($request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Recurso salvo.', 'data' => $recurso], 201);
    }

    public function updateRecursos(RatRecursoRequest $request, string $ocorrenciaId, string $id): JsonResponse
    {
        // Mesmo defeito do envolvido: merge(['id']) pos-validacao criava recurso novo.
        $recurso = $this->writeService->saveRecurso(
            $ocorrenciaId,
            RatRecursoDTO::fromArray(['id' => $id] + $request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Recurso salvo.', 'data' => $recurso]);
    }

    public function destroyRecursos(string $ocorrenciaId, string $id): JsonResponse
    {
        RatRelatoRecurso::where('ocorrencia_id', $ocorrenciaId)->findOrFail($id)->delete();

        return response()->json(['success' => true, 'message' => 'Recurso removido.']);
    }

    public function showVistoria(string $ocorrenciaId): JsonResponse
    {
        $vistoria = RatRelatoVistoria::where('ocorrencia_id', $ocorrenciaId)->first();

        return response()->json(['success' => true, 'data' => $vistoria]);
    }

    public function storeVistoria(RatVistoriaRequest $request, string $ocorrenciaId): JsonResponse
    {
        // A API recebe o formato plano v_*; a RatVistoriaRequest tem regra para
        // todas as colunas que o DTO grava, entao validated() nao perde campo.
        // O formato aninhado do formulario chega por update()/draft().
        $vistoria = $this->writeService->saveVistoria(
            $ocorrenciaId,
            RatVistoriaDTO::fromArray($request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Vistoria salva.', 'data' => $vistoria], 201);
    }

    public function updateVistoria(RatVistoriaRequest $request, string $ocorrenciaId, string $id): JsonResponse
    {
        return $this->storeVistoria($request, $ocorrenciaId);
    }

    public function showHistorico(string $ocorrenciaId): JsonResponse
    {
        $historico = RatOcorrenciaHistorico::where('ocorrencia_id', $ocorrenciaId)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['success' => true, 'data' => $historico, 'count' => $historico->count()]);
    }

    public function storeHistorico(RatHistoricoRequest $request, string $ocorrenciaId): JsonResponse
    {
        $this->writeService->saveHistorico(
            $ocorrenciaId,
            RatHistoricoDTO::fromArray($request->validated())
        );

        return response()->json(['success' => true, 'message' => 'Histórico salvo.']);
    }

    // =========================================================================
    // API — Attachments
    // =========================================================================

    public function storeAttachment(Request $request, string $ocorrenciaId): JsonResponse
    {
        $request->validate([
            'arquivo' => [
                'required', 'file',
                'max:20480', // 20 MB
                'mimes:jpeg,jpg,png,gif,webp,bmp,pdf,doc,docx,xls,xlsx,txt,csv,odt,ods',
            ],
            'tipo'      => 'required|string|in:imagem,documento,video,audio',
            'descricao' => 'nullable|string|max:500',
        ]);

        $this->authorize('update', RatOcorrencia::findOrFail($ocorrenciaId));
        $rat = $this->writeService->findById($ocorrenciaId);
        abort_if(!$rat, 404, 'Ocorrência não encontrada.');

        $attachment = $this->attachmentService->store($rat, $request->file('arquivo'), $request->input('tipo', 'documento'));

        // Retorna o objeto diretamente para o frontend substituir o entry temporário pelo real
        return response()->json([
            'id'            => $attachment->id,
            'nome_original' => $attachment->nome_original,
            'nome_arquivo'  => $attachment->nome_arquivo,
            'mime_type'     => $attachment->mime_type,
            'tamanho_bytes' => $attachment->tamanho_bytes,
            'url'           => $attachment->url,
            'categoria'     => $attachment->categoria instanceof \BackedEnum ? $attachment->categoria->value : $attachment->categoria,
            'descricao'     => $attachment->descricao,
            'created_at'    => $attachment->created_at?->toIso8601String(),
        ], 201);
    }

    // Anexos sao privados (disk 'rat' sem URL publica): o binario sai sempre
    // por aqui, atras do middleware auth, qualquer que seja o backend do disk
    // (bind mount, Azure Blob ou local).
    public function showAttachment(string $ocorrenciaId, string $attachmentId): StreamedResponse
    {
        // Hot path: 1 requisicao por anexo ao renderizar a ocorrencia. O anexo
        // ja carrega rat_id, entao filtrar por ele autoriza e da 404 sem
        // carregar o agregado inteiro do RAT (relatos, historicos, creator...).
        $anexo = RatAnexo::where('rat_id', $ocorrenciaId)->findOrFail($attachmentId);

        abort_unless(Storage::disk($anexo->disk)->exists($anexo->path), 404);

        return Storage::disk($anexo->disk)->response(
            $anexo->path,
            $anexo->nome_original,
            ['Content-Type' => $anexo->mime_type],
            'inline'
        );
    }

    public function destroyAttachment(string $ocorrenciaId, string $attachmentId): JsonResponse
    {
        $this->authorize('update', RatOcorrencia::findOrFail($ocorrenciaId));
        $rat = $this->writeService->findById($ocorrenciaId);
        abort_if(!$rat, 404, 'Ocorrência não encontrada.');

        $this->attachmentService->destroy($rat, $attachmentId);

        return response()->json(['success' => true, 'message' => 'Arquivo removido.']);
    }

    // =========================================================================
    // API — Export / Statistics / JSON
    // =========================================================================

    public function print(string $id): \Illuminate\Contracts\View\View
    {
        $ocorrencia = $this->writeService->findById($id);
        abort_if(!$ocorrencia, 404, 'Ocorrência não encontrada.');

        $relatos = $ocorrencia->relatosMorph;

        $dg = $relatos
            ->first(fn ($r) => $r->conteudo_type === \App\Modules\Rat\Models\Relatos\RatRelatoDadosGerais::class)
            ?->conteudo;

        $recursos = $relatos
            ->filter(fn ($r) => $r->conteudo_type === \App\Modules\Rat\Models\Relatos\RatRelatoRecurso::class);

        $envolvidos = $relatos
            ->filter(fn ($r) => $r->conteudo_type === \App\Modules\Rat\Models\Relatos\RatRelatoEnvolvidos::class);

        $agentes = $recursos->flatMap(function ($r) {
            $conteudo = $r->conteudo;
            if ($conteudo && !$conteudo->relationLoaded('agentes')) {
                $conteudo->load('agentes');
            }
            return $conteudo?->agentes ?? collect();
        });

        return view('rat.print', compact('ocorrencia', 'dg', 'recursos', 'envolvidos', 'agentes'));
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportService->exportToCsv($request);
    }

    /**
     * Versao assincrona do export — recomendado para datasets grandes.
     * Retorna 202 + trace_id; cliente consulta /api/v1/traces/{id} e baixa
     * o CSV via /download quando completed.
     */
    public function exportAsync(Request $request): JsonResponse
    {
        return $this->dispatchAsyncJob(
            jobClass: ExportRatToCsvJob::class,
            type: 'export_rat_csv',
            args: [[
                'type' => $request->input('type'),
                'data_inicio' => $request->input('data_inicio'),
                'data_fim' => $request->input('data_fim'),
            ]],
            meta: ['filters' => $request->only(['type', 'data_inicio', 'data_fim'])],
            queue: 'low',
            estimatedSeconds: 90,
        );
    }

    public function exportRats(Request $request): StreamedResponse
    {
        $filename = 'rat-ocorrencias-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['ID', 'Nº BOS', 'Status', 'Prazo Edição', 'Criado em'], ';');

            RatOcorrencia::orderByDesc('created_at')->each(function ($oc) use ($handle) {
                fputcsv($handle, [
                    $oc->id,
                    $oc->numero_bos,
                    $oc->status === 0 ? 'Rascunho' : 'Finalizado',
                    $oc->prazo_edicao?->format('d/m/Y H:i'),
                    $oc->created_at?->format('d/m/Y H:i'),
                ], ';');
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function statistics(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => self::ratStatistics(),
        ]);
    }

    public function showJson(string $id): JsonResponse
    {
        $rat = $this->writeService->findById($id);
        abort_if(is_null($rat), 404, 'RAT não encontrado.');

        return response()->json((new RatOcorrenciaResource($rat))->resolve());
    }

    // =========================================================================
    // API V1 Mobile
    // =========================================================================

    public function v1Timeline(string $id, Request $request): JsonResponse
    {
        return response()->json(
            $this->historicoService->timeline($id, $request->integer('por_pagina', 20))
        );
    }

    public function v1Recent(string $id, Request $request): JsonResponse
    {
        return response()->json(
            $this->historicoService->recent($id, $request->integer('limite', 10))
        );
    }

    public function v1Store(Request $request): JsonResponse
    {
        // numero_bos segue aceito por compatibilidade, mas e ignorado: o protocolo
        // e gerado no servidor (RatOcorrenciaService::manageOcorrencia).
        $validated = $request->validate([
            'numero_bos'   => 'nullable|string|max:50',
            'prazo_edicao' => 'nullable|date',
            'status'       => 'nullable|integer',
        ]);

        $ocorrencia = $this->ocorrenciaService->manageOcorrencia(RatBoDTO::fromArray($validated));

        $relatos = $request->validate(['relatos' => 'nullable|array'])['relatos'] ?? null;

        if (is_array($relatos)) {
            $this->relatoService->manageRelatos($ocorrencia, RatRelatosDTO::fromArray($relatos));
        }

        $this->historicoService->log($ocorrencia, 'ocorrencia.registrada_mobile');

        return (new RatOcorrenciaResource($ocorrencia->load('relatosMorph')))
            ->response()
            ->setStatusCode(201);
    }

    public function protocolProxyIndex(): JsonResponse
    {
        return response()->json([
            'data' => [],
            'meta' => ['current_page' => 1, 'total' => 0],
        ]);
    }

    // =========================================================================
    // API — Criar Boletim Relacionado
    // =========================================================================

    public function createRelacionado(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $ocorrencia = RatOcorrencia::findOrFail($id);

        // Só é possível criar boletim relacionado após o RAT estar finalizado (prazo 48h expirado)
        if ($ocorrencia->status !== 1) {
            if ($ocorrencia->prazo_edicao && $ocorrencia->prazo_edicao->isFuture()) {
                $restantes = $ocorrencia->prazo_edicao->diffForHumans(now(), true);
                $msg = "Este boletim só poderá ser relacionado após ser finalizado. Prazo de edição expira em {$restantes}.";
            } else {
                $msg = 'Finalize o RAT antes de criar um boletim relacionado.';
            }
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withErrors(['error' => $msg]);
        }

        $novo = $this->writeService->createRelacionado($id);

        $url = $this->boUrl($novo->id);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success'    => true,
                'message'    => "Boletim {$novo->numero_bos} criado com sucesso.",
                'id'         => $novo->id,
                'numero_bos' => $novo->numero_bos,
                'url'        => $url,
            ]);
        }

        return redirect()->to($url)->with('success', "Boletim {$novo->numero_bos} criado com sucesso!");
    }
}
