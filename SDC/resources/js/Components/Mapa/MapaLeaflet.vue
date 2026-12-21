<template>
  <div class="mapa-leaflet-wrapper">
    <div :id="idMapa" class="mapa-leaflet"></div>

    <div v-if="$slots.legenda" class="mapa-leaflet-legenda">
      <slot name="legenda" />
    </div>
  </div>
</template>

<script setup>
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { nextTick, onBeforeUnmount, onMounted, watch } from 'vue';

/**
 * Mapa Leaflet unico, consumido pelas paginas de Sismos, Inmet, Geoespacial e do painel de indicadores.
 *
 * Antes cada pagina montava o proprio L.map com o mesmo tile e o mesmo
 * circleMarker. A de Inmet ainda esquecia o onBeforeUnmount, entao a instancia
 * do mapa sobrevivia a navegacao, segurando listeners e nos de DOM.
 *
 * O popup chega ESTRUTURADO, nao como HTML pronto: quem monta a string aqui e o
 * componente, que escapa cada valor. Nome de estacao e regiao de catalogo vem de
 * fonte externa, e deixar cada pagina montar HTML espalharia essa
 * responsabilidade -- foi assim que a pagina de Sismos acabou com um escapar()
 * proprio.
 */
const props = defineProps({
  /**
   * [{ id, latitude, longitude, cor, raio, opacidade, popup: { titulo, linhas: [{rotulo, valor}] } }]
   */
  pontos: { type: Array, default: () => [] },
  /**
   * [{ id, geojson, cor, rotulo, estilo, popup }] — geojson tem de ser OBJETO
   * ja decodificado.
   *
   * Campos opcionais, todos retrocompativeis: `estilo` { color, weight,
   * fillColor, fillOpacity, frente, interactive } sobrepoe o estilo padrao
   * derivado de `cor` (interactive: false so vale na criacao da camada);
   * `popup` estruturado (mesmo formato dos pontos) tem precedencia sobre
   * `rotulo`. Com `id` estavel e o MESMO objeto geojson entre desenhos, so o
   * estilo e reaplicado (setStyle) em vez de recriar a camada -- o que importa
   * com centenas de poligonos. Um `clique-poligono` carrega o `id`.
   *
   * O PDO do Postgres entrega coluna jsonb como STRING, entao quem consome a
   * matview precisa dar JSON.parse antes de montar esta prop. Passar a string
   * crua nao desenha nada E NAO LEVANTA ERRO: o L.geoJSON simplesmente ignora,
   * e o poligono some sem deixar rastro no console.
   */
  poligonos: { type: Array, default: () => [] },
  /**
   * Ids de poligonos (de `poligonos[].id`) nos quais o mapa se enquadra. Tem
   * precedencia sobre `bbox`; vazio/nulo volta ao enquadramento padrao.
   */
  enquadrarIds: { type: Array, default: null },
  /** { min_lat, max_lat, min_lon, max_lon } — enquadra o mapa. */
  bbox: { type: Object, default: null },
  centro: { type: Array, default: () => [-18.5, -44.5] },
  zoom: { type: Number, default: 6 },
  /**
   * Mapa de fundo: 'osm' (padrao, o de sempre), 'claro' ou 'escuro'. Os dois
   * ultimos sao o cinza neutro da Esri (Canvas), o do painel CINDEC: sem as
   * cores do OSM competindo com a escala de chuva desenhada por cima.
   */
  fundo: { type: String, default: 'osm' },
  /**
   * Rotulos em pilula: [{ id, latitude, longitude, texto, prioridade, fundo, cor, dica?, popup? }].
   *
   * Sem `dica` (texto ao passar o mouse) nem `popup` ({ titulo, linhas }), o
   * clique atravessa para o poligono embaixo. Quando dois colidem na tela, fica
   * o de MAIOR prioridade e o outro some ate o zoom abrir espaco (ver
   * sobreporRotulos). `fundo` e `cor` sao cores literais (#rgb/#rrggbb).
   */
  rotulos: { type: Array, default: () => [] },
  /**
   * Rotulos sobrepostos, como no painel CINDEC: nenhum some na colisao e o
   * de MAIOR prioridade fica por cima. Sem isto, vale a regra de colisao.
   */
  sobreporRotulos: { type: Boolean, default: false },
});

// Id proprio por instancia: as duas paginas usavam id fixo, o que quebraria se
// duas montassem na mesma arvore.
const emit = defineEmits(['clique-poligono', 'clique-ponto']);

const idMapa = `mapa-leaflet-${Math.random().toString(36).slice(2, 9)}`;

let mapa = null;
let camada = null;

// Camada propria, criada ANTES da de pontos: no Leaflet a ordem de adicao
// define o empilhamento, e area de alerta desenhada por cima esconderia os
// pontos de chuva -- que sao justamente o dado que o operador precisa ver
// DENTRO dela.
let camadaPoligonos = null;

// Indice id -> { camada, geojson, conteudo }, so dos poligonos com id. Permite
// reaplicar estilo sem recriar e enquadrar um conjunto de ids.
const poligonosPorId = new Map();
let observador = null;

// Indice id -> marcador, refeito a cada desenho. Existe para focarPonto()
// conseguir achar UM ponto entre centenas sem varrer a camada: a camada e um
// layerGroup e nao guarda o id de dominio de cada marcador.
const marcadoresPorId = new Map();

// Fundo atual (tile) e o controle de atribuicao, que so existe quando o fundo
// exige credito: o OSM aqui sempre rodou sem o controle.
let camadaFundo = null;
let controleAtribuicao = null;

// Rotulos: a camada e a lista com a caixa de cada um, para resolver colisao
// sem medir o DOM.
let camadaRotulos = null;
let rotulosDesenhados = [];

const ATRIBUICAO_ESRI = 'Tiles &copy; Esri &mdash; Esri, DeLorme, NAVTEQ';

/*
 * A Esri so tem tile ate o zoom 16 no Canvas: maxNativeZoom amplia o 16 dali
 * em diante, em vez de o mapa ficar cinza liso ao aproximar.
 */
const FUNDOS = {
  osm: {
    url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    opcoes: { maxZoom: 19 },
  },
  claro: {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}',
    opcoes: { maxZoom: 19, maxNativeZoom: 16, attribution: ATRIBUICAO_ESRI },
  },
  escuro: {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
    opcoes: { maxZoom: 19, maxNativeZoom: 16, attribution: ATRIBUICAO_ESRI },
  },
};

// O popup monta HTML e recebe dado de fonte externa: escapar evita que conteudo
// do catalogo seja interpretado como marcacao.
function escapar(texto) {
  const div = document.createElement('div');
  div.textContent = String(texto ?? '');

  return div.innerHTML;
}

function montarPopup(popup) {
  if (!popup) {
    return null;
  }

  const linhas = [];

  if (popup.titulo) {
    linhas.push(`<strong>${escapar(popup.titulo)}</strong>`);
  }

  (popup.linhas ?? []).forEach((linha) => {
    linhas.push(`${escapar(linha.rotulo)}: ${escapar(linha.valor)}`);
  });

  return linhas.join('<br>');
}

const ESTILO_PADRAO = { weight: 2, fillOpacity: 0.12 };

function estiloDoPoligono(poligono) {
  const cor = poligono.cor ?? '#b45309';

  // Preenchimento fraco de proposito: a area e recorte, nao dado. Opaca demais,
  // ela compete com os pontos que estao dentro dela.
  return { ...ESTILO_PADRAO, color: cor, fillColor: cor, ...(poligono.estilo ?? {}) };
}

function conteudoDoPoligono(poligono) {
  if (poligono.popup) {
    return montarPopup(poligono.popup);
  }

  return poligono.rotulo ? escapar(poligono.rotulo) : null;
}

function aplicarConteudo(camadaGeo, conteudo) {
  camadaGeo.unbindPopup();

  if (conteudo) {
    camadaGeo.bindPopup(conteudo);
  }
}

// Reaproveitavel quando o conjunto de ids e os objetos geojson sao os mesmos:
// so estilo e popup mudam, e recriar 800+ camadas por isso seria desperdicio.
function poligonosReaproveitaveis(itens) {
  return itens.length > 0
    && itens.length === poligonosPorId.size
    && itens.every((p) => p.id !== undefined && p.id !== null
      && poligonosPorId.get(String(p.id))?.geojson === p.geojson);
}

function atualizarPoligonos(itens) {
  itens.forEach((poligono) => {
    const entrada = poligonosPorId.get(String(poligono.id));
    const conteudo = conteudoDoPoligono(poligono);

    entrada.camada.setStyle(estiloDoPoligono(poligono));

    if (poligono.estilo?.frente) {
      entrada.camada.bringToFront();
    }

    if (conteudo !== entrada.conteudo) {
      aplicarConteudo(entrada.camada, conteudo);
      entrada.conteudo = conteudo;
    }
  });
}

function recriarPoligonos(itens) {
  camadaPoligonos.clearLayers();
  poligonosPorId.clear();

  itens.forEach((poligono) => {
    // `interactive` so vale na criacao (nao e estilo: o setStyle o ignora).
    // Contorno com interactive: false deixa o clique passar ao municipio de baixo.
    const camadaGeo = L.geoJSON(poligono.geojson, {
      style: estiloDoPoligono(poligono),
      interactive: poligono.estilo?.interactive !== false,
    });
    const conteudo = conteudoDoPoligono(poligono);

    aplicarConteudo(camadaGeo, conteudo);
    camadaGeo.addTo(camadaPoligonos);

    if (poligono.estilo?.frente) {
      camadaGeo.bringToFront();
    }

    if (poligono.id !== undefined && poligono.id !== null) {
      camadaGeo.on('click', () => emit('clique-poligono', poligono.id));
      poligonosPorId.set(String(poligono.id), { camada: camadaGeo, geojson: poligono.geojson, conteudo });
    }
  });
}

function desenharPoligonos() {
  if (!mapa) {
    return;
  }

  // Criada na primeira passada, ANTES da camada de pontos (ver comentario acima).
  camadaPoligonos ??= L.layerGroup().addTo(mapa);

  const itens = props.poligonos.filter((poligono) => poligono.geojson);

  if (poligonosReaproveitaveis(itens)) {
    atualizarPoligonos(itens);

    return;
  }

  recriarPoligonos(itens);

  // A malha pode chegar depois do pedido de enquadramento (fetch assincrono).
  // Sem enquadrarIds nao se reenquadra: quem nao usa isso nunca teve o zoom
  // do usuario desfeito por um redesenho.
  if (props.enquadrarIds?.length) {
    enquadrar();
  }
}

function desenharPontos() {
  if (!mapa) {
    return;
  }

  if (camada) {
    camada.clearLayers();
  } else {
    camada = L.layerGroup().addTo(mapa);
  }

  // clearLayers() destruiu os marcadores: o indice tem de morrer com eles,
  // senao focarPonto() guardaria referencia para marcador fora do mapa.
  marcadoresPorId.clear();

  props.pontos.forEach((ponto) => {
    // null vira 0 no Number(): sem esse teste, ponto sem coordenada cairia em (0,0).
    if (ponto.latitude === null || ponto.latitude === undefined || ponto.longitude === null || ponto.longitude === undefined) {
      return;
    }

    const lat = Number(ponto.latitude);
    const lon = Number(ponto.longitude);

    if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
      return;
    }

    const marcador = L.circleMarker([lat, lon], {
      radius: ponto.raio ?? 6,
      fillColor: ponto.cor ?? '#2563eb',
      color: '#1a1d21',
      weight: 1,
      opacity: 1,
      fillOpacity: ponto.opacidade ?? 0.85,
    });

    const conteudo = montarPopup(ponto.popup);

    marcador.on('click', () => emit('clique-ponto', ponto.id));

    if (conteudo) {
      marcador.bindPopup(conteudo);
    }

    marcador.addTo(camada);

    if (ponto.id !== undefined && ponto.id !== null) {
      marcadoresPorId.set(String(ponto.id), marcador);
    }
  });
}

function trocarFundo() {
  if (!mapa) {
    return;
  }

  const fundo = FUNDOS[props.fundo] ?? FUNDOS.osm;

  if (camadaFundo) {
    mapa.removeLayer(camadaFundo);
  }

  // bringToBack: trocar o tema com poligonos ja desenhados nao pode por o
  // tile por cima deles.
  camadaFundo = L.tileLayer(fundo.url, fundo.opcoes).addTo(mapa);
  camadaFundo.bringToBack();

  // O credito vai num controle proprio, ligado so quando o fundo o exige: o
  // mapa nasce sem attributionControl, e ligar o padrao poria um quadro vazio
  // nas telas que usam OSM.
  if (fundo.opcoes.attribution) {
    controleAtribuicao ??= L.control.attribution({ prefix: false, position: 'bottomright' }).addTo(mapa);
    controleAtribuicao.addAttribution(fundo.opcoes.attribution);
  } else if (controleAtribuicao) {
    controleAtribuicao.remove();
    controleAtribuicao = null;
  }
}

// Cor vai para dentro de um style inline: so aceita hexadecimal, para nada
// vindo de dado virar CSS.
function corSegura(cor, padrao) {
  return /^#[0-9a-f]{3,8}$/i.test(String(cor ?? '')) ? cor : padrao;
}

// Caixa fixa de 46 x 18, ancorada no centro: a do DivIcon do painel CINDEC
// (dados_api.py, adicionar_pontos_chuva). O oval ocupa a largura toda, com o
// numero a esquerda, e por isso os vizinhos formam a faixa continua do painel.
const LARGURA_ROTULO = 46;
const ALTURA_ROTULO = 18;
// Folga entre caixas: encostadas, duas pilulas ja parecem uma so.
const FOLGA_ROTULO = 2;

function desenharRotulos() {
  if (!mapa) {
    return;
  }

  camadaRotulos ??= L.layerGroup().addTo(mapa);
  camadaRotulos.clearLayers();
  rotulosDesenhados = [];

  props.rotulos.forEach((rotulo) => {
    const lat = Number(rotulo.latitude);
    const lon = Number(rotulo.longitude);

    if (rotulo.latitude === null || rotulo.longitude === null || !Number.isFinite(lat) || !Number.isFinite(lon)) {
      return;
    }

    const texto = String(rotulo.texto ?? '');
    const largura = LARGURA_ROTULO;
    const html = `<div class="mapa-rotulo-pilula" style="background:${corSegura(rotulo.fundo, '#e3f2fd')};color:${corSegura(rotulo.cor, '#000000')}">${escapar(texto)}</div>`;
    const prioridade = Number(rotulo.prioridade) || 0;
    const conteudo = montarPopup(rotulo.popup);
    // Com dica ou popup o oval vira clicavel (como o marcador do CINDEC); sem
    // eles o clique atravessa para o poligono embaixo.
    const interativo = Boolean(conteudo || rotulo.dica);

    const marcador = L.marker([lat, lon], {
      icon: L.divIcon({
        className: 'mapa-rotulo',
        html,
        iconSize: [largura, ALTURA_ROTULO],
        iconAnchor: [largura / 2, ALTURA_ROTULO / 2],
      }),
      interactive: interativo,
      keyboard: false,
      // O Leaflet empilha marcador pela altura na tela (z-index = y). Somar a
      // prioridade x 1000 poe o maior valor por cima dos vizinhos que encostam
      // nele (a diferenca de y entre eles e de poucos pixels).
      zIndexOffset: props.sobreporRotulos ? Math.round(prioridade * 1000) : 0,
    });

    if (rotulo.dica) {
      marcador.bindTooltip(escapar(rotulo.dica), { direction: 'top', offset: [0, -ALTURA_ROTULO / 2] });
    }

    if (conteudo) {
      marcador.bindPopup(conteudo);
    }

    rotulosDesenhados.push({
      marcador,
      latlng: L.latLng(lat, lon),
      largura,
      prioridade,
    });
  });

  resolverColisoes();
}

/*
 * Rotulo nao empilha: do maior para o menor, cada um so entra se a caixa nao
 * encostar em nenhuma ja aceita. Roda no zoom, que e quando a distancia em
 * pixel entre rotulos muda; arrastar o mapa desloca todos igualmente e nao
 * cria nem desfaz colisao.
 */
function resolverColisoes() {
  if (!mapa || !camadaRotulos) {
    return;
  }

  if (props.sobreporRotulos) {
    rotulosDesenhados.forEach(({ marcador }) => {
      if (!camadaRotulos.hasLayer(marcador)) {
        camadaRotulos.addLayer(marcador);
      }
    });

    return;
  }

  const aceitas = [];
  const ordenados = [...rotulosDesenhados].sort((a, b) => b.prioridade - a.prioridade);

  ordenados.forEach((rotulo) => {
    const centro = mapa.latLngToLayerPoint(rotulo.latlng);
    const caixa = {
      x0: centro.x - rotulo.largura / 2 - FOLGA_ROTULO,
      x1: centro.x + rotulo.largura / 2 + FOLGA_ROTULO,
      y0: centro.y - ALTURA_ROTULO / 2 - FOLGA_ROTULO,
      y1: centro.y + ALTURA_ROTULO / 2 + FOLGA_ROTULO,
    };

    const colide = aceitas.some((outra) => caixa.x0 < outra.x1 && caixa.x1 > outra.x0
      && caixa.y0 < outra.y1 && caixa.y1 > outra.y0);

    if (colide) {
      camadaRotulos.removeLayer(rotulo.marcador);

      return;
    }

    aceitas.push(caixa);

    if (!camadaRotulos.hasLayer(rotulo.marcador)) {
      camadaRotulos.addLayer(rotulo.marcador);
    }
  });
}

/**
 * Enquadra um poligono (pelo id de `poligonos`) e abre o popup dele.
 *
 * Imperativo pelo mesmo motivo do focarPonto: focar e evento, nao estado.
 * Devolve false quando o poligono nao esta no mapa.
 */
function focarPoligono(id, { maxZoom = 10 } = {}) {
  const entrada = poligonosPorId.get(String(id));

  if (!mapa || !entrada) {
    return false;
  }

  const limites = entrada.camada.getBounds();

  if (!limites.isValid()) {
    return false;
  }

  mapa.flyToBounds(limites, { padding: [24, 24], maxZoom, duration: 0.8 });
  mapa.once('moveend', () => entrada.camada.openPopup(limites.getCenter()));

  return true;
}

/**
 * Centraliza o mapa num ponto e abre o popup dele.
 *
 * Imperativo, e nao por prop, porque focar e EVENTO e nao estado: com
 * `pontoFocado` como prop, pesquisar a mesma cidade duas vezes seguidas nao
 * faria nada -- a prop nao mudaria e o watch nao dispararia.
 *
 * Devolve false quando o ponto nao esta no mapa, para quem chamou poder dizer
 * ao usuario que nao achou em vez de fingir que centralizou.
 */
function focarPonto(id, { zoom = 11 } = {}) {
  const marcador = marcadoresPorId.get(String(id));

  if (!mapa || !marcador) {
    return false;
  }

  // flyTo e nao setView: a animacao mostra PARA ONDE o mapa foi, e num mapa de
  // 890 pontos um salto seco deixa o operador sem saber o que mudou.
  mapa.flyTo(marcador.getLatLng(), zoom, { duration: 0.8 });

  // Depois da animacao: abrir o popup antes faz o Leaflet reposicionar o mapa
  // no meio do voo para caber o balao, e o destino final sai torto.
  mapa.once('moveend', () => marcador.openPopup());

  return true;
}

defineExpose({ focarPonto, focarPoligono });

// Une os limites dos poligonos pedidos em enquadrarIds; null se nenhum existe.
function limitesDosPoligonos() {
  let limites = null;

  (props.enquadrarIds ?? []).forEach((id) => {
    const entrada = poligonosPorId.get(String(id));

    if (!entrada) {
      return;
    }

    const caixa = entrada.camada.getBounds();
    limites = limites ? limites.extend(caixa) : L.latLngBounds(caixa.getSouthWest(), caixa.getNorthEast());
  });

  return limites?.isValid() ? limites : null;
}

function enquadrar() {
  if (!mapa) {
    return;
  }

  const limites = limitesDosPoligonos();

  if (limites) {
    mapa.fitBounds(limites, { padding: [24, 24], maxZoom: 10 });
  } else if (props.bbox) {
    // Enquadra o quadrante que o backend usa, em vez de um centro fixo: mapa e
    // coleta ficam coerentes.
    mapa.fitBounds([
      [props.bbox.min_lat, props.bbox.min_lon],
      [props.bbox.max_lat, props.bbox.max_lon],
    ]);
  } else {
    mapa.setView(props.centro, props.zoom);
  }
}

onMounted(async () => {
  await nextTick();

  const container = document.getElementById(idMapa);

  mapa = L.map(idMapa, {
    zoomControl: false,
    attributionControl: false,
  });

  enquadrar();

  L.control.zoom({ position: 'topleft' }).addTo(mapa);

  trocarFundo();

  desenharPoligonos();
  desenharPontos();
  // Por ultimo: os rotulos ficam no markerPane, acima de poligonos e pontos.
  desenharRotulos();

  mapa.on('zoomend', resolverColisoes);

  /*
   * O container recebe altura por cadeia de `height: 100%` ate o .map-wrapper
   * da pagina, e essa cadeia pode nao estar resolvida no onMounted. Medindo
   * zero, o Leaflet calcula o zoom para caber tudo em 0px -- e cai no zoom
   * minimo, mostrando o mundo inteiro em vez de Minas.
   *
   * O ResizeObserver reenquadra na primeira medida com altura de verdade e se
   * desliga: reenquadrar a cada resize desfaria o zoom que o usuario deu.
   */
  if (container && typeof ResizeObserver !== 'undefined') {
    observador = new ResizeObserver(() => {
      if (container.clientHeight > 0 && container.clientWidth > 0) {
        mapa?.invalidateSize();
        enquadrar();
        observador?.disconnect();
        observador = null;
      }
    });

    observador.observe(container);
  }
});

onBeforeUnmount(() => {
  observador?.disconnect();
  observador = null;

  if (mapa) {
    mapa.remove();
    mapa = null;
    camada = null;
    camadaPoligonos = null;
    camadaFundo = null;
    controleAtribuicao = null;
    camadaRotulos = null;
    rotulosDesenhados = [];
    poligonosPorId.clear();
    marcadoresPorId.clear();
  }
});

// Separados: mudar so os poligonos (estilo por camada) nao redesenha os pontos.
watch(() => props.pontos, desenharPontos, { deep: true });
watch(() => props.poligonos, desenharPoligonos, { deep: true });
watch(() => props.enquadrarIds, enquadrar);
watch(() => props.rotulos, desenharRotulos, { deep: true });
watch(() => props.sobreporRotulos, desenharRotulos);
watch(() => props.fundo, trocarFundo);
</script>

<style scoped>
.mapa-leaflet-wrapper {
  position: relative;
}

/*
 * Sem min-height de proposito: quem define altura e o consumidor.
 *
 * Um min-height aqui venceria o encolhimento da media query das paginas -- elas
 * levam o .map-wrapper para 60vh / min-height 320px no telefone, e o mapa
 * ficaria maior que o wrapper que o contem.
 */
.mapa-leaflet {
  width: 100%;
  height: 100%;
  border-radius: 0.5rem;
  z-index: 0;
}

.mapa-leaflet-legenda {
  position: absolute;
  right: 0.75rem;
  bottom: 0.75rem;
  z-index: 10;
}
</style>

<!--
  Nao-scoped de proposito: o HTML do rotulo e do Leaflet (divIcon), criado fora
  do template, e nao recebe o atributo do scope.
-->
<style>
/* Sobrepoe o .leaflet-div-icon padrao (quadro branco com borda). */
.mapa-rotulo {
  background: transparent;
  border: 0;
}

/* O oval do painel CINDEC (icon_html em adicionar_pontos_chuva): bloco da
   largura da caixa, numero a esquerda, 9,5 px em negrito, raio 12 px. */
.mapa-rotulo-pilula {
  box-sizing: border-box;
  width: 100%;
  padding: 1px 5px;
  border-radius: 12px;
  border: 1px solid rgba(0, 0, 0, 0.25);
  box-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);
  font: 700 9.5px/1.3 'Helvetica Neue', Arial, Helvetica, sans-serif;
  text-align: left;
  white-space: nowrap;
}
</style>
