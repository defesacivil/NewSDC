<template>
  <Head title="TDAP — Histórico" />
  <div class="w-full space-y-6 pb-8">
    <TdapPageHeader
      title="Histórico TDAP"
      description="Auditoria cronológica de eventos de negócio"
      :icon="ClockIcon"
    >
      <template #actions>
        <ActionButton
          action="export"
          :allowed="true"
          variant="success"
          label="Exportar"
          @click="openExportModal"
        />
      </template>
    </TdapPageHeader>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="bg-white dark:bg-slate-900/40 rounded-xl p-4 border border-slate-200 dark:border-slate-700/40">
        <p class="text-sm text-slate-500">Total de eventos</p>
        <p class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ estatisticas.total }}</p>
      </div>
      <div class="bg-white dark:bg-slate-900/40 rounded-xl p-4 border border-slate-200 dark:border-slate-700/40">
        <p class="text-sm text-slate-500">Este mês</p>
        <p class="text-2xl font-bold text-blue-600">{{ estatisticas.mes_atual }}</p>
      </div>
      <div class="bg-white dark:bg-slate-900/40 rounded-xl p-4 border border-slate-200 dark:border-slate-700/40">
        <p class="text-sm text-slate-500">Cronogramas envolvidos</p>
        <p class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ estatisticas.cronogramas_envolvidos }}</p>
      </div>
    </div>

    <div class="bg-white dark:bg-slate-900/40 rounded-xl p-4 border border-slate-200 dark:border-slate-700/40">
      <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <select v-model="filtroEntityType" class="border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm" @change="aplicarFiltros">
          <option value="">Tipo de entidade</option>
          <option value="cronograma">Cronograma</option>
          <option value="viagem">Viagem</option>
          <option value="vistoria">Vistoria</option>
          <option value="crono_caminhao">Caminhão alocado</option>
          <option value="prestador">Prestador</option>
          <option value="caminhao">Caminhão</option>
          <option value="ata">Ata</option>
          <option value="lote">Lote</option>
        </select>
        <select v-model="filtroTipo" class="border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm md:col-span-2" @change="aplicarFiltros">
          <option value="">Tipo de evento</option>
          <option v-for="t in tiposEvento" :key="t.value" :value="t.value">{{ t.label }}</option>
        </select>
        <DatePicker v-model="filtroDe" placeholder="Data inicial" @update:model-value="aplicarFiltros" />
        <DatePicker v-model="filtroAte" placeholder="Data final" @update:model-value="aplicarFiltros" />
      </div>
    </div>

    <div class="bg-white dark:bg-slate-900/40 rounded-xl border border-slate-200 dark:border-slate-700/40 overflow-hidden">
      <ResponsiveTable
        class="md:overflow-x-auto"
      :items="historicos.data"
      :mobile-fields="CAMPOS_MOBILE"
      :get-item-title="(h) => fmtDateTime(h.data_evento)"
      empty-message="Nenhum histórico encontrado"
    >
      <template #table>
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                  <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Quando</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Tipo</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Entidade</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Mensagem</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Usuário</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Ações</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                  <tr v-for="h in historicos.data" :key="h.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/30">
                    <td class="px-4 py-3 text-slate-700 dark:text-slate-300 text-xs">{{ fmtDateTime(h.data_evento) }}</td>
                    <td class="px-4 py-3">
                      <span :class="classeBadgeDoEvento(h.tipo_evento)" class="px-2 py-0.5 rounded text-xs" :title="h.tipo_evento">{{ h.tipo_rotulo ?? h.tipo_evento }}</span>
                    </td>
                    <td class="px-4 py-3 text-xs"><Link v-if="h.entidade?.url" :href="h.entidade.url" class="text-sky-600 hover:underline">{{ h.entidade.rotulo }}</Link><span v-else :class="h.entidade?.excluido ? 'text-slate-400 line-through' : ''">{{ h.entidade?.rotulo ?? `${h.entity_type} ${h.entity_id}` }}</span></td>
                    <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ h.obs || '—' }}</td>
                    <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ h.user?.name || 'Sistema' }}</td>
                    <td class="px-4 py-3 text-right">
                      <div class="flex items-center justify-end gap-1">
                        <ActionButton
                          action="view"
                          module="tdap"
                          resource="historicos"
                          :allowed="true"
                          :show-label="false"
                          size="sm"
                          tooltip-text="Ver detalhes do evento"
                          @click="router.visit(route('tdap.historicos.show', h.id))"
                        />
                      </div>
                    </td>
                  </tr>
                  <tr v-if="historicos.data.length === 0">
                    <td colspan="6" class="px-4 py-12 text-center text-slate-400">Nenhum evento registrado.</td>
                  </tr>
                </tbody>
              </table>
      </template>

      <template #mobile-c1="{ item: h }">
        <span :class="classeBadgeDoEvento(h.tipo_evento)" class="px-2 py-0.5 rounded text-xs" :title="h.tipo_evento">{{ h.tipo_rotulo ?? h.tipo_evento }}</span>
      </template>

      <template #mobile-c2="{ item: h }">
        <Link v-if="h.entidade?.url" :href="h.entidade.url" class="text-sky-600 hover:underline">{{ h.entidade.rotulo }}</Link><span v-else :class="h.entidade?.excluido ? 'text-slate-400 line-through' : ''">{{ h.entidade?.rotulo ?? `${h.entity_type} ${h.entity_id}` }}</span>
      </template>

      <template #mobile-c3="{ item: h }">
        {{ h.obs || '—' }}
      </template>

      <template #mobile-c4="{ item: h }">
        {{ h.user?.name || 'Sistema' }}
      </template>

      <template #mobile-actions="{ item: h }">
        <div class="flex flex-wrap items-center justify-end gap-1">
        <ActionButton
        action="view"
        module="tdap"
        resource="historicos"
        :allowed="true"
        :show-label="false"
        size="sm"
        tooltip-text="Ver detalhes do evento"
        @click="router.visit(route('tdap.historicos.show', h.id))"
        />
        </div>
      </template>
    </ResponsiveTable>

    </div>

      <Pagination :pagination="historicos.meta" @page-change="irParaPagina" />

    <ExportCsvModal
      :show="showExportModal"
      module-name="Históricos"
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
import ActionButton from '@/Components/Atoms/Button/ActionButton.vue';
import TdapPageHeader from '@/Components/Organisms/Tdap/Header/TdapPageHeader.vue';
import ClockIcon from '@/Components/Icons/ClockIcon.vue';
import ExportCsvModal from '@/Components/Organisms/ExportCsvModal.vue';
import DatePicker from '@/Components/Form/DatePicker.vue';
import { useExport } from '@/Composables/data/useExport';
import DownloadIcon from '@/Components/Icons/DownloadIcon.vue';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';
import { classeBadgeDoEvento } from '@/Support/historicoTdap';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  historicos:   { type: Object, default: () => ({ data: [], meta: {} }) },
  estatisticas: { type: Object, default: () => ({ total:0, mes_atual:0, cronogramas_envolvidos:0 }) },
  filtros:      { type: Object, default: () => ({}) },
  tiposEvento:  { type: Array, default: () => [] },
});

const filtroEntityType = ref(props.filtros.entity_type ?? '');
const filtroTipo       = ref(props.filtros.tipo_evento ?? '');
const filtroDe         = ref(props.filtros.de ?? '');
const filtroAte        = ref(props.filtros.ate ?? '');

function aplicarFiltros() {
  router.get(route('tdap.historicos.index'), {
    entity_type: filtroEntityType.value || undefined,
    tipo_evento: filtroTipo.value || undefined,
    de:          filtroDe.value || undefined,
    ate:         filtroAte.value || undefined,
  }, { preserveState: true, replace: true });
}

// Exportacao CSV (mesmo padrao do Cronograma)
const { showExportModal, openExportModal, closeExportModal, handleExport } = useExport('tdap.historicos.export');

function onExport(params) {
  handleExport(params, {
    entity_type: filtroEntityType.value || undefined,
    tipo_evento: filtroTipo.value || undefined,
    de:          filtroDe.value || undefined,
    ate:         filtroAte.value || undefined,
  });
}

function fmtDateTime(d) {
  if (!d) return '';
  return new Date(d).toLocaleString('pt-BR');
}

function irParaPagina(page) {
  router.get(route('tdap.historicos.index'), { ...props.filtros, page }, { preserveState: true, replace: true });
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
  { key: 'c1', label: 'Tipo' },
  { key: 'c2', label: 'Entidade' },
  { key: 'c3', label: 'Mensagem' },
  { key: 'c4', label: 'Usuário' },
];
</script>
