import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';

/**
 * Quem ve o que no menu lateral.
 *
 * As regras moravam dentro da Sidebar, e a busca do Ctrl+K (CommandPalette)
 * mantinha a propria lista de modulos, escrita a mao. As duas divergiram: a
 * busca ficou sem Cisternas, Estoque, PMDA, Plantao, Sismos, Camadas e outros
 * itens do menu, e oferecia modulos que a pessoa nao abre. Menu e busca agora
 * leem daqui, e item novo no menu so precisa de regra num lugar.
 */

// Rotas existentes no Ziggy: estaticas, calculadas uma vez por carga da pagina.
let _rotas = null;

function rotasDisponiveis() {
  if (_rotas === null) {
    _rotas = {
      hasRat: route().has('rat.index') || route().has('rat.create'),
      hasDemandas: route().has('demandas.index'),
      hasPae: route().has('pae.protocolos.index') || route().has('pae.index'),
      hasPmda: route().has('pmda.planos.index'),
      hasPlantao: route().has('plantao.index'),
      hasAlertas: route().has('alertas.index'),
      hasDecretacoes: route().has('decretacoes.index'),
      hasHumanitaria: route().has('ajuda-humanitaria.pedidos.index'),
      hasHumanitariaDashboard: route().has('ajuda-humanitaria.dashboard'),
      hasHumanitariaBeneficiarios: route().has('ajuda-humanitaria.beneficiarios.index'),
      hasHumanitariaEstoque: route().has('ajuda-humanitaria.estoque.index'),
      hasHumanitariaParametros: route().has('ajuda-humanitaria.parametros.index'),
      hasHumanitariaMovimentos: route().has('ajuda-humanitaria.movimentos.index'),
      hasHumanitariaMateriais: route().has('ajuda-humanitaria.materiais.index'),
      hasHumanitariaEntradas: route().has('ajuda-humanitaria.entradas.index'),
      hasHumanitariaLiberacoes: route().has('ajuda-humanitaria.liberacoes.index'),
      hasHumanitariaTransferencias: route().has('ajuda-humanitaria.transferencias.index'),
      hasCompdec: route().has('compdec.index'),
      hasCedec: route().has('cedec.prefeituras.index'),
      hasNotasTecnicas: route().has('notas-tecnicas.index'),
      hasTdapDashboard: route().has('tdap.dashboard'),
      hasTdapPrestadores: route().has('tdap.prestadores.index'),
      hasTdapFrota: route().has('tdap.frota.index'),
      hasTdapAtas: route().has('tdap.atas.index'),
      hasTdapLotes: route().has('tdap.lotes.index'),
      hasTdapCronogramas: route().has('tdap.cronogramas.index'),
      hasTdapAcompanhamento: route().has('tdap.acompanhamento.index'),
      hasTdapViagensPendentes: route().has('tdap.viagens.pendentes'),
      hasTdapViagensConfirmacao: route().has('tdap.viagens.confirmacao'),
      hasTdapHistoricos: route().has('tdap.historicos.index'),
      hasCisterna: route().has('cisternas.beneficiarios.index'),
      hasInventario: route().has('inventario.index'),
      hasEstoque: route().has('estoque.index'),
      hasEstoqueProdutos: route().has('estoque.produtos.index'),
      hasEstoqueKits: route().has('estoque.kits.index'),
      hasEstoqueMovimentacoes: route().has('estoque.movimentacoes.index'),
      hasTreinamentos: route().has('treinamentos.index'),
      hasTreinamentoAluno: route().has('treinamentos.aluno.index'),
      hasTreinamentoIndicadores: route().has('treinamentos.indicadores'),
      hasTreinamentoValidar: route().has('treinamentos.validar-participante'),
      hasTreinamentoBiblioteca: route().has('treinamentos.biblioteca.index'),
      hasRanking: route().has('ranking.index'),
      hasPlancon: route().has('plancon.index'),
      hasInmet: route().has('inmet.index'),
      hasSismos: route().has('sismos.index'),
      hasGeoespacial: route().has('geoespacial.index'),
      hasGeoespacialRevisao: route().has('geoespacial.revisao'),
      hasGeoespacialEnviar: route().has('geoespacial.enviar'),
    };
  }

  return _rotas;
}

export function useAcessoMenu() {
  const page = usePage();
  const _routes = rotasDisponiveis();

  // ============================================================================
  // Conjunto de permissoes derivado das props da visita atual.
  //
  // Era um shallowRef fotografado na montagem, re-hidratado por um watch no
  // `auth.user.id`. Como o id nao muda enquanto a pessoa segue logada, o Set
  // ficava congelado pela sessao SPA inteira: o admin concedia a permissao, o
  // servidor ja devolvia o slug novo no prop (o `inertia_user_data_{id}` e
  // invalidado no update/syncPermissions do UserManagementController), e mesmo
  // assim o modulo so aparecia na sidebar depois de um F5.
  //
  // O computed reconstroi o Set quando o objeto `auth.user` troca de identidade,
  // o que na pratica e a cada visita Inertia. E o preco de estar sempre correto:
  // montar um Set de ~230 strings custa microssegundos, contra um menu que mente
  // sobre o acesso da pessoa ate ela recarregar a pagina.
  // ============================================================================
  const _permSet = computed(() => new Set(page.props?.auth?.user?.permissions ?? []));
  const _isSuper = computed(() => page.props?.auth?.user?.is_super_admin ?? false);

  const hasPermission = (permissionList) => {
    if (_isSuper.value) return true;
    return permissionList.some(p => _permSet.value.has(p));
  };

  const hasRole = (roleList) => {
    if (_isSuper.value) return true;
    const roles = page.props?.auth?.user?.roles ?? [];
    return roles.some(role => roleList.includes(role.slug || role.name));
  };

  // ============================================================================
  // CONTROLE DE VISIBILIDADE POR MODULO
  // Verifica permissao .view de cada modulo conforme config/permissions.php
  // Segue padrao: MODULO.GRUPO.view
  // ============================================================================

  // PRINCIPAL
  const canSeeRat = computed(() => {
    // RAT é visível para todos os usuários autenticados (módulo crítico)
    // TODO: Configurar permissão rat.protocolos.view quando sistema de permissões estiver completo
    return true;
  });

  const canSeeDemandas = computed(() => {
    return hasPermission(['demandas.chamados.view']);
  });

  // Grupo Demandas (Task 18b) - o botao do grupo so aparece se algum dos tres
  // filhos abaixo for visivel; cada gate reproduz exatamente o v-if que o item
  // solto tinha antes da fusao em grupo.
  const canSeeDemandasDashboard = computed(() => {
    return hasPermission(['demandas.dashboard.view']) && route().has('demandas.dashboard');
  });

  const canSeeDemandasIndex = computed(() => {
    return canSeeDemandas.value && _routes.hasDemandas;
  });

  const canSeeDemandasCatalogo = computed(() => {
    return hasPermission(['demandas.chamados.manage']);
  });

  const canSeeDemandasGroup = computed(() => {
    return canSeeDemandasDashboard.value || canSeeDemandasIndex.value || canSeeDemandasCatalogo.value;
  });

  const canSeePae = computed(() => {
    return hasPermission(['pae.protocolos.view', 'pae.empreendimentos.view']);
  });

  const canSeePmda = computed(() => {
    return hasPermission(['pmda.planos.view']);
  });

  // MODULOS DE GESTAO
  const canSeeDecretacoes = computed(() => {
    return hasPermission(['decretacoes.processos.view']);
  });

  const canSeeAjudaHumanitaria = computed(() => {
    return hasPermission(['humanitaria.beneficiarios.view']);
  });

  // O catalogo tem um slug so, de escrita: quem nao gerencia material nao tem o
  // que fazer na tela, e sem esta checagem o item levaria a um 403.
  const canManageMateriaisAh = computed(() => {
    return hasPermission(['humanitaria.materiais.manage']);
  });

  const canManageParametrosAh = computed(() => {
    return hasPermission(['humanitaria.parametros.manage']);
  });

  const canSeeOrgaos = computed(() => {
    // TODO: Adicionar permissao compdec.orgaos.view no config
    return hasPermission(['users.view']); // Temporario - usar permissao de admin
  });

  const canSeeCedecPrefeituras = computed(() => {
    return hasPermission(['cedec.prefeituras.view']);
  });

  const canSeeNotasTecnicas = computed(() => hasPermission(['notas_tecnicas.notas.view']));

  // A confirmacao e do municipio: quem nao tem o slug nao ve o item, mesmo
  // enxergando o resto do TDAP.
  const podeConfirmarViagens = computed(() => hasPermission(['tdap.viagens.confirmar', 'tdap.viagens.reprovar']));
  const podeVerAcompanhamento = computed(() => hasPermission(['tdap.acompanhamento.view']));

  // Cada item cobra a permissao da propria rota (routes/modules/tdap.php): o
  // menu mostrava os dez a quem visse qualquer um, e o COMPDEC caia em 403.
  const podeVerTdap = computed(() => ({
    dashboard: hasPermission(['tdap.dashboard.view']),
    prestadores: hasPermission(['tdap.prestadores.view']),
    frota: hasPermission(['tdap.caminhoes.view']),
    atas: hasPermission(['tdap.atas.view']),
    lotes: hasPermission(['tdap.lotes.view']),
    cronogramas: hasPermission(['tdap.cronogramas.view']),
    viagensPendentes: hasPermission(['tdap.viagens.validar']),
    historico: hasPermission(['tdap.historico.view']),
  }));

  // O grupo aparece quando ha ao menos um item dentro dele.
  const canSeeTdap = computed(() => podeVerAcompanhamento.value
    || podeConfirmarViagens.value
    || Object.values(podeVerTdap.value).some(Boolean));

  const canSeeCisterna = computed(() => {
    return hasPermission(['cisternas.beneficiarios.view']);
  });

  const canSeeInventario = computed(() => {
    return hasPermission(['inventario.equipamentos.view', 'inventario.emprestimos.view']);
  });

  const canSeeMovimentacoes = computed(() => hasPermission(['inventario.emprestimos.view']));
  const canSeeAcessos = computed(() => hasPermission(['acessos.cadastros.view']));

  // Grupo Inventario - o botao do grupo so aparece se algum dos filhos abaixo
  // for visivel; cada gate reproduz exatamente o v-if que o item solto tinha
  // antes da fusao em grupo (Acessos entra no grupo com o proprio gate).
  const canSeeInventarioEquipamentos = computed(() => {
    return canSeeInventario.value && _routes.hasInventario;
  });

  const canSeeInventarioGroup = computed(() => {
    return canSeeInventario.value || canSeeMovimentacoes.value || canSeeAcessos.value;
  });

  const canSeeEstoque = computed(() => {
    return hasPermission([
      'estoque.produtos.view',
      'estoque.lotes.view',
      'estoque.kits.view',
      'estoque.movimentacoes.view'
    ]);
  });

  const canSeeEstoqueExport = computed(() => {
    return hasPermission(['estoque.produtos.export', 'estoque.movimentacoes.export']);
  });
  // Area do Gestor (lista unica de Capacitacoes): so quem gerencia, a regra da rota.
  // cursos.view e a permissao do aluno (Meus cursos) e nao basta.
  const canSeeTreinamento = computed(() => {
    return hasPermission(['treinamento.professor.acessar', 'treinamento.cursos.edit', 'treinamento.gestor.acessar']);
  });
  const canSeeTreinamentoAluno = computed(() => {
    return hasPermission(['treinamento.cursos.view']);
  });
  const canSeeTreinamentoValidar = computed(() => {
    return hasPermission(['treinamento.participantes.validar']);
  });
  const canSeeTreinamentoBiblioteca = computed(() => {
    return hasPermission(['treinamento.biblioteca.view']);
  });
  const canSeeTreinamentoIndicadores = computed(() => {
    return hasPermission(['treinamento.indicadores.view']);
  });
  // O botao do grupo aparece se qualquer um dos itens aparecer.
  const canSeeTreinamentoGroup = computed(() => {
    return (canSeeTreinamentoIndicadores.value && _routes.hasTreinamentoIndicadores)
      || (canSeeTreinamento.value && _routes.hasTreinamentos)
      || (canSeeTreinamentoAluno.value && _routes.hasTreinamentoAluno)
      || (canSeeTreinamentoValidar.value && _routes.hasTreinamentoValidar)
      || (canSeeTreinamentoBiblioteca.value && _routes.hasTreinamentoBiblioteca);
  });

  const canSeePlanCon = computed(() => {
    // TODO: Adicionar permissao plancon.planos.view no config
    return true; // Liberado temporariamente - modulo novo
  });

  const canSeePlantao = computed(() => {
    return hasPermission(['plantao.turnos.view']);
  });

  const canSeeAlertas = computed(() => {
    return hasPermission(['alertas.disparos.view']);
  });

  const canEnviarCamadas = computed(() => {
    return hasPermission(['geoespacial.camadas.enviar']);
  });

  const canRevisarCamadas = computed(() => {
    // Diferente dos modulos de consulta liberados: revisar camada municipal
    // publica geometria no mapa estadual, entao exige permissao de verdade.
    return hasPermission(['geoespacial.camadas.revisar']);
  });

  const canSeeMeteorologia = computed(() => {
    // TODO: Adicionar permissao meteorologia.dados.view no config
    return true; // Liberado - modulo publico
  });

  const canSeeSismos = computed(() => {
    // Mesmo tratamento de Meteorologia: modulo de consulta, sem permissao propria
    // por enquanto. A rota ja exige autenticacao (grupo auth em routes/web.php).
    return true;
  });

  // ADMINISTRACAO
  const canSeePermissionamento = computed(() => {
    return hasPermission(['users.view', 'roles.view', 'permissions.view']);
  });

  const canSeeAdminSection = computed(() => {
    return canSeePermissionamento.value || canSeeInventario.value || canSeeAcessos.value || canSeeLogs.value;
  });

  const canSeeLogs = computed(() => {
    return hasPermission(['system.logs.view']);
  });

  return {
    rotas: _routes,
    superAdmin: _isSuper,
    hasPermission,
    hasRole,
    canSeeRat,
    canSeeDemandas,
    canSeeDemandasDashboard,
    canSeeDemandasIndex,
    canSeeDemandasCatalogo,
    canSeeDemandasGroup,
    canSeePae,
    canSeePmda,
    canSeeDecretacoes,
    canSeeAjudaHumanitaria,
    canManageMateriaisAh,
    canManageParametrosAh,
    canSeeOrgaos,
    canSeeCedecPrefeituras,
    canSeeNotasTecnicas,
    podeConfirmarViagens,
    podeVerAcompanhamento,
    podeVerTdap,
    canSeeTdap,
    canSeeCisterna,
    canSeeInventario,
    canSeeMovimentacoes,
    canSeeAcessos,
    canSeeInventarioEquipamentos,
    canSeeInventarioGroup,
    canSeeEstoque,
    canSeeEstoqueExport,
    canSeeTreinamento,
    canSeeTreinamentoAluno,
    canSeeTreinamentoValidar,
    canSeeTreinamentoBiblioteca,
    canSeeTreinamentoIndicadores,
    canSeeTreinamentoGroup,
    canSeePlanCon,
    canSeePlantao,
    canSeeAlertas,
    canEnviarCamadas,
    canRevisarCamadas,
    canSeeMeteorologia,
    canSeeSismos,
    canSeePermissionamento,
    canSeeAdminSection,
    canSeeLogs,
  };
}
