<template>
  <div class="contents">
    <!-- Modal Backdrop -->
    <Transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="isOpen"
        class="fixed inset-0 z-[100] bg-slate-900/50 backdrop-blur-sm"
        @click="close"
      ></div>
    </Transition>

    <!-- Command Palette Modal -->
    <Transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0 scale-95 translate-y-4"
      enter-to-class="opacity-100 scale-100 translate-y-0"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100 scale-100 translate-y-0"
      leave-to-class="opacity-0 scale-95 translate-y-4"
    >
      <div
        v-if="isOpen"
        class="fixed inset-0 z-[101] flex items-start justify-center px-2 sm:px-4 pb-4 pt-[max(env(safe-area-inset-top,0px),2.5rem)] sm:pt-12 sm:px-12 md:p-24 pointer-events-none"
      >
        <div
          class="w-full max-w-2xl bg-white dark:bg-slate-900 rounded-xl shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden pointer-events-auto flex flex-col max-h-[75vh] sm:max-h-[70vh]"
          @keydown.esc="close"
          @keydown.down.prevent="navigateResults(1)"
          @keydown.up.prevent="navigateResults(-1)"
          @keydown.enter.prevent="selectResult()"
        >
          <!-- Search Input -->
          <div class="relative border-b border-slate-200 dark:border-slate-700">
            <svg
              class="absolute left-4 top-3.5 w-5 h-5 text-slate-400 dark:text-slate-500"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
              />
            </svg>
            <input
              ref="searchInput"
              type="text"
              v-model="query"
              @input="handleInput"
              class="w-full pl-12 pr-4 py-3.5 text-base bg-transparent border-none outline-none text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500"
              placeholder="Busque por módulos, ações ou configurações..."
              autocomplete="off"
            />
            <div class="absolute right-3 top-2.5 flex items-center gap-1.5">
               <button
                 @click="close"
                 class="sm:hidden flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 active:bg-slate-200 dark:active:bg-slate-700 transition-colors"
                 aria-label="Fechar"
               >
                 <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
               </button>
               <span class="hidden sm:inline text-xs font-medium text-slate-400 dark:text-slate-500 bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 rounded border border-slate-200 dark:border-slate-700">ESC</span>
            </div>
          </div>

          <!-- Results Area -->
          <div ref="areaResultados" class="flex-1 overflow-y-auto min-h-[100px] scrollbar-thin">
            <!-- Loading -->
            <div
              v-if="isLoading && !hasResults"
              class="flex flex-col items-center justify-center py-12 text-slate-500 dark:text-slate-400"
            >
              <svg class="animate-spin h-6 w-6 mb-3 text-blue-500" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
              </svg>
              <span class="text-sm">Buscando em todo o sistema...</span>
            </div>

            <!-- Empty State -->
            <div
              v-else-if="!isLoading && !hasResults && query.length >= 2"
              class="flex flex-col items-center justify-center py-12 text-slate-500 dark:text-slate-400"
            >
              <svg class="w-10 h-10 mb-3 text-slate-300 dark:text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <p class="text-sm">Não encontramos nada para "<span class="font-medium text-slate-900 dark:text-slate-100">{{ query }}</span>"</p>
              <p class="text-xs text-slate-400 mt-1">Verifique o número de protocolo ou tente outro módulo</p>
            </div>

             <!-- Initial State (Quick Actions / Recent) -->
             <div v-else-if="query.length < 2" class="p-2">
                 <div class="px-3 py-2 text-xs font-semibold text-slate-400 dark:text-slate-500 uppercase tracking-wider">
                    Sugestões Rápidas
                 </div>
                 <button
                    v-for="(action, index) in quickActions"
                    :key="action.uniqueId"
                    @click="selectResult(action)"
                    class="w-full text-left px-3 py-2.5 rounded-lg flex items-center gap-3 transition-colors group"
                    :class="{'bg-blue-50 dark:bg-slate-800 text-blue-600 dark:text-blue-400': activeIndex === index, 'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800': activeIndex !== index}"
                    :data-ativo="activeIndex === index ? 'true' : null"
                    @mouseenter="activeIndex = index"
                 >
                     <div class="flex-shrink-0 w-8 h-8 rounded-md flex items-center justify-center bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 group-hover:bg-white dark:group-hover:bg-slate-700 group-hover:text-blue-500 dark:group-hover:text-blue-400 shadow-sm transition-colors">
                        <component :is="getIconComponent(action.icon)" class="w-4 h-4" />
                     </div>
                     <span class="flex-1 text-sm font-medium">{{ action.title }}</span>
                     <span class="text-xs text-slate-400 dark:text-slate-500 bg-white dark:bg-slate-900 px-1.5 py-0.5 rounded border border-slate-200 dark:border-slate-700 transition-opacity" :class="activeIndex === index ? 'opacity-100' : 'opacity-0 group-hover:opacity-100'">Ir para</span>
                 </button>
             </div>

            <!-- Search Results -->
            <div v-else class="py-2">
              <template v-for="(categoryItems, categoryName) in results" :key="categoryName">
                <div v-if="categoryItems.length > 0">
                    <div class="sticky top-0 z-10 bg-white/95 dark:bg-slate-900/95 backdrop-blur px-4 py-2 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider border-b border-slate-100 dark:border-slate-800 mb-1">
                        {{ getCategoryLabel(categoryName) }}
                    </div>
                    <div class="px-2">
                        <button
                            v-for="(item, index) in categoryItems"
                            :key="item.uniqueId"
                            @click="selectResult(item)"
                            class="w-full text-left px-3 py-2.5 mb-1 rounded-lg flex items-start gap-3 transition-colors group relative"
                            :class="{
                                'bg-blue-600 text-white shadow-md': isActive(item),
                                'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800': !isActive(item)
                            }"
                            :data-ativo="isActive(item) ? 'true' : null"
                            @mouseenter="setActive(item)"
                        >
                            <div
                                class="flex-shrink-0 w-8 h-8 rounded-md flex items-center justify-center shadow-sm transition-colors"
                                :class="{
                                    'bg-white/20 text-white': isActive(item),
                                    'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 group-hover:bg-white dark:group-hover:bg-slate-700': !isActive(item)
                                }"
                            >
                                <component :is="getIconComponent(item.icon)" class="w-4 h-4" />
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-sm font-semibold truncate" :class="isActive(item) ? 'text-white' : 'text-slate-900 dark:text-slate-100'">
                                    {{ item.title }}
                                </div>
                                <div class="text-xs truncate flex items-center gap-2" :class="isActive(item) ? 'text-blue-100' : 'text-slate-500 dark:text-slate-400'">
                                    <span>{{ item.subtitle }}</span>
                                    <span v-if="item.tag" class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-black/10 text-current">
                                        {{ item.tag }}
                                    </span>
                                </div>
                            </div>
                            <div v-if="isActive(item)" class="absolute right-3 top-1/2 -translate-y-1/2">
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                            </div>
                        </button>
                    </div>
                </div>
              </template>
            </div>
          </div>

          <!-- Footer Actions -->
          <div class="px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
            <!-- Mobile: simplified footer -->
            <div class="sm:hidden flex items-center gap-2">
              <span class="text-slate-400 dark:text-slate-500">Toque para selecionar</span>
            </div>
            <!-- Desktop: keyboard shortcuts -->
            <div class="hidden sm:flex items-center gap-4">
              <span class="flex items-center gap-1">
                <kbd class="font-sans px-1.5 py-0.5 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-md text-[10px]">↩</kbd>
                Selecionar
              </span>
              <span class="flex items-center gap-1">
                <kbd class="font-sans px-1.5 py-0.5 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-md text-[10px]">↑</kbd>
                <kbd class="font-sans px-1.5 py-0.5 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-md text-[10px]">↓</kbd>
                Navegar
              </span>
              <span class="flex items-center gap-1">
                <kbd class="font-sans px-1.5 py-0.5 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-md text-[10px]">ESC</kbd>
                Fechar
              </span>
            </div>
            <div>
              <span class="text-slate-400 dark:text-slate-600 text-[10px] sm:text-xs">Busca inteligente</span>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>

<script setup>
import {
  AcademicCapIcon,
  ArchiveBoxIcon,
  ArrowRightOnRectangleIcon,
  ArrowUpTrayIcon,
  BeakerIcon,
  BoltIcon,
  BookOpenIcon,
  BuildingLibraryIcon,
  BuildingOfficeIcon,
  ChartBarIcon,
  ClipboardDocumentCheckIcon,
  ClockIcon,
  CloudIcon,
  CodeBracketIcon,
  Cog6ToothIcon,
  CommandLineIcon,
  ComputerDesktopIcon,
  CubeIcon,
  DocumentTextIcon,
  GlobeAmericasIcon,
  HeartIcon,
  HomeIcon,
  KeyIcon,
  MapIcon,
  MegaphoneIcon,
  ScaleIcon,
  ShieldCheckIcon,
  TrophyIcon,
  TruckIcon,
  UserIcon
} from '@heroicons/vue/24/outline';
import { router } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { route } from 'ziggy-js';
import { useAcessoMenu } from '@/Composables/navegacao/useAcessoMenu';
import { rotaOu, useCatalogoNavegacao } from '@/Composables/navegacao/useCatalogoNavegacao';

const props = defineProps({
  isOpen: Boolean,
});

const emit = defineEmits(['close']);

// Indice de navegacao: o mesmo menu lateral, com a mesma regra de quem ve o que.
const catalogo = useCatalogoNavegacao();
const acesso = useAcessoMenu();

const query = ref('');
const searchInput = ref(null);
const areaResultados = ref(null);
const results = ref({});
const isLoading = ref(false);
const activeIndex = ref(0);
let searchTimeout = null;

// Mapa de ícones
const iconMap = {
    document: DocumentTextIcon,
    checkbadge: ClipboardDocumentCheckIcon,
    user: UserIcon,
    dashboard: HomeIcon,
    scale: ScaleIcon,
    heart: HeartIcon,
    building: BuildingOfficeIcon,
    library: BuildingLibraryIcon,
    academic: AcademicCapIcon,
    book: BookOpenIcon,
    cloud: CloudIcon,
    shield: ShieldCheckIcon,
    settings: Cog6ToothIcon,
    logout: ArrowRightOnRectangleIcon,
    bolt: BoltIcon,
    megaphone: MegaphoneIcon,
    clock: ClockIcon,
    chart: ChartBarIcon,
    archive: ArchiveBoxIcon,
    map: MapIcon,
    upload: ArrowUpTrayIcon,
    water: BeakerIcon,
    cube: CubeIcon,
    truck: TruckIcon,
    trophy: TrophyIcon,
    globe: GlobeAmericasIcon,
    desktop: ComputerDesktopIcon,
    key: KeyIcon,
    code: CodeBracketIcon,
    default: CommandLineIcon
};

const getIconComponent = (name) => {
    return iconMap[name] || iconMap.default;
};

// Grupos de submenu viram etiqueta: separa "Movimentações" do Estoque das do
// Inventário e da Ajuda Humanitária.
const GRUPOS_COM_ETIQUETA = ['Ajuda Humanitária', 'Capacitações', 'Demandas', 'Estoque', 'Inventário', 'TDAP'];

const categoriaDoGrupo = (grupo) => {
    if (grupo === 'Ações') return 'actions';
    if (grupo === 'Administração' || grupo === 'Integrações') return 'admin';
    return 'navigation';
};

/** Item do catalogo no formato de linha da busca (o mesmo das linhas do servidor). */
const linhaDoCatalogo = (item) => ({
    id: item.id,
    uniqueId: item.uniqueId,
    title: item.titulo,
    subtitle: item.subtitulo,
    url: item.url,
    method: item.metodo,
    icon: item.icone,
    category: categoriaDoGrupo(item.grupo),
    tag: GRUPOS_COM_ETIQUETA.includes(item.grupo) ? item.grupo : null,
});

// Sugestoes rapidas: so o que a pessoa enxerga no menu.
const quickActions = computed(() => catalogo.sugestoes.value.map(linhaDoCatalogo));

const flattenedResults = computed(() => {
    // If empty query, return quick actions
    if (query.value.length < 2) return quickActions.value;

    let flat = [];
    const priorityOrder = ['actions', 'navigation', 'admin', 'db_results'];

    priorityOrder.forEach(cat => {
        if (results.value[cat]) {
            flat = [...flat, ...results.value[cat]];
        }
    });
    return flat;
});

const hasResults = computed(() => flattenedResults.value.length > 0);

watch(() => props.isOpen, (val) => {
  if (val) {
    query.value = '';
    results.value = {};
    activeIndex.value = 0;
    nextTick(() => {
      searchInput.value?.focus();
    });
  }
});

/**
 * Atalhos pelo formato do que foi digitado: numero, "RAT 123", "DEM 45",
 * decreto (MG-F-...) e protocolo do PAE (DD.MM...). So aparecem para quem
 * enxerga o modulo, e a URL leva o id como parametro da rota: sem ele o Ziggy
 * lanca erro e a busca inteira travava no carregando.
 */
const atalhosDoTermo = (termo) => {
  const q = termo.toLowerCase();
  const atalhos = [];
  const podeRat = acesso.canSeeRat.value && route().has('rat.show');
  const podeDemanda = acesso.canSeeDemandasIndex.value && route().has('demandas.show');

  const numero = q.match(/^(\d+)$/);
  const rat = q.match(/^rat[\s-]?(\d+)$/i);
  const demanda = q.match(/^dem[\s-]?(\d+)$/i);

  if (numero) {
      const id = numero[1];
      if (podeRat) {
          atalhos.push({ id: `goto_rat_${id}`, title: `Abrir RAT #${id}`, subtitle: 'Navegação direta pelo número', url: route('rat.show', id), icon: 'bolt', category: 'actions', tag: 'Ir para' });
      }
      if (podeDemanda) {
          atalhos.push({ id: `goto_dem_${id}`, title: `Abrir Demanda #${id}`, subtitle: 'Navegação direta pelo número', url: route('demandas.show', id), icon: 'bolt', category: 'actions', tag: 'Ir para' });
      }
  }

  if (rat && podeRat) {
      const id = rat[1];
      atalhos.push({ id: `goto_rat_specific_${id}`, title: `Acessar RAT #${id}`, subtitle: 'Ir para o Relatório de Atendimento Técnico', url: route('rat.show', id), icon: 'document', category: 'actions', tag: 'RAT' });
  }

  if (demanda && podeDemanda) {
      const id = demanda[1];
      atalhos.push({ id: `goto_dem_specific_${id}`, title: `Acessar Demanda #${id}`, subtitle: 'Ir para o chamado', url: route('demandas.show', id), icon: 'checkbadge', category: 'actions', tag: 'Demanda' });
  }

  // Formato de decreto: MG-F-XX-XXXXX ou parecido
  const decreto = q.match(/^(mg|rs|sp|rj|pr|sc|ba|es|go|mt|ms|pe|ce|ma|al|rn|pb|pi|am|pa|ap|ro|rr|ac|to|df)[-\s]?(f|s|e|d)[-\s]?(\d+)/i);
  const urlDecretacoes = rotaOu('decretacoes.index');
  if (decreto && q.length >= 4 && acesso.canSeeDecretacoes.value && urlDecretacoes) {
      atalhos.push({ id: `goto_decreto_search_${q}`, title: `Buscar decreto "${termo.toUpperCase()}"`, subtitle: 'Pesquisar em Decretações', url: `${urlDecretacoes}?search=${encodeURIComponent(termo)}`, icon: 'scale', category: 'actions', tag: 'Decreto' });
  }

  // Formato de protocolo do PAE: DD.MM.AAAA ou parcial com pontos
  const urlPae = rotaOu('pae.protocolos.index');
  if (/^\d{2}\.\d{2}/.test(q) && acesso.canSeePae.value && urlPae) {
      atalhos.push({ id: `goto_pae_search_${q}`, title: `Buscar PAE "${termo}"`, subtitle: 'Pesquisar em Protocolos PAE', url: `${urlPae}?search=${encodeURIComponent(termo)}`, icon: 'document', category: 'actions', tag: 'PAE' });
  }

  return atalhos.map((a) => ({ ...a, uniqueId: a.id }));
};

const handleInput = () => {
  clearTimeout(searchTimeout);
  isLoading.value = true;
  activeIndex.value = 0;

  if (query.value.length < 2) {
    results.value = {};
    isLoading.value = false;
    return;
  }

  // 1. Busca local, instantanea: atalhos pelo formato e o indice do menu.
  const termo = query.value.trim();
  const locais = catalogo.buscar(termo).map(linhaDoCatalogo);

  results.value = {
      actions: [...atalhosDoTermo(termo), ...locais.filter(i => i.category === 'actions')],
      navigation: locais.filter(i => i.category === 'navigation'),
      admin: locais.filter(i => i.category === 'admin'),
  };

  // 2. Busca no servidor (com espera de 300 ms entre teclas)
  const termoEnviado = query.value;
  searchTimeout = setTimeout(async () => {
    try {
      const response = await window.axios.get(route('global.search'), {
        params: { q: termoEnviado },
        timeout: 8000,
      });
      // Resposta de um termo que ja foi trocado chega atrasada: descartar.
      if (termoEnviado !== query.value) return;

      const r = response.data.results ?? {};

      // Achata QUALQUER grupo que o backend devolver, em vez de nomear as
      // fontes uma a uma. Nomeando, toda fonte nova era descartada aqui em
      // silencio -- sem erro, sem log, so ausencia de resultado -- e o backend
      // parecia culpado. Agora acrescentar fonte e mudanca so no servidor.
      //
      // O id de cada linha e o id da tabela da fonte: RAT 5 e Demanda 5 tem o
      // mesmo id. A chave unica junta a fonte, senao os dois acendiam juntos
      // e o Enter abria o errado.
      const dbResults = Object.entries(r).flatMap(([fonte, linhas]) =>
          (linhas ?? []).map((linha) => ({ ...linha, uniqueId: `${fonte}:${linha.id}` })),
      );
      results.value = { ...results.value, db_results: dbResults };
    } catch (error) {
      // Falha silenciosa — resultados locais continuam visíveis
    } finally {
      if (termoEnviado === query.value) isLoading.value = false;
    }
  }, 300);
};

const navigateResults = (direction) => {
  const total = flattenedResults.value.length;
  if (total === 0) return;

  activeIndex.value = (activeIndex.value + direction + total) % total;
  scrollToActive();
};

const isActive = (item) => {
    if (flattenedResults.value.length === 0) return false;
    const activeItem = flattenedResults.value[activeIndex.value];
    return activeItem && activeItem.uniqueId === item.uniqueId;
};

const setActive = (item) => {
    const index = flattenedResults.value.findIndex(i => i.uniqueId === item.uniqueId);
    if (index !== -1) activeIndex.value = index;
};

// Procura so dentro da caixa: a busca pela classe na pagina inteira achava
// botoes azuis da tela de tras e rolava a pagina em vez da lista.
const scrollToActive = () => {
  nextTick(() => {
    areaResultados.value?.querySelector('[data-ativo="true"]')?.scrollIntoView({ block: 'nearest' });
  });
};

const selectResult = (item = null) => {
  const target = item || flattenedResults.value[activeIndex.value];
  if (!target) return;

  if (target.url) {
      if (target.method === 'post') {
          router.post(target.url);
      } else if (target.url.startsWith('http')) {
        window.location.href = target.url;
      } else {
        router.visit(target.url);
      }
    close();
  }
};

const close = () => {
  emit('close');
};

const getCategoryLabel = (cat) => {
     const labels = {
        actions: 'Ações',
        navigation: 'Navegação',
        admin: 'Administração',
        db_results: 'Registros do Sistema'
    };
    return labels[cat] || cat;
};
</script>

<style scoped>
.scrollbar-thin::-webkit-scrollbar {
  width: 6px;
}
.scrollbar-thin::-webkit-scrollbar-track {
  background: transparent;
}
.scrollbar-thin::-webkit-scrollbar-thumb {
  background-color: rgba(156, 163, 175, 0.3);
  border-radius: 20px;
}
</style>
