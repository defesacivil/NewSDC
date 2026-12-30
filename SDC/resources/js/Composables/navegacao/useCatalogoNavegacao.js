import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';
import { useAcessoMenu } from './useAcessoMenu';

/**
 * Indice de navegacao da busca do Ctrl+K.
 *
 * Espelha o menu lateral item por item, com a MESMA regra de visibilidade
 * (useAcessoMenu): quem nao ve o item no menu tambem nao o encontra na busca.
 * Antes a busca tinha uma lista propria, que ficou sem metade dos modulos e
 * oferecia modulos que a pessoa nao abre.
 *
 * Cada entrada: id, titulo, subtitulo, grupo, url, icone, palavras e, quando a
 * acao grava, metodo 'post'. Item novo no menu entra aqui tambem.
 */

/** Minusculas sem acento: "Decretações" e "decretacoes" casam. */
export function normalizarBusca(texto) {
  return String(texto ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .trim();
}

/** URL da rota nomeada, ou a reserva quando o Ziggy nao conhece a rota. */
export function rotaOu(nome, reserva = null, parametros = undefined) {
  return route().has(nome) ? route(nome, parametros) : reserva;
}

export function useCatalogoNavegacao() {
  const page = usePage();
  const a = useAcessoMenu();
  const r = a.rotas;

  const entrada = (visivel, id, titulo, subtitulo, grupo, url, icone, palavras = [], extra = {}) => (
    visivel && url ? { id, titulo, subtitulo, grupo, url, icone, palavras, ...extra } : null
  );

  const itens = computed(() => {
    const humanitaria = a.canSeeAjudaHumanitaria.value && r.hasHumanitaria;
    const tdap = a.podeVerTdap.value;
    const estoque = a.canSeeEstoque.value;
    const permissionamento = rotaOu('admin.permissions.users.index')
      ?? rotaOu('admin.permissions.roles.index')
      ?? rotaOu('admin.permissions.permissions.index');

    return [
      // PRINCIPAL
      entrada(true, 'nav_dash', 'Visão Geral', 'Painel principal', 'Principal', rotaOu('dashboard'), 'dashboard', ['inicio', 'home', 'painel', 'dashboard']),
      entrada(a.canSeeAlertas.value && r.hasAlertas, 'nav_alertas', 'Alertas', 'Pedidos de alerta por SMS e DCA', 'Principal', rotaOu('alertas.index'), 'megaphone', ['alerta', 'sms', 'dca', 'disparo', 'aviso']),
      entrada(a.canSeeDemandasDashboard.value, 'nav_dem_dash', 'Painel de Demandas', 'Estatísticas e volume de chamados', 'Demandas', rotaOu('demandas.dashboard'), 'checkbadge', ['painel', 'dashboard', 'estatisticas', 'chamados']),
      entrada(a.canSeeDemandasIndex.value, 'nav_dem', 'Demandas', 'Listar chamados e tarefas', 'Demandas', rotaOu('demandas.index'), 'checkbadge', ['chamado', 'tarefa', 'ticket', 'listar']),
      entrada(a.canSeeDemandasCatalogo.value, 'nav_dem_cat', 'Catálogo de Demandas', 'Tipos de chamado e prazos', 'Demandas', rotaOu('admin.demandas.catalogo.index', '/admin/demandas/catalogo'), 'checkbadge', ['catalogo', 'tipo', 'servico', 'prazo']),
      entrada(a.canSeePae.value && r.hasPae, 'nav_pae', 'PAE', 'Plano de Ação de Emergência', 'Principal', rotaOu('pae.protocolos.index') ?? rotaOu('pae.index'), 'bolt', ['plano', 'emergencia', 'barragem', 'protocolo']),
      entrada(a.canSeePlantao.value && r.hasPlantao, 'nav_plantao', 'Plantão Diário', 'Turno, passagem de serviço e escala', 'Principal', rotaOu('plantao.index'), 'clock', ['plantao', 'turno', 'escala', 'frota', 'passagem']),
      entrada(a.canSeeRat.value && r.hasRat, 'nav_rat', 'RAT', 'Relatório de Atendimento Técnico', 'Principal', rotaOu('rat.index') ?? rotaOu('rat.create'), 'document', ['ocorrencia', 'relatorio', 'tecnico', 'bos']),

      // MODULOS DE GESTAO
      entrada(humanitaria && r.hasHumanitariaDashboard, 'nav_ah_painel', 'Painel da Ajuda Humanitária', 'Indicadores de pedidos e entregas', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.dashboard'), 'chart', ['ajuda', 'humanitaria', 'painel', 'dashboard']),
      entrada(humanitaria, 'nav_ah_pedidos', 'Pedidos de Ajuda Humanitária', 'Pedidos de material ao CEDEC', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.pedidos.index'), 'heart', ['ajuda', 'humanitaria', 'pedido', 'cesta', 'donativo', 'material']),
      entrada(humanitaria && r.hasHumanitariaBeneficiarios, 'nav_ah_benef', 'Beneficiários', 'Ajuda Humanitária', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.beneficiarios.index'), 'heart', ['beneficiario', 'familia', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaEstoque, 'nav_ah_estoque', 'Estoque da Ajuda Humanitária', 'Saldos por depósito', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.estoque.index'), 'archive', ['estoque', 'saldo', 'deposito', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaParametros && a.canManageParametrosAh.value, 'nav_ah_param', 'Parâmetros da Ajuda Humanitária', 'Regras dos pedidos', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.parametros.index'), 'settings', ['parametro', 'configuracao', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaMovimentos, 'nav_ah_mov', 'Movimentações da Ajuda Humanitária', 'Entradas e saídas de material', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.movimentos.index'), 'archive', ['movimentacao', 'movimento', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaMateriais && a.canManageMateriaisAh.value, 'nav_ah_mat', 'Materiais', 'Catálogo de materiais da Ajuda Humanitária', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.materiais.index'), 'archive', ['material', 'catalogo', 'item', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaEntradas, 'nav_ah_entradas', 'Entradas de Material', 'Notas e recebimentos', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.entradas.index'), 'archive', ['entrada', 'nota', 'recebimento', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaLiberacoes, 'nav_ah_lib', 'Liberações', 'Material liberado aos municípios', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.liberacoes.index'), 'archive', ['liberacao', 'entrega', 'ajuda']),
      entrada(humanitaria && r.hasHumanitariaTransferencias, 'nav_ah_transf', 'Transferências', 'Entre depósitos', 'Ajuda Humanitária', rotaOu('ajuda-humanitaria.transferencias.index'), 'archive', ['transferencia', 'deposito', 'ajuda']),
      entrada(a.canSeeMeteorologia.value && r.hasGeoespacial, 'nav_camadas', 'Camadas de Risco', 'Mapa das áreas de risco', 'Módulos', r.hasGeoespacial ? route('geoespacial.index', undefined, false) : null, 'map', ['camada', 'risco', 'mapa', 'geoespacial', 'kml']),
      entrada(a.canSeeTreinamentoIndicadores.value && r.hasTreinamentoIndicadores, 'nav_treino_painel', 'Painel de Capacitações', 'Indicadores de participantes e municípios', 'Capacitações', rotaOu('treinamentos.indicadores'), 'academic', ['indicadores', 'painel', 'capacitacao', 'treinamento', 'participantes']),
      entrada(a.canSeeTreinamento.value && r.hasTreinamentos, 'nav_treino', 'Capacitações', 'Área do Gestor: cursos e turmas', 'Capacitações', rotaOu('treinamentos.index'), 'academic', ['curso', 'turma', 'ead', 'treinamento', 'capacitacao', 'gestor']),
      entrada(a.canSeeTreinamentoAluno.value && r.hasTreinamentoAluno, 'nav_treino_aluno', 'Meus Cursos', 'Capacitações em que estou inscrito', 'Capacitações', rotaOu('treinamentos.aluno.index'), 'academic', ['curso', 'aluno', 'aula', 'certificado']),
      entrada(a.canSeeTreinamentoValidar.value && r.hasTreinamentoValidar, 'nav_treino_validar', 'Validar Participante', 'Conferir presença e certificado', 'Capacitações', rotaOu('treinamentos.validar-participante'), 'academic', ['validar', 'participante', 'presenca', 'certificado']),
      entrada(a.canSeeTreinamentoBiblioteca.value && r.hasTreinamentoBiblioteca, 'nav_treino_bib', 'Biblioteca', 'Materiais das capacitações', 'Capacitações', rotaOu('treinamentos.biblioteca.index'), 'book', ['biblioteca', 'material', 'apostila', 'video']),
      entrada(a.canSeeCisterna.value && r.hasCisterna, 'nav_cisternas', 'Cisternas', 'Beneficiários e fiscalização da instalação', 'Módulos', rotaOu('cisternas.beneficiarios.index'), 'water', ['cisterna', 'beneficiario', 'agua', 'fiscalizacao']),
      entrada(a.canSeeDecretacoes.value && r.hasDecretacoes, 'nav_dec', 'Decretações', 'Reconhecimento de SE e ECP', 'Módulos', rotaOu('decretacoes.index'), 'scale', ['decreto', 'calamidade', 'emergencia', 'reconhecimento', 'fide']),
      entrada(a.canEnviarCamadas.value && r.hasGeoespacialEnviar, 'nav_enviar_camada', 'Enviar Camada', 'Mandar KML ou KMZ do município', 'Módulos', r.hasGeoespacialEnviar ? route('geoespacial.enviar', undefined, false) : null, 'upload', ['enviar', 'camada', 'kml', 'kmz', 'mapa']),
      entrada(estoque && r.hasEstoque, 'nav_estoque', 'Painel do Estoque', 'Almoxarifados e saldos', 'Estoque', rotaOu('estoque.index'), 'cube', ['estoque', 'almoxarifado', 'saldo', 'painel']),
      entrada(estoque && r.hasEstoqueProdutos, 'nav_estoque_prod', 'Produtos e Lotes', 'Estoque', 'Estoque', rotaOu('estoque.produtos.index'), 'cube', ['produto', 'lote', 'validade', 'estoque']),
      entrada(estoque && r.hasEstoqueKits, 'nav_estoque_kits', 'Kits', 'Composição dos kits do estoque', 'Estoque', rotaOu('estoque.kits.index'), 'cube', ['kit', 'composicao', 'estoque']),
      entrada(estoque && r.hasEstoqueMovimentacoes, 'nav_estoque_mov', 'Movimentações do Estoque', 'Entradas, saídas e transferências', 'Estoque', rotaOu('estoque.movimentacoes.index'), 'cube', ['movimentacao', 'entrada', 'saida', 'estoque']),
      entrada(a.canSeeMeteorologia.value && r.hasInmet, 'nav_meteo', 'Meteorologia', 'Chuva por estação (INMET e CEMADEN)', 'Módulos', r.hasInmet ? route('inmet.index', undefined, false) : null, 'cloud', ['chuva', 'clima', 'tempo', 'inmet', 'cemaden', 'estacao', 'lhasa']),
      entrada(a.canSeeNotasTecnicas.value && r.hasNotasTecnicas, 'nav_notas', 'Notas Técnicas', 'Notas técnicas e POPs em PDF', 'Módulos', rotaOu('notas-tecnicas.index'), 'document', ['nota', 'tecnica', 'pop', 'procedimento', 'pdf']),
      entrada(a.canSeeOrgaos.value && r.hasCompdec, 'nav_org', 'Órgãos', 'COMPDEC e parceiros', 'Módulos', rotaOu('compdec.index'), 'building', ['orgao', 'compdec', 'municipio', 'contato', 'parceiro']),
      entrada(a.canSeePlanCon.value && r.hasPlancon, 'nav_plancon', 'Plano de Contingência', 'PLANCON dos municípios', 'Módulos', rotaOu('plancon.index'), 'shield', ['plancon', 'contingencia', 'plano']),
      entrada(a.canSeePmda.value && r.hasPmda, 'nav_pmda', 'PMDA', 'Plano Municipal de Água e comunidades', 'Módulos', rotaOu('pmda.planos.index'), 'truck', ['pmda', 'agua', 'pipa', 'comunidade', 'seca']),
      entrada(a.canSeeCedecPrefeituras.value && r.hasCedec, 'nav_prefeituras', 'Prefeituras', 'Cadastro das prefeituras', 'Módulos', rotaOu('cedec.prefeituras.index'), 'library', ['prefeitura', 'municipio', 'prefeito', 'contato']),
      entrada(!!page.props?.rankingDisponivel && r.hasRanking, 'nav_ranking', 'Ranking', 'Pontos por entregas e placar', 'Módulos', rotaOu('ranking.index'), 'trophy', ['ranking', 'pontos', 'placar', 'faixa']),
      entrada(a.canRevisarCamadas.value && r.hasGeoespacialRevisao, 'nav_revisar_camadas', 'Revisar Camadas', 'Aprovar camadas enviadas pelos municípios', 'Módulos', r.hasGeoespacialRevisao ? route('geoespacial.revisao', undefined, false) : null, 'map', ['revisar', 'camada', 'aprovar', 'mapa']),
      entrada(a.canSeeSismos.value && r.hasSismos, 'nav_sismos', 'Sismos', 'Tremores de terra registrados', 'Módulos', r.hasSismos ? route('sismos.index', undefined, false) : null, 'globe', ['sismo', 'terremoto', 'tremor', 'abalo']),
      entrada(tdap.dashboard && r.hasTdapDashboard, 'nav_tdap_dash', 'Painel do TDAP', 'Transporte de Água Potável', 'TDAP', rotaOu('tdap.dashboard'), 'truck', ['tdap', 'agua', 'caminhao', 'pipa', 'painel']),
      entrada(tdap.prestadores && r.hasTdapPrestadores, 'nav_tdap_prest', 'Prestadores do TDAP', 'Empresas e motoristas', 'TDAP', rotaOu('tdap.prestadores.index'), 'truck', ['prestador', 'empresa', 'motorista', 'tdap']),
      entrada(tdap.frota && r.hasTdapFrota, 'nav_tdap_frota', 'Frota e Vistorias', 'Caminhões do TDAP', 'TDAP', rotaOu('tdap.frota.index'), 'truck', ['frota', 'caminhao', 'vistoria', 'tdap']),
      entrada(tdap.atas && r.hasTdapAtas, 'nav_tdap_atas', 'Atas do TDAP', 'Atas de registro de preço', 'TDAP', rotaOu('tdap.atas.index'), 'truck', ['ata', 'registro', 'preco', 'tdap']),
      entrada(tdap.lotes && r.hasTdapLotes, 'nav_tdap_lotes', 'Lotes do TDAP', 'Lotes das atas', 'TDAP', rotaOu('tdap.lotes.index'), 'truck', ['lote', 'tdap']),
      entrada(tdap.cronogramas && r.hasTdapCronogramas, 'nav_tdap_cron', 'Cronogramas do TDAP', 'Viagens planejadas por município', 'TDAP', rotaOu('tdap.cronogramas.index'), 'truck', ['cronograma', 'viagem', 'tdap']),
      entrada(r.hasTdapAcompanhamento && a.podeVerAcompanhamento.value, 'nav_tdap_acomp', 'Acompanhamento do TDAP', 'Tramitação dos cronogramas', 'TDAP', rotaOu('tdap.acompanhamento.index'), 'truck', ['acompanhamento', 'tramitacao', 'analise', 'aprovacao', 'tdap']),
      entrada(r.hasTdapViagensConfirmacao && a.podeConfirmarViagens.value, 'nav_tdap_confirmar', 'Confirmar Recebimento', 'Viagens do TDAP a confirmar', 'TDAP', rotaOu('tdap.viagens.confirmacao'), 'truck', ['confirmar', 'recebimento', 'viagem', 'tdap']),
      entrada(tdap.viagensPendentes && r.hasTdapViagensPendentes, 'nav_tdap_pend', 'Viagens Pendentes', 'Viagens do TDAP sem fechamento', 'TDAP', rotaOu('tdap.viagens.pendentes'), 'truck', ['viagem', 'pendente', 'tdap']),
      entrada(tdap.historico && r.hasTdapHistoricos, 'nav_tdap_hist', 'Histórico do TDAP', 'Registro das mudanças', 'TDAP', rotaOu('tdap.historicos.index'), 'truck', ['historico', 'log', 'tdap']),
      entrada(a.canSeeInventarioEquipamentos.value, 'nav_inv_equip', 'Equipamentos', 'Inventário de equipamentos', 'Inventário', rotaOu('inventario.index'), 'desktop', ['equipamento', 'patrimonio', 'inventario']),
      entrada(a.canSeeInventario.value, 'nav_inv_estacoes', 'Estações de Trabalho', 'Inventário', 'Inventário', '/inventario/estacoes', 'desktop', ['estacao', 'computador', 'mesa', 'inventario']),
      entrada(a.canSeeMovimentacoes.value, 'nav_inv_mov', 'Movimentações do Inventário', 'Empréstimos e devoluções', 'Inventário', '/inventario/movimentacoes', 'desktop', ['emprestimo', 'devolucao', 'movimentacao', 'inventario']),
      entrada(a.canSeeAcessos.value, 'nav_acessos', 'Acessos', 'Cadastro de acessos ao diretório', 'Inventário', '/acessos', 'key', ['acesso', 'senha', 'diretorio', 'conta']),

      // ADMINISTRACAO
      entrada(a.canSeeLogs.value, 'adm_logs', 'Logs', 'Visualizador de logs do sistema', 'Administração', rotaOu('log-viewer.index'), 'code', ['log', 'erro', 'auditoria']),
      entrada(a.canSeePermissionamento.value, 'adm_perm', 'Permissionamento', 'Usuários, cargos e permissões', 'Administração', permissionamento, 'shield', ['permissao', 'acesso', 'cargo', 'papel']),
      entrada(a.hasPermission(['users.view']), 'adm_users', 'Usuários', 'Gestão de acesso', 'Administração', rotaOu('admin.permissions.users.index'), 'shield', ['usuario', 'login', 'conta', 'admin']),
      entrada(a.hasPermission(['roles.view']), 'adm_roles', 'Cargos e Funções', 'Definição de papéis', 'Administração', rotaOu('admin.permissions.roles.index'), 'shield', ['cargo', 'papel', 'funcao', 'admin']),
      entrada(true, 'adm_api_docs', 'Documentação da API', 'Swagger da API REST', 'Integrações', '/api/documentation', 'code', ['api', 'swagger', 'documentacao', 'integracao']),

      // ACOES
      entrada(a.hasPermission(['rat.protocolos.create']), 'act_rat', 'Novo RAT', 'Criar Relatório de Atendimento Técnico', 'Ações', rotaOu('rat.iniciar'), 'document', ['criar', 'novo', 'rat', 'ocorrencia'], { metodo: 'post' }),
      entrada(a.hasPermission(['demandas.chamados.create']), 'act_dem', 'Nova Demanda', 'Abrir um chamado', 'Ações', rotaOu('demandas.create'), 'checkbadge', ['criar', 'novo', 'chamado', 'demanda']),
      entrada(true, 'act_perfil', 'Meu Perfil', 'Configurações da conta', 'Ações', '/profile?open_profile=true', 'user', ['perfil', 'conta', 'senha', 'configuracao']),
      entrada(true, 'act_logout', 'Sair do Sistema', 'Encerrar a sessão', 'Ações', rotaOu('logout'), 'logout', ['sair', 'logout', 'logoff'], { metodo: 'post' }),
    ]
      .filter(Boolean)
      .map((item) => ({
        ...item,
        uniqueId: item.id,
        indice: normalizarBusca([item.titulo, item.subtitulo, item.grupo, ...item.palavras].join(' ')),
        tituloNormalizado: normalizarBusca(item.titulo),
      }));
  });

  /**
   * Sugestoes rapidas: primeiro as preferidas, so as que a pessoa enxerga (nada
   * de tela que da 403). Se sobrarem poucas, completa com os outros modulos do
   * menu, na ordem do menu, e Meu Perfil fica por ultimo.
   */
  const PREFERIDAS = ['act_rat', 'act_dem', 'nav_dec', 'nav_pae', 'nav_ah_pedidos', 'nav_org'];
  const TOTAL_SUGESTOES = 7;

  const sugestoes = computed(() => {
    const visiveis = new Map(itens.value.map((item) => [item.id, item]));
    const lista = PREFERIDAS.map((id) => visiveis.get(id)).filter(Boolean);
    const perfil = visiveis.get('act_perfil');
    const vagas = TOTAL_SUGESTOES - (perfil ? 1 : 0);

    for (const item of itens.value) {
      if (lista.length >= vagas) break;
      if (['Principal', 'Módulos'].includes(item.grupo) && item.id !== 'nav_dash' && !lista.includes(item)) {
        lista.push(item);
      }
    }

    return perfil ? [...lista, perfil] : lista;
  });

  /**
   * Itens que casam com o termo, mais relevantes primeiro.
   *
   * Sem acento e por palavra: "ajuda humanitaria" acha "Ajuda Humanitária" e
   * "pedido ajuda" tambem, porque cada palavra so precisa aparecer em algum
   * lugar do titulo, subtitulo, grupo ou palavras-chave.
   */
  function buscar(termo) {
    const q = normalizarBusca(termo);

    if (q.length < 2) {
      return [];
    }

    const palavras = q.split(/\s+/).filter(Boolean);

    return itens.value
      .filter((item) => palavras.every((p) => item.indice.includes(p)))
      .map((item, ordem) => ({ item, ordem, peso: pesoDoTitulo(item.tituloNormalizado, q, palavras) }))
      .sort((x, y) => x.peso - y.peso || x.ordem - y.ordem)
      .map(({ item }) => item);
  }

  return { itens, sugestoes, buscar };
}

function pesoDoTitulo(titulo, q, palavras) {
  if (titulo.startsWith(q)) return 0;
  if (titulo.includes(q)) return 1;
  if (palavras.every((p) => titulo.split(/\s+/).some((w) => w.startsWith(p)))) return 2;
  return 3;
}
