<template>
  <Modal :show="show" @close="$emit('close')">
    <div class="p-6">
      <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-1">Registrar viagem</h3>
      <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">
        Caminhão <span class="font-semibold">{{ placa }}</span>
      </p>

      <form @submit.prevent="submit" class="space-y-4">
        <div>
          <InputLabel for="data_registro" value="Data e hora da viagem *" />
          <DatePicker id="data_registro" v-model="form.data_registro" type="datetime" :required="true" extra-class="mt-1" />
          <p v-if="dataLimite" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            Limite do cronograma: {{ fmtData(dataLimite) }}
          </p>
          <InputError :message="form.errors.data_registro" class="mt-2" />
        </div>

        <div>
          <InputLabel for="obs" value="Observação" />
          <textarea
            id="obs"
            v-model="form.obs"
            rows="3"
            maxlength="1000"
            class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm"
            placeholder="Detalhes da viagem (opcional)"
          />
          <InputError :message="form.errors.obs" class="mt-2" />
        </div>

        <div v-if="form.errors.duplicada" role="alert" class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-900/20 dark:text-amber-200">
          <strong>Possível viagem duplicada.</strong> {{ form.errors.duplicada }}
          Confira a data e a hora. Se for mesmo outra viagem, você pode registrar assim mesmo.
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-700">
          <Button type="button" variant="secondary" @click="$emit('close')">Cancelar</Button>
          <Button variant="primary" size="md" type="submit" :disabled="form.processing">
            {{ form.processing ? 'Registrando...' : (form.errors.duplicada ? 'Registrar assim mesmo' : 'Registrar') }}
          </Button>
        </div>
      </form>
    </div>
  </Modal>
</template>

<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import DatePicker from '@/Components/Form/DatePicker.vue';
import { formatarDia as fmtData } from '@/Support/dataLocal';

const props = defineProps({
  show:            { type: Boolean, default: false },
  cronoCaminhaoId: { type: [Number, String], required: true },
  placa:           { type: String, default: '' },
  /** YYYY-MM-DD: fim efetivo do cronograma (ja com prorrogacao). */
  dataLimite:      { type: String, default: null },
});

const emit = defineEmits(['close', 'success']);

const nowLocal = () => {
  const d = new Date();
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const form = useForm({
  crono_caminhao_id: props.cronoCaminhaoId,
  data_registro: nowLocal(),
  obs: '',
});

watch(() => props.cronoCaminhaoId, (v) => { form.crono_caminhao_id = v; });
watch(() => props.show, (v) => { if (v) { form.data_registro = nowLocal(); form.obs = ''; form.clearErrors(); } });
// O aviso vale para a data que foi enviada: mudou a data, confere de novo.
watch(() => form.data_registro, () => form.clearErrors('duplicada'));

function submit() {
  form.clearErrors('data_registro');

  // Comparacao por dia, como em LimiteDoCronograma: 23:59 do ultimo dia vale.
  // Conforto visual; o servidor recusa de qualquer forma.
  if (props.dataLimite && String(form.data_registro).slice(0, 10) > props.dataLimite) {
    form.setError('data_registro', `A data da viagem ultrapassa a vigência do cronograma (encerra em ${fmtData(props.dataLimite)}).`);
    return;
  }

  const confirmar = Boolean(form.errors.duplicada);

  form.transform((dados) => ({ ...dados, confirmar_duplicada: confirmar })).post(route('tdap.viagens.store'), {
    preserveScroll: true,
    onSuccess: () => {
      emit('success');
      emit('close');
    },
  });
}
</script>
