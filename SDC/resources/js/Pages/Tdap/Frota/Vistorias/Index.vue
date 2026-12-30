<template>
  <Head title="TDAP — Histórico de vistorias" />
  <div class="w-full space-y-6 pb-8">
    <PageHeader variant="gradient"
      title="Histórico de vistorias"
      description="Uma linha por inspeção. A situação atual de cada veículo está em Frota e Vistorias."
      :icon="TruckIcon"
      :icon-image="moduleIcon('tdap')"
      :espaco-inferior="false"
    >
      <template #actions>
        <ActionButton action="view" :allowed="true" variant="secondary" label="Frota e Vistorias" @click="router.visit(route('tdap.frota.index'))" />
        <ActionButton action="export" :allowed="true" variant="success" label="Exportar" @click="openExportModal" />
        <Button
          v-if="canCadastrarCaminhaoNovo"
          variant="primary"
          size="md"
          :icon="PlusIcon"
          icon-position="left"
          @click="router.visit(route('tdap.frota.vistorias.nova'))"
        >
          <span>Nova Vistoria</span>
        </Button>
      </template>
    </PageHeader>

    <div class="grid grid-cols-2 gap-4 sm:grid-cols-[repeat(auto-fit,minmax(13rem,1fr))]">
      <StatCard title="Total" :value="estatisticas.total ?? 0" :icon="ClipboardDocumentListIcon" variant="info"
        clickable @click="filtrarRapido({})" />
      <StatCard title="Aprovadas" :value="estatisticas.aprovadas ?? 0" :icon="CheckBadgeIcon" variant="success"
        clickable @click="filtrarRapido({ parecer: 'aprovada' })" />
      <StatCard title="Vigentes" :value="estatisticas.vigentes ?? 0" :icon="ClockIcon" variant="info"
        clickable @click="filtrarRapido({ vigente: true })" />
      <StatCard title="Expiradas" :value="estatisticas.expiradas ?? 0" :icon="ExclamationTriangleIcon" variant="warning" />
      <StatCard title="Reprovadas" :value="estatisticas.reprovadas ?? 0" :icon="ExclamationIcon" variant="danger"
        clickable @click="filtrarRapido({ parecer: 'reprovada' })" />
    </div>

    <FilterSection title="Filtros de Pesquisa" :columns="3" :default-collapsed="true">
      <FilterField
        label="Buscar"
        type="text"
        :model-value="filtroSearch"
        placeholder="Vistoriador, edital, ficha ou lacre"
        @update:model-value="filtroSearch = $event"
      />
      <FilterField
        label="Caminhão"
        type="select"
        :model-value="filtroCaminhao"
        :options="caminhaoOptions"
        @update:model-value="filtroCaminhao = $event"
      />
      <FilterField
        label="Parecer"
        type="select"
        :model-value="filtroParecer"
        :options="parecerOptions"
        @update:model-value="filtroParecer = $event"
      />
      <div class="flex items-end pb-2">
        <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
          <input type="checkbox" v-model="filtroVigente" @change="aplicarFiltros" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
          Apenas vigentes
        </label>
      </div>
      <div class="md:col-span-2 lg:col-span-3 flex justify-end items-end pt-1">
        <FilterActions @search="aplicarFiltros" @clear="limparFiltros" />
      </div>
    </FilterSection>

    <div class="bg-white dark:bg-slate-900/40 rounded-xl border border-slate-200 dark:border-slate-700/40 overflow-hidden">
      <ResponsiveTable
        class="md:overflow-x-auto"
      :items="vistorias.data"
      :mobile-fields="CAMPOS_MOBILE"
      :get-item-title="(v) => fmtDate(v.data)"
      empty-message="Nenhuma vistoria encontrada"
    >
      <template #table>
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                  <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Data</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Caminhão</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Vistoriador</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Ficha</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Lacre</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Parecer</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Vigência</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Ações</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                  <tr v-for="v in vistorias.data" :key="v.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/30">
                    <td class="px-4 py-3">{{ fmtDate(v.data) }}</td>
                    <td class="px-4 py-3">
                      <Link :href="route('tdap.frota.vistorias.show', v.id)" class="font-semibold text-blue-600 hover:text-blue-800">{{ v.caminhao_placa }}</Link>
                      <p v-if="v.caminhao_modelo" class="text-xs text-slate-500">{{ v.caminhao_modelo }}</p>
                    </td>
                    <td class="px-4 py-3">
                      <p>{{ v.nome }}</p>
                      <p v-if="v.prestador_nome" class="text-xs text-slate-500">{{ v.prestador_nome }}</p>
                    </td>
                    <td class="px-4 py-3 text-xs">{{ v.ficha || '—' }}</td>
                    <td class="px-4 py-3 text-xs">{{ v.lacre || '—' }}</td>
                    <td class="px-4 py-3">
                      <span :class="v.parecer === 'aprovada' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'
                        : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300'"
                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium">
                        {{ v.parecer_label }}
                      </span>
                    </td>
                    <td class="px-4 py-3">
                      <span v-if="v.esta_vigente" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300">
                        <span class="w-1.5 h-1.5 rounded-full mr-1.5 bg-blue-500"></span>
                        Vigente
                      </span>
                      <span v-else class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                        Expirada
                      </span>
                    </td>
                    <td class="px-4 py-3">
                      <div class="flex items-center justify-end gap-1">
                        <!-- Sem `:allowed`: com module+resource declarados, quem
                             decide e `tdap.vistorias.view`. Um `:allowed="true"`
                             aqui e ignorado, e so faz parecer que ha um gate. -->
                        <ActionButton
                          action="view"
                          module="tdap"
                          resource="vistorias"
                          :show-label="false"
                          size="sm"
                          tooltip-text="Visualizar vistoria"
                          @click="router.visit(route('tdap.frota.vistorias.show', v.id))"
                        />
                        <ActionButton
                          action="edit"
                          module="tdap"
                          resource="vistorias"
                          :allowed="canEdit"
                          :show-label="false"
                          size="sm"
                          tooltip-text="Editar vistoria"
                          @click="router.visit(route('tdap.frota.vistorias.edit', v.id))"
                        />
                      </div>
                    </td>
                  </tr>
                  <tr v-if="vistorias.data.length === 0">
                    <td colspan="8" class="px-4 py-12 text-center text-slate-400">Nenhuma vistoria cadastrada.</td>
                  </tr>
                </tbody>
              </table>
      </template>

      <template #mobile-c1="{ item: v }">
        <Link :href="route('tdap.frota.vistorias.show', v.id)" class="font-semibold text-blue-600 hover:text-blue-800">{{ v.caminhao_placa }}</Link>
        <p v-if="v.caminhao_modelo" class="text-xs text-slate-500">{{ v.caminhao_modelo }}</p>
      </template>

      <template #mobile-c2="{ item: v }">
        <p>{{ v.nome }}</p>
        <p v-if="v.prestador_nome" class="text-xs text-slate-500">{{ v.prestador_nome }}</p>
      </template>

      <template #mobile-c5="{ item: v }">
        <span :class="v.parecer === 'aprovada' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'
        : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300'"
        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium">
        {{ v.parecer_label }}
        </span>
      </template>

      <template #mobile-c6="{ item: v }">
        <span v-if="v.esta_vigente" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300">
        <span class="w-1.5 h-1.5 rounded-full mr-1.5 bg-blue-500"></span>
        Vigente
        </span>
        <span v-else class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
        Expirada
        </span>
      </template>

      <template #mobile-actions="{ item: v }">
        <div class="flex flex-wrap items-center justify-end gap-1">
        <ActionButton
        action="view"
        module="tdap"
        resource="vistorias"
        :show-label="false"
        size="sm"
        tooltip-text="Visualizar vistoria"
        @click="router.visit(route('tdap.frota.vistorias.show', v.id))"
        />
        <ActionButton
        action="edit"
        module="tdap"
        resource="vistorias"
        :allowed="canEdit"
        :show-label="false"
        size="sm"
        tooltip-text="Editar vistoria"
        @click="router.visit(route('tdap.frota.vistorias.edit', v.id))"
        />
        </div>
      </template>
    </ResponsiveTable>

    </div>

      <Pagination :pagination="vistorias.meta" @page-change="irParaPagina" />

    <ExportCsvModal
      :show="showExportModal"
      module-name="Vistorias"
      @close="closeExportModal"
      @export="onExport"
    />

  </div>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import ActionButton from '@/Components/Atoms/Button/ActionButton.vue';
import ExportCsvModal from '@/Components/Organisms/ExportCsvModal.vue';
import { useExport } from '@/Composables/data/useExport';
import DownloadIcon from '@/Components/Icons/DownloadIcon.vue';
import FilterSection from '@/Components/Molecules/Filter/FilterSection.vue';
import FilterField from '@/Components/Molecules/Filter/FilterField.vue';
import FilterActions from '@/Components/Molecules/Filter/FilterActions.vue';
import TruckIcon from '@/Components/Icons/TruckIcon.vue';
import PlusIcon from '@/Components/Icons/PlusIcon.vue';
import { computed } from 'vue';
import CheckBadgeIcon from '@/Components/Icons/CheckBadgeIcon.vue';
import ClipboardDocumentListIcon from '@/Components/Icons/ClipboardDocumentListIcon.vue';
import ClockIcon from '@/Components/Icons/ClockIcon.vue';
import ExclamationIcon from '@/Components/Icons/ExclamationIcon.vue';
import ExclamationTriangleIcon from '@/Components/Icons/ExclamationTriangleIcon.vue';
import StatCard from '@/Components/Molecules/Statistics/StatCard.vue';
import { moduleIcon } from '@/Support/moduleIcons';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';
import { formatarDia } from '@/Support/dataLocal';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  vistorias:    { type: Object, default: () => ({ data: [], meta: {} }) },
  estatisticas: { type: Object, default: () => ({ total:0,aprovadas:0,reprovadas:0,vigentes:0,expiradas:0 }) },
  caminhoes:    { type: Array, default: () => [] },
  pareceres:    { type: Array, default: () => [] },
  filtros:      { type: Object, default: () => ({}) },
  canEdit:      { type: Boolean, default: false },
  canDelete:    { type: Boolean, default: false },
  canCadastrarCaminhaoNovo: { type: Boolean, default: false },
});

const filtroSearch   = ref(props.filtros.search ?? '');
const filtroCaminhao = ref(props.filtros.placa_id ?? '');
const filtroParecer  = ref(props.filtros.parecer ?? '');
const filtroVigente  = ref(Boolean(props.filtros.vigente));

const caminhaoOptions = computed(() => [
  { value: '', label: 'Todos os caminhões' },
  ...props.caminhoes.map(c => ({ value: c.id, label: c.placa })),
]);
const parecerOptions = computed(() => [
  { value: '', label: 'Todos os pareceres' },
  ...props.pareceres.map(p => ({ value: p.value, label: p.label })),
]);

function limparFiltros() {
  filtroSearch.value = '';
  filtroCaminhao.value = '';
  filtroParecer.value = '';
  filtroVigente.value = false;
  router.get(route('tdap.frota.vistorias.index'), {}, { preserveState: false });
}

// Fonte unica dos parametros: busca, cards, paginacao e export usam este objeto.
function queryFiltros() {
  return {
    search:   filtroSearch.value || undefined,
    placa_id: filtroCaminhao.value || undefined,
    parecer:  filtroParecer.value || undefined,
    vigente:  filtroVigente.value ? 1 : undefined,
  };
}

function aplicarFiltros() {
  router.get(route('tdap.frota.vistorias.index'), queryFiltros(), { preserveState: true, replace: true });
}

// Cards de estatistica como filtros rapidos: objeto vazio limpa parecer/vigente (Total),
// preservando os demais filtros (busca e caminhao), como no padrao PMDA.
function filtrarRapido({ parecer = '', vigente = false } = {}) {
  filtroParecer.value = parecer;
  filtroVigente.value = vigente;
  aplicarFiltros();
}

// Exportacao CSV (mesmo padrao dos outros modulos)
const { showExportModal, openExportModal, closeExportModal, handleExport } = useExport('tdap.frota.vistorias.export');

function onExport(params) {
  handleExport(params, queryFiltros());
}

function fmtDate(d) {
  return formatarDia(d) || '—';
}

// Pagina mantendo os filtros da tela (os refs, nao o snapshot de props: o
// usuario podia trocar um filtro, paginar e voltar ao recorte antigo).
function irParaPagina(page) {
  router.get(route('tdap.frota.vistorias.index'), { ...queryFiltros(), page }, { preserveState: true, replace: true });
}

/**
 * Campos do card no mobile (regra 9 de responsividade).
 *
 * Sao os que IDENTIFICAM o registro, nao todos: card com oito linhas nao e
 * melhor que tabela rolando de lado. Cada um reusa o markup da celula
 * original pelo slot `#mobile-<key>`, entao badge e formatacao continuam
 * identicos aos da tabela.
 */
const CAMPOS_MOBILE = [
  { key: 'c1', label: 'Caminhão' },
  { key: 'c2', label: 'Vistoriador' },
  { key: 'c5', label: 'Parecer' },
  { key: 'c6', label: 'Vigência' },
];
</script>
