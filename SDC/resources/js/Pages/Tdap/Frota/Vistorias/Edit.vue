<template>
  <Head :title="`TDAP — Editar Vistoria #${v.id}`" />
  <div class="w-full space-y-6 pb-8">
    <TdapPageHeader
      :title="`Editar Vistoria #${v.id}`"
      :description="`${v.caminhao?.placa ?? ''} — ${fmtDate(v.data)}`"
      :icon="TruckIcon"
    />
    <VistoriaFichaForm
      :form="form"
      :caminhoes="caminhoes"
      :pareceres="pareceres"
      :itens-estruturais="itensEstruturais"
      :itens-tanque="itensTanque"
      submit-label="Salvar alterações"
      @submit="submit"
      @cancel="cancelar"
    />

    <VistoriaFotos
      :vistoria-id="v.id"
      :fotos="fotos"
      pode-editar
    />
  </div>
</template>

<script setup>
import { Head, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TdapPageHeader from '@/Components/Organisms/Tdap/Header/TdapPageHeader.vue';
import VistoriaFichaForm from '@/Components/Organisms/Tdap/VistoriaFichaForm.vue';
import VistoriaFotos from '@/Components/Organisms/Tdap/VistoriaFotos.vue';
import TruckIcon from '@/Components/Icons/TruckIcon.vue';
import { formatarDia as fmtDate } from '@/Support/dataLocal';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  vistoria: { type: Object, required: true },
  fotos: { type: Array, default: () => [] },
  caminhoes: { type: Array, default: () => [] },
  pareceres: { type: Array, default: () => [] },
  itensEstruturais: { type: Array, default: () => [] },
  itensTanque: { type: Array, default: () => [] },
});

// O payload chega plano: `data` aqui e a DATA da vistoria, e por ter esse campo
// o Laravel nao embrulha o resource (mesmo cuidado do Show).
const v = props.vistoria;

const base = {
  nome: v.nome || '', edital: v.edital || '',
  // `lote` saiu do formulario, mas continua no payload para nao ser apagado nas
  // vistorias legadas que ja o tinham preenchido.
  lote: v.lote ?? null,
  placa_id: v.placa_id, modelo: v.modelo || '', cor: v.cor || '',
  // `data_vistoria`, e nao `data`: `data` e propriedade reservada do useForm
  // (form.data()) e sobrescrevia o campo — ver o transform abaixo.
  data_vistoria: v.data || '', ano: v.ano || '', capacidade: v.capacidade ?? '',
  parecer: v.parecer ?? 'aprovada', ficha: v.ficha || '',
  lacre: v.lacre || '', observacoes: v.observacoes || '',
};
[...props.itensEstruturais, ...props.itensTanque].forEach(k => {
  base[k] = !!v[k];
  base[`${k}_obs`] = v[`${k}_obs`] || '';
});

const form = useForm(base);

// Devolve o nome `data` na requisicao: o contrato do backend nao muda.
form.transform(({ data_vistoria: dataVistoria, ...resto }) => ({ ...resto, data: dataVistoria }));

function submit() { form.put(route('tdap.frota.vistorias.update', v.id)); }
function cancelar() { router.visit(route('tdap.frota.vistorias.show', v.id)); }
</script>
