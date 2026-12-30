<template>
  <Head :title="`TDAP — Cronograma ${c.numero}`" />
  <div class="w-full space-y-6 pb-8">
    <TdapPageHeader
      :title="`Cronograma ${c.numero}`"
      :description="descricao"
      :icon="TruckIcon"
    >
      <template #actions>
        <PrimaryButton v-if="canAtivar && c.estado === 'rascunho'" :disabled="!podeAtivar || ativando" @click="ativar">
          {{ ativando ? 'Ativando...' : 'Ativar' }}
        </PrimaryButton>
        <SecondaryButton v-if="canProrrogar && c.estado === 'ativo'" @click="showProrrogar = true">
          Prorrogar
        </SecondaryButton>
        <DangerButton v-if="canEncerrar && c.estado === 'ativo'" @click="abrirEncerramento">
          Encerrar
        </DangerButton>
        <ActionButton
          action="history"
          :allowed="true"
          :show-label="false"
          tooltip-text="Histórico"
          @click="abrirHistorico"
        />
        <ActionButton
          action="print"
          :allowed="true"
          :show-label="false"
          tooltip-text="Imprimir cronograma"
          @click="impressaoOpen = true"
        />
        <ActionButton
          action="pdf"
          :allowed="true"
          :show-label="false"
          tooltip-text="Relatório em PDF (CEDEC, Prestador/COMPDEC, COPASA)"
          @click="relatorioOpen = true"
        />
        <ActionButton
          action="archive"
          :allowed="canDelete"
          :show-label="false"
          :tooltip-text="c.arquivado ? 'Desarquivar' : 'Arquivar'"
          @click="arquivarToggle"
        />
      </template>
    </TdapPageHeader>

    <div v-if="c.estado === 'rascunho' && !podeAtivar && motivoBloqueio" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-500/30 rounded-md p-4 text-sm text-amber-800 dark:text-amber-200">
      <strong>Bloqueio de ativação:</strong> {{ motivoBloqueio }}
    </div>

    <!-- Aviso, nao bloqueio: ver Cronograma::getAvisoAtaAttribute. -->
    <div v-if="c.aviso_ata" role="status" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-500/30 rounded-md p-4 text-sm text-amber-800 dark:text-amber-200">
      <strong>{{ c.aviso_ata.rotulo }}:</strong> {{ c.aviso_ata.mensagem }}
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 space-y-4">
        <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Dados do Cronograma</h3>
          <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Número</dt><dd class="font-semibold text-slate-900 dark:text-slate-100">{{ c.numero }}</dd></div>
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Empenho</dt><dd class="text-slate-900 dark:text-slate-100">{{ c.empenho || '—' }}</dd></div>
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Nota de empenho</dt><dd class="text-slate-900 dark:text-slate-100">{{ c.nota_empenho || '—' }}</dd></div>
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Vigência</dt><dd>{{ fmtDate(c.dt_inicio) }} — {{ fmtDate(c.dt_final) }}</dd></div>
            <div v-if="c.dt_inicio_prorrogacao"><dt class="font-medium text-slate-500 dark:text-slate-400">Prorrogação</dt><dd>{{ fmtDate(c.dt_inicio_prorrogacao) }} — {{ fmtDate(c.dt_final_prorrogacao) }}</dd></div>
            <!-- Contratado = soma da agua prevista dos caminhoes alocados;
                 entregue = viagens validadas x capacidade. Nenhum dos dois e o
                 `fator`, que aparece abaixo com o proprio nome. -->
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Volume contratado</dt><dd class="text-blue-600 font-semibold">{{ fmtM3(c.volume_contratado_m3) }} m³</dd></div>
            <div>
              <dt class="font-medium text-slate-500 dark:text-slate-400">Volume entregue</dt>
              <dd class="text-emerald-600 font-semibold">
                {{ fmtM3(c.volume_entregue_m3) }} m³
                <span class="ml-1 text-xs text-slate-500">({{ Number(c.execucao_percentual ?? 0).toFixed(2) }}%)</span>
              </dd>
            </div>
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Consumo diário</dt><dd class="">{{ Number(c.consumo_diario).toFixed(2) }} L</dd></div>
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Dias</dt><dd>{{ c.dias }}</dd></div>
            <div><dt class="font-medium text-slate-500 dark:text-slate-400">Fator (m³)</dt><dd>{{ Number(c.fator).toFixed(2) }}<span v-if="c.usar_fator_manual" class="ml-1 text-xs text-amber-600">(manual)</span></dd></div>
          </dl>
        </div>

        <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Pontos de captação ({{ pontosCaptacao.length }})</h3>
          <ul v-if="pontosCaptacao.length" class="divide-y divide-slate-100 dark:divide-slate-800 text-sm">
            <li v-for="p in pontosCaptacao" :key="p.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
              <div>
                <p class="font-medium text-slate-900 dark:text-slate-100">{{ p.nome }}</p>
                <p class="text-xs text-slate-500">
                  {{ p.tipo_nome }}<template v-if="Number(p.capacidade) > 0"> · {{ fmtM3(p.capacidade) }} m³</template>
                  <template v-if="p.latitude && p.longitude"> · {{ p.latitude }}, {{ p.longitude }}</template>
                </p>
              </div>
              <Link
                v-if="p.pmda_plano_id && c.municipio_id"
                :href="route('tdap.cronogramas.pmda', {
                  municipio_id: c.municipio_id,
                  pmda_plano_id: p.pmda_plano_id,
                  cronograma: c.id,
                  origem: 'show',
                })"
                class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700 hover:underline dark:bg-emerald-500/15 dark:text-emerald-300"
              >PMDA {{ p.protocolo || `#${p.pmda_plano_id}` }}</Link>
              <span
                v-else-if="p.pmda_plano_id"
                class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
              >PMDA {{ p.protocolo || `#${p.pmda_plano_id}` }}</span>
              <span
                v-else
                class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"
                title="Ponto vinculado sem PMDA aprovado (acervo legado)"
              >Fora do PMDA aprovado</span>
            </li>
          </ul>
          <p v-else class="text-sm text-slate-400">Nenhum ponto de captação vinculado.</p>
        </div>

        <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Vínculos</h3>
          <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div>
              <dt class="font-medium text-slate-500 dark:text-slate-400">Ata</dt>
              <dd v-if="c.ata">
                <Link :href="route('tdap.atas.show', c.ata.id)" class="text-blue-600 hover:text-blue-800">{{ c.ata.numero }}</Link>
              </dd>
            </div>
            <div>
              <dt class="font-medium text-slate-500 dark:text-slate-400">Lote</dt>
              <dd v-if="c.lote"><span class="">{{ c.lote.numero }}</span><span v-if="c.lote.nome" class="text-xs text-slate-500"> — {{ c.lote.nome }}</span></dd>
            </div>
            <div>
              <dt class="font-medium text-slate-500 dark:text-slate-400">Município</dt>
              <dd v-if="c.municipio">{{ c.municipio.nome }}<span v-if="c.municipio.uf">/{{ c.municipio.uf }}</span></dd>
            </div>
            <div>
              <dt class="font-medium text-slate-500 dark:text-slate-400">Prestador</dt>
              <dd v-if="c.prestador">
                <Link :href="route('tdap.prestadores.show', c.prestador.id)" class="text-blue-600 hover:text-blue-800">{{ c.prestador.nome }}</Link>
                <p class="text-xs text-slate-500">{{ c.prestador.cnpj }}</p>
              </dd>
            </div>
          </dl>
        </div>

        <div class="bg-white dark:bg-slate-900/40 rounded-xl border border-slate-200 dark:border-slate-700/40 overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700/40 flex items-center justify-between">
            <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Caminhões alocados ({{ c.caminhoes_count }})</h3>
            <Button
              v-if="canAlocarCaminhao && c.estado !== 'encerrado'"
              variant="primary"
              size="sm"
              :icon="PlusIcon"
              icon-position="left"
              @click="abrirAlocar"
            >
              Alocar Caminhão
            </Button>
          </div>
          <ResponsiveTable
            class="md:overflow-x-auto"
      v-if="c.caminhoes && c.caminhoes.length > 0"
      :items="c.caminhoes"
      :mobile-fields="CAMPOS_MOBILE"
      :get-item-title="(cc) => cc.placa"
      empty-message="Nenhum caminhão neste cronograma"
    >
      <template #table>
        <table v-if="c.caminhoes && c.caminhoes.length > 0" class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                      <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Placa</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Veículo</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Capacidade</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Previsto (m³)</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Entregue (m³)</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">%</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase">Ações</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                      <tr v-for="cc in c.caminhoes" :key="cc.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/30">
                        <td class="px-4 py-3 font-semibold">{{ cc.placa }}</td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ cc.marca_modelo || '—' }}</td>
                        <td class="px-4 py-3 text-right">{{ Number(cc.capacidade_m3).toFixed(2) }}</td>
                        <td class="px-4 py-3 text-right">{{ Number(cc.agua_prevista).toFixed(2) }}</td>
                        <td class="px-4 py-3 text-right">{{ Number(cc.agua_entregue).toFixed(2) }}</td>
                        <td class="px-4 py-3 text-right">{{ cc.percentual }}%</td>
                        <td class="px-4 py-3 text-right space-x-2">
                          <button v-if="canVerViagens" @click="abrirViagens(cc)" class="text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-slate-100 text-sm">
                            Viagens ({{ cc.viagens_count }})
                          </button>
                          <button v-if="canRegistrarViagem && c.estado === 'ativo'" @click="abrirRegistrarViagem(cc)" class="text-blue-600 hover:text-blue-800 text-sm">
                            + Viagem
                          </button>
                          <button v-if="canAlocarCaminhao && c.estado !== 'encerrado'" @click="abrirEditarAlocacao(cc)" class="text-blue-600 hover:text-blue-800 text-sm">
                            Editar
                          </button>
                          <button v-if="canAlocarCaminhao && c.estado !== 'encerrado'" @click="removerCaminhao(cc)" class="text-red-600 hover:text-red-800 text-sm">
                            Remover
                          </button>
                        </td>
                      </tr>
                    </tbody>
                  </table>
      </template>

      <template #mobile-c1="{ item: cc }">
        {{ cc.marca_modelo || '—' }}
      </template>

      <template #mobile-c3="{ item: cc }">
        {{ Number(cc.agua_prevista).toFixed(2) }}
      </template>

      <template #mobile-c4="{ item: cc }">
        {{ Number(cc.agua_entregue).toFixed(2) }}
      </template>

      <template #mobile-c5="{ item: cc }">
        {{ cc.percentual }}%
      </template>

      <template #mobile-actions="{ item: cc }">
        <button v-if="canVerViagens" @click="abrirViagens(cc)" class="text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-slate-100 text-sm">
          Viagens ({{ cc.viagens_count }})
        </button>
        <button v-if="canRegistrarViagem && c.estado === 'ativo'" @click="abrirRegistrarViagem(cc)" class="text-blue-600 hover:text-blue-800 text-sm">
        + Viagem
        </button>
        <button v-if="canAlocarCaminhao && c.estado !== 'encerrado'" @click="abrirEditarAlocacao(cc)" class="text-blue-600 hover:text-blue-800 text-sm">
          Editar
        </button>
        <button v-if="canAlocarCaminhao && c.estado !== 'encerrado'" @click="removerCaminhao(cc)" class="text-red-600 hover:text-red-800 text-sm">
        Remover
        </button>
      </template>
    </ResponsiveTable>
          <p v-else class="px-6 py-8 text-center text-slate-400">
            Nenhum caminhão alocado. Aloque pelo menos 1 para ativar o cronograma.
          </p>
        </div>

        <div v-if="c.justificativa" class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Justificativa</h3>
          <p class="text-sm text-slate-700 dark:text-slate-300 whitespace-pre-line">{{ c.justificativa }}</p>
        </div>

        <div v-if="c.observacao" class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Observação</h3>
          <p class="text-sm text-slate-700 dark:text-slate-300 whitespace-pre-line">{{ c.observacao }}</p>
        </div>

        <CronogramaComprovantesSection
          :cronograma-id="c.id"
          :comprovantes="c.comprovantes || []"
          :can-edit="canEdit && c.estado !== 'encerrado'"
        />
      </div>

      <aside class="space-y-4">
        <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <p class="text-sm text-slate-500 mb-2">Acompanhamento</p>
          <FaseTramiteBadge v-if="c.fase_tramite" :fase="c.fase_tramite" :encerrado="c.estado === 'encerrado'" />
          <p v-if="c.ativado_em" class="text-xs text-slate-500 mt-3">Ativado em {{ fmtDateTime(c.ativado_em) }}</p>
          <p v-if="c.encerrado_em" class="text-xs text-slate-500">Encerrado em {{ fmtDateTime(c.encerrado_em) }}</p>
        </div>
        <!-- Tramitacao (Acompanhamento): fase atual, acoes do responsavel e trilha. -->
        <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <p class="text-sm text-slate-500 mb-3">Acompanhamento</p>
          <CronogramaTramitacaoPanel :cronograma-id="c.id" :registro="c" />
        </div>
        <div v-if="c.user" class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
          <p class="text-sm text-slate-500">Criado por</p>
          <p class="text-slate-900 dark:text-slate-100 font-medium mt-1">{{ c.user.name }}</p>
        </div>
      </aside>
    </div>

    <AlocarCaminhaoModal
      :show="showAlocar"
      :cronograma-id="c.id"
      :cronograma-numero="c.numero"
      :caminhoes="caminhoesPrestador"
      :situacao-caminhoes="situacaoCaminhoes"
      :ja-alocados="(c.caminhoes || []).map(cc => cc.caminhao_id)"
      :comunidades="comunidades"
      :alocacao="alocacaoEmEdicao"
      :consumo-diario="c.consumo_diario"
      :dias="c.dias"
      @close="showAlocar = false"
    />

    <RegistrarViagemModal
      :show="showViagem"
      :crono-caminhao-id="cronoCaminhaoSelecionado?.id ?? 0"
      :placa="cronoCaminhaoSelecionado?.placa ?? ''"
      :data-limite="c.dt_final_efetiva ?? null"
      @close="showViagem = false"
    />

    <ViagensDoCaminhaoModal
      :show="showViagens"
      :crono-caminhao-id="cronoCaminhaoSelecionado?.id ?? 0"
      :placa="cronoCaminhaoSelecionado?.placa ?? ''"
      :can-excluir="canRegistrarViagem"
      @close="showViagens = false"
    />

    <ProrrogarCronogramaModal
      :show="showProrrogar"
      :cronograma-id="c.id"
      :numero="c.numero"
      :fim-atual="c.dt_final_efetiva ?? null"
      @close="showProrrogar = false"
    />

    <PrintCronogramaModal
      :show="impressaoOpen"
      :dados="dadosImpressao"
      @close="impressaoOpen = false"
    />

    <RelatorioCronogramaModal
      :show="relatorioOpen"
      :cronograma-id="c.id"
      @close="relatorioOpen = false"
    />

    <CronogramaHistoricoModal
      :open="historicoOpen"
      :numero="c.numero"
      :timeline="historicoTimeline"
      :loading="historicoLoading"
      @close="historicoOpen = false"
    />

    <ConfirmDialog
      :is-open="showArchiveConfirm"
      :title="c.arquivado ? 'Desarquivar Cronograma' : 'Arquivar Cronograma'"
      :message="`Deseja ${c.arquivado ? 'desarquivar' : 'arquivar'} o cronograma ${c.numero}?`"
      description="Arquivar não exclui o cronograma: ele apenas sai da listagem padrão e pode ser restaurado a qualquer momento."
      :variant="c.arquivado ? 'info' : 'warning'"
      :confirm-text="c.arquivado ? 'Desarquivar' : 'Arquivar'"
      cancel-text="Cancelar"
      :loading="archiveLoading"
      @confirm="confirmArchive"
      @cancel="cancelArchive"
    />

    <ConfirmDialog
      :is-open="encerramento.aberto"
      title="Encerrar cronograma"
      :message="`Deseja encerrar o cronograma ${c.numero}?`"
      description="Depois de encerrado, ele não aceita novas viagens nem caminhões e não pode ser reaberto."
      variant="danger"
      confirm-text="Encerrar"
      :loading="encerramento.enviando"
      @confirm="encerrar"
      @cancel="encerramento.aberto = false"
    >
      <div class="mt-4">
        <label for="observacao_encerramento" class="block text-sm font-medium text-slate-700 dark:text-slate-200 mb-1">Observação (opcional)</label>
        <textarea
          id="observacao_encerramento"
          v-model="encerramento.observacao"
          rows="3"
          class="block w-full text-sm rounded-md border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-red-500 focus:ring-red-500"
        />
      </div>
    </ConfirmDialog>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TdapPageHeader from '@/Components/Organisms/Tdap/Header/TdapPageHeader.vue';
import FaseTramiteBadge from '@/Components/Organisms/Tdap/FaseTramiteBadge.vue';
import AlocarCaminhaoModal from '@/Components/Organisms/Tdap/AlocarCaminhaoModal.vue';
import ProrrogarCronogramaModal from '@/Components/Organisms/Tdap/ProrrogarCronogramaModal.vue';
import RegistrarViagemModal from '@/Components/Organisms/Tdap/RegistrarViagemModal.vue';
import ViagensDoCaminhaoModal from '@/Components/Organisms/Tdap/ViagensDoCaminhaoModal.vue';
import CronogramaComprovantesSection from '@/Components/Organisms/Tdap/CronogramaComprovantesSection.vue';
import CronogramaHistoricoModal from '@/Components/Organisms/Tdap/CronogramaHistoricoModal.vue';
import CronogramaTramitacaoPanel from '@/Components/Organisms/Tdap/CronogramaTramitacaoPanel.vue';
import PrintCronogramaModal from '@/Components/Organisms/Tdap/Print/PrintCronogramaModal.vue';
import RelatorioCronogramaModal from '@/Components/Organisms/Tdap/Print/RelatorioCronogramaModal.vue';
import ActionButton from '@/Components/Atoms/Button/ActionButton.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import PlusIcon from '@/Components/Icons/PlusIcon.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import TruckIcon from '@/Components/Icons/TruckIcon.vue';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';
import { formatDate as formatarData } from '@/utils/dateFormatter';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  cronograma:        { type: Object, required: true },
  comunidades:       { type: Array, default: () => [] },
  podeAtivar:        { type: Boolean, default: false },
  motivoBloqueio:    { type: String, default: '' },
  canEdit:           { type: Boolean, default: false },
  canDelete:         { type: Boolean, default: false },
  canAtivar:         { type: Boolean, default: false },
  canEncerrar:       { type: Boolean, default: false },
  canProrrogar:      { type: Boolean, default: false },
  canAlocarCaminhao: { type: Boolean, default: false },
  canValidarViagem:  { type: Boolean, default: false },
  canVerViagens:     { type: Boolean, default: false },
  canRegistrarViagem: { type: Boolean, default: false },
  // Cronograma ja ativado: retrato da ativacao; rascunho: vinculos atuais.
  pontosCaptacao:    { type: Array, default: () => [] },
});

// Reativo: as acoes da ficha voltam para a propria ficha com preserveState, e
// uma copia fixa deixava a tela com os dados de antes da acao.
const c = computed(() => props.cronograma.data ?? props.cronograma);

// A ficha ja tem tudo o que o impresso usa: monta o mesmo formato do endpoint
// tdap.cronogramas.impressao (usado pela listagem) sem nova requisicao.
const impressaoOpen = ref(false);
const relatorioOpen = ref(false);
const dadosImpressao = computed(() => ({ cronograma: c.value, pontos_captacao: props.pontosCaptacao }));
const ativando = ref(false);
const showAlocar = ref(false);
const showViagem = ref(false);
const showViagens = ref(false);
const showProrrogar = ref(false);
/** Alocacao aberta para edicao; null = o modal esta alocando um caminhao novo. */
const alocacaoEmEdicao = ref(null);
const cronoCaminhaoSelecionado = ref(null);

// Caminhoes do prestador deste cronograma — alimentado quando o modal abre
const caminhoesPrestador = ref([]);
/** pronto | carregando | erro -- o modal avisa, em vez de mostrar lista vazia. */
const situacaoCaminhoes = ref('pronto');
let buscaDeCaminhoes = 0;

const descricao = computed(() => {
  const parts = [];
  if (c.value.prestador?.nome) parts.push(c.value.prestador.nome);
  if (c.value.municipio?.nome) parts.push(c.value.municipio.nome + (c.value.municipio.uf ? '/' + c.value.municipio.uf : ''));
  return parts.join(' — ');
});

async function abrirAlocar() {
  alocacaoEmEdicao.value = null;
  showAlocar.value = true;

  // Busca a cada abertura: caminhao cadastrado em outra aba aparece sem recarregar.
  // So a ultima busca vale: a resposta atrasada de uma abertura anterior e descartada.
  const busca = ++buscaDeCaminhoes;
  situacaoCaminhoes.value = 'carregando';
  try {
    const res = await fetch(route('tdap.crono_caminhoes.disponiveis', c.value.id), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!res.ok) throw new Error(String(res.status));
    const { data } = await res.json();
    if (busca !== buscaDeCaminhoes) return;
    caminhoesPrestador.value = data;
    situacaoCaminhoes.value = 'pronto';
  } catch (_) {
    if (busca === buscaDeCaminhoes) situacaoCaminhoes.value = 'erro';
  }
}

function abrirEditarAlocacao(cc) {
  alocacaoEmEdicao.value = cc;
  showAlocar.value = true;
}

function abrirViagens(cc) {
  cronoCaminhaoSelecionado.value = { id: cc.id, placa: cc.placa };
  showViagens.value = true;
}

function abrirRegistrarViagem(cc) {
  cronoCaminhaoSelecionado.value = { id: cc.id, placa: cc.placa };
  showViagem.value = true;
}

function removerCaminhao(cc) {
  if (!confirm(`Remover o caminhão ${cc.placa} deste cronograma?`)) return;
  router.delete(route('tdap.crono_caminhoes.destroy', cc.id), { preserveScroll: true });
}

function ativar() {
  if (!confirm(`Ativar o cronograma ${c.value.numero}? Esta ação notifica o prestador.`)) return;
  ativando.value = true;
  router.post(route('tdap.cronogramas.ativar', c.value.id), {}, {
    onFinish: () => { ativando.value = false; },
  });
}

const encerramento = ref({ aberto: false, observacao: '', enviando: false });

function abrirEncerramento() {
  encerramento.value = { aberto: true, observacao: '', enviando: false };
}

function encerrar() {
  encerramento.value.enviando = true;
  router.post(route('tdap.cronogramas.encerrar', c.value.id), { observacao: encerramento.value.observacao }, {
    onFinish: () => {
      encerramento.value.enviando = false;
      encerramento.value.aberto = false;
    },
  });
}

// Histórico / timeline (reusa endpoint generico tdap.historicos.por_entidade)
const EVENTO_LABELS = {
  'cronograma.criado':       'Cronograma criado',
  'cronograma.ativado':      'Cronograma ativado',
  'cronograma.encerrado':    'Cronograma encerrado',
  'cronograma.prorrogado':   'Cronograma prorrogado',
  'cronograma.arquivado':    'Cronograma arquivado',
  'cronograma.desarquivado': 'Cronograma desarquivado',
  'cronograma.pontos_alterados': 'Pontos de captação alterados',
  'cronograma.enviado_analise': 'Enviado para análise',
  'cronograma.aprovado':        'Aprovado na análise',
  'cronograma.devolvido':       'Devolvido',
};

function tipoCategoria(tipoEvento) {
  if (tipoEvento?.includes('criado')) return 'criacao';
  if (tipoEvento?.includes('arquiv')) return 'arquivo';
  return 'edicao';
}

const historicoOpen = ref(false);
const historicoLoading = ref(false);
const historicoTimeline = ref([]);

async function abrirHistorico() {
  historicoTimeline.value = [];
  historicoOpen.value = true;
  historicoLoading.value = true;
  try {
    const url = `${route('tdap.historicos.por_entidade')}?entity_type=cronograma&entity_id=${c.value.id}`;
    const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    if (res.ok) {
      const json = await res.json();
      historicoTimeline.value = (json?.data ?? []).map((h) => ({
        id:          h.id,
        tipo:        tipoCategoria(h.tipo_evento),
        titulo:      EVENTO_LABELS[h.tipo_evento] ?? h.tipo_evento,
        descricao:   h.obs ?? '',
        data:        fmtDateTime(h.data_evento),
        responsavel: h.user?.name ?? null,
      }));
    }
  } catch (_) { /* silencioso: timeline vazia */ }
  historicoLoading.value = false;
}

// Arquivar / desarquivar (distinto do soft delete)
const showArchiveConfirm = ref(false);
const archiveLoading = ref(false);

function arquivarToggle() {
  showArchiveConfirm.value = true;
}

function confirmArchive() {
  const routeName = c.value.arquivado ? 'tdap.cronogramas.desarquivar' : 'tdap.cronogramas.arquivar';
  router.patch(route(routeName, c.value.id), {}, {
    preserveScroll: true,
    onStart: () => { archiveLoading.value = true; },
    onFinish: () => { archiveLoading.value = false; },
    onSuccess: () => { showArchiveConfirm.value = false; },
  });
}

function cancelArchive() {
  showArchiveConfirm.value = false;
}

function fmtDate(d) {
  return formatarData(d) || '—';
}

function fmtDateTime(d) {
  if (!d) return '—';
  const date = typeof d === 'string' ? new Date(d) : d;
  return date.toLocaleString('pt-BR');
}

/** Volume em m³ com 2 casas; null/undefined viram 0,00 e nao "NaN". */
function fmtM3(valor) {
  return Number(valor ?? 0).toLocaleString('pt-BR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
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
  { key: 'c1', label: 'Veículo' },
  { key: 'c3', label: 'Previsto (m³)' },
  { key: 'c4', label: 'Entregue (m³)' },
  { key: 'c5', label: '%' },
];
</script>
