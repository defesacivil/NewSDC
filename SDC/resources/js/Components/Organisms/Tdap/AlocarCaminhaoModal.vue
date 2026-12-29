<template>
  <Modal :show="show" @close="$emit('close')">
    <div class="p-6">
      <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-1">{{ alocacao ? 'Editar alocação' : 'Alocar Caminhão ao Cronograma' }}</h3>
      <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Cronograma <span class="font-semibold">{{ cronogramaNumero }}</span></p>

      <form @submit.prevent="submit" class="space-y-4">
        <p v-if="erro" role="alert" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-900/20 dark:text-red-300">{{ erro }}</p>

        <!-- O caminhao e a chave da alocacao: para trocar, remova e aloque outro. -->
        <p v-if="alocacao" class="text-sm text-slate-700 dark:text-slate-300">
          Caminhão <span class="font-semibold">{{ alocacao.placa }}</span> ({{ Number(alocacao.capacidade_m3).toFixed(2) }} m³)
        </p>
        <div v-else>
          <InputLabel for="caminhao_id" value="Caminhão *" />
          <select
            id="caminhao_id"
            v-model="form.caminhao_id"
            class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm"
            required
          >
            <option :value="null">Selecione um caminhão</option>
            <option v-for="c in caminhoesDisponiveis" :key="c.id" :value="c.id">
              {{ c.placa }} — {{ c.marca || '' }} {{ c.modelo || '' }} ({{ Number(c.capacidade_m3).toFixed(2) }} m³)
            </option>
          </select>
          <p v-if="avisoCaminhoes" class="mt-1 text-xs" :class="situacaoCaminhoes === 'erro' ? 'text-red-600' : 'text-slate-500 dark:text-slate-400'">{{ avisoCaminhoes }}</p>
          <InputError :message="form.errors.caminhao_id" class="mt-2" />
        </div>

        <div>
          <InputLabel for="comunidade_id" value="Comunidade atendida" />
          <select
            id="comunidade_id"
            v-model="form.comunidade_id"
            class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm"
          >
            <option :value="null">Sem comunidade — informar os valores manualmente</option>
            <option v-if="comunidadeForaDaLista" :value="alocacao.comunidade_id">Comunidade atual (fora do cadastro ativo)</option>
            <option v-for="cm in comunidades" :key="cm.id" :value="cm.id">
              {{ cm.nome }}<template v-if="cm.pop_atendida"> ({{ cm.pop_atendida }} hab.)</template>
            </option>
          </select>
          <p v-if="comunidadeSelecionada && !comunidadeSelecionada.pop_atendida" class="mt-1 text-xs text-amber-600">
            Esta comunidade não tem população atendida cadastrada — os valores seguem manuais.
          </p>
          <InputError :message="form.errors.comunidade_id" class="mt-2" />
        </div>

        <div class="flex items-center justify-between">
          <p class="text-xs text-slate-500 dark:text-slate-400">
            <template v-if="podeCalcular">
              Calculado: {{ consumoDiario }} L/hab/dia × {{ dias }} dias × {{ comunidadeSelecionada.pop_atendida }} hab.
            </template>
            <template v-else>
              Informe os valores manualmente.
            </template>
          </p>
          <label v-if="podeCalcular" class="flex items-center gap-1.5 text-xs text-slate-500 cursor-pointer">
            <input type="checkbox" v-model="manual" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
            Manual
          </label>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <InputLabel for="agua_prevista" value="Água prevista (m³) *" />
            <TextInput id="agua_prevista" v-model="form.agua_prevista" type="number" step="0.01" min="0.01" class="mt-1 block w-full" :readonly="calculoAtivo" required />
            <InputError :message="form.errors.agua_prevista" class="mt-2" />
          </div>
          <div>
            <InputLabel for="num_viagens" value="Número de viagens *" />
            <TextInput id="num_viagens" v-model="form.num_viagens" type="number" min="1" max="10000" class="mt-1 block w-full" :readonly="calculoAtivo" required />
            <InputError :message="form.errors.num_viagens" class="mt-2" />
          </div>
        </div>

        <div>
          <InputLabel for="ordem" value="Ordem de exibição" />
          <TextInput id="ordem" v-model="form.ordem" type="number" min="0" max="255" class="mt-1 block w-full" />
          <InputError :message="form.errors.ordem" class="mt-2" />
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-700">
          <Button type="button" variant="secondary" @click="$emit('close')">Cancelar</Button>
          <Button variant="primary" size="md" type="submit" :disabled="form.processing">
            {{ form.processing ? 'Salvando...' : (alocacao ? 'Salvar' : 'Alocar') }}
          </Button>
        </div>
      </form>
    </div>
  </Modal>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import TextInput from '@/Components/TextInput.vue';
import { viagensNecessarias } from '@/Support/calculoViagensTdap';

const props = defineProps({
  show:             { type: Boolean, default: false },
  cronogramaId:     { type: [Number, String], required: true },
  cronogramaNumero: { type: String, default: '' },
  caminhoes:        { type: Array, default: () => [] },
  /** pronto | carregando | erro: situacao da busca de `caminhoes`. */
  situacaoCaminhoes: { type: String, default: 'pronto' },
  jaAlocados:       { type: Array, default: () => [] },
  comunidades:      { type: Array, default: () => [] },
  /** Alocacao em edicao (linha de cronograma.caminhoes); null = alocar novo. */
  alocacao:         { type: Object, default: null },
  /** Consumo por habitante/dia, em litros, vindo do cronograma. */
  consumoDiario:    { type: [Number, String], default: 20 },
  /** Dias de vigencia do cronograma. */
  dias:             { type: [Number, String], default: 30 },
});

const emit = defineEmits(['close', 'success']);

const form = useForm({
  cronograma_id: props.cronogramaId,
  caminhao_id: null,
  comunidade_id: null,
  agua_prevista: '',
  num_viagens: 1,
  ordem: 0,
});

/** Override: quem marca assume os dois numeros na mao. */
const manual = ref(false);
/** Regra de negocio recusada pelo servidor. */
const erro = ref('');

watch(() => props.cronogramaId, (v) => { form.cronograma_id = v; });

const comunidadeSelecionada = computed(
  () => props.comunidades.find((c) => Number(c.id) === Number(form.comunidade_id)) ?? null,
);

const caminhaoSelecionado = computed(
  () => props.alocacao ?? props.caminhoes.find((c) => Number(c.id) === Number(form.caminhao_id)) ?? null,
);

/**
 * O acervo importado aponta para comunidades que nao estao em `comunidades` (ou
 * estao inativas). Sem uma opcao propria o select ficaria em branco.
 */
const comunidadeForaDaLista = computed(() => Boolean(
  props.alocacao?.comunidade_id
  && !props.comunidades.some((c) => Number(c.id) === Number(props.alocacao.comunidade_id)),
));

/** Só dá para calcular com comunidade populada E caminhão escolhido. */
const podeCalcular = computed(() => Boolean(
  comunidadeSelecionada.value?.pop_atendida
  && Number(caminhaoSelecionado.value?.capacidade_m3) > 0,
));

const calculoAtivo = computed(() => podeCalcular.value && !manual.value);

/**
 * A formula e a do SDC legado (cronograma/create.blade.php), mantida ao pe da
 * letra para os numeros do sistema novo baterem com os do antigo:
 *
 *   agua_prevista = (consumo_diario * dias * pop_atendida) / 1000
 *   num_viagens   = agua_prevista / capacidade, com decimal abaixo de 0,5
 *                   para baixo e de 0,5 em diante para cima, piso de 1
 *                   (viagensNecessarias, espelho de CalculoDeViagens)
 *
 * As viagens saem da agua ja arredondada a 2 casas -- o mesmo valor que vai
 * ao servidor -- para a tela e o backend nunca discordarem no limite do 0,5.
 * No modo automatico o servidor recalcula e grava o numero dele.
 *
 * O consumo diario e por HABITANTE, nao do municipio inteiro -- 20 L/hab/dia e
 * a referencia de abastecimento emergencial. Tratar esse 20 como consumo total
 * era o que fazia o "fator" da tela anunciar 0,60 m3 para operacoes de
 * centenas de metros cubicos.
 *
 * O piso de 1 existe porque comunidade pequena da fracao de viagem, e meia
 * viagem nao se faz: o caminhao vai ou nao vai.
 */
function valoresCalculados() {
  const consumo = Number(props.consumoDiario) || 0;
  const dias = Number(props.dias) || 0;
  const populacao = Number(comunidadeSelecionada.value.pop_atendida) || 0;
  const capacidade = Number(caminhaoSelecionado.value.capacidade_m3);

  const aguaPrevista = ((consumo * dias * populacao) / 1000).toFixed(2);

  return { aguaPrevista, viagens: viagensNecessarias(aguaPrevista, capacidade) };
}

function recalcular() {
  if (!calculoAtivo.value) {
    return;
  }

  const { aguaPrevista, viagens } = valoresCalculados();
  form.agua_prevista = aguaPrevista;
  form.num_viagens = viagens;
}

/**
 * Ao abrir: em branco para alocar, com os valores gravados para editar. Na
 * edicao, numero gravado diferente do calculado foi digitado a mao: abre em
 * modo manual, senao abrir e salvar trocaria o valor contratado sem ninguem pedir.
 */
watch(() => props.show, (aberto) => {
  if (!aberto) return;

  const a = props.alocacao;
  form.clearErrors();
  erro.value = '';
  form.caminhao_id = a?.caminhao_id ?? null;
  form.comunidade_id = a?.comunidade_id ?? null;
  form.agua_prevista = a ? Number(a.agua_prevista).toFixed(2) : '';
  form.num_viagens = a?.num_viagens ?? 1;
  form.ordem = a?.ordem ?? 0;

  manual.value = false;
  if (a && podeCalcular.value) {
    const { aguaPrevista, viagens } = valoresCalculados();
    manual.value = Number(aguaPrevista) !== Number(a.agua_prevista) || viagens !== Number(a.num_viagens);
  }
});

watch([() => form.comunidade_id, () => form.caminhao_id, manual], recalcular);

const caminhoesDisponiveis = computed(() => {
  const set = new Set((props.jaAlocados || []).map(Number));
  return props.caminhoes.filter(c => !set.has(Number(c.id)));
});

const avisoCaminhoes = computed(() => {
  if (props.situacaoCaminhoes === 'erro') return 'Não foi possível carregar os caminhões. Feche e tente de novo.';
  if (caminhoesDisponiveis.value.length) return '';
  return props.situacaoCaminhoes === 'carregando'
    ? 'Carregando caminhões...'
    : 'Nenhum outro caminhão ativo do prestador para alocar.';
});

function submit() {
  erro.value = '';
  const [metodo, url] = props.alocacao
    ? ['put', route('tdap.crono_caminhoes.update', props.alocacao.id)]
    : ['post', route('tdap.crono_caminhoes.store')];

  form.transform((dados) => ({ ...dados, num_viagens_calculado: calculoAtivo.value })).submit(metodo, url, {
    preserveScroll: true,
    onSuccess: (page) => {
      // Regra de negocio volta como flash, que o Inertia trata como sucesso:
      // mantem o modal aberto com o que foi digitado.
      if (page.props.flash?.error) {
        erro.value = page.props.flash.error;
        return;
      }
      emit('success');
      emit('close');
    },
  });
}
</script>
