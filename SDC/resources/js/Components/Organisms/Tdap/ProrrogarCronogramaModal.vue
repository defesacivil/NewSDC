<template>
  <Modal :show="show" max-width="lg" @close="$emit('close')">
    <div class="p-6">
      <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-1">Prorrogar cronograma</h3>
      <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">
        Cronograma <span class="font-semibold">{{ numero }}</span>
        <template v-if="fimAtual"> · vigência atual até {{ formatarDia(fimAtual) }}</template>
      </p>

      <form @submit.prevent="submit" class="space-y-4">
        <p v-if="erro" role="alert" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-900/20 dark:text-red-300">{{ erro }}</p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <InputLabel for="dt_inicio_prorrogacao" value="Início da prorrogação *" />
            <DatePicker id="dt_inicio_prorrogacao" v-model="form.dt_inicio_prorrogacao" :readonly="Boolean(fimAtual)" :required="true" extra-class="mt-1" />
            <p v-if="fimAtual" class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dia seguinte ao fim da vigência atual.</p>
            <InputError :message="form.errors.dt_inicio_prorrogacao" class="mt-2" />
          </div>
          <div>
            <InputLabel for="dt_final_prorrogacao" value="Nova data final *" />
            <DatePicker id="dt_final_prorrogacao" v-model="form.dt_final_prorrogacao" :required="true" extra-class="mt-1" />
            <InputError :message="form.errors.dt_final_prorrogacao" class="mt-2" />
          </div>
        </div>

        <div>
          <InputLabel for="justificativa_prorrogacao" value="Justificativa" />
          <textarea
            id="justificativa_prorrogacao"
            v-model="form.justificativa"
            rows="3"
            maxlength="2000"
            class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm"
            placeholder="Motivo da prorrogação (opcional)"
          />
          <InputError :message="form.errors.justificativa" class="mt-2" />
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-700">
          <Button type="button" variant="secondary" @click="$emit('close')">Cancelar</Button>
          <Button variant="primary" size="md" type="submit" :disabled="form.processing">
            {{ form.processing ? 'Prorrogando...' : 'Prorrogar' }}
          </Button>
        </div>
      </form>
    </div>
  </Modal>
</template>

<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import DatePicker from '@/Components/Form/DatePicker.vue';
import { dataDeISO, formatarDia, hojeISO } from '@/Support/dataLocal';

const props = defineProps({
  show:         { type: Boolean, default: false },
  cronogramaId: { type: [Number, String], required: true },
  numero:       { type: String, default: '' },
  /** YYYY-MM-DD: fim efetivo da vigencia (ja com prorrogacao anterior). */
  fimAtual:     { type: String, default: null },
});

const emit = defineEmits(['close']);

const form = useForm({ dt_inicio_prorrogacao: '', dt_final_prorrogacao: '', justificativa: '' });
/** Regra de negocio recusada pelo servidor (ex.: vistoria que nao cobre a nova data). */
const erro = ref('');

/** CronogramaService::prorrogar so aceita a janela emendada no fim atual. */
function diaSeguinte(iso) {
  const data = dataDeISO(iso);
  if (!data) return '';
  data.setDate(data.getDate() + 1);
  return hojeISO(data);
}

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  form.clearErrors();
  erro.value = '';
  form.dt_inicio_prorrogacao = diaSeguinte(props.fimAtual);
  form.dt_final_prorrogacao = '';
  form.justificativa = '';
});

function submit() {
  form.clearErrors();
  erro.value = '';

  if (!form.dt_final_prorrogacao || form.dt_final_prorrogacao < form.dt_inicio_prorrogacao) {
    form.setError('dt_final_prorrogacao', 'Informe uma data igual ou posterior ao início da prorrogação.');
    return;
  }

  form.post(route('tdap.cronogramas.prorrogar', props.cronogramaId), {
    preserveScroll: true,
    onSuccess: (page) => {
      // Regra de negocio volta como flash, que o Inertia trata como sucesso:
      // sem isto o modal fechava e o que foi digitado se perdia.
      if (page.props.flash?.error) {
        erro.value = page.props.flash.error;
        return;
      }
      emit('close');
    },
  });
}
</script>
