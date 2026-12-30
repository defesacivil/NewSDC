import { computed } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { usePermissions } from '@/Composables/auth/usePermissions';
import { trilhaTreinamento, INICIO_DO_PORTAL } from './trilhas/treinamento';
import { destinoDoVoltar } from './trilhas/voltar';

export function useBreadcrumb() {
    const page = usePage();
    const { canAny } = usePermissions();

    const breadcrumbMap = {
        'Dashboard': [], // Dashboard is home

        'Rat/RatIndex': [
            { label: 'Início', route: 'dashboard' },
            { label: 'RAT', route: null }
        ],
        'Rat/Create': [
            { label: 'Início', route: 'dashboard' },
            { label: 'RAT', route: 'rat.index' },
            { label: 'Novo RAT', route: null }
        ],
        'Rat/Edit': [
            { label: 'Início', route: 'dashboard' },
            { label: 'RAT', route: 'rat.index' },
            { label: 'Edição', route: null }
        ],
        'Rat/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'RAT', route: 'rat.index' },
            { label: 'Visualizar', route: null }
        ],

        'LegadoRatIndex': [
            { label: 'Início', route: 'dashboard' },
            { label: 'RAT', route: 'rat.index' },
            { label: 'Arquivo Morto', route: null }
        ],
        'LegadoRatShow': [
            { label: 'Início', route: 'dashboard' },
            { label: 'RAT', route: 'rat.index' },
            { label: 'Arquivo Morto', route: 'rat.arquivados.index' },
            { label: 'Visualizar', route: null }
        ],

        // Ajuda Humanitaria. Mapeado explicitamente porque o construtor
        // automatico deixa route: null em todo item intermediario, e o botao
        // Voltar percorre o breadcrumb procurando o primeiro item com rota:
        // sem estas entradas ele pulava a listagem e caia no Inicio. De quebra,
        // os rotulos ganham acento, que o humanize() da URL nao devolve.
        'AjudaHumanitaria/Dashboard': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: null }
        ],
        'AjudaHumanitaria/Pedidos/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Pedidos', route: null }
        ],
        'AjudaHumanitaria/Pedidos/Create': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Pedidos', route: 'ajuda-humanitaria.pedidos.index' },
            { label: 'Novo', route: null }
        ],
        'AjudaHumanitaria/Pedidos/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Pedidos', route: 'ajuda-humanitaria.pedidos.index' },
            { label: 'Visualizar', route: null }
        ],
        'AjudaHumanitaria/Beneficiarios/BeneficiarioIndex': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Beneficiários', route: null }
        ],
        'AjudaHumanitaria/Beneficiarios/BeneficiarioShow': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Beneficiários', route: 'ajuda-humanitaria.beneficiarios.index' },
            { label: 'Visualizar', route: null }
        ],
        'AjudaHumanitaria/Estoque/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Estoque', route: null }
        ],
        'AjudaHumanitaria/Parametros/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Parâmetros', route: null }
        ],
        'AjudaHumanitaria/Movimentos/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Movimentações', route: null }
        ],
        'AjudaHumanitaria/Materiais/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Materiais', route: null }
        ],
        'AjudaHumanitaria/Entradas/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Entradas', route: null }
        ],
        'AjudaHumanitaria/Entradas/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Entradas', route: 'ajuda-humanitaria.entradas.index' },
            { label: 'Visualizar', route: null }
        ],
        'AjudaHumanitaria/Liberacoes/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Liberações', route: null }
        ],
        'AjudaHumanitaria/Liberacoes/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Liberações', route: 'ajuda-humanitaria.liberacoes.index' },
            { label: 'Visualizar', route: null }
        ],
        'AjudaHumanitaria/Transferencias/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Transferências', route: null }
        ],
        'AjudaHumanitaria/Transferencias/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Ajuda Humanitária', route: 'ajuda-humanitaria.dashboard' },
            { label: 'Transferências', route: 'ajuda-humanitaria.transferencias.index' },
            { label: 'Visualizar', route: null }
        ],

        // Admin / Permissions
        'Admin/Permissions/Users/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Usuários', route: null }
        ],
        'Admin/Permissions/Users/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Usuários', route: 'admin.permissions.users.index' },
            { label: 'Visualizar', route: null }
        ],
        'Admin/Permissions/Users/Edit': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Usuários', route: 'admin.permissions.users.index' },
            { label: 'Edição', route: null }
        ],
        'Admin/Permissions/Users/Create': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Usuários', route: 'admin.permissions.users.index' },
            { label: 'Novo', route: null }
        ],
        'Admin/Permissions/Roles/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Cargos', route: null }
        ],
        'Admin/Permissions/Roles/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Cargos', route: 'admin.permissions.roles.index' },
            { label: 'Visualizar', route: null }
        ],
        'Admin/Permissions/Roles/Edit': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Cargos', route: 'admin.permissions.roles.index' },
            { label: 'Edição', route: null }
        ],
        'Admin/Permissions/Roles/Create': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Cargos', route: 'admin.permissions.roles.index' },
            { label: 'Novo', route: null }
        ],
        'Admin/Permissions/Permissions/Index': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Permissões', route: null }
        ],
        'Admin/Permissions/Permissions/Show': [
            { label: 'Início', route: 'dashboard' },
            { label: 'Admin', route: null },
            { label: 'Permissões', route: 'admin.permissions.permissions.index' },
            { label: 'Visualizar', route: null }
        ],
        // ... (I will map other common ones or leave legacy strings to be handled by fallback)
    };

    const currentRoute = computed(() => page.component.value);

    /**
     * Trilha do modulo Cisterna.
     *
     * Fica fora do `breadcrumbMap` porque precisa das PROPS da pagina, e o mapa
     * e estatico: a trilha da vistoria volta para a lista de vistorias DAQUELE
     * beneficiario, e isso exige o id. Lida aqui dentro do computed, o valor
     * acompanha a navegacao.
     *
     * Sem estas entradas o fallback assumia: rotulava o modulo como "Cisterna"
     * no singular (vem do caminho do componente) e marcava `route: null` em
     * todos os niveis -- ou seja, "Cisterna" e "Beneficiarios" pareciam link e
     * nao levavam a lugar nenhum.
     */
    const trilhaCisterna = (componentName, props) => {
        if (!componentName.startsWith('Cisterna/')) {
            return null;
        }

        const inicio = { label: 'Início', route: 'dashboard' };
        const lista = { label: 'Cisternas', route: 'cisternas.beneficiarios.index' };

        const beneficiarioId = props?.beneficiario?.id ?? null;

        const doBeneficiario = beneficiarioId === null
            ? { label: 'Beneficiario', route: null }
            : {
                label: props.beneficiario.nome ?? 'Beneficiario',
                route: 'cisternas.beneficiarios.show',
                params: beneficiarioId,
            };

        const trilhas = {
            // A propria lista: ela e o fim da trilha, entao nao vira link.
            'Cisterna/Beneficiarios/Index': [inicio, { label: 'Cisternas', route: null }],
            'Cisterna/Beneficiarios/Create': [inicio, lista, { label: 'Novo cadastro', route: null }],
            // O nome, e nao "Visualizar": com os botoes de navegacao fora do
            // header, a trilha passou a ser o caminho, e "Visualizar" nao diz
            // QUAL cadastro esta aberto. Ultimo degrau nao vira link -- ele e a
            // propria pagina.
            'Cisterna/Beneficiarios/Show': [
                inicio,
                lista,
                { label: props?.beneficiario?.nome ?? 'Visualizar', route: null },
            ],
            'Cisterna/Beneficiarios/Edit': [inicio, lista, doBeneficiario, { label: 'Edição', route: null }],

            // Vistoria pertence a um beneficiario: a trilha passa por ele.
            'Cisterna/Vistorias/Index': [inicio, lista, doBeneficiario, { label: 'Vistorias', route: null }],
            'Cisterna/Vistorias/Show': [
                inicio,
                lista,
                doBeneficiario,
                beneficiarioId === null
                    ? { label: 'Vistorias', route: null }
                    : { label: 'Vistorias', route: 'cisternas.vistorias.index', params: beneficiarioId },
                { label: 'Relatorio', route: null },
            ],

            'Cisterna/Comunidades/Index': [inicio, lista, { label: 'Comunidades', route: null }],
            'Cisterna/Lotes/Index': [inicio, lista, { label: 'Lotes', route: null }],
            'Cisterna/OrdensServico/Index': [inicio, lista, { label: 'Ordens de servico', route: null }],
            'Cisterna/Notificacoes/Index': [inicio, lista, { label: 'Notificacoes', route: null }],
            'Cisterna/QrCode/Ficha': [inicio, lista, { label: 'Ficha do QR Code', route: null }],
        };

        return trilhas[componentName] ?? null;
    };

    /**
     * Trilha do modulo TDAP.
     *
     * Pelo fallback automatico a trilha saia errada em tres frentes ao mesmo
     * tempo, e as tres doem:
     *
     *  - o rotulo vinha do CAMINHO do componente: "Tdap" em vez da sigla,
     *    "Caminhoes" sem acento e, pior, "Caminhoes" depois de a tela ter sido
     *    renomeada para Frota e Vistorias -- o menu dizia uma coisa e a trilha
     *    outra, para a mesma pagina;
     *  - `rotaDe('Tdap')` nao acha nada (a raiz do modulo e `tdap.dashboard`,
     *    nao `tdap.index`), entao o crumb do modulo nao era clicavel e o botao
     *    Voltar, que varre a trilha atras do primeiro item com rota, pulava o
     *    modulo inteiro e caia no Inicio;
     *  - Show e Edit terminavam em "Visualizar"/"Edição", que nao dizem QUAL
     *    registro esta aberto.
     *
     * Fica fora do `breadcrumbMap` pelo mesmo motivo do Cisterna: os rotulos
     * dependem das PROPS da pagina, e o mapa e estatico.
     */
    // Resgate vive dentro do Ranking (/ranking/resgate/...): sem trilha propria
    // o fallback derivava "Resgate > Unidade Nova" do nome do componente,
    // pulando o placar e o catalogo e sem link de volta correto.
    const trilhaResgate = (componentName, props) => {
        if (!componentName.startsWith('Resgate/')) {
            return null;
        }

        const inicio = { label: 'Início', route: 'dashboard' };
        const ranking = { label: 'Ranking', route: 'ranking.index' };
        const catalogo = { label: 'Catálogo de prêmios', route: 'resgate.catalogo' };
        const propostas = { label: 'Propostas', route: 'resgate.catalogo.propostas' };
        const pedidos = { label: 'Pedidos de resgate', route: 'resgate.pedidos' };
        const aqui = (label) => ({ label, route: null });
        const item = props?.item ?? null;

        const trilhas = {
            'Resgate/Carteira': [inicio, ranking, aqui('Carteira de resgate')],
            'Resgate/Catalogo': [inicio, ranking, aqui('Catálogo de prêmios')],
            'Resgate/Propostas': [inicio, ranking, catalogo, aqui('Propostas')],
            'Resgate/PropostaNova': [inicio, ranking, catalogo, propostas, aqui(item ? `Mudança em ${item.titulo}` : 'Novo item')],
            // O item nao tem pagina propria: aparece como degrau sem link.
            'Resgate/UnidadeNova': [inicio, ranking, catalogo, ...(item ? [aqui(item.titulo)] : []), aqui('Cadastrar unidade')],
            // O Catalogo e a porta de entrada do Resgate: pedidos ficam abaixo
            // dele, e o Voltar leva de volta para onde o usuario veio.
            'Resgate/Pedidos': [inicio, ranking, catalogo, aqui('Pedidos de resgate')],
            'Resgate/PedidoNovo': [inicio, ranking, catalogo, aqui(item ? `Resgatar ${item.titulo}` : 'Resgatar')],
            'Resgate/PedidoShow': [inicio, ranking, catalogo, pedidos, aqui(props?.pedido?.protocolo ?? 'Pedido')],
        };

        return trilhas[componentName] ?? null;
    };

    const trilhaTdap = (componentName, props) => {
        if (!componentName.startsWith('Tdap/')) {
            return null;
        }

        const inicio = { label: 'Início', route: 'dashboard' };
        // Sem acesso ao painel (COMPDEC), o degrau fica sem link: levaria a 403.
        const tdap = { label: 'TDAP', route: canAny(['tdap.dashboard.view']) ? 'tdap.dashboard' : null };

        // Os resources do modulo chegam ora embrulhados em `data`, ora nao,
        // conforme a pagina use `Resource::make` ou o array cru.
        const dado = (valor) => valor?.data ?? valor ?? null;

        // Pai de cada recurso: e ele que o Voltar encontra primeiro.
        const prestadores = { label: 'Prestadores', route: 'tdap.prestadores.index' };
        const frota = { label: 'Frota e Vistorias', route: 'tdap.frota.index' };
        const atas = { label: 'Atas', route: 'tdap.atas.index' };
        const lotes = { label: 'Lotes', route: 'tdap.lotes.index' };
        const cronogramas = { label: 'Cronogramas', route: 'tdap.cronogramas.index' };
        const historicos = { label: 'Histórico', route: 'tdap.historicos.index' };

        // Ultimo degrau: a propria pagina, nunca link.
        const aqui = (label) => ({ label, route: null });

        const prestador = dado(props?.prestador);
        const caminhao = dado(props?.caminhao);
        const ata = dado(props?.ata);
        const lote = dado(props?.lote);
        const cronograma = dado(props?.cronograma);
        const vistoria = dado(props?.vistoria);

        // Identifica o registro pelo que o usuario reconhece -- placa, numero,
        // nome -- com o rotulo generico so como ultimo recurso.
        const rotulo = (valor, generico) => (valor ? String(valor) : generico);

        const trilhas = {
            'Tdap/Dashboard': [inicio, aqui('TDAP')],

            'Tdap/Prestadores/Index': [inicio, tdap, aqui('Prestadores')],
            'Tdap/Prestadores/Create': [inicio, tdap, prestadores, aqui('Novo prestador')],
            'Tdap/Prestadores/Show': [inicio, tdap, prestadores, aqui(rotulo(prestador?.nome, 'Visualizar'))],
            'Tdap/Prestadores/Edit': [inicio, tdap, prestadores, aqui(`Editar ${rotulo(prestador?.nome, 'prestador')}`)],

            // O caminho do componente agora e o mesmo da tela: Frota.
            'Tdap/Frota/Index': [inicio, tdap, aqui('Frota e Vistorias')],
            'Tdap/Frota/Create': [inicio, tdap, frota, aqui('Nova vistoria')],
            'Tdap/Frota/Show': [inicio, tdap, frota, aqui(rotulo(caminhao?.placa, 'Visualizar'))],
            'Tdap/Frota/Edit': [inicio, tdap, frota, aqui(`Editar ${rotulo(caminhao?.placa, 'caminhão')}`)],

            // Vistoria pertence a um caminhao, e o caminhao mora na frota: a
            // trilha passa por ela, nao pelo historico.
            'Tdap/Frota/Vistorias/Index': [inicio, tdap, frota, aqui('Histórico de vistorias')],
            // A vistoria nasce de um caminhao: com a rota aninhada, a placa
            // sempre chega na prop `caminhao` e a trilha pode nomea-la.
            'Tdap/Frota/Vistorias/Create': [
                inicio,
                tdap,
                frota,
                aqui(`Nova vistoria ${rotulo(caminhao?.placa, '')}`.trim()),
            ],
            'Tdap/Frota/Vistorias/Show': [
                inicio,
                tdap,
                frota,
                aqui(`Vistoria ${rotulo(vistoria?.caminhao?.placa, '')}`.trim()),
            ],
            'Tdap/Frota/Vistorias/Edit': [
                inicio,
                tdap,
                frota,
                aqui(`Editar vistoria ${rotulo(vistoria?.caminhao?.placa, '')}`.trim()),
            ],

            'Tdap/Atas/Index': [inicio, tdap, aqui('Atas')],
            'Tdap/Atas/Create': [inicio, tdap, atas, aqui('Nova ata')],
            'Tdap/Atas/Show': [inicio, tdap, atas, aqui(rotulo(ata?.numero, 'Visualizar'))],
            'Tdap/Atas/Edit': [inicio, tdap, atas, aqui(`Editar ${rotulo(ata?.numero, 'ata')}`)],

            'Tdap/Lotes/Index': [inicio, tdap, aqui('Lotes')],
            'Tdap/Lotes/Create': [inicio, tdap, lotes, aqui('Novo lote')],
            'Tdap/Lotes/Show': [inicio, tdap, lotes, aqui(rotulo(lote?.numero ?? lote?.nome, 'Visualizar'))],
            'Tdap/Lotes/Edit': [inicio, tdap, lotes, aqui(`Editar ${rotulo(lote?.numero ?? lote?.nome, 'lote')}`)],

            'Tdap/Cronogramas/Index': [inicio, tdap, aqui('Cronogramas')],
            'Tdap/Acompanhamento/Index': [inicio, tdap, aqui('Acompanhamento')],
            'Tdap/Cronogramas/Create': [inicio, tdap, cronogramas, aqui('Novo cronograma')],
            'Tdap/Cronogramas/Show': [inicio, tdap, cronogramas, aqui(rotulo(cronograma?.numero, 'Visualizar'))],
            'Tdap/Cronogramas/Edit': [inicio, tdap, cronogramas, aqui(`Editar ${rotulo(cronograma?.numero, 'cronograma')}`)],
            'Tdap/Cronogramas/Pmda': [
                inicio,
                tdap,
                cronogramas,
                aqui(props?.plano?.protocolo
                    ? `PMDA ${props.plano.protocolo}`
                    : `PMDA ${rotulo(props?.municipio?.nome, 'do município')}`),
            ],

            // As duas filas sao irmas e nao filhas uma da outra: confirmar e da
            // COMPDEC, validar e da CEDEC. Pendurar uma na outra sugeriria uma
            // hierarquia que o permissionamento nao tem.
            'Tdap/Viagens/Pendentes': [inicio, tdap, aqui('Viagens pendentes')],
            'Tdap/Viagens/Confirmacao': [inicio, tdap, aqui('Confirmar recebimento')],

            'Tdap/Historicos/Index': [inicio, tdap, aqui('Histórico')],
            'Tdap/Historicos/Show': [inicio, tdap, historicos, aqui('Registro')],
        };

        return trilhas[componentName] ?? null;
    };

    /**
     * Trilha das telas do PAE.
     *
     * Pelo fallback automatico o rotulo vinha do nome do componente ("Pae
     * Checklist") e nada dizia de QUAL protocolo estava aberto. O degrau
     * do protocolo nao tem pagina propria, entao nao vira link; o degrau PAE
     * leva a listagem, que e para onde o Voltar deve ir.
     */
    const trilhaPae = (componentName, props) => {
        const inicio = { label: 'Início', route: 'dashboard' };
        const pae = { label: 'PAE', route: 'pae.protocolos.index' };
        const aqui = (label) => ({ label, route: null });
        const numero = props?.protocolo?.num_protocolo ?? null;
        const protocolo = aqui(numero ? `Protocolo ${numero}` : 'Protocolo');

        const trilhas = {
            PaeProtocolosIndex: [inicio, aqui('PAE')],
            PaeChecklist: [inicio, pae, protocolo, aqui(props?.checklist?.nome ?? 'Checklist')],
            PaeAnexos: [inicio, pae, protocolo, aqui('Anexos')],
            PaeInformacoes: [inicio, pae, protocolo, aqui('Informações básicas')],
        };

        return trilhas[componentName] ?? null;
    };

    const breadcrumbItems = computed(() => {
        const componentName = page.component?.value || page.component;

        if (!componentName) {
            return ['Início'];
        }

        const propsDaPagina = page.props?.value ?? page.props;

        const doCisterna = trilhaCisterna(componentName, propsDaPagina);

        if (doCisterna) {
            return doCisterna;
        }

        const doTdap = trilhaTdap(componentName, propsDaPagina);

        if (doTdap) {
            return doTdap;
        }

        const doResgate = trilhaResgate(componentName, propsDaPagina);

        if (doResgate) {
            return doResgate;
        }

        const doPae = trilhaPae(componentName, propsDaPagina);

        if (doPae) {
            return doPae;
        }

        const doTreinamento = trilhaTreinamento(componentName, propsDaPagina, canAny);

        if (doTreinamento) {
            return doTreinamento;
        }

        if (breadcrumbMap[componentName]) {
            return breadcrumbMap[componentName];
        }

        const segments = componentName.split('/');
        const items = [{ label: 'Início', route: 'dashboard' }];

        const actionMap = {
            'Index': null,
            'Create': 'Novo',
            'Edit': 'Edição',
            'Show': 'Visualizar',
        };

        const humanize = (segment) => segment.replace(/([A-Z])/g, ' $1').trim();

        /**
         * Nome de rota provavel para um nivel da trilha, ou null.
         *
         * Sem isto, TODO crumb intermediario nascia com `route: null` e so
         * "Inicio" tinha destino. O efeito era duplo e visivel:
         *
         *  - o crumb do modulo nao era clicavel;
         *  - o botao Voltar, que varre a trilha de tras para frente atras do
         *    primeiro item com rota, pulava o modulo inteiro e caia no
         *    dashboard. De /plantao/viaturas, "Voltar" ia para o Inicio em vez
         *    de voltar para o Plantao.
         *
         * O nome do componente nao mapeia 1:1 para o da rota, entao aqui se
         * TENTAM os formatos usados no projeto e fica o primeiro que existir de
         * verdade -- `AjudaHumanitaria` -> `ajuda-humanitaria`, mas `PlanCon` ->
         * `plancon`. Perguntar ao Ziggy e mais confiavel que adivinhar a regra.
         */
        const rotaDe = (...segmentos) => {
            const partes = segmentos.filter(Boolean);

            if (partes.length === 0) {
                return null;
            }

            const kebab = (t) => t.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
            const plano = (t) => t.toLowerCase();

            // Variacoes por segmento, combinadas em ordem de preferencia.
            const candidatos = [
                partes.map(kebab).join('.') + '.index',
                partes.map(plano).join('.') + '.index',
                partes.map(kebab).join('.'),
                partes.map(plano).join('.'),
            ];

            for (const nome of candidatos) {
                try {
                    if (route().has(nome)) {
                        return nome;
                    }
                } catch {
                    // Ziggy indisponivel: trilha sem link e degradacao aceitavel,
                    // quebrar a pagina inteira nao e.
                    return null;
                }
            }

            return null;
        };

        /**
         * Separa recurso e acao do ultimo segmento.
         *
         * O projeto usa DOIS estilos de nome de pagina, e o gerador so conhecia
         * um deles:
         *
         *   Tdap/Cronogramas/Index   acao como SEGMENTO proprio  (71 paginas)
         *   Plantao/ViaturasIndex    acao como SUFIXO do recurso (33 paginas)
         *
         * Sem tratar o sufixo, o segundo estilo caia no humanize() e a trilha
         * terminava em "Viaturas Index", "Escala Index", "Plantao Index" -- o
         * nome interno do arquivo vazando para o usuario final.
         */
        const separarAcao = (segmento) => {
            if (Object.prototype.hasOwnProperty.call(actionMap, segmento)) {
                return { recurso: null, acao: segmento };
            }

            for (const acao of Object.keys(actionMap)) {
                // `length >` e nao `>=`: o segmento tem que sobrar alguma coisa
                // depois de tirar a acao, senao "Index" viraria recurso vazio.
                if (segmento.length > acao.length && segmento.endsWith(acao)) {
                    return { recurso: segmento.slice(0, -acao.length), acao };
                }
            }

            return { recurso: segmento, acao: null };
        };

        const { recurso: recursoFinal, acao } = separarAcao(segments[segments.length - 1]);

        // Modulo (primeiro segmento): ex. Tdap
        if (segments[0]) {
            items.push({ label: humanize(segments[0]), route: rotaDe(segments[0]) });
        }

        // Recursos intermediarios (entre modulo e acao): ex. Cronogramas
        for (let i = 1; i < segments.length - 1; i++) {
            items.push({
                label: humanize(segments[i]),
                route: rotaDe(segments[0], segments[i]),
            });
        }

        // Recurso do ultimo segmento, quando sobra algo depois de tirar a acao.
        // Sem rota: e a pagina em que o usuario ja esta.
        if (recursoFinal && segments.length > 1) {
            items.push({ label: humanize(recursoFinal), route: null });
        }

        // Acao final (so quando mapeia para um rotulo nao nulo)
        if (acao && actionMap[acao]) {
            items.push({ label: actionMap[acao], route: null });
        }

        // O nome do componente nem sempre bate com o da rota (pasta no singular,
        // prefixo da rota no plural): sem rota, o modulo nao era clicavel e o
        // Voltar pulava ele
        // e caia no Inicio. O servidor manda a raiz do modulo que o usuario
        // pode abrir.
        const raiz = propsDaPagina?.navegacao?.raiz;

        if (raiz && items[1] && !items[1].route && items.length > 2) {
            items[1] = { ...items[1], route: raiz.rota, params: raiz.params };
        }

        // Colapsa repeticao consecutiva: `Plantao/PlantaoIndex` produzia
        // "Plantao > Plantao", porque modulo e recurso tem o mesmo nome. E o
        // caso de toda pagina raiz de modulo neste projeto.
        const trilha = items.filter(
            (item, i) => i === 0 || item.label !== items[i - 1].label
        );

        // O ultimo crumb e a pagina atual: nunca vira link, e o Voltar tem que
        // pular ele. `handleBack` ja comeca em length - 2, mas zerar aqui evita
        // que o colapso de duplicados deixe um item com rota na ponta -- caso de
        // `Plantao/PlantaoIndex`, onde modulo e recurso colapsam num crumb so.
        if (trilha.length > 1) {
            trilha[trilha.length - 1] = { ...trilha[trilha.length - 1], route: null };
        }

        return trilha;
    });

    // Navega para o item anterior do proprio breadcrumb (deterministico) em vez
    // de depender do histórico do browser: window.history.back() as vezes exige
    // dois cliques (por exemplo apos um resize/re-render trocar a pilha de
    // historico), porque a pagina anterior real nem sempre e a entrada anterior
    // do historico.
    //
    // Sobe exatamente um degrau: o item anterior da trilha (ver destinoDoVoltar,
    // que tambem define as reservas quando esse item nao tem link).
    const irPara = (item) => {
        // `params` e obrigatorio em rota com binding -- a trilha do Cisterna
        // volta para a lista DAQUELE beneficiario. Sem repassar, o Ziggy lanca
        // por falta do parametro e o Voltar nao faz nada.
        router.visit(item.params !== undefined ? route(item.route, item.params) : route(item.route));
    };

    const handleBack = () => {
        const props = page.props?.value ?? page.props;
        const destino = destinoDoVoltar(breadcrumbItems.value, props?.navegacao?.voltar);

        if (destino.tipo === 'item') {
            irPara(destino.item);
        } else if (destino.tipo === 'url') {
            router.visit(destino.url);
        } else {
            window.history.back();
        }
    };

    // Destino do icone de casa: o cidadao do portal nao abre o dashboard interno.
    const inicioRota = computed(() => {
        const props = page.props?.value ?? page.props;

        return props?.auth?.cidadao ? INICIO_DO_PORTAL : 'dashboard';
    });

    return {
        breadcrumbItems,
        currentRoute,
        inicioRota,
        handleBack
    };
}
