<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import BasePrintModal from '@/Components/Organisms/Print/BasePrintModal.vue';
import PrintHeader from '@/Components/Organisms/Print/Sections/PrintHeader.vue';
import PrintSection from '@/Components/Organisms/Print/Sections/PrintSection.vue';
import PrintRecibo from '@/Components/Organisms/Print/Sections/PrintRecibo.vue';
import { ApiPaeProtocoloRepository } from '@/infrastructure/pae/ApiPaeProtocoloRepository';
import { useMobile } from '@/Composables/useMobile';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  // Linha da lista (mapProtocolo): daqui saem so o id e o numero. O documento vem da
  // emissao do servidor (EmissaoProtocolo), a mesma fonte do e-mail da notificacao.
  protocolo: {
    type: Object,
    default: null,
  },
});

defineEmits(['close']);

// A janela de impressao leva so o CSS do BasePrintModal: o resto vai inline. A linha
// nao se parte entre paginas, o titulo de grupo nao fica sozinho no pe da pagina e o
// texto longo mantem as quebras digitadas (palavra sem espaco, como um link, tambem quebra).
const SEM_QUEBRA = 'break-inside: avoid; page-break-inside: avoid;';
const JUNTO_DO_SEGUINTE = 'break-after: avoid; page-break-after: avoid;';
const TEXTO_LONGO = 'white-space: pre-wrap; text-align: justify; overflow-wrap: anywhere;';
// Quem gravou a resposta do checklist e quando.
const REGISTRO = 'font-size: 8px; color: #555; margin-top: 2px;';
const RESOLUCAO = 'Resolução GMG nº 83/2024';

const repositorio = new ApiPaeProtocoloRepository();
const emissao = ref(null);
const carregando = ref(false);
const erro = ref('');
const pronto = ref(false);
let pedido = 0;

// No celular o BasePrintModal manda para outra aba o que estiver desenhado no
// instante em que abre: ali ele so abre com o documento ja na tela. No computador
// abre na hora, com o "Carregando dados..." enquanto a emissao chega.
const { isMobile } = useMobile();
const mostrar = computed(() => props.show && (pronto.value || !isMobile.value));

// Busca a cada abertura: o protocolo pode ter mudado depois que a lista carregou.
watch(
  () => (props.show ? (props.protocolo?.id ?? null) : null),
  async (id) => {
    const atual = ++pedido;
    emissao.value = null;
    erro.value = '';
    pronto.value = false;
    carregando.value = id !== null;
    if (id === null) return;

    try {
      const dados = await repositorio.getEmissao(id);
      if (atual === pedido) emissao.value = dados;
    } catch {
      if (atual === pedido) erro.value = 'Não foi possível carregar os dados do protocolo. Feche e tente de novo.';
    }
    if (atual !== pedido) return;
    carregando.value = false;
    await nextTick();
    if (atual === pedido) pronto.value = true;
  },
  { immediate: true },
);

const numero = computed(() => emissao.value?.numero || props.protocolo?.protocoloNumero || '');
const documentTitle = computed(() => `Protocolo PAE - ${numero.value || 'N/A'}`);
const checklist = computed(() => emissao.value?.checklist ?? null);

// Dois campos por linha, como nas outras impressoes; o que sobra ocupa a linha toda.
// O rotulo vem como na tela (uppercase no preview; a janela de impressao ja tem no CSS).
function emPares(campos) {
  const lista = campos ?? [];
  const linhas = [];
  for (let i = 0; i < lista.length; i += 2) linhas.push(lista.slice(i, i + 2));
  return linhas;
}
</script>

<template>
  <BasePrintModal
    :show="mostrar"
    title="Imprimir Protocolo PAE"
    :document-title="documentTitle"
    :loading="carregando"
    @close="$emit('close')"
  >
    <div v-if="emissao" class="container mx-auto">
      <div class="card border-2 border-black">
        <PrintHeader
          titulo="SISTEMA INTEGRADO DE DEFESA CIVIL"
          subtitulo="PLANO DE AÇÃO DE EMERGÊNCIA - PAE"
          :numero="numero"
          label-numero="PROTOCOLO"
        />

        <div class="card-body p-0">
          <PrintSection v-if="emissao.protocolo?.length || emissao.observacoes" titulo="DADOS DO PROTOCOLO">
            <table class="bos-table">
              <tbody>
                <tr v-for="(linha, i) in emPares(emissao.protocolo)" :key="`protocolo-${i}`" :style="SEM_QUEBRA">
                  <template v-for="campo in linha" :key="campo.rotulo">
                    <td class="field-label uppercase" width="18%">{{ campo.rotulo }}</td>
                    <td class="field-value" :width="linha.length === 1 ? null : '32%'" :colspan="linha.length === 1 ? 3 : 1">{{ campo.valor }}</td>
                  </template>
                </tr>
                <tr v-if="emissao.observacoes">
                  <td class="field-label" width="18%">OBSERVAÇÕES</td>
                  <td class="field-value" colspan="3" :style="TEXTO_LONGO">{{ emissao.observacoes }}</td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection v-if="emissao.informacoes?.length" titulo="INFORMAÇÕES BÁSICAS">
            <table class="bos-table">
              <tbody>
                <tr v-for="(linha, i) in emPares(emissao.informacoes)" :key="`informacoes-${i}`" :style="SEM_QUEBRA">
                  <template v-for="campo in linha" :key="campo.rotulo">
                    <td class="field-label uppercase" width="18%">{{ campo.rotulo }}</td>
                    <td class="field-value" :width="linha.length === 1 ? null : '32%'" :colspan="linha.length === 1 ? 3 : 1">{{ campo.valor }}</td>
                  </template>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection v-if="emissao.municipios?.length" titulo="MUNICÍPIOS DA ZAS E DA ZSS">
            <table class="bos-table">
              <thead>
                <tr>
                  <td class="field-label" width="6%">Nº</td>
                  <td class="field-label" width="64%">MUNICÍPIO</td>
                  <td class="field-label" width="30%">ZONA</td>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(municipio, i) in emissao.municipios" :key="municipio.municipio" :style="SEM_QUEBRA">
                  <td class="field-value">{{ i + 1 }}</td>
                  <td class="field-value">{{ municipio.municipio }}</td>
                  <td class="field-value">{{ municipio.zona }}</td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection v-if="checklist" titulo="CHECKLIST GMG 83">
            <table class="bos-table">
              <tbody>
                <tr :style="SEM_QUEBRA">
                  <td class="field-label" width="18%">ITENS RESPONDIDOS</td>
                  <td class="field-value" width="32%">{{ checklist.respondidos }} de {{ checklist.total }}</td>
                  <td class="field-label" width="18%">PENDÊNCIAS A CORRIGIR</td>
                  <td class="field-value" width="32%">{{ checklist.pendencias.length }}</td>
                </tr>
              </tbody>
            </table>

            <PrintSection v-if="checklist.pendencias.length" titulo="PENDÊNCIAS A CORRIGIR" is-subsection>
              <table class="bos-table">
                <thead>
                  <tr>
                    <td class="field-label" width="8%">ITEM</td>
                    <td class="field-label" width="12%">PASTA</td>
                    <td class="field-label" width="40%">REQUISITO</td>
                    <td class="field-label" width="40%">O QUE CORRIGIR</td>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in checklist.pendencias" :key="item.codigo" :style="SEM_QUEBRA">
                    <td class="field-value">{{ item.codigo }}</td>
                    <td class="field-value">{{ item.pasta }}</td>
                    <td class="field-value">{{ item.texto }}<template v-if="item.artigos"> ({{ item.artigos }} da {{ RESOLUCAO }})</template></td>
                    <td class="field-value" :style="TEXTO_LONGO">{{ item.observacao }}</td>
                  </tr>
                </tbody>
              </table>
            </PrintSection>

            <!-- O checklist inteiro, como esta no banco: pasta a pasta, na ordem e nos grupos da tela.
                 O nome da pasta fica no cabecalho da tabela, que se repete a cada pagina. -->
            <table v-for="pasta in checklist.pastas" :key="pasta.nome" class="bos-table">
              <thead>
                <tr>
                  <td class="subsection-title" colspan="4">{{ pasta.nome }} · {{ pasta.titulo }} ({{ pasta.respondidos }} de {{ pasta.total }} respondidos)</td>
                </tr>
                <tr v-if="pasta.preenchida">
                  <td class="field-label" width="7%">ITEM</td>
                  <td class="field-label" width="45%">REQUISITO</td>
                  <td class="field-label" width="12%">RESPOSTA</td>
                  <td class="field-label" width="36%">OBSERVAÇÃO</td>
                </tr>
              </thead>
              <tbody v-if="!pasta.preenchida">
                <tr>
                  <td class="field-value" colspan="4">Nenhum item preenchido nesta pasta.</td>
                </tr>
              </tbody>
              <tbody v-for="grupo in pasta.grupos" :key="`${pasta.nome}-${grupo.titulo}`">
                <tr v-if="pasta.grupos.length > 1" :style="`${SEM_QUEBRA} ${JUNTO_DO_SEGUINTE}`">
                  <td class="field-label" colspan="4">{{ grupo.titulo }}</td>
                </tr>
                <tr v-for="item in grupo.itens" :key="item.codigo" :style="item.pergunta ? SEM_QUEBRA : null">
                  <td class="field-value">{{ item.codigo }}</td>
                  <template v-if="item.pergunta">
                    <td class="field-value">{{ item.texto }}</td>
                    <td class="field-value" :style="item.marca ? 'font-weight: bold;' : null">
                      {{ item.resposta }}
                      <div v-if="item.marca" style="font-size: 8px;">{{ item.marca }}</div>
                    </td>
                    <td class="field-value">
                      <div v-if="item.observacao" :style="TEXTO_LONGO">{{ item.observacao }}</div>
                      <div v-if="item.registro" :style="REGISTRO">{{ item.registro }}</div>
                    </td>
                  </template>
                  <!-- Texto livre (como as Observacoes gerais) pode ser longo: ocupa a linha e se parte entre paginas. -->
                  <td v-else class="field-value" colspan="3">
                    <div style="font-weight: bold;">{{ item.texto }}</div>
                    <div v-if="item.observacao" :style="TEXTO_LONGO">{{ item.observacao }}</div>
                    <div v-if="item.registro" :style="REGISTRO">{{ item.registro }}</div>
                  </td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection v-if="emissao.notificacoes?.length" titulo="NOTIFICAÇÕES">
            <table class="bos-table">
              <thead>
                <tr>
                  <td class="field-label" width="7%">CICLO</td>
                  <td class="field-label" width="25%">PROCESSO SEI</td>
                  <td class="field-label" width="13%">EMISSÃO</td>
                  <td class="field-label" width="20%">PRAZO FINAL</td>
                  <td class="field-label" width="35%">SITUAÇÃO</td>
                </tr>
              </thead>
              <tbody v-for="notificacao in emissao.notificacoes" :key="notificacao.ciclo" :style="SEM_QUEBRA">
                <tr>
                  <td class="field-value">{{ notificacao.ciclo }}</td>
                  <td class="field-value">{{ notificacao.num_sei }}</td>
                  <td class="field-value">{{ notificacao.emissao }}</td>
                  <td class="field-value">{{ notificacao.prazo_final }}</td>
                  <td class="field-value">{{ notificacao.situacao }}</td>
                </tr>
                <tr v-if="notificacao.pendencias">
                  <td class="field-label" colspan="2">PENDÊNCIAS COBRADAS</td>
                  <td class="field-value" colspan="3">{{ notificacao.pendencias }}</td>
                </tr>
                <tr v-for="(dilacao, i) in notificacao.dilacoes" :key="`dilacao-${notificacao.ciclo}-${i}`">
                  <td class="field-label" colspan="2">DILAÇÃO</td>
                  <td class="field-value" colspan="3">{{ dilacao }}</td>
                </tr>
                <tr v-if="notificacao.obs">
                  <td class="field-label" colspan="2">OBSERVAÇÃO</td>
                  <td class="field-value" colspan="3" :style="TEXTO_LONGO">{{ notificacao.obs }}</td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection v-if="emissao.ccpae?.length" titulo="CCPAE">
            <table class="bos-table">
              <tbody>
                <tr v-for="(linha, i) in emPares(emissao.ccpae)" :key="`ccpae-${i}`" :style="SEM_QUEBRA">
                  <template v-for="campo in linha" :key="campo.rotulo">
                    <td class="field-label uppercase" width="18%">{{ campo.rotulo }}</td>
                    <td class="field-value" :width="linha.length === 1 ? null : '32%'" :colspan="linha.length === 1 ? 3 : 1">{{ campo.valor }}</td>
                  </template>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintRecibo
            :numero-documento="numero"
            tipo-documento="Protocolo PAE"
            :data-criacao="emissao.criado_em"
          />
        </div>
      </div>
    </div>

    <div v-else-if="erro" class="text-center py-12 text-red-700 dark:text-red-300">
      {{ erro }}
    </div>

    <div v-else class="text-center py-12 text-gray-600 dark:text-gray-400">
      Nenhum protocolo selecionado
    </div>
  </BasePrintModal>
</template>
