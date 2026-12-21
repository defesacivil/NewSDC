/*
 * Chuva por municipio (issue #89): cada municipio de MG recebe o MAIOR
 * acumulado de 24h entre as estacoes dentro dele.
 *
 * Funcoes puras, sem Vue: o composable useChuvaPorMunicipio so as embrulha em
 * computed. Separadas para poderem rodar fora do navegador.
 *
 * Maximo e nao media: para a Defesa Civil o municipio e tao critico quanto o
 * pior ponto medido nele.
 */

/*
 * Idade maxima, em minutos, de uma leitura que ainda pinta o municipio.
 *
 * Por rede porque a cadencia e diferente: o INMET publica de hora em hora (e
 * com atraso de publicacao), o CEMADEN a cada ~10 min. Valor a confirmar na
 * #89 ("Decisoes a confirmar: tolerancia").
 */
export const TOLERANCIA_LEITURA_MIN = { INMET: 180, CEMADEN: 60 };

const TOLERANCIA_PADRAO_MIN = 60;

/**
 * Instante (ms) de um medido_em, ou null.
 *
 * O PDO entrega timestamptz como "2026-11-30 12:48:41+00": o espaco e o fuso
 * sem minutos nao sao ISO, e nem todo navegador os aceita no Date.parse. Sem
 * normalizar, a leitura viraria "invalida" so no navegador que recusa.
 */
export function instanteDaLeitura(valor) {
  if (!valor) {
    return null;
  }

  const texto = String(valor).trim()
    .replace(' ', 'T')
    .replace(/([+-]\d{2})$/, '$1:00');

  const instante = Date.parse(texto);

  return Number.isNaN(instante) ? null : instante;
}

/** A estacao tem leitura numerica e recente o bastante para pintar o municipio? */
export function leituraValida(estacao, agora, tolerancias = TOLERANCIA_LEITURA_MIN) {
  // null antes do Number(): Number(null) e 0, e "sem leitura" viraria "sem chuva".
  if (estacao.precipitacao === null || estacao.precipitacao === undefined) {
    return false;
  }

  if (!Number.isFinite(Number(estacao.precipitacao))) {
    return false;
  }

  const instante = instanteDaLeitura(estacao.medido_em);

  if (instante === null) {
    return false;
  }

  const toleranciaMin = tolerancias[estacao.rede] ?? TOLERANCIA_PADRAO_MIN;

  return agora - instante <= toleranciaMin * 60_000;
}

// Ray casting num anel [[lon, lat], ...].
function pontoNoAnel(lon, lat, anel) {
  let dentro = false;

  for (let i = 0, j = anel.length - 1; i < anel.length; j = i++) {
    const [xi, yi] = anel[i];
    const [xj, yj] = anel[j];

    if ((yi > lat) !== (yj > lat) && lon < ((xj - xi) * (lat - yi)) / (yj - yi) + xi) {
      dentro = !dentro;
    }
  }

  return dentro;
}

// Poligono GeoJSON: primeiro anel e o externo, os demais sao buracos.
function pontoNoPoligonoSimples(lon, lat, aneis) {
  if (!aneis?.length || !pontoNoAnel(lon, lat, aneis[0])) {
    return false;
  }

  return !aneis.slice(1).some((buraco) => pontoNoAnel(lon, lat, buraco));
}

/** Ponto (lon, lat) dentro de uma geometria Polygon ou MultiPolygon. */
export function pontoNoPoligono(lon, lat, geometria) {
  if (geometria?.type === 'Polygon') {
    return pontoNoPoligonoSimples(lon, lat, geometria.coordinates);
  }

  if (geometria?.type === 'MultiPolygon') {
    return geometria.coordinates.some((poligono) => pontoNoPoligonoSimples(lon, lat, poligono));
  }

  return false;
}

function aneisExternos(geometria) {
  if (geometria?.type === 'Polygon') {
    return [geometria.coordinates[0]];
  }

  if (geometria?.type === 'MultiPolygon') {
    return geometria.coordinates.map((poligono) => poligono[0]);
  }

  return [];
}

function caixaDosAneis(aneis) {
  let [minLon, minLat, maxLon, maxLat] = [Infinity, Infinity, -Infinity, -Infinity];

  aneis.forEach((anel) => anel.forEach(([lon, lat]) => {
    minLon = Math.min(minLon, lon);
    minLat = Math.min(minLat, lat);
    maxLon = Math.max(maxLon, lon);
    maxLat = Math.max(maxLat, lat);
  }));

  return [minLon, minLat, maxLon, maxLat];
}

// Centroide de area de um anel (formula do poligono); null se degenerado.
function centroideDoAnel(anel) {
  let area = 0;
  let cx = 0;
  let cy = 0;

  for (let i = 0, j = anel.length - 1; i < anel.length; j = i++) {
    const [xi, yi] = anel[i];
    const [xj, yj] = anel[j];
    const cruzado = xj * yi - xi * yj;

    area += cruzado;
    cx += (xj + xi) * cruzado;
    cy += (yj + yi) * cruzado;
  }

  if (Math.abs(area) < 1e-12) {
    return null;
  }

  return { lon: cx / (3 * area), lat: cy / (3 * area), area: Math.abs(area / 2) };
}

/*
 * Varredura horizontal: na latitude do meio, o ponto medio do trecho mais
 * largo que fica DENTRO do anel. Cobre o municipio em "C", cujo centroide cai
 * fora dele e levaria o rotulo para o vizinho.
 */
function pontoInternoPorVarredura(anel, caixa) {
  const lat = (caixa[1] + caixa[3]) / 2;
  const cruzamentos = [];

  for (let i = 0, j = anel.length - 1; i < anel.length; j = i++) {
    const [xi, yi] = anel[i];
    const [xj, yj] = anel[j];

    if ((yi > lat) !== (yj > lat)) {
      cruzamentos.push(((xj - xi) * (lat - yi)) / (yj - yi) + xi);
    }
  }

  cruzamentos.sort((a, b) => a - b);

  let melhor = null;

  for (let k = 0; k + 1 < cruzamentos.length; k += 2) {
    const largura = cruzamentos[k + 1] - cruzamentos[k];

    if (!melhor || largura > melhor.largura) {
      melhor = { largura, lon: (cruzamentos[k] + cruzamentos[k + 1]) / 2 };
    }
  }

  return melhor ? { lon: melhor.lon, lat } : { lon: (caixa[0] + caixa[2]) / 2, lat };
}

/** Onde o rotulo do municipio fica: dentro do maior anel externo. */
export function pontoDoRotulo(geometria) {
  const aneis = aneisExternos(geometria);

  if (aneis.length === 0) {
    return null;
  }

  const candidatos = aneis
    .map((anel) => ({ anel, centroide: centroideDoAnel(anel) }))
    .filter((item) => item.centroide)
    .sort((a, b) => b.centroide.area - a.centroide.area);

  const maior = candidatos[0];

  if (!maior) {
    return null;
  }

  if (pontoNoAnel(maior.centroide.lon, maior.centroide.lat, maior.anel)) {
    return { lat: maior.centroide.lat, lon: maior.centroide.lon };
  }

  return pontoInternoPorVarredura(maior.anel, caixaDosAneis([maior.anel]));
}

/**
 * Indice da malha: ibge -> { ibge, feature, caixa, rotulo }.
 *
 * Calculado uma vez por malha: a caixa descarta quase todos os municipios sem
 * rodar o ray casting, e o ponto do rotulo nao muda com a chuva.
 */
export function indexarMalha(features) {
  const porIbge = new Map();

  (features ?? []).forEach((feature) => {
    const ibge = feature?.properties?.codarea;

    if (!ibge || !feature.geometry) {
      return;
    }

    porIbge.set(String(ibge), {
      ibge: String(ibge),
      feature,
      caixa: caixaDosAneis(aneisExternos(feature.geometry)),
      rotulo: pontoDoRotulo(feature.geometry),
    });
  });

  return porIbge;
}

/** Municipio (ibge) que contem o ponto, ou null fora de MG. */
export function municipioDoPonto(indice, lon, lat) {
  for (const municipio of indice.values()) {
    const [minLon, minLat, maxLon, maxLat] = municipio.caixa;

    if (lon < minLon || lon > maxLon || lat < minLat || lat > maxLat) {
      continue;
    }

    if (pontoNoPoligono(lon, lat, municipio.feature.geometry)) {
      return municipio.ibge;
    }
  }

  return null;
}

/**
 * Municipio da estacao.
 *
 * O CEMADEN traz o codigo IBGE no proprio feed. O INMET so traz o NOME, e casar
 * por nome falha com acento ("CAETE" x "CAETÉ"), entao vai por ponto no
 * poligono -- que tambem e o caminho do CEMADEN se o codigo faltar. Estacao
 * fora de MG (o feed traz vizinhas de GO e BA) da null e nao pinta municipio.
 *
 * `cache` (Map) guarda o resultado por coordenada: a estacao nao se move entre
 * atualizacoes, e o ray casting nao precisa rodar de novo a cada filtro.
 */
export function municipioDaEstacao(estacao, indice, cache = null) {
  if (estacao.codigo_ibge !== null && estacao.codigo_ibge !== undefined && estacao.codigo_ibge !== '') {
    const ibge = String(estacao.codigo_ibge);

    if (indice.has(ibge)) {
      return ibge;
    }
  }

  if (estacao.latitude === null || estacao.latitude === undefined
    || estacao.longitude === null || estacao.longitude === undefined) {
    return null;
  }

  const lat = Number(estacao.latitude);
  const lon = Number(estacao.longitude);

  if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
    return null;
  }

  const chave = `${lon},${lat}`;

  if (cache?.has(chave)) {
    return cache.get(chave);
  }

  const ibge = municipioDoPonto(indice, lon, lat);

  cache?.set(chave, ibge);

  return ibge;
}

/**
 * Agrega as estacoes por municipio: ibge -> { ibge, total, comLeitura, maior, nome }.
 *
 * `total` conta toda estacao do municipio, com ou sem leitura: e o que separa
 * "sem leitura" (tem estacao, nenhuma valida) de "sem estacao" (nao ha entrada
 * no mapa). `maior` e a estacao que deu o valor do municipio.
 */
export function agregarPorMunicipio(estacoes, indice, { agora, tolerancias = TOLERANCIA_LEITURA_MIN, cache = null } = {}) {
  const porIbge = new Map();

  estacoes.forEach((estacao) => {
    const ibge = municipioDaEstacao(estacao, indice, cache);

    if (!ibge) {
      return;
    }

    let municipio = porIbge.get(ibge);

    if (!municipio) {
      municipio = { ibge, total: 0, comLeitura: 0, maior: null, nome: null };
      porIbge.set(ibge, municipio);
    }

    municipio.total += 1;
    municipio.nome ??= estacao.municipio ?? null;

    if (!leituraValida(estacao, agora, tolerancias)) {
      return;
    }

    municipio.comLeitura += 1;

    if (!municipio.maior || Number(estacao.precipitacao) > Number(municipio.maior.precipitacao)) {
      municipio.maior = estacao;
    }
  });

  return porIbge;
}

// Mesmos limites das faixas do LHASA_RIO (usePrecipitacao.js e CASE das matviews).
const FAIXAS_MM = [
  { acima: 140, classe: 'extrema' },
  { acima: 100, classe: 'intensa' },
  { acima: 60, classe: 'muito_forte' },
  { acima: 35, classe: 'forte' },
  { acima: 15, classe: 'moderada' },
  { acima: 5, classe: 'fraca' },
  { acima: 0, classe: 'muito_fraca' },
];

/** Classe LHASA_RIO de um valor em mm; so para quando a estacao nao trouxe a sua. */
export function classeDoValor(valor) {
  const numero = Number(valor);

  if (!Number.isFinite(numero)) {
    return 'desconhecido';
  }

  return FAIXAS_MM.find((faixa) => numero > faixa.acima)?.classe ?? 'sem_chuva';
}

/**
 * Situacao do municipio no mapa: 'sem_estacao', 'sem_leitura' ou a classe da
 * faixa do maior valor. Nenhuma das duas primeiras vira "sem chuva": verde quer
 * dizer chuva zero MEDIDA, e falta de dado nao e chuva zero.
 */
export function situacaoDoMunicipio(municipio) {
  if (!municipio || municipio.total === 0) {
    return 'sem_estacao';
  }

  if (!municipio.maior) {
    return 'sem_leitura';
  }

  return municipio.maior.classe_precipitacao || classeDoValor(municipio.maior.precipitacao);
}

/*
 * Escala de azul do painel CINDEC (referencia da #89): azul muito claro para
 * pouca chuva, azul medio por volta de 12 mm, escurecendo ate o azul-marinho,
 * e preto acima de 180 mm. O painel (Streamlit) so entrega a legenda pelo
 * websocket; as faixas visiveis no print sao as de 80-120, 120-180 e > 180, e
 * as de baixo seguem a mesma progressao.
 *
 * Uma escala so para rotulo, preenchimento do municipio e legenda do modo
 * municipios. Texto claro a partir do azul de 40 mm, onde o escuro perde
 * contraste.
 */
/*
 * Escala do painel de chuvas do CINDEC (dashboard_chuvas_app.py, _cor_acum):
 * nove faixas, limite superior EXCLUSIVO (5,0 mm ja e "5 – 10") e texto preto
 * ate 30 mm, branco dali para cima. Cores copiadas do original.
 */
export const FAIXAS_CINDEC = [
  { abaixoDe: 5, rotulo: '0 – 5 mm', fundo: '#e3f2fd', texto: '#000000' },
  { abaixoDe: 10, rotulo: '5 – 10 mm', fundo: '#bbdefb', texto: '#000000' },
  { abaixoDe: 20, rotulo: '10 – 20 mm', fundo: '#64b5f6', texto: '#000000' },
  { abaixoDe: 30, rotulo: '20 – 30 mm', fundo: '#2196f3', texto: '#000000' },
  { abaixoDe: 50, rotulo: '30 – 50 mm', fundo: '#1565c0', texto: '#ffffff' },
  { abaixoDe: 80, rotulo: '50 – 80 mm', fundo: '#0d47a1', texto: '#ffffff' },
  { abaixoDe: 120, rotulo: '80 – 120 mm', fundo: '#082d66', texto: '#ffffff' },
  { abaixoDe: 180, rotulo: '120 – 180 mm', fundo: '#041833', texto: '#ffffff' },
  { abaixoDe: Infinity, rotulo: '≥ 180 mm', fundo: '#000000', texto: '#ffffff' },
];

/*
 * Menor valor que ganha oval: o padrao do filtro "Acumulado minimo" do painel
 * CINDEC (dados_api.py, slider de 1 a 300 mm). Abaixo disso, 0,2 e 0,4 mm
 * (uma basculada do pluviometro) enchiam o mapa sem informar nada.
 */
export const OVAL_MINIMO_MM = 1;

/** Faixa CINDEC de um valor positivo em mm. */
export function faixaCindec(valor) {
  const numero = Number(valor);

  return FAIXAS_CINDEC.find((faixa) => numero < faixa.abaixoDe) ?? FAIXAS_CINDEC[FAIXAS_CINDEC.length - 1];
}

export function estiloDaPilula(valor) {
  const { fundo, texto } = faixaCindec(valor);

  return { fundo, texto };
}

/** Valor do rotulo: 1 casa decimal, como na referencia. */
export function textoDoRotulo(valor) {
  return Number(valor).toFixed(1);
}
