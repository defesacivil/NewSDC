<template>
  <Modal :show="show" @close="$emit('close')">
    <div class="p-6">
      <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-1">Viagens registradas</h3>
      <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Caminhão <span class="font-semibold">{{ placa }}</span></p>

      <p v-if="erro" role="alert" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-900/20 dark:text-red-300">{{ erro }}</p>

      <p v-if="carregando && viagens.length === 0" class="py-8 text-center text-sm text-slate-400">Carregando...</p>
      <ul v-else-if="viagens.length" class="divide-y divide-slate-100 dark:divide-slate-800 text-sm">
        <li v-for="v in viagens" :key="v.id" class="flex items-start justify-between gap-3 py-3">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-medium text-slate-900 dark:text-slate-100">{{ formatDateTime(v.data_registro) || '—' }}</span>
              <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="STATUS[v.status]?.classe">{{ STATUS[v.status]?.rotulo ?? v.status }}</span>
              <DecisaoMunicipioBadge :status="v.status_confirmacao" :motivo="v.obs_confirmacao" />
              <span v-if="v.possivel_duplicada" class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-500/15 dark:text-amber-300" title="Este caminhão tem outra viagem na mesma data e hora">Possível duplicada</span>
            </div>
            <p v-if="v.obs" class="mt-1 break-words text-xs text-slate-500 dark:text-slate-400">{{ v.obs }}</p>
          </div>
          <button
            v-if="canExcluir"
            type="button"
            class="shrink-0 text-sm text-red-600 hover:text-red-800 disabled:cursor-not-allowed disabled:text-slate-400"
            :disabled="excluindo || Boolean(v.motivo_nao_exclusao)"
            :title="v.motivo_nao_exclusao || 'Excluir viagem'"
            @click="excluir(v)"
          >
            Excluir
          </button>
        </li>
      </ul>
      <p v-else-if="!erro" class="py-8 text-center text-sm text-slate-400">Nenhuma viagem registrada.</p>

      <p v-if="canExcluir && viagens.length" class="mt-3 text-xs text-slate-500 dark:text-slate-400">
        Não podem ser excluídas: viagens aprovadas, já atestadas pelo município ou de cronograma encerrado.
      </p>

      <div class="mt-4 flex justify-end border-t border-slate-200 pt-4 dark:border-slate-700">
        <Button type="button" variant="secondary" @click="$emit('close')">Fechar</Button>
      </div>
    </div>
  </Modal>

  <ConfirmDialog
    v-if="confirmacao.aberto"
    :is-open="confirmacao.aberto"
    v-bind="confirmacao.opcoes"
    @confirm="confirmar"
    @cancel="cancelar"
  />
</template>

<script setup>
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import DecisaoMunicipioBadge from '@/Components/Organisms/Tdap/DecisaoMunicipioBadge.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { formatDateTime } from '@/utils/dateFormatter';

const props = defineProps({
  show:            { type: Boolean, default: false },
  cronoCaminhaoId: { type: [Number, String], required: true },
  placa:           { type: String, default: '' },
  canExcluir:      { type: Boolean, default: false },
});

defineEmits(['close']);

// Classes por extenso: string dinamica some no purge do Tailwind.
const STATUS = {
  pendente: { rotulo: 'Pendente', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' },
  aprovada: { rotulo: 'Aprovada', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' },
  rejeitada: { rotulo: 'Rejeitada', classe: 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300' },
};

const viagens = ref([]);
const carregando = ref(false);
const excluindo = ref(false);
const erro = ref('');
const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

async function carregar() {
  const id = props.cronoCaminhaoId;
  // Resposta de outro caminhao (modal reaberto antes dela chegar) e descartada.
  const atual = () => props.show && props.cronoCaminhaoId === id;

  carregando.value = true;
  try {
    const res = await fetch(route('tdap.viagens.do_caminhao', id), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!res.ok) throw new Error(String(res.status));
    const { data } = await res.json();
    if (atual()) viagens.value = data;
  } catch (_) {
    if (atual()) erro.value = 'Não foi possível carregar as viagens. Feche e tente de novo.';
  } finally {
    if (atual()) carregando.value = false;
  }
}

watch(() => props.show, (aberto) => {
  if (!aberto) {
    cancelar();
    return;
  }
  viagens.value = [];
  erro.value = '';
  carregar();
});

function excluir(viagem) {
  pedirConfirmacao({
    title: 'Excluir viagem',
    message: `Excluir a viagem de ${formatDateTime(viagem.data_registro)} do caminhão ${props.placa}?`,
    variant: 'danger',
    confirmText: 'Excluir',
  }, () => {
    erro.value = '';
    router.delete(route('tdap.viagens.destroy', viagem.id), {
      preserveScroll: true,
      onStart: () => { excluindo.value = true; },
      onSuccess: (page) => {
        erro.value = page.props.flash?.error ?? '';
        carregar();
      },
      onFinish: () => { excluindo.value = false; },
    });
  });
}
</script>
