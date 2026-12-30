<template>
  <Head title="TDAP - Prestadores" />

  <div class="w-full space-y-6 pb-8">
    <TdapPageHeader
      title="Prestadores TDAP"
      description="Empresas contratadas para transporte de água potável"
      :icon="BuildingIcon"
    >
      <template #actions>
        <ActionButton
          action="export"
          :allowed="true"
          variant="success"
          label="Exportar"
          @click="openExportModal"
        />
        <ActionButton
          action="create"
          module="tdap"
          resource="prestadores"
          label="Novo Prestador"
          :allowed="canCreate"
          @click="router.visit(route('tdap.prestadores.create'))"
        />
      </template>
    </TdapPageHeader>

    <!-- Mesmos StatCards das demais abas do TDAP; o clique filtra pelo status. -->
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-[repeat(auto-fit,minmax(13rem,1fr))]">
      <StatCard title="Total" :value="estatisticas.total ?? 0" :icon="BuildingIcon" variant="info"
        clickable @click="filtrarStatus('')" />
      <StatCard title="Ativos" :value="estatisticas.ativos ?? 0" :icon="CheckCircleIcon" variant="success"
        clickable @click="filtrarStatus('1')" />
      <StatCard title="Inativos" :value="estatisticas.inativos ?? 0" :icon="ExclamationTriangleIcon" variant="warning"
        clickable @click="filtrarStatus('0')" />
    </div>

    <TdapPrestadoresFiltersSection
      v-model:filters="activeFilters"
      :ufs="ufs"
      @apply="aplicarFiltros"
      @clear="limparFiltros"
    />

    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm dark:border-slate-700/50 dark:bg-slate-900/60">
      <div class="border-b border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-700/50 dark:bg-slate-800/70">
        <div class="flex items-center justify-between gap-3">
          <div class="min-w-0">
            <h3 class="truncate text-sm font-semibold text-slate-900 sm:text-base dark:text-slate-100">Prestadores</h3>
            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Cadastro e situação das empresas contratadas</p>
          </div>
          <span class="rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 dark:border-blue-500/25 dark:bg-blue-500/15 dark:text-blue-300">
            {{ prestadores.meta?.total ?? prestadores.data.length }}
          </span>
        </div>
      </div>

      <div class="overflow-x-auto">
        <ResponsiveTable
      :items="prestadores.data"
      :mobile-fields="CAMPOS_MOBILE"
      :get-item-title="(prestador) => prestador.nome"
      :get-item-subtitle="(prestador) => prestador.cnpj_formatado"
      empty-message="Nenhum prestador encontrado"
    >
      <template #table>
        <table class="w-full text-sm">
                  <thead class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                    <tr>
                      <th class="px-4 py-3 text-xs font-semibold text-slate-700 dark:text-slate-200 uppercase tracking-wider text-left">CNPJ</th>
                      <th class="px-4 py-3 text-xs font-semibold text-slate-700 dark:text-slate-200 uppercase tracking-wider text-left">Razão Social</th>
                      <th class="px-4 py-3 text-xs font-semibold text-slate-700 dark:text-slate-200 uppercase tracking-wider text-left">Cidade/UF</th>
                      <th class="px-4 py-3 text-xs font-semibold text-slate-700 dark:text-slate-200 uppercase tracking-wider text-left">Caminhões</th>
                      <th class="px-4 py-3 text-xs font-semibold text-slate-700 dark:text-slate-200 uppercase tracking-wider text-left">Status</th>
                      <th class="w-28 px-4 py-3 text-right">Ações</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    <tr
                      v-for="prestador in prestadores.data"
                      :key="prestador.id"
                      class="transition hover:bg-slate-50 dark:hover:bg-slate-800/60"
                    >
                      <td class="whitespace-nowrap px-4 py-4 text-slate-700 dark:text-slate-300">
                        {{ prestador.cnpj_formatado }}
                      </td>
                      <td class="px-4 py-4">
                        <Link
                          :href="route('tdap.prestadores.show', prestador.id)"
                          class="font-semibold text-slate-900 transition hover:text-blue-600 dark:text-slate-100"
                        >
                          {{ prestador.nome }}
                        </Link>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                          {{ prestador.email }}<span v-if="prestador.tel1_formatado"> · {{ prestador.tel1_formatado }}</span>
                        </p>
                      </td>
                      <td class="whitespace-nowrap px-4 py-4 text-slate-600 dark:text-slate-300">
                        <span v-if="prestador.cidade || prestador.uf">
                          {{ prestador.cidade }}<span v-if="prestador.uf">/{{ prestador.uf }}</span>
                        </span>
                        <span v-else class="text-slate-400">-</span>
                      </td>
                      <td class="whitespace-nowrap px-4 py-4 font-semibold text-slate-700 dark:text-slate-300">
                        {{ prestador.caminhoes_count }}
                      </td>
                      <td class="whitespace-nowrap px-4 py-4">
                        <TdapStatusBadge :active="prestador.ativo" />
                      </td>
                      <td class="px-4 py-4">
                        <div class="flex items-center justify-end gap-1">
                          <ActionButton
                            action="view"
                            module="tdap"
                            resource="prestadores"
                            :allowed="true"
                            :show-label="false"
                            size="sm"
                            tooltip-text="Visualizar prestador"
                            @click="router.visit(route('tdap.prestadores.show', prestador.id))"
                          />
                          <ActionButton
                            action="edit"
                            module="tdap"
                            resource="prestadores"
                            :allowed="canEdit"
                            :show-label="false"
                            size="sm"
                            tooltip-text="Editar prestador"
                            @click="router.visit(route('tdap.prestadores.edit', prestador.id))"
                          />
                          <!-- `canDelete` chegava como prop e nunca era usado: nao havia
                               como excluir pela grade. Caminhao vinculado bloqueia
                               (guard real no PrestadorService). -->
                          <ActionButton
                            action="delete"
                            module="tdap"
                            resource="prestadores"
                            :allowed="canDelete && prestador.caminhoes_count === 0"
                            :show-label="false"
                            size="sm"
                            :tooltip-text="prestador.caminhoes_count > 0
                              ? 'Remova os caminhões vinculados antes de excluir'
                              : 'Excluir prestador'"
                            @click="excluir(prestador)"
                          />
                        </div>
                      </td>
                    </tr>
        
                    <tr v-if="prestadores.data.length === 0">
                      <td colspan="6" class="px-4 py-10 text-center">
                        <BuildingIcon class="mx-auto h-12 w-12 text-slate-400" />
                        <p class="mt-3 text-sm font-semibold text-slate-900 dark:text-slate-100">Nenhum prestador encontrado</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajuste os filtros ou cadastre um novo prestador.</p>
                      </td>
                    </tr>
                  </tbody>
                </table>
      </template>

      <template #mobile-c2="{ item: prestador }">
        <span v-if="prestador.cidade || prestador.uf">
        {{ prestador.cidade }}<span v-if="prestador.uf">/{{ prestador.uf }}</span>
        </span>
        <span v-else class="text-slate-400">-</span>
      </template>

      <template #mobile-c3="{ item: prestador }">
        {{ prestador.caminhoes_count }}
      </template>

      <template #mobile-c4="{ item: prestador }">
        <TdapStatusBadge :active="prestador.ativo" />
      </template>

      <template #mobile-actions="{ item: prestador }">
        <div class="flex flex-wrap items-center justify-end gap-1">
        <ActionButton
        action="view"
        module="tdap"
        resource="prestadores"
        :allowed="true"
        :show-label="false"
        size="sm"
        tooltip-text="Visualizar prestador"
        @click="router.visit(route('tdap.prestadores.show', prestador.id))"
        />
        <ActionButton
        action="edit"
        module="tdap"
        resource="prestadores"
        :allowed="canEdit"
        :show-label="false"
        size="sm"
        tooltip-text="Editar prestador"
        @click="router.visit(route('tdap.prestadores.edit', prestador.id))"
        />
        <!-- `canDelete` chegava como prop e nunca era usado: nao havia
        como excluir pela grade. Caminhao vinculado bloqueia
        (guard real no PrestadorService). -->
        <ActionButton
        action="delete"
        module="tdap"
        resource="prestadores"
        :allowed="canDelete && prestador.caminhoes_count === 0"
        :show-label="false"
        size="sm"
        :tooltip-text="prestador.caminhoes_count > 0
        ? 'Remova os caminhões vinculados antes de excluir'
        : 'Excluir prestador'"
        @click="excluir(prestador)"
        />
        </div>
      </template>
    </ResponsiveTable>
      </div>

    </div>

      <Pagination :pagination="prestadores.meta" @page-change="irParaPagina" />

    <ExportCsvModal
      :show="showExportModal"
      module-name="Prestadores"
      @close="closeExportModal"
      @export="onExport"
    />
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import ActionButton from '@/Components/Atoms/Button/ActionButton.vue';
import TdapStatusBadge from '@/Components/Atoms/Tdap/TdapStatusBadge.vue';
import StatCard from '@/Components/Molecules/Statistics/StatCard.vue';
import CheckCircleIcon from '@/Components/Icons/CheckCircleIcon.vue';
import ExclamationTriangleIcon from '@/Components/Icons/ExclamationTriangleIcon.vue';
import BuildingIcon from '@/Components/Icons/BuildingIcon.vue';
import DownloadIcon from '@/Components/Icons/DownloadIcon.vue';
import ExportCsvModal from '@/Components/Organisms/ExportCsvModal.vue';
import { useExport } from '@/Composables/data/useExport';
import TdapPageHeader from '@/Components/Organisms/Tdap/Header/TdapPageHeader.vue';
import TdapPrestadoresFiltersSection from '@/Components/Organisms/Tdap/TdapPrestadoresFiltersSection.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  prestadores:  { type: Object, default: () => ({ data: [], meta: {} }) },
  estatisticas: { type: Object, default: () => ({ total: 0, ativos: 0, inativos: 0 }) },
  filtros:      { type: Object, default: () => ({}) },
  ufs:          { type: Array,  default: () => [] },
  canCreate:    { type: Boolean, default: false },
  canEdit:      { type: Boolean, default: false },
  canDelete:    { type: Boolean, default: false },
});

const FILTROS_VAZIOS = { search: '', ativo: '', uf: '' };

const activeFilters = ref({ ...FILTROS_VAZIOS, ...props.filtros });

/**
 * Query string a partir dos filtros: chave vazia sai fora para a URL nao
 * carregar `?ativo=&uf=`, que a listagem trataria como filtro presente.
 */
function queryDeFiltros(filters) {
  return {
    search: filters.search || undefined,
    ativo:  filters.ativo !== '' && filters.ativo !== null && filters.ativo !== undefined ? filters.ativo : undefined,
    uf:     filters.uf || undefined,
  };
}

function aplicarFiltros(filters = activeFilters.value) {
  router.get(route('tdap.prestadores.index'), queryDeFiltros(filters), { preserveState: true, replace: true });
}

function filtrarStatus(ativo) {
  activeFilters.value = { ...activeFilters.value, ativo };
  aplicarFiltros();
}

function limparFiltros() {
  // Reatribuir `{}` deixava o objeto sem as chaves e o FilterSection perdia a
  // referencia dos campos; o certo e voltar aos valores vazios conhecidos.
  activeFilters.value = { ...FILTROS_VAZIOS };
  router.get(route('tdap.prestadores.index'), {}, { preserveState: true, replace: true });
}

// Exportacao CSV (mesmo padrao dos outros modulos)
const { showExportModal, openExportModal, closeExportModal, handleExport } = useExport('tdap.prestadores.export');

function onExport(params) {
  handleExport(params, queryDeFiltros(activeFilters.value));
}

function irParaPagina(page) {
  router.get(
    route('tdap.prestadores.index'),
    { ...queryDeFiltros(activeFilters.value), page },
    { preserveState: true, replace: true },
  );
}

function excluir(prestador) {
  if (prestador.caminhoes_count > 0) return;
  if (!confirm(`Excluir o prestador ${prestador.nome}? Esta ação não pode ser desfeita.`)) return;

  router.delete(route('tdap.prestadores.destroy', prestador.id), { preserveScroll: true });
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
  { key: 'c2', label: 'Cidade/UF' },
  { key: 'c3', label: 'Caminhões' },
  { key: 'c4', label: 'Status' },
];
</script>
