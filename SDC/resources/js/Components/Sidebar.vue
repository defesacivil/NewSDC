<template>
  <aside
    class="sidebar"
    :class="{
      'is-collapsed': isCollapsed,
      /* Sem gate JS de breakpoint aqui: o proprio CSS ja restringe o efeito
         de .is-mobile-open as media queries < 1024px. Condicionar por
         isMobile/isTablet reintroduz o risco de divergencia JS x CSS na
         fronteira do breakpoint (scrollbar classica, zoom). */
      'is-mobile-open': isSidebarOpen
    }"
  >
    <!-- Header -->
    <div class="sidebar-header">
      <div class="logo-container">
        <picture>
          <source srcset="/imgs/flag.webp" type="image/webp" />
          <img
            src="/imgs/flag.png"
            alt="SDC Logo"
            class="logo-image"
          />
        </picture>
        <div v-show="!isCollapsed || (isMobile || isTablet)" class="logo-text">
          <div class="logo-title">SDC MG</div>
          <div class="logo-subtitle">SISTEMA INTEGRADO</div>
        </div>
      </div>
      <!-- Botao fechar mobile -->
      <button
        v-if="isMobile || isTablet"
        @click="closeSidebar"
        class="sidebar-close-mobile"
        title="Fechar menu"
      >
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" class="w-6 h-6">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
      <!-- Botao toggle desktop (somente em telas >= 1024px) -->
      <button
        v-if="isDesktop"
        @click="toggleSidebar"
        class="sidebar-toggle"
        :title="isCollapsed ? 'Expandir sidebar' : 'Recolher sidebar'"
      >
        <svg
          class="toggle-icon"
          :class="{ 'rotated': isCollapsed }"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
        </svg>
      </button>
    </div>

    <!-- Navigation -->
    <div class="sidebar-nav-wrapper">
      <!-- Gradientes de indicação de scroll -->
      <div
        class="scroll-gradient scroll-gradient-top"
        :class="{ 'is-visible': showTopGradient && isHovering }"
      ></div>

      <div class="sidebar-views" :class="{ 'show-submenu': activeSubmenu !== null }">
      <!--
        Cidadao (guard "cidadao", Portal de Treinamentos): usa o mesmo shell do
        SDC (Sidebar/TopBar), mas so pode ver o que e dele - nao tem
        roles/permissions do Spatie (auth.user e null pra ela), entao os
        canSeeX abaixo (todos baseados em hasPermission) nao se aplicam. Ramo
        totalmente separado do menu interno, pra nao arriscar side effect nos
        canSeeX de todo mundo tentando "adaptar" o menu de staff pra ela.
      -->
      <nav v-if="isCidadao" class="sidebar-nav sidebar-view sidebar-view-main">
        <div class="nav-section" data-tour="sidebar-principal">
          <div v-show="!isCollapsed" class="nav-section-title">CAPACITAÇÕES</div>
          <NavItem
            :href="route('portal.treinamento.catalogo')"
            :active="isRouteActive('portal.treinamento.catalogo') || isRouteActive('portal.treinamento.eventos.*')"
            icon="academic"
            :collapsed="isCollapsed"
          >
            Catálogo
          </NavItem>
          <NavItem
            :href="route('portal.treinamento.inscricoes.index')"
            :active="isRouteActive('portal.treinamento.inscricoes.*')"
            icon="checkbadge"
            :collapsed="isCollapsed"
          >
            Minhas Inscrições
          </NavItem>
          <NavItem
            :href="route('portal.treinamento.certificados.index')"
            :active="isRouteActive('portal.treinamento.certificados.*')"
            icon="document-check"
            :collapsed="isCollapsed"
          >
            Certificados
          </NavItem>
        </div>
      </nav>

      <nav
        v-else
        ref="sidebarNav"
        class="sidebar-nav sidebar-view sidebar-view-main"
        :class="{ 'secoes-animadas': animarSecoes }"
        :inert="activeSubmenu !== null"
        @mouseenter="onMouseEnter"
        @mouseleave="onMouseLeave"
        @mousemove="onMouseMove"
        @scroll="onScroll"
      >
        <!-- PRINCIPAL -->
      <div class="nav-section" data-tour="sidebar-principal">
        <button
          v-show="!isCollapsed"
          type="button"
          class="nav-section-title nav-section-toggle"
          :aria-expanded="secaoAberta('principal')"
          :title="secaoAberta('principal') ? 'Recolher Principal' : 'Expandir Principal'"
          @click="alternarSecao('principal')"
        >
          <span>PRINCIPAL</span>
          <svg class="nav-section-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>
        <div class="nav-section-body" :class="{ 'is-closed': !secaoAberta('principal') }" :inert="!secaoAberta('principal')" data-secao="principal">
        <div class="nav-section-inner">

        <NavItem
          :href="route('dashboard')"
          :active="isRouteActive('dashboard')"
          icon="dashboard"
          :collapsed="isCollapsed"
        >
          Visão Geral
        </NavItem>

        <NavItem
          v-if="canSeeAlertas && _routes.hasAlertas"
          :href="route('alertas.index')"
          :active="isRouteActive('alertas.*')"
          icon="megaphone"
          :collapsed="isCollapsed"
        >
          Alertas
        </NavItem>

        <!-- DEMANDAS - drill-down (abre submenu como nova seccao) -->
        <button
          v-if="canSeeDemandasGroup"
          @click="openSubmenu('demandas')"
          class="nav-group-toggle nav-drilldown"
          :class="{ 'is-active-route': isRouteActive('demandas.*') || isRouteActive('admin.demandas.catalogo.*') || isRouteActive('admin.demandas.index') }"
          :title="isCollapsed ? 'Demandas' : ''"
        >
          <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />
          </svg>
          <span v-show="!isCollapsed">Demandas</span>
          <svg
            v-show="!isCollapsed"
            class="nav-arrow nav-arrow-drill"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>

        <NavItem
          v-if="canSeePae && _routes.hasPae"
          :href="paeHref"
          :active="isRouteActive('pae.*')"
          icon="pae-bolt"
          :collapsed="isCollapsed"
        >
          PAE
        </NavItem>

        <NavItem
          v-if="canSeePlantao && _routes.hasPlantao"
          :href="route('plantao.index')"
          :active="isRouteActive('plantao.*')"
          icon="clock"
          :collapsed="isCollapsed"
        >
          Plantão Diário
        </NavItem>

        <NavItem
          v-if="canSeeRat && _routes.hasRat"
          :href="ratHref"
          :active="isRouteActive('rat.*')"
          icon="rat-clipboard"
          :collapsed="isCollapsed"
        >
          RAT
        </NavItem>
        </div>
        </div>
      </div>

      <!-- MÓDULOS DE GESTÃO -->
      <div class="nav-section" data-tour="sidebar-modulos">
        <button
          v-show="!isCollapsed"
          type="button"
          class="nav-section-title nav-section-toggle"
          :aria-expanded="secaoAberta('modulos')"
          :title="secaoAberta('modulos') ? 'Recolher Módulos de Gestão' : 'Expandir Módulos de Gestão'"
          @click="alternarSecao('modulos')"
        >
          <span>MÓDULOS DE GESTÃO</span>
          <svg class="nav-section-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>
        <div class="nav-section-body" :class="{ 'is-closed': !secaoAberta('modulos') }" :inert="!secaoAberta('modulos')" data-secao="modulos">
        <div class="nav-section-inner">

        <!-- Ajuda Humanitaria - drill-down (abre submenu como nova seccao) -->
        <button
          v-if="canSeeAjudaHumanitaria && _routes.hasHumanitaria"
          @click="openSubmenu('ajuda-humanitaria')"
          class="nav-group-toggle nav-drilldown"
          :class="{ 'is-active-route': isRouteActive('ajuda-humanitaria.*') }"
          :title="isCollapsed ? 'Ajuda Humanitária' : ''"
        >
          <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
          </svg>
          <span v-show="!isCollapsed">Ajuda Humanitária</span>
          <svg
            v-show="!isCollapsed"
            class="nav-arrow nav-arrow-drill"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>

        <!-- Camadas geoespaciais -->
        <NavItem
          v-if="canSeeMeteorologia && _routes.hasGeoespacial"
          :href="route('geoespacial.index', undefined, false)"
          :active="isRouteActive('geoespacial.index') || isRouteActive('geoespacial.show')"
          icon="map"
          :collapsed="isCollapsed"
        >
          Camadas de Risco
        </NavItem>

        <!-- Capacitacoes - drill-down (abre submenu como nova seccao) -->
        <button
          v-if="canSeeTreinamentoGroup"
          @click="openSubmenu('treinamentos')"
          class="nav-group-toggle nav-drilldown"
          :class="{ 'is-active-route': isRouteActive('treinamentos.*') }"
          :title="isCollapsed ? 'Capacitações' : ''"
        >
          <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" />
          </svg>
          <span v-show="!isCollapsed">Capacitações</span>
          <svg
            v-show="!isCollapsed"
            class="nav-arrow nav-arrow-drill"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>

        <NavItem
          v-if="canSeeCisterna && _routes.hasCisterna"
          :href="route('cisternas.beneficiarios.index')"
          :active="isRouteActive('cisternas.*')"
          icon="cisterna"
          :collapsed="isCollapsed"
        >
          Cisternas
        </NavItem>

        <!-- DECRETACOES -->
        <NavItem
          v-if="canSeeDecretacoes && _routes.hasDecretacoes"
          :href="route('decretacoes.index')"
          :active="isRouteActive('decretacoes.*')"
          icon="scale"
          :collapsed="isCollapsed"
        >
          Decretações
        </NavItem>

        <!--
          Envio. Item proprio porque a COMPDEC entra no sistema para ENVIAR, e
          nao para consultar o mapa do estado: obrigar a passar pela tela de
          consulta para achar um formulario e desenho ruim para quem so quer
          mandar o mapeamento do proprio municipio.
        -->
        <NavItem
          v-if="canEnviarCamadas && _routes.hasGeoespacialEnviar"
          :href="route('geoespacial.enviar', undefined, false)"
          :active="isRouteActive('geoespacial.enviar')"
          icon="cloud"
          :collapsed="isCollapsed"
        >
          Enviar Camada
        </NavItem>

        <!-- ESTOQUE - drill-down (abre submenu como nova seccao) -->
        <button
          v-if="canSeeEstoque"
          @click="openSubmenu('estoque')"
          class="nav-group-toggle nav-drilldown"
          :class="{ 'is-active-route': isRouteActive('estoque.*') }"
          :title="isCollapsed ? 'Estoque' : ''"
        >
          <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7.5l8-4.5 8 4.5-8 4.5-8-4.5z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7.5v9l8 4.5 8-4.5v-9" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 12v9M8 9.75v4.5m8-4.5v4.5" />
          </svg>
          <span v-show="!isCollapsed">Estoque</span>
          <svg
            v-show="!isCollapsed"
            class="nav-arrow nav-arrow-drill"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>

        <!-- Meteorologia -->
        <NavItem
          v-if="canSeeMeteorologia && _routes.hasInmet"
          :href="route('inmet.index', undefined, false)"
          :active="isRouteActive('inmet.*')"
          icon="cloud"
          :collapsed="isCollapsed"
        >
          Meteorologia
        </NavItem>

        <!-- Notas Tecnicas -->
        <NavItem
          v-if="canSeeNotasTecnicas && _routes.hasNotasTecnicas"
          :href="route('notas-tecnicas.index')"
          :active="isRouteActive('notas-tecnicas.*')"
          icon="notas-tecnicas"
          :collapsed="isCollapsed"
        >
          Notas Técnicas
        </NavItem>

        <!-- COMPDEC / Orgaos -->
        <NavItem
          v-if="canSeeOrgaos && _routes.hasCompdec"
          :href="route('compdec.index')"
          :active="isRouteActive('compdec.*')"
          icon="building"
          :collapsed="isCollapsed"
        >
          Órgãos
        </NavItem>

        <!-- PlanCon (Plano de Contingencia) -->
        <NavItem
          v-if="canSeePlanCon && _routes.hasPlancon"
          :href="route('plancon.index')"
          :active="isRouteActive('plancon.*')"
          icon="shield"
          :collapsed="isCollapsed"
        >
          Plano de Contingência
        </NavItem>

        <NavItem
          v-if="canSeePmda && _routes.hasPmda"
          :href="pmdaHref"
          :active="isRouteActive('pmda.*')"
          icon="pmda-drop"
          :collapsed="isCollapsed"
        >
          PMDA
        </NavItem>

        <!-- CEDEC / Prefeituras -->
        <NavItem
          v-if="canSeeCedecPrefeituras && _routes.hasCedec"
          :href="route('cedec.prefeituras.index')"
          :active="isRouteActive('cedec.*')"
          icon="building"
          :collapsed="isCollapsed"
        >
          Prefeituras
        </NavItem>

        <NavItem
          v-if="page.props.rankingDisponivel && _routes.hasRanking"
          :href="route('ranking.index')"
          :active="isRouteActive('ranking.*') || isRouteActive('resgate.*')"
          icon="trophy"
          :collapsed="isCollapsed"
        >
          Ranking
        </NavItem>

        <!--
          Fila de revisao. Item separado e nao aba dentro da tela porque quem
          revisa e a CEDEC e quem envia e o municipio: sao pessoas diferentes,
          e o item so aparece para quem tem a permissao.
        -->
        <NavItem
          v-if="canRevisarCamadas && _routes.hasGeoespacialRevisao"
          :href="route('geoespacial.revisao', undefined, false)"
          :active="isRouteActive('geoespacial.revisao')"
          icon="checkbadge"
          :collapsed="isCollapsed"
        >
          Revisar Camadas
        </NavItem>

        <!-- Sismos -->
        <NavItem
          v-if="canSeeSismos && _routes.hasSismos"
          :href="route('sismos.index', undefined, false)"
          :active="isRouteActive('sismos.*')"
          icon="map"
          :collapsed="isCollapsed"
        >
          Sismos
        </NavItem>

        <!-- TDAP - drill-down (abre submenu como nova seccao) -->
        <button
          v-if="canSeeTdap"
          @click="openSubmenu('tdap')"
          class="nav-group-toggle nav-drilldown"
          :class="{ 'is-active-route': isRouteActive('tdap.*') }"
          :title="isCollapsed ? 'TDAP' : ''"
        >
          <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
          </svg>
          <span v-show="!isCollapsed">TDAP</span>
          <svg
            v-show="!isCollapsed"
            class="nav-arrow nav-arrow-drill"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>
        </div>
        </div>
      </div>

      <!-- ADMINISTRACAO - Visivel apenas para usuarios com permissao -->
      <div v-if="canSeeAdminSection" class="nav-section" data-tour="sidebar-admin">
        <button
          v-show="!isCollapsed"
          type="button"
          class="nav-section-title nav-section-toggle"
          :aria-expanded="secaoAberta('administracao')"
          :title="secaoAberta('administracao') ? 'Recolher Administração' : 'Expandir Administração'"
          @click="alternarSecao('administracao')"
        >
          <span>ADMINISTRACAO</span>
          <svg class="nav-section-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>
        <div class="nav-section-body" :class="{ 'is-closed': !secaoAberta('administracao') }" :inert="!secaoAberta('administracao')" data-secao="administracao">
        <div class="nav-section-inner">

        <!-- INVENTARIO - drill-down (abre submenu como nova seccao) -->
        <button
          v-if="canSeeInventarioGroup"
          @click="openSubmenu('inventario')"
          class="nav-group-toggle nav-drilldown"
          :class="{ 'is-active-route': isRouteActive('inventario.*') || isRouteActive('acessos.*') }"
          :title="isCollapsed ? 'Inventário' : ''"
        >
          <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 8.25l-9-5.25-9 5.25 9 5.25 9-5.25z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8.25v7.5l9 5.25 9-5.25v-7.5" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 13.5V21" />
          </svg>
          <span v-show="!isCollapsed">Inventário</span>
          <svg
            v-show="!isCollapsed"
            class="nav-arrow nav-arrow-drill"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>

        <NavItem
          v-if="canSeeLogs"
          :href="route('log-viewer.index')"
          :active="isRouteActive('log-viewer.*')"
          icon="logs-list"
          :collapsed="isCollapsed"
        >
          Logs
        </NavItem>

        <!-- Permissionamento - Link direto sem submenu -->
        <NavItem
          v-if="canSeePermissionamento"
          :href="permissionamentoHref"
          :active="isRouteActive('admin.permissions.*')"
          icon="lock"
          :collapsed="isCollapsed"
        >
          Permissionamento
        </NavItem>
        </div>
        </div>
      </div>

      <!-- INTEGRACOES -->
      <div class="nav-section">
        <button
          v-show="!isCollapsed"
          type="button"
          class="nav-section-title nav-section-toggle"
          :aria-expanded="secaoAberta('integracoes')"
          :title="secaoAberta('integracoes') ? 'Recolher Integrações' : 'Expandir Integrações'"
          @click="alternarSecao('integracoes')"
        >
          <span>INTEGRACOES</span>
          <svg class="nav-section-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>
        <div class="nav-section-body" :class="{ 'is-closed': !secaoAberta('integracoes') }" :inert="!secaoAberta('integracoes')" data-secao="integracoes">
        <div class="nav-section-inner">
        <NavItem
          href="/api/documentation"
          :active="false"
          icon="code"
          :collapsed="isCollapsed"
          external
        >
          API Docs
        </NavItem>
        </div>
        </div>
      </div>


    </nav>

    <!-- SUBMENU VIEW: ESTOQUE -->
    <nav
      v-if="canSeeEstoque"
      class="sidebar-nav sidebar-view sidebar-view-submenu"
      :class="{ 'is-active': activeSubmenu === 'estoque' }"
      :inert="activeSubmenu !== 'estoque'"
    >
      <button
        type="button"
        class="submenu-back"
        @click="closeSubmenu"
        v-show="!isCollapsed"
      >
        <svg class="submenu-back-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="submenu-back-title">{{ submenuTitle || 'Estoque' }}</span>
      </button>

      <div class="nav-section">
        <NavItem
          v-if="_routes.hasEstoque"
          :href="route('estoque.index')"
          :active="isRouteActive('estoque.index')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Dashboard
        </NavItem>
        <NavItem
          v-if="_routes.hasEstoqueProdutos"
          :href="route('estoque.produtos.index')"
          :active="isRouteActive('estoque.produtos.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Produtos e Lotes
        </NavItem>
        <NavItem
          v-if="_routes.hasEstoqueKits"
          :href="route('estoque.kits.index')"
          :active="isRouteActive('estoque.kits.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Kits
        </NavItem>
        <NavItem
          v-if="_routes.hasEstoqueMovimentacoes"
          :href="route('estoque.movimentacoes.index')"
          :active="isRouteActive('estoque.movimentacoes.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Movimentações
        </NavItem>
      </div>
    </nav>
    <!-- SUBMENU VIEW: Ajuda Humanitaria -->
    <nav
      v-if="canSeeAjudaHumanitaria && _routes.hasHumanitaria"
      class="sidebar-nav sidebar-view sidebar-view-submenu"
      :class="{ 'is-active': activeSubmenu === 'ajuda-humanitaria' }"
      :inert="activeSubmenu !== 'ajuda-humanitaria'"
    >
      <button
        type="button"
        class="submenu-back"
        @click="closeSubmenu"
        v-show="!isCollapsed"
      >
        <svg class="submenu-back-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="submenu-back-title">{{ submenuTitle || 'Ajuda Humanitária' }}</span>
      </button>

      <div class="nav-section">
        <NavItem
          v-if="_routes.hasHumanitariaDashboard"
          :href="route('ajuda-humanitaria.dashboard')"
          :active="isRouteActive('ajuda-humanitaria.dashboard')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Dashboard
        </NavItem>
        <NavItem
          :href="route('ajuda-humanitaria.pedidos.index')"
          :active="isRouteActive('ajuda-humanitaria.pedidos.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Pedidos
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaBeneficiarios"
          :href="route('ajuda-humanitaria.beneficiarios.index')"
          :active="isRouteActive('ajuda-humanitaria.beneficiarios.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Beneficiários
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaEstoque"
          :href="route('ajuda-humanitaria.estoque.index')"
          :active="isRouteActive('ajuda-humanitaria.estoque.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Estoque
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaParametros && canManageParametrosAh"
          :href="route('ajuda-humanitaria.parametros.index')"
          :active="isRouteActive('ajuda-humanitaria.parametros.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Parâmetros
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaMovimentos"
          :href="route('ajuda-humanitaria.movimentos.index')"
          :active="isRouteActive('ajuda-humanitaria.movimentos.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Movimentações
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaMateriais && canManageMateriaisAh"
          :href="route('ajuda-humanitaria.materiais.index')"
          :active="isRouteActive('ajuda-humanitaria.materiais.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Materiais
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaEntradas"
          :href="route('ajuda-humanitaria.entradas.index')"
          :active="isRouteActive('ajuda-humanitaria.entradas.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Entradas
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaLiberacoes"
          :href="route('ajuda-humanitaria.liberacoes.index')"
          :active="isRouteActive('ajuda-humanitaria.liberacoes.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Liberações
        </NavItem>
        <NavItem
          v-if="_routes.hasHumanitariaTransferencias"
          :href="route('ajuda-humanitaria.transferencias.index')"
          :active="isRouteActive('ajuda-humanitaria.transferencias.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Transferências
        </NavItem>
      </div>
    </nav>

    <!-- SUBMENU VIEW: TDAP -->
    <nav
      v-if="canSeeTdap"
      class="sidebar-nav sidebar-view sidebar-view-submenu"
      :class="{ 'is-active': activeSubmenu === 'tdap' }"
      :inert="activeSubmenu !== 'tdap'"
    >
      <button
        type="button"
        class="submenu-back"
        @click="closeSubmenu"
        v-show="!isCollapsed"
      >
        <svg class="submenu-back-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="submenu-back-title">{{ submenuTitle || 'TDAP' }}</span>
      </button>

      <div class="nav-section">
        <NavItem
          v-if="_routes.hasTdapDashboard && podeVerTdap.dashboard"
          :href="route('tdap.dashboard')"
          :active="isRouteActive('tdap.dashboard')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Dashboard
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapPrestadores && podeVerTdap.prestadores"
          :href="route('tdap.prestadores.index')"
          :active="isRouteActive('tdap.prestadores.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Prestadores
        </NavItem>
        <!-- Um item so. Caminhao e vistoria eram duas entradas, e a pergunta
             que o analista faz e uma: "este veiculo pode rodar?". Nenhuma das
             duas respondia sozinha -- a de caminhoes mostra `ativo`, que e flag
             de cadastro, e a de vistorias nao sabe quais veiculos ficaram de
             fora.

             O `:active` era a uniao de dois padroes porque as rotas viviam em
             prefixos separados; agora `tdap.frota.*` cobre as duas, que e o
             sentido da fusao. -->
        <NavItem
          v-if="_routes.hasTdapFrota && podeVerTdap.frota"
          :href="route('tdap.frota.index')"
          :active="isRouteActive('tdap.frota.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Frota e Vistorias
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapAtas && podeVerTdap.atas"
          :href="route('tdap.atas.index')"
          :active="isRouteActive('tdap.atas.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Atas
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapLotes && podeVerTdap.lotes"
          :href="route('tdap.lotes.index')"
          :active="isRouteActive('tdap.lotes.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Lotes
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapCronogramas && podeVerTdap.cronogramas"
          :href="route('tdap.cronogramas.index')"
          :active="isRouteActive('tdap.cronogramas.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Cronogramas
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapAcompanhamento && podeVerAcompanhamento"
          :href="route('tdap.acompanhamento.index')"
          :active="isRouteActive('tdap.acompanhamento.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Acompanhamento
        </NavItem>
        <!-- Confirmacao do municipio: item proprio, nao aba da fila da CEDEC.
             Sao publicos e atos diferentes -- o COMPDEC atesta recebimento, a
             CEDEC libera pagamento -- e o gate de cada um ja separa quem ve o
             que. -->
        <NavItem
          v-if="_routes.hasTdapViagensConfirmacao && podeConfirmarViagens"
          :href="route('tdap.viagens.confirmacao')"
          :active="isRouteActive('tdap.viagens.confirmacao')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Confirmar recebimento
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapViagensPendentes && podeVerTdap.viagensPendentes"
          :href="route('tdap.viagens.pendentes')"
          :active="isRouteActive('tdap.viagens.pendentes')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Viagens pendentes
        </NavItem>
        <NavItem
          v-if="_routes.hasTdapHistoricos && podeVerTdap.historico"
          :href="route('tdap.historicos.index')"
          :active="isRouteActive('tdap.historicos.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Histórico
        </NavItem>
      </div>
    </nav>

    <!-- SUBMENU VIEW: Capacitacoes -->
    <nav
      v-if="canSeeTreinamentoGroup"
      class="sidebar-nav sidebar-view sidebar-view-submenu"
      :class="{ 'is-active': activeSubmenu === 'treinamentos' }"
      :inert="activeSubmenu !== 'treinamentos'"
    >
      <button
        type="button"
        class="submenu-back"
        @click="closeSubmenu"
        v-show="!isCollapsed"
      >
        <svg class="submenu-back-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="submenu-back-title">{{ submenuTitle || 'Capacitações' }}</span>
      </button>

      <div class="nav-section">
        <NavItem
          v-if="canSeeTreinamentoIndicadores && _routes.hasTreinamentoIndicadores"
          :href="route('treinamentos.indicadores')"
          :active="isRouteActive('treinamentos.indicadores')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Painel
        </NavItem>
        <NavItem
          v-if="canSeeTreinamento && _routes.hasTreinamentos"
          :href="route('treinamentos.index')"
          :active="capacitacoesAtivo"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Área do Gestor
        </NavItem>
        <NavItem
          v-if="canSeeTreinamentoAluno && _routes.hasTreinamentoAluno"
          :href="route('treinamentos.aluno.index')"
          :active="isRouteActive('treinamentos.aluno.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Meus cursos
        </NavItem>
        <NavItem
          v-if="canSeeTreinamentoValidar && _routes.hasTreinamentoValidar"
          :href="route('treinamentos.validar-participante')"
          :active="isRouteActive('treinamentos.validar-participante*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Validar participante
        </NavItem>
        <NavItem
          v-if="canSeeTreinamentoBiblioteca && _routes.hasTreinamentoBiblioteca"
          :href="route('treinamentos.biblioteca.index')"
          :active="isRouteActive('treinamentos.biblioteca.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Biblioteca
        </NavItem>
      </div>
    </nav>

    <!-- SUBMENU VIEW: DEMANDAS -->
    <nav
      v-if="canSeeDemandasGroup"
      class="sidebar-nav sidebar-view sidebar-view-submenu"
      :class="{ 'is-active': activeSubmenu === 'demandas' }"
      :inert="activeSubmenu !== 'demandas'"
    >
      <button
        type="button"
        class="submenu-back"
        @click="closeSubmenu"
        v-show="!isCollapsed"
      >
        <svg class="submenu-back-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="submenu-back-title">{{ submenuTitle || 'Demandas' }}</span>
      </button>

      <div class="nav-section">
        <NavItem
          v-if="canSeeDemandasDashboard"
          :href="route('demandas.dashboard')"
          :active="isRouteActive('demandas.dashboard')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Painel
        </NavItem>
        <NavItem
          v-if="canSeeDemandasIndex"
          :href="route('demandas.index')"
          :active="isRouteActive('demandas.index') || isRouteActive('demandas.show') || isRouteActive('demandas.create') || isRouteActive('admin.demandas.index')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Listar demandas
        </NavItem>
        <NavItem
          v-if="canSeeDemandasCatalogo"
          :href="demandasCatalogoHref"
          :active="isRouteActive('admin.demandas.catalogo.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Catálogo
        </NavItem>
      </div>
    </nav>

    <!-- SUBMENU VIEW: INVENTARIO -->
    <nav
      v-if="canSeeInventarioGroup"
      class="sidebar-nav sidebar-view sidebar-view-submenu"
      :class="{ 'is-active': activeSubmenu === 'inventario' }"
      :inert="activeSubmenu !== 'inventario'"
    >
      <button
        type="button"
        class="submenu-back"
        @click="closeSubmenu"
        v-show="!isCollapsed"
      >
        <svg class="submenu-back-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
        <span class="submenu-back-title">{{ submenuTitle || 'Inventário' }}</span>
      </button>

      <div class="nav-section">
        <NavItem
          v-if="canSeeInventarioEquipamentos"
          :href="route('inventario.index')"
          :active="isRouteActive('inventario.index')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Equipamentos
        </NavItem>
        <NavItem
          v-if="canSeeInventario"
          href="/inventario/estacoes"
          :active="isRouteActive('inventario.estacoes.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Estações de trabalho
        </NavItem>
        <NavItem
          v-if="canSeeMovimentacoes"
          href="/inventario/movimentacoes"
          :active="isRouteActive('inventario.movimentacoes.*') || isRouteActive('inventario.remanejamentos.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Movimentações
        </NavItem>
        <NavItem
          v-if="canSeeAcessos"
          href="/acessos"
          :active="isRouteActive('acessos.*')"
          icon="dot"
          is-submenu
          :collapsed="isCollapsed"
        >
          Acessos
        </NavItem>
      </div>
    </nav>

    </div><!-- /.sidebar-views -->

    <!-- Gradiente inferior -->
    <div
      class="scroll-gradient scroll-gradient-bottom"
      :class="{ 'is-visible': showBottomGradient && isHovering }"
    ></div>
  </div>
  </aside>
</template>

<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, inject, nextTick, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { route } from 'ziggy-js';
import { useAcessoMenu } from '@/Composables/navegacao/useAcessoMenu';
import NavItem from './NavItem.vue';


// Tentar injetar o estado do layout, se não existir, criar localmente
const sidebarCollapsed = inject('sidebarCollapsed', ref(false));

// Injetar estados mobile
const isMobile = inject('isMobile', ref(false));
const isTablet = inject('isTablet', ref(false));
const isDesktop = inject('isDesktop', ref(true));
const isSidebarOpen = inject('isSidebarOpen', ref(false));
const closeSidebar = inject('closeSidebar', () => {});

/**
 * Recolher a sidebar e preferencia de DESKTOP, onde ela ocupa espaco de fato e
 * trocar 280px por 80px devolve area util. Abaixo de lg ela e um drawer
 * off-canvas: nao ocupa nada quando fechado e, quando abre, abre inteiro.
 *
 * Antes `isCollapsed` era o `sidebarCollapsed` cru, sem guarda de largura. Quem
 * deixasse a sidebar recolhida no desktop e depois estreitasse a janela abria o
 * drawer com `is-collapsed` junto: os itens herdavam
 * `.nav-item.is-collapsed { justify-content: center; padding: 0.75rem }`, os
 * rotulos longos ("Ajuda Humanitaria", "Plano de Contingencia") quebravam em
 * duas linhas e sobrava uma faixa morta a esquerda -- a largura continuava 280px
 * por causa do `!important` do `.is-mobile-open`, mas o conteudo era desenhado
 * como se fosse o rail de 80px.
 *
 * O guard ja existia para o logo (`!isCollapsed || (isMobile || isTablet)`, mais
 * acima); faltava valer para o resto. Aqui ele passa a ser a fonte unica, e o
 * template todo herda o comportamento certo.
 */
const isCollapsed = computed(() => sidebarCollapsed.value && isDesktop.value);

const page = usePage();

// Cidadao do Portal de Treinamentos (guard "cidadao") logado no mesmo shell -
// ver ramo dedicado no template acima, antes do <!-- PRINCIPAL -->.
const isCidadao = computed(() => !!page.props?.auth?.cidadao);

// ============================================================================
// Rotas existentes e regras de visibilidade: vem de useAcessoMenu, a mesma
// fonte que a busca do Ctrl+K usa para indexar os modulos.
// ============================================================================
const {
  rotas: _routes,
  superAdmin: _isSuper,
  hasPermission,
  canSeeRat,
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
} = useAcessoMenu();

// ============================================================================
// Rotas ativas — recalculadas 1x por navegação em um único computed
// (em vez de 15+ chamadas individuais route().current() no template)
// ============================================================================
const _activeRoutes = computed(() => {
  const _url = page.url; // dependência reativa única
  return {
    'dashboard': route().current('dashboard'),
    'rat.*': route().current('rat.*'),
    'demandas.*': route().current('demandas.*'),
    // isRouteActive so acende o item quando o padrao e chave DESTE mapa. Sem
    // as linhas abaixo os itens do submenu Demandas (Task 18b) nunca
    // acendiam: so 'demandas.*' existia, e o padrao usado pelos NavItems e
    // pelo botao do grupo e mais especifico (rota nomeada exata ou
    // admin.demandas.catalogo.*, que fica fora do prefixo demandas.).
    'demandas.dashboard': route().current('demandas.dashboard'),
    'demandas.index': route().current('demandas.index'),
    'demandas.show': route().current('demandas.show'),
    'demandas.create': route().current('demandas.create'),
    'admin.demandas.catalogo.*': route().current('admin.demandas.catalogo.*'),
    // Lista administrativa de demandas vive em admin/demandas, fora do prefixo
    // demandas.; pertence ao item "Listar demandas".
    'admin.demandas.index': route().current('admin.demandas.index'),
    'pae.*': route().current('pae.*'),
    'plantao.*': route().current('plantao.*'),
    'alertas.*': route().current('alertas.*'),
    'decretacoes.*': route().current('decretacoes.*'),
    'ajuda-humanitaria.*': route().current('ajuda-humanitaria.*'),
    // isRouteActive so acende o item quando o padrao e chave deste mapa. Sem as
    // linhas abaixo, nenhum item do submenu de Ajuda Humanitaria destacava a
    // pagina em que o usuario esta.
    'ajuda-humanitaria.dashboard': route().current('ajuda-humanitaria.dashboard'),
    'ajuda-humanitaria.pedidos.*': route().current('ajuda-humanitaria.pedidos.*'),
    'ajuda-humanitaria.beneficiarios.*': route().current('ajuda-humanitaria.beneficiarios.*'),
    'ajuda-humanitaria.estoque.*': route().current('ajuda-humanitaria.estoque.*'),
    'ajuda-humanitaria.movimentos.*': route().current('ajuda-humanitaria.movimentos.*'),
    'ajuda-humanitaria.parametros.*': route().current('ajuda-humanitaria.parametros.*'),
    'ajuda-humanitaria.materiais.*': route().current('ajuda-humanitaria.materiais.*'),
    'ajuda-humanitaria.entradas.*': route().current('ajuda-humanitaria.entradas.*'),
    'ajuda-humanitaria.liberacoes.*': route().current('ajuda-humanitaria.liberacoes.*'),
    'ajuda-humanitaria.transferencias.*': route().current('ajuda-humanitaria.transferencias.*'),
    'compdec.*': route().current('compdec.*'),
    // isRouteActive so consulta ESTE mapa: sem as linhas abaixo Prefeituras e
    // Notas Tecnicas nasciam permanentemente apagados, mesmo na propria pagina.
    'cedec.*': route().current('cedec.*'),
    'notas-tecnicas.*': route().current('notas-tecnicas.*'),
    'tdap.*': route().current('tdap.*'),
    'tdap.dashboard': route().current('tdap.dashboard'),
    'tdap.prestadores.*': route().current('tdap.prestadores.*'),
    // Frota = caminhao + vistoria; um padrao so cobre as duas desde a fusao.
    'tdap.frota.*': route().current('tdap.frota.*'),
    'tdap.atas.*': route().current('tdap.atas.*'),
    'tdap.lotes.*': route().current('tdap.lotes.*'),
    'tdap.cronogramas.*': route().current('tdap.cronogramas.*'),
    'tdap.acompanhamento.*': route().current('tdap.acompanhamento.*'),
    'tdap.viagens.*': route().current('tdap.viagens.*'),
    // Cada fila tem o seu destaque: sao duas telas irmas sob o mesmo prefixo,
    // e o padrao 'tdap.viagens.*' acenderia as duas ao mesmo tempo.
    // isRouteActive so consulta ESTE mapa -- chave ausente nunca acende.
    'tdap.viagens.pendentes': route().current('tdap.viagens.pendentes'),
    'tdap.viagens.confirmacao': route().current('tdap.viagens.confirmacao'),
    'tdap.historicos.*': route().current('tdap.historicos.*'),
    'cisternas.*': route().current('cisternas.*'),
    'pmda.*': route().current('pmda.*'),
    'inventario.*': route().current('inventario.*'),
    // isRouteActive so consulta ESTE mapa: sem as linhas abaixo os filhos do
    // submenu Inventario nunca acendiam ('inventario.*' acendia todos juntos).
    // Remanejamentos nasce da tela de Movimentacoes e acende aquele item.
    'inventario.index': route().current('inventario.index'),
    'inventario.estacoes.*': route().current('inventario.estacoes.*'),
    'inventario.movimentacoes.*': route().current('inventario.movimentacoes.*'),
    'inventario.remanejamentos.*': route().current('inventario.remanejamentos.*'),
    'acessos.*': route().current('acessos.*'),
    'estoque.*': route().current('estoque.*'),
    'estoque.index': route().current('estoque.index'),
    'estoque.produtos.*': route().current('estoque.produtos.*'),
    'estoque.kits.*': route().current('estoque.kits.*'),
    'estoque.movimentacoes.*': route().current('estoque.movimentacoes.*'),
    'treinamentos.*': route().current('treinamentos.*'),
    'treinamentos.aluno.*': route().current('treinamentos.aluno.*'),
    // Painel e irmao de Capacitacoes sob o mesmo prefixo: chave propria para
    // 'treinamentos.*' nao acender os dois itens juntos.
    'treinamentos.indicadores': route().current('treinamentos.indicadores'),
    'treinamentos.validar-participante*': route().current('treinamentos.validar-participante*'),
    'treinamentos.biblioteca.*': route().current('treinamentos.biblioteca.*'),
    'plancon.*': route().current('plancon.*'),
    // isRouteActive so consulta ESTE mapa: sem a linha abaixo o item de
    // Ranking nasceria permanentemente apagado, mesmo dentro do modulo.
    'ranking.*': route().current('ranking.*'),
    // Carteira, catalogo e pedidos de resgate abrem a partir do Ranking, mas
    // tem prefixo proprio (resgate.); sem esta linha a sidebar apagava ali.
    'resgate.*': route().current('resgate.*'),
    'inmet.*': route().current('inmet.*'),
    'sismos.*': route().current('sismos.*'),
    // isRouteActive so acende o item quando o padrao e chave DESTE mapa: sem a
    // linha abaixo o item nasceria permanentemente apagado, mesmo na pagina.
    // 'geoespacial.*' casava tambem geoespacial.revisao, e os dois itens do
    // menu acendiam juntos na tela de revisao.
    'geoespacial.index': route().current('geoespacial.index'),
    'geoespacial.revisao': route().current('geoespacial.revisao'),
    // Detalhe de uma camada (aberto a partir da lista) acende Camadas de Risco.
    'geoespacial.show': route().current('geoespacial.show'),
    'geoespacial.enviar': route().current('geoespacial.enviar'),
    'admin.permissions.*': route().current('admin.permissions.*'),
    'log-viewer.*': route().current('log-viewer.*'),
    'portal.treinamento.catalogo': route().current('portal.treinamento.catalogo'),
    'portal.treinamento.eventos.*': route().current('portal.treinamento.eventos.*'),
    'portal.treinamento.inscricoes.*': route().current('portal.treinamento.inscricoes.*'),
    'portal.treinamento.certificados.*': route().current('portal.treinamento.certificados.*'),
  };
});

const isRouteActive = (pattern) => _activeRoutes.value[pattern] ?? false;

// Itens irmaos de "Capacitacoes" sob o mesmo prefixo treinamentos.: o item
// so acende quando nenhum deles esta ativo. Item novo no submenu entra aqui,
// senao os dois acendem juntos.
const ROTAS_IRMAS_DE_CAPACITACOES = [
  'treinamentos.indicadores',
  'treinamentos.aluno.*',
  'treinamentos.validar-participante*',
  'treinamentos.biblioteca.*',
];

// Area do Gestor (treinamentos.professor.*) e Lista VIP agora fazem parte de Capacitacoes.
const capacitacoesAtivo = computed(
  () => isRouteActive('treinamentos.*') && !ROTAS_IRMAS_DE_CAPACITACOES.some(isRouteActive),
);

// DEBUG - apenas em dev ou super admin
const canSeeDebug = computed(() => {
  const isDev = import.meta.env.DEV || window.location.hostname === 'localhost';
  return isDev || _isSuper.value;
});

/**
 * Prefixo de rota que pertence a cada submenu.
 *
 * Serve para reabrir o submenu certo depois de navegar: a Sidebar remonta a
 * cada visita do Inertia, e sem isso o menu voltaria para a raiz assim que o
 * usuario clicasse em qualquer item de dentro da pasta.
 */
const submenuPorRota = {
  'tdap.': 'tdap',
  'estoque.': 'estoque',
  'ajuda-humanitaria.': 'ajuda-humanitaria',
  'demandas.': 'demandas',
  'admin.demandas.': 'demandas',
  'treinamentos.': 'treinamentos',
  'inventario.': 'inventario',
  'acessos.': 'inventario',
};

function submenuDaRotaAtual() {
  const atual = route().current();

  if (!atual) {
    return null;
  }

  const par = Object.entries(submenuPorRota).find(([prefixo]) => atual.startsWith(prefixo));

  return par ? par[1] : null;
}

const activeSubmenu = ref(submenuDaRotaAtual());

const submenuTitles = {
  tdap: 'TDAP',
  estoque: 'Estoque',
  'ajuda-humanitaria': 'Ajuda Humanitária',
  demandas: 'Demandas',
  treinamentos: 'Capacitações',
  inventario: 'Inventário',
};

const submenuTitle = computed(() => submenuTitles[activeSubmenu.value] ?? '');

// Links resilientes (evita tela branca quando uma rota nao existir no Ziggy)
// URLs estáticas — rotas não mudam em runtime, sem necessidade de computed reativo
const ratHref = route().has('rat.index') ? route('rat.index') :
                route().has('rat.create') ? route('rat.create') :
                route('dashboard');

const paeHref = route().has('pae.protocolos.index') ? route('pae.protocolos.index') :
                route().has('pae.index') ? route('pae.index') :
                route('dashboard');

const pmdaHref = route().has('pmda.planos.index') ? route('pmda.planos.index') :
                route('dashboard');

// Catalogo tem rota nomeada (admin.demandas.catalogo.index); cai para a URL
// crua so se o Ziggy nao a conhecer.
const demandasCatalogoHref = route().has('admin.demandas.catalogo.index') ? route('admin.demandas.catalogo.index') :
                '/admin/demandas/catalogo';

const permissionamentoHref = route().has('admin.permissions.users.index') ? route('admin.permissions.users.index') :
                              route().has('admin.permissions.roles.index') ? route('admin.permissions.roles.index') :
                              route().has('admin.permissions.permissions.index') ? route('admin.permissions.permissions.index') :
                              route('dashboard');

/**
 * Escreve na FONTE (`sidebarCollapsed`, o ref injetado do layout), nunca em
 * `isCollapsed`, que agora e um computed derivado e somente leitura -- atribuir
 * a ele falha em silencio e o botao de recolher para de funcionar.
 *
 * O layout tambem le `sidebarCollapsed` para o offset `lg:!ml-20` do conteudo,
 * entao a fonte precisa ser a mesma nos dois lados.
 */
function toggleSidebar() {
  sidebarCollapsed.value = !sidebarCollapsed.value;

  if (sidebarCollapsed.value) {
    activeSubmenu.value = null;
  }
}

function openSubmenu(name) {
  if (isCollapsed.value) return;
  activeSubmenu.value = name;
}

function closeSubmenu() {
  activeSubmenu.value = null;
}

// Fechar sidebar mobile ao clicar em um link (será propagado aos NavItems)
provide('onNavItemClick', () => {
  if (isMobile.value || isTablet.value) {
    closeSidebar();
  }
});

// ============================================================================
// Smooth Scroll Feature - Auto-scroll quando mouse está próximo das bordas
// ============================================================================
const sidebarNav = ref(null);

// ============================================================================
// Secoes recolhiveis: clicar no titulo (PRINCIPAL, MODULOS DE GESTAO...)
// recolhe ou expande os itens, para o menu nao mostrar todos os modulos de uma
// vez. A escolha fica no navegador (localStorage), lida so no onMounted: no SSR
// nao ha localStorage, e ler no setup divergiria da hidratacao.
// ============================================================================
const CHAVE_SECOES_RECOLHIDAS = 'sdc.sidebar.secoesRecolhidas';
const secoesRecolhidas = ref(new Set());
// Sem animacao ate aplicar a preferencia salva; senao a secao recolhida
// "fecharia" na frente do usuario a cada carregamento da pagina.
const animarSecoes = ref(false);

function secaoAberta(chave) {
  // Rail recolhido (so icones) nao tem titulo para clicar: mostra tudo.
  return isCollapsed.value || !secoesRecolhidas.value.has(chave);
}

function gravarSecoesRecolhidas() {
  try {
    localStorage.setItem(CHAVE_SECOES_RECOLHIDAS, JSON.stringify([...secoesRecolhidas.value]));
  } catch {
    // Navegacao privada ou cota cheia: a preferencia vale so nesta pagina.
  }
}

function alternarSecao(chave) {
  const secoes = new Set(secoesRecolhidas.value);
  if (secoes.has(chave)) {
    secoes.delete(chave);
  } else {
    secoes.add(chave);
  }
  secoesRecolhidas.value = secoes;
  gravarSecoesRecolhidas();
}

// Entrou num modulo (Ctrl+K, link, voltar) cuja secao esta recolhida: abre a
// secao, para o item ativo nao ficar escondido.
function abrirSecaoDoItemAtivo() {
  const nav = sidebarNav.value;
  if (!nav) return;

  const secoes = new Set(secoesRecolhidas.value);
  let mudou = false;
  nav.querySelectorAll('.nav-section-body.is-closed').forEach((corpo) => {
    if (corpo.querySelector('.is-active, .is-active-route')) {
      secoes.delete(corpo.dataset.secao);
      mudou = true;
    }
  });

  if (mudou) {
    secoesRecolhidas.value = secoes;
    gravarSecoesRecolhidas();
  }
}

onMounted(() => {
  try {
    const salvas = JSON.parse(localStorage.getItem(CHAVE_SECOES_RECOLHIDAS) || '[]');
    if (Array.isArray(salvas)) {
      secoesRecolhidas.value = new Set(salvas.filter((chave) => typeof chave === 'string'));
    }
  } catch {
    // Valor corrompido: tudo aberto.
  }

  nextTick(() => {
    abrirSecaoDoItemAtivo();
    requestAnimationFrame(() => { animarSecoes.value = true; });
  });
});

watch(() => page.url, () => nextTick(abrirSecaoDoItemAtivo));
let rafId = null;
const scrollSpeed = ref(0);
const isHovering = ref(false);
const showTopGradient = ref(false);
const showBottomGradient = ref(false);

// Configurações
const EDGE_THRESHOLD = 60; // Pixels da borda para ativar auto-scroll
const MAX_SCROLL_SPEED = 8; // Velocidade máxima de scroll (pixels por frame)

function onMouseEnter() {
  isHovering.value = true;
}

function onMouseLeave() {
  isHovering.value = false;
  stopAutoScroll();
}

let cachedRect = null;
let rectCacheFrame = -1;

function onMouseMove(event) {
  if (!sidebarNav.value || !isHovering.value) return;

  // Reaproveitar getBoundingClientRect por frame para evitar layout thrashing
  const currentFrame = performance.now();
  if (!cachedRect || currentFrame - rectCacheFrame > 100) {
    cachedRect = sidebarNav.value.getBoundingClientRect();
    rectCacheFrame = currentFrame;
  }

  const mouseY = event.clientY - cachedRect.top;
  const containerHeight = cachedRect.height;

  let targetSpeed = 0;

  if (mouseY < EDGE_THRESHOLD) {
    const intensity = 1 - (mouseY / EDGE_THRESHOLD);
    targetSpeed = -MAX_SCROLL_SPEED * intensity;
  } else if (mouseY > containerHeight - EDGE_THRESHOLD) {
    const distanceFromBottom = containerHeight - mouseY;
    const intensity = 1 - (distanceFromBottom / EDGE_THRESHOLD);
    targetSpeed = MAX_SCROLL_SPEED * intensity;
  }

  if (targetSpeed !== 0) {
    startAutoScroll(targetSpeed);
  } else {
    stopAutoScroll();
  }
}

function startAutoScroll(targetSpeed) {
  scrollSpeed.value = targetSpeed;

  if (!rafId) {
    const loop = () => {
      if (sidebarNav.value && scrollSpeed.value !== 0) {
        sidebarNav.value.scrollTop += scrollSpeed.value;
        rafId = requestAnimationFrame(loop);
      } else {
        rafId = null;
      }
    };
    rafId = requestAnimationFrame(loop);
  }
}

function stopAutoScroll() {
  if (rafId) {
    cancelAnimationFrame(rafId);
    rafId = null;
  }
  scrollSpeed.value = 0;
}

function onScroll() {
  updateGradients();
}

function updateGradients() {
  if (!sidebarNav.value) return;

  const { scrollTop, scrollHeight, clientHeight } = sidebarNav.value;

  showTopGradient.value = scrollTop > 10;
  showBottomGradient.value = scrollTop < scrollHeight - clientHeight - 10;
}

// Atualizar gradientes ao montar e ao redimensionar
onMounted(() => {
  updateGradients();
  window.addEventListener('resize', updateGradients);
});

// Limpar RAF ao desmontar componente
onUnmounted(() => {
  stopAutoScroll();
  window.removeEventListener('resize', updateGradients);
});

// Fornecer o estado para componentes filhos
provide('sidebarCollapsed', isCollapsed);
</script>

<!--
  Estilos extraidos para ./Sidebar.styles.css (Fase 5.0 da auditoria).
  Estrutura dos estilos externos (busque os marcadores [REGION:*] em Sidebar.styles.css):
    - base, header, nav, views, submenu, gradients, mobile-ui

  REGRA: para garantir que selectors recebam o atributo data-v-* (scoped),
  adicione todos os estilos em Sidebar.styles.css. NAO use @import dentro
  de Sidebar.styles.css - imports aninhados podem perder o scope.
-->
<style src="./Sidebar.styles.css" scoped></style>
