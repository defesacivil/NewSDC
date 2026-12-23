<script setup>
defineProps({
  titulo: {
    type: String,
    default: 'SISTEMA INTEGRADO DE DEFESA CIVIL',
  },
  subtitulo: {
    type: String,
    default: 'DOCUMENTO',
  },
  numero: {
    type: String,
    default: null,
  },
  labelNumero: {
    type: String,
    default: 'DOC',
  },
  logoSrc: {
    type: String,
    default: '/imgs/logo_dc.webp',
  },
});
</script>

<template>
  <div class="card-header bg-primary text-white p-3" style="background-color: #003d82 !important;">
    <!--
      Layout em estilo inline, e nao em classes do Tailwind: a janela de impressao
      (BasePrintModal) so tem o CSS de impressao. Com as classes, o PDF perdia o
      flex e o brasao caia acima do titulo, que ficava alinhado a esquerda.
      O line-height 1.5 e o que o modal ja herda do Tailwind.
    -->
    <div style="display: flex; align-items: center; justify-content: space-between; line-height: 1.5;">
      <div style="flex: 0 0 80px;">
        <img :src="logoSrc" alt="Defesa Civil MG" class="brasao-logo" style="display: block; max-width: 70px; height: auto;">
      </div>
      <!--
        Na folha A4 a coluna do titulo tem uns 360px: a fonte acompanha a largura
        da coluna (cqi) e nunca passa do tamanho do modal (rem). Assim o titulo do
        PAE cabe numa linha; um mais longo quebra em linhas equilibradas (balance).
      -->
      <div style="flex: 1 1 auto; container-type: inline-size; text-align: center; text-wrap: balance; padding: 0 12px;">
        <h5 style="margin: 0 0 8px; font-size: min(1.1rem, 3.9cqi); font-weight: bold; color: #fff;">{{ titulo }}</h5>
        <h4 style="margin: 0; font-size: min(1.3rem, 4.6cqi); font-weight: bold; color: #fff;">{{ subtitulo }}</h4>
      </div>
      <div style="flex: 0 0 150px; text-align: right;">
        <!-- O numero nao quebra no meio (ex.: 16.12.2026- / 0028-001); se faltar espaco, desce inteiro. -->
        <div v-if="numero" style="display: inline-block; padding: 4px 8px; font-size: 0.75rem; background-color: #f5f5f5; color: #333;">
          <strong>{{ labelNumero }}:</strong> <span style="white-space: nowrap;">{{ numero }}</span>
        </div>
      </div>
    </div>
    <!--
      Resumo opcional abaixo do titulo (ex.: dados-chave do documento). A janela
      de impressao nao carrega o CSS da aplicacao, entao o conteudo do slot deve
      vir com estilo inline.
    -->
    <div v-if="$slots.default" style="margin-top: 10px;">
      <slot />
    </div>
  </div>
</template>
