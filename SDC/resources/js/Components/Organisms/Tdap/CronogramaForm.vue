<template>
  <form @submit.prevent="$emit('submit', form)" class="space-y-6">
    <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
      <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Vínculos contratuais</h3>
      <p class="text-xs text-slate-500 mb-4">Escolha a Ata e o Lote — Município, Prestador e Valor Unitário serão preenchidos automaticamente pelo Lote.</p>

      <!--
        Numero, Empenho e Nota de Empenho vinham num bloco "Identificacao"
        separado, logo acima. Sao o mesmo assunto que Ata e Lote -- de qual
        contrato esta operacao nasce -- e o bloco proprio so somava um titulo e
        uma dobra de rolagem entre campos que se leem juntos.
      -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div>
          <InputLabel for="numero" value="Número *" />
          <TextInput id="numero" v-model="form.numero" type="text" class="mt-1 block w-full uppercase" :class="fieldCls(form.numero, form.errors.numero)" maxlength="20" placeholder="Ex: 0001/2026" required />
          <InputError :message="form.errors.numero" class="mt-2" />
        </div>
        <!--
          Um campo de empenho so, e ele grava em `nota_empenho`.
          A escolha nao e arbitraria: das 104 linhas da base, `nota_empenho`
          esta preenchida em 104 (numero do empenho ou "S/EMPENHO") e `empenho`
          em ZERO. Manter o input de `empenho` e esconder o de `nota_empenho`
          deixaria na tela justamente o campo que a operacao nunca usou, e
          tiraria de vista o unico que ela preenche.
          A coluna `empenho` continua no banco, so nao aparece no formulario.
        -->
        <div>
          <InputLabel for="nota_empenho" value="Empenho" />
          <TextInput id="nota_empenho" v-model="form.nota_empenho" type="text" class="mt-1 block w-full" :class="fieldCls(form.nota_empenho, form.errors.nota_empenho)" maxlength="50" placeholder="Ex: 2320 ou S/EMPENHO" />
          <InputError :message="form.errors.nota_empenho" class="mt-2" />
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <InputLabel for="ata_id" value="Ata *" />
          <select id="ata_id" v-model="form.ata_id" class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm" :class="fieldCls(form.ata_id, form.errors.ata_id)" required @change="onAtaChange">
            <option :value="null">Selecione a Ata</option>
            <option v-for="a in atas" :key="a.id" :value="a.id">
              {{ a.numero }}<template v-if="a.dt_inicio && a.dt_final"> ({{ fmtDate(a.dt_inicio) }} – {{ fmtDate(a.dt_final) }})</template>
            </option>
          </select>
          <p v-if="avisoAta" role="status" class="mt-1 text-xs text-amber-600">{{ avisoAta }}</p>
          <InputError :message="form.errors.ata_id" class="mt-2" />
        </div>
        <div>
          <InputLabel for="lote_id" value="Lote *" />
          <select id="lote_id" v-model="form.lote_id" class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm" :class="fieldCls(form.lote_id, form.errors.lote_id)" required :disabled="!form.ata_id" @change="onLoteChange">
            <option :value="null">{{ form.ata_id ? 'Selecione o Lote' : 'Selecione a Ata primeiro' }}</option>
            <option v-for="l in lotesDaAta" :key="l.id" :value="l.id">
              {{ l.numero }} — {{ (l.municipios ?? []).map(m => m.nome).join(', ') }} ({{ l.prestador?.nome }})
            </option>
          </select>
          <InputError :message="form.errors.lote_id" class="mt-2" />
        </div>
        <!--
          O lote atende varios municipios: o cronograma e emitido para UM deles,
          entao aqui e uma escolha restrita a lista do lote (antes era um campo
          somente-leitura com o municipio unico do lote).
        -->
        <div>
          <InputLabel for="municipio_id" value="Município *" />
          <select id="municipio_id" v-model="form.municipio_id" class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm" :class="fieldCls(form.municipio_id, form.errors.municipio_id)" required :disabled="!form.lote_id" @change="onMunicipioChange">
            <option :value="null">{{ form.lote_id ? 'Selecione o Município' : 'Selecione o Lote primeiro' }}</option>
            <option v-for="m in municipiosDoLote" :key="m.id" :value="m.id">
              {{ m.nome }}<span v-if="m.uf">/{{ m.uf }}</span>
            </option>
          </select>
          <p v-if="form.lote_id && municipiosDoLote.length === 0" class="mt-1 text-xs text-amber-600">
            Este lote não tem municípios vinculados. Edite o lote para informá-los.
          </p>
          <InputError :message="form.errors.municipio_id" class="mt-2" />
        </div>
        <div>
          <InputLabel value="Prestador (auto)" />
          <div class="mt-1 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/40 text-sm text-slate-700 dark:text-slate-300 min-h-[2.5rem]" :class="fieldCls(loteSelecionado?.prestador?.id, form.errors.prestador_id)">
            <span v-if="loteSelecionado?.prestador">{{ loteSelecionado.prestador.nome }} <span class="text-xs text-slate-500">({{ loteSelecionado.prestador.cnpj }})</span></span>
            <span v-else class="text-slate-400">—</span>
          </div>
          <InputError :message="form.errors.prestador_id" class="mt-2" />
        </div>
        <div>
          <InputLabel value="Valor Unitário (auto)" />
          <div class="mt-1 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/40 text-sm text-slate-700 dark:text-slate-300 min-h-[2.5rem]" :class="valorUnitario !== null ? '!border-2 !border-emerald-500/60' : ''">
            <span v-if="valorUnitario !== null">{{ fmtMoeda(valorUnitario) }} / m³</span>
            <span v-else class="text-slate-400">—</span>
          </div>
        </div>
      </div>
    </div>

    <!--
      Pontos de captacao: de onde os caminhoes tiram a agua. Vem do PMDA
      aprovado do municipio (regra no backend, PoliticaPontoCaptacao) e o
      cronograma pode usar mais de um.
    -->
    <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
      <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-1">Pontos de Captação *</h3>
      <p class="text-xs text-slate-500 mb-4">
        <template v-if="exigePmda">Pontos ativos do PMDA aprovado do município. Selecione um ou mais.</template>
        <template v-else>Pontos ativos do município. Selecione um ou mais.</template>
      </p>
      <PontosCaptacaoSelector
        v-model="form.ponto_captacao_ids"
        :pontos="pontosDoMunicipio"
        :municipio-id="form.municipio_id"
        :cronograma-id="cronogramaId"
        :origem="origem"
        :disabled="!form.municipio_id"
        :exige-pmda="exigePmda"
        :error="erroPontos"
      />
    </div>

    <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
      <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Vigência e Volume</h3>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <InputLabel for="dt_inicio" value="Data Inicial *" />
          <DatePicker v-model="form.dt_inicio" :error="!!form.errors.dt_inicio" extra-class="mt-1 w-full" />
          <InputError :message="form.errors.dt_inicio" class="mt-2" />
        </div>
        <div>
          <InputLabel for="dt_final" value="Data Final *" />
          <DatePicker v-model="form.dt_final" :error="!!form.errors.dt_final" extra-class="mt-1 w-full" />
          <InputError :message="form.errors.dt_final" class="mt-2" />
        </div>
        <div>
          <InputLabel for="dias" value="Dias *" />
          <TextInput id="dias" v-model="form.dias" type="number" min="1" max="1000" class="mt-1 block w-full" :class="fieldCls(form.dias, form.errors.dias)" required />
          <InputError :message="form.errors.dias" class="mt-2" />
        </div>
        <div>
          <InputLabel for="consumo_diario" value="Consumo diário (Litros) *" />
          <TextInput id="consumo_diario" v-model="form.consumo_diario" type="number" step="0.01" min="0.01" class="mt-1 block w-full" :class="fieldCls(form.consumo_diario, form.errors.consumo_diario)" required />
          <InputError :message="form.errors.consumo_diario" class="mt-2" />
        </div>
        <div>
          <div class="flex items-center justify-between">
            <InputLabel for="fator" value="Fator (m³)" />
            <label class="flex items-center gap-1.5 text-xs text-slate-500 cursor-pointer">
              <input type="checkbox" v-model="form.usar_fator_manual" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
              Manual
            </label>
          </div>
          <TextInput id="fator" v-model="form.fator" type="number" step="0.01" min="0.01" class="mt-1 block w-full" :class="form.usar_fator_manual ? fieldCls(form.fator, form.errors.fator) : ''" :readonly="!form.usar_fator_manual" :tabindex="form.usar_fator_manual ? 0 : -1" />
          <p class="mt-1 text-xs text-slate-400">Automático: (consumo × dias) ÷ 1000</p>
          <InputError :message="form.errors.fator" class="mt-2" />
        </div>
        <!--
          Estes dois cartoes mostram o FATOR e o que ele vale em reais, nao o
          volume do cronograma. O volume contratado e a soma da agua prevista
          dos caminhoes alocados, e nesta tela ainda nao existe caminhao nenhum
          (a alocacao vem depois, na ficha). Chamar o fator de "volume
          contratado" aqui era o que fazia o card do dashboard e o CSV
          anunciarem 0,60 m³ para operacoes de centenas de metros cubicos.
        -->
        <div class="flex flex-col gap-2">
          <div class="w-full rounded-md border border-blue-200 dark:border-blue-500/30 bg-blue-50 dark:bg-blue-500/10 px-3 py-2">
            <p class="text-xs text-blue-700 dark:text-blue-300">Fator aplicado</p>
            <p class="text-lg font-semibold text-blue-700 dark:text-blue-200">{{ fmtNum(fatorAplicado) }} m³</p>
          </div>
          <div class="w-full rounded-md border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-3 py-2">
            <p class="text-xs text-emerald-700 dark:text-emerald-300">Valor por fator</p>
            <p class="text-lg font-semibold text-emerald-700 dark:text-emerald-200">{{ valorDoFator !== null ? fmtMoeda(valorDoFator) : '—' }}</p>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400">
            O volume contratado é a soma da água prevista dos caminhões, definida
            na ficha do cronograma após a alocação.
          </p>
        </div>
      </div>
    </div>

    <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
      <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Prorrogação <span class="text-xs font-normal text-slate-400">(opcional)</span></h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <InputLabel for="dt_inicio_prorrogacao" value="Data Início da Prorrogação" />
          <DatePicker v-model="form.dt_inicio_prorrogacao" :error="!!form.errors.dt_inicio_prorrogacao" extra-class="mt-1 w-full" />
          <InputError :message="form.errors.dt_inicio_prorrogacao" class="mt-2" />
        </div>
        <div>
          <InputLabel for="dt_final_prorrogacao" value="Data Final da Prorrogação" />
          <DatePicker v-model="form.dt_final_prorrogacao" :error="!!form.errors.dt_final_prorrogacao" extra-class="mt-1 w-full" />
          <InputError :message="form.errors.dt_final_prorrogacao" class="mt-2" />
        </div>
      </div>
    </div>

    <div class="bg-white dark:bg-slate-900/40 rounded-xl p-6 border border-slate-200 dark:border-slate-700/40">
      <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Justificativa e Observações</h3>
      <div class="space-y-4">
        <div>
          <InputLabel for="justificativa" value="Justificativa" />
          <textarea id="justificativa" v-model="form.justificativa" rows="3" maxlength="5000" class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm" :class="fieldCls(form.justificativa, form.errors.justificativa)" />
          <InputError :message="form.errors.justificativa" class="mt-2" />
        </div>
        <div>
          <InputLabel for="observacao" value="Observação" />
          <textarea id="observacao" v-model="form.observacao" rows="2" maxlength="5000" class="mt-1 block w-full border-slate-300 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-200 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm" :class="fieldCls(form.observacao, form.errors.observacao)" />
          <InputError :message="form.errors.observacao" class="mt-2" />
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-3">
      <Button type="button" variant="secondary" @click="$emit('cancel')">Cancelar</Button>
      <Button variant="primary" size="md" type="submit" :disabled="form.processing">
        {{ form.processing ? 'Salvando...' : submitLabel }}
      </Button>
    </div>
  </form>
</template>

<script setup>
import { computed, watch } from 'vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import TextInput from '@/Components/TextInput.vue';
import DatePicker from '@/Components/Form/DatePicker.vue';
import PontosCaptacaoSelector from '@/Components/Organisms/Tdap/PontosCaptacaoSelector.vue';
import { formatarDia as fmtDate, hojeISO } from '@/Support/dataLocal';

const props = defineProps({
  form:           { type: Object, required: true },
  atas:           { type: Array, default: () => [] },
  lotes:          { type: Array, default: () => [] },
  // Agrupado por municipio e ja filtrado pelo backend: { [municipio_id]: [ponto, ...] }.
  pontosCaptacao: { type: [Object, Array], default: () => ({}) },
  exigePmda:      { type: Boolean, default: true },
  cronogramaId:   { type: [Number, String], default: null },
  origem:         { type: String, default: 'create' },
  submitLabel:    { type: String, default: 'Salvar' },
});

defineEmits(['submit', 'cancel']);

// Afordancia visual: vermelho se houver erro de validacao (ao salvar),
// verde quando preenchido, padrao caso contrario. !important para vencer
// as regras .dark dos inputs (especificidade maior pelo .dark).
function fieldCls(v, err) {
  if (err) return '!border-2 !border-red-500/70';
  const preenchido = v !== null && v !== undefined && v !== '' && !(typeof v === 'number' && v === 0);
  return preenchido ? '!border-2 !border-emerald-500/60' : '';
}

// Aviso, nao bloqueio: a operacao corrente usa ata vencida (ver
// Cronograma::getAvisoAtaAttribute). Compara por dia, como o servidor.
const avisoAta = computed(() => {
  const ata = props.atas.find(a => Number(a.id) === Number(props.form.ata_id));
  const fim = String(ata?.dt_final ?? '').slice(0, 10);
  if (!fim) return '';
  if (fim < hojeISO()) return `Esta ata venceu em ${fmtDate(fim)}. Você pode continuar, mas confira se é a ata certa.`;
  if (String(props.form.dt_final ?? '').slice(0, 10) > fim) return `A data final do cronograma passa do fim desta ata (${fmtDate(fim)}).`;
  return '';
});

const lotesDaAta = computed(() => props.lotes.filter(l => Number(l.ata_id) === Number(props.form.ata_id)));

const loteSelecionado = computed(() => props.lotes.find(l => Number(l.id) === Number(props.form.lote_id)) ?? null);

const municipiosDoLote = computed(() => loteSelecionado.value?.municipios ?? []);

const valorUnitario = computed(() => {
  const v = loteSelecionado.value?.valor_m3;
  return (v === undefined || v === null) ? null : Number(v);
});

const pontosDoMunicipio = computed(() => {
  if (!props.form.municipio_id) return [];
  return props.pontosCaptacao[props.form.municipio_id] ?? [];
});

// A validacao responde no campo (`ponto_captacao_ids`) ou por item
// (`ponto_captacao_ids.N`, quando um ponto especifico e recusado).
const erroPontos = computed(() => {
  const errors = props.form.errors ?? {};
  if (errors.ponto_captacao_ids) return errors.ponto_captacao_ids;
  const chave = Object.keys(errors).find(k => k.startsWith('ponto_captacao_ids.'));
  return chave ? errors[chave] : '';
});

function limparPontos() {
  props.form.ponto_captacao_ids = [];
  if (props.form.errors) {
    Object.keys(props.form.errors)
      .filter(k => k.startsWith('ponto_captacao_ids'))
      .forEach(k => { props.form.errors[k] = undefined; });
  }
}

const fatorAuto = computed(() => {
  const c = Number(props.form.consumo_diario || 0);
  const d = Number(props.form.dias || 0);
  return Math.round((c * d / 1000) * 100) / 100;
});

/** O fator que sera gravado: o digitado (modo manual) ou o calculado. */
const fatorAplicado = computed(() => {
  return props.form.usar_fator_manual ? Number(props.form.fator || 0) : fatorAuto.value;
});

/** Quanto vale o fator ao preco unitario do lote. Nao e o valor do contrato. */
const valorDoFator = computed(() => {
  if (valorUnitario.value === null) return null;
  return fatorAplicado.value * valorUnitario.value;
});

// Mantem o campo fator sincronizado com o calculo automatico quando nao for manual.
watch([fatorAuto, () => props.form.usar_fator_manual], () => {
  if (!props.form.usar_fator_manual) {
    props.form.fator = fatorAuto.value;
  }
}, { immediate: true });

function onAtaChange() {
  props.form.lote_id = null;
  props.form.municipio_id = null;
  props.form.prestador_id = null;
  if (props.form.errors) {
    props.form.errors.lote_id = undefined;
    props.form.errors.municipio_id = undefined;
    props.form.errors.prestador_id = undefined;
  }
  limparPontos();
}

function onLoteChange() {
  const l = loteSelecionado.value;
  if (l) {
    const municipios = l.municipios ?? [];
    // Com um unico municipio no lote nao ha escolha a fazer; com varios, o
    // usuario seleciona no campo Municipio.
    props.form.municipio_id = municipios.length === 1 ? municipios[0].id : null;
    props.form.prestador_id = l.prestador?.id ?? l.prestador_id;
  } else {
    props.form.municipio_id = null;
    props.form.prestador_id = null;
  }
  // Ponto depende do municipio; limpa para evitar inconsistencia.
  limparPontos();
}

function onMunicipioChange() {
  // Ponto de captacao e por municipio.
  limparPontos();
}

function fmtNum(v) {
  return Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtMoeda(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}
</script>
