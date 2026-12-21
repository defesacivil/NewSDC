import { computed, markRaw, onBeforeUnmount, onMounted, ref, toValue } from 'vue';
import { useMalhaMunicipal } from '@/Composables/treinamento/useMalhaMunicipal';
import { contornoDaMalha } from '@/Composables/treinamento/camadasMapaIndicadores';
import {
  agregarPorMunicipio,
  estiloDaPilula,
  indexarMalha,
  leituraValida,
  municipioDaEstacao,
  OVAL_MINIMO_MM,
  situacaoDoMunicipio,
  textoDoRotulo,
} from '@/Composables/meteorologia/chuvaPorMunicipio';

/** Prefixo dos ids de municipio no MapaLeaflet: nao colide com id de feicao de risco. */
export const PREFIXO_MUNICIPIO = 'mun-';

/*
 * Tracos do painel CINDEC (dados_api.py, criar_camadas): preto, divisa
 * municipal de 0,2 px e regional de 1,2 px (la a mesorregiao, aqui a REDEC).
 * No fundo escuro o CINDEC troca para branco, e aqui tambem. Literal, e nao
 * var(--...): vai para atributo SVG do Leaflet, onde variavel CSS nao resolve.
 */
const TRACO = {
  claro: { cor: '#000000' },
  escuro: { cor: '#ffffff' },
};
const PESO_DIVISA = 0.2;
const PESO_REGIONAL = 1.2;

/**
 * Mapa de chuva por municipio (issue #89).
 *
 * Recebe as estacoes JA filtradas pela pagina (rede e busca), para a camada de
 * municipios responder ao mesmo filtro da tabela.
 *
 * @param {object} opcoes
 * @param {import('vue').MaybeRefOrGetter<Array>} opcoes.estacoes
 * @param {import('vue').Ref<boolean>} opcoes.escuro
 * @param {import('vue').MaybeRefOrGetter<Record<string, {nome: string, redec: ?number}>>} opcoes.territorio
 * @param {(classe: string) => string} opcoes.rotuloDaClasse
 * @param {(valor: unknown) => string} opcoes.formatarMm
 * @param {(valor: unknown) => string} opcoes.formatarDataHora
 */
export function useChuvaPorMunicipio({
  estacoes, escuro, territorio, rotuloDaClasse, formatarMm, formatarDataHora,
}) {
  const { features, status: statusMalha } = useMalhaMunicipal();

  // Relogio da tolerancia: sem ele, uma leitura que envelhece com a tela aberta
  // seguiria pintando o municipio ate o proximo reload de props.
  const agora = ref(Date.now());
  let relogio = null;

  onMounted(() => {
    relogio = setInterval(() => {
      agora.value = Date.now();
    }, 60_000);
  });

  onBeforeUnmount(() => clearInterval(relogio));

  const indice = computed(() => indexarMalha(features.value));

  // Por coordenada: a estacao nao se move, e o ray casting roda uma vez so.
  // Recriado junto com o indice, porque o resultado depende da malha.
  const cacheDePosicao = computed(() => {
    void indice.value;

    return new Map();
  });

  const agregado = computed(() => agregarPorMunicipio(toValue(estacoes), indice.value, {
    agora: agora.value,
    cache: cacheDePosicao.value,
  }));

  const tracos = computed(() => (escuro.value ? TRACO.escuro : TRACO.claro));

  function municipioDe(estacao) {
    return municipioDaEstacao(estacao, indice.value, cacheDePosicao.value);
  }

  function nomeDoMunicipio(ibge) {
    return toValue(territorio)?.[ibge]?.nome ?? agregado.value.get(ibge)?.nome ?? `IBGE ${ibge}`;
  }

  function rotuloDaSituacao(situacao) {
    return {
      sem_estacao: 'Sem estação',
      sem_leitura: 'Sem leitura recente',
      sem_chuva: 'Sem chuva (0 mm medido)',
    }[situacao] ?? 'Com chuva';
  }

  /*
   * Municipio sem pintura, como no CINDEC: quem mostra a chuva e o oval da
   * estacao. Fill ligado com opacidade zero, e nao `fill: false`: sem
   * preenchimento o clique so pegaria no traco de 0,2 px, e o municipio
   * deixaria de abrir o resumo e de filtrar a tabela.
   */
  function estiloDoMunicipio() {
    const { cor } = tracos.value;

    return { color: cor, weight: PESO_DIVISA, opacity: 1, fill: true, fillColor: cor, fillOpacity: 0 };
  }

  function popupDoMunicipio(ibge, municipio, situacao) {
    const redec = toValue(territorio)?.[ibge]?.redec;
    const linhas = [];

    if (redec) {
      linhas.push({ rotulo: 'REDEC', valor: redec });
    }

    linhas.push({ rotulo: 'Situação', valor: rotuloDaSituacao(situacao) });

    if (municipio?.maior) {
      linhas.push(
        { rotulo: 'Chuva 24h (maior)', valor: formatarMm(municipio.maior.precipitacao) },
        { rotulo: 'Nível', valor: rotuloDaClasse(situacao) },
        { rotulo: 'Estação', valor: `${municipio.maior.nome_estacao} (${municipio.maior.rede})` },
        { rotulo: 'Medido em', valor: formatarDataHora(municipio.maior.medido_em) },
      );
    }

    if (municipio) {
      linhas.push({ rotulo: 'Estações', valor: `${municipio.total} (${municipio.comLeitura} com leitura recente)` });
    }

    return { titulo: nomeDoMunicipio(ibge), linhas };
  }

  // Um poligono por municipio, com id estavel e a MESMA feature da malha: entre
  // atualizacoes o MapaLeaflet so restiliza, sem recriar 853 camadas.
  const poligonosMunicipios = computed(() => {
    const municipios = [];

    indice.value.forEach(({ ibge, feature }) => {
      const municipio = agregado.value.get(ibge);
      const situacao = situacaoDoMunicipio(municipio);

      municipios.push({
        id: `${PREFIXO_MUNICIPIO}${ibge}`,
        geojson: feature,
        estilo: estiloDoMunicipio(),
        popup: popupDoMunicipio(ibge, municipio, situacao),
      });
    });

    return municipios;
  });

  /*
   * Contorno de cada REDEC, juntando os municipios dela no cliente (o mesmo
   * algoritmo do contorno do estado: divisa usada por um municipio so do grupo
   * e borda do grupo). Geometria calculada uma vez por malha e territorio, e
   * marcada raw: so o estilo muda com o tema.
   */
  const geometriasRedec = computed(() => {
    const mapa = toValue(territorio) ?? {};
    const grupos = new Map();

    features.value.forEach((feature) => {
      const redec = mapa[String(feature?.properties?.codarea)]?.redec;

      if (!redec) {
        return;
      }

      if (!grupos.has(redec)) {
        grupos.set(redec, []);
      }

      grupos.get(redec).push(feature);
    });

    return [...grupos.entries()]
      .map(([redec, grupo]) => ({ redec, contorno: contornoDaMalha(grupo) }))
      .filter((item) => item.contorno)
      .map((item) => ({ redec: item.redec, contorno: markRaw(item.contorno) }));
  });

  const geometriaEstado = computed(() => {
    const contorno = contornoDaMalha(features.value);

    return contorno ? markRaw(contorno) : null;
  });

  // Nao interativos: o clique passa para o municipio de baixo.
  const contornos = computed(() => {
    const estilo = { color: tracos.value.cor, weight: PESO_REGIONAL, opacity: 1, fill: false, interactive: false };
    const linhas = geometriasRedec.value.map(({ redec, contorno }) => ({
      id: `redec-${redec}`,
      geojson: contorno,
      estilo,
    }));

    // O estado com o mesmo traco regional: no CINDEC a borda de MG e a borda
    // das mesorregioes, sem linha propria mais grossa.
    if (geometriaEstado.value) {
      linhas.push({
        id: 'contorno-mg',
        geojson: geometriaEstado.value,
        estilo,
      });
    }

    return linhas;
  });

  /*
   * Um oval por ESTACAO, no ponto dela, como o "Chuva por estacao" do painel
   * CINDEC (dados_api.py, adicionar_pontos_chuva): a partir de 1 mm e com
   * leitura dentro da tolerancia. Antes era um por municipio (o maior) e o que
   * encostava sumia, e onde a rede e densa (Sul, Zona da Mata) quase nada
   * aparecia.
   */
  const rotulosEstacoes = computed(() => {
    const rotulos = [];

    (toValue(estacoes) ?? []).forEach((estacao) => {
      const valor = Number(estacao.precipitacao);

      // null antes do Number(): Number(null) e 0 e poria o oval no Golfo da Guine.
      if (estacao.latitude === null || estacao.longitude === null || !(valor >= OVAL_MINIMO_MM)
        || !leituraValida(estacao, agora.value)) {
        return;
      }

      const latitude = Number(estacao.latitude);
      const longitude = Number(estacao.longitude);

      if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
        return;
      }

      const { fundo, texto } = estiloDaPilula(valor);
      const nome = estacao.nome_estacao || estacao.codigo_estacao;

      rotulos.push({
        id: estacao.id ?? `${estacao.rede}-${estacao.codigo_estacao}`,
        latitude,
        longitude,
        texto: textoDoRotulo(valor),
        prioridade: valor,
        fundo,
        cor: texto,
        // Como no CINDEC: "estacao (municipio)" ao passar o mouse e a ficha ao clicar.
        dica: estacao.municipio ? `${nome} (${estacao.municipio})` : nome,
        popup: {
          titulo: nome,
          linhas: [
            { rotulo: 'Município', valor: estacao.municipio || '—' },
            { rotulo: 'Rede', valor: estacao.rede },
            { rotulo: 'Código', valor: estacao.codigo_estacao },
            { rotulo: 'Chuva 24h', valor: formatarMm(valor) },
            { rotulo: 'Nível', valor: rotuloDaClasse(estacao.classe_precipitacao) },
            { rotulo: 'Medido em', valor: formatarDataHora(estacao.medido_em) },
          ],
        },
      });
    });

    return rotulos;
  });

  /**
   * Total de estacoes e quantas tem leitura recente, por rede. Rede com
   * estacoes e nenhuma leitura recente esta parada: o aviso sobre o mapa nasce
   * daqui, e nao do card de estatisticas.
   */
  function frescorPorRede(lista) {
    const porRede = {};

    lista.forEach((estacao) => {
      porRede[estacao.rede] ??= { total: 0, recentes: 0 };
      porRede[estacao.rede].total += 1;

      if (leituraValida(estacao, agora.value)) {
        porRede[estacao.rede].recentes += 1;
      }
    });

    return porRede;
  }

  return {
    statusMalha,
    poligonosMunicipios,
    contornos,
    rotulosEstacoes,
    municipioDe,
    nomeDoMunicipio,
    frescorPorRede,
    agora,
  };
}
