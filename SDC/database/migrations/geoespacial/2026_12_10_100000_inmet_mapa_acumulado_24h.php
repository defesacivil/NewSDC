<?php

declare(strict_types=1);

use App\Modules\Medalhao\Database\EsquemaGeo;
use App\Modules\Medalhao\Support\TabelasGeo;
use App\Support\Database\GuardaDeBancoDedicado;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * gold.inmet_mapa passa a trazer o acumulado de 24 h por estacao (soma das
 * leituras horarias da silver), e nao a chuva da ultima hora. Ver o comentario
 * do inmet_mapa em EsquemaGeo::matviews().
 *
 * DROP e CREATE porque Postgres nao tem CREATE OR REPLACE para matview; o
 * inmet_estatisticas le o inmet_mapa e cai junto. O CREATE ja popula (WITH
 * DATA), entao o mapa nao fica vazio ate o proximo refresh.
 *
 *   php artisan migrate --database=pgsql_geo --path=database/migrations/geoespacial --force
 */
return new class extends Migration
{
    protected $connection = 'pgsql_geo';

    public function up(): void
    {
        $db = DB::connection($this->connection);

        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        GuardaDeBancoDedicado::validar($db, 'geoespacial');

        $this->derrubar($db);

        foreach (EsquemaGeo::criarMatviews(['inmet_mapa', 'inmet_estatisticas']) as $statement) {
            $db->statement($statement);
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);

        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        GuardaDeBancoDedicado::validar($db, 'geoespacial');

        $this->derrubar($db);

        // A versao anterior: a chuva da ultima hora de cada estacao.
        $mapa = TabelasGeo::inmetMapa();
        $leituras = TabelasGeo::leiturasInmet();
        $estacoes = TabelasGeo::estacoesInmet();
        $horas = EsquemaGeo::JANELA_MAPA_HORAS;

        $db->statement(<<<SQL
            CREATE MATERIALIZED VIEW {$mapa} AS
            SELECT DISTINCT ON (l.codigo_estacao)
                   l.id, l.codigo_estacao, e.nome AS nome_estacao, e.municipio, e.uf, e.altitude,
                   l.medido_em, ST_Y(e.geom) AS latitude, ST_X(e.geom) AS longitude, e.geom,
                   l.temperatura, l.umidade, l.precipitacao, l.velocidade_vento, l.pressao,
                   CASE
                       WHEN l.precipitacao IS NULL THEN 'desconhecido'
                       WHEN l.precipitacao = 0 THEN 'sem_chuva'
                       WHEN l.precipitacao < 5 THEN 'muito_fraca'
                       WHEN l.precipitacao < 15 THEN 'fraca'
                       WHEN l.precipitacao < 35 THEN 'moderada'
                       WHEN l.precipitacao < 60 THEN 'forte'
                       WHEN l.precipitacao < 100 THEN 'muito_forte'
                       WHEN l.precipitacao < 140 THEN 'intensa'
                       ELSE 'extrema'
                   END AS classe_precipitacao
            FROM {$leituras} l
            JOIN {$estacoes} e ON e.codigo = l.codigo_estacao
            WHERE e.geom IS NOT NULL
              AND l.medido_em >= now() - INTERVAL '{$horas} hours'
            ORDER BY l.codigo_estacao, l.medido_em DESC
        SQL);
        $db->statement("CREATE UNIQUE INDEX IF NOT EXISTS uq_gold_inmet_mapa_id ON {$mapa} (id)");
        $db->statement("CREATE INDEX IF NOT EXISTS idx_gold_inmet_mapa_geom ON {$mapa} USING GIST (geom)");

        foreach (EsquemaGeo::criarMatviews(['inmet_estatisticas']) as $statement) {
            $db->statement($statement);
        }
    }

    private function derrubar(Connection $db): void
    {
        $db->statement('DROP MATERIALIZED VIEW IF EXISTS '.TabelasGeo::inmetEstatisticas());
        $db->statement('DROP MATERIALIZED VIEW IF EXISTS '.TabelasGeo::inmetMapa());
    }
};
