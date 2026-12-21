<?php

declare(strict_types=1);

namespace Tests\Unit\Inmet;

use App\Modules\Inmet\Ingestores\InmetApiIngestor;
use App\Modules\Inmet\Services\InmetApiClient;
use Illuminate\Support\Carbon;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Coleta do INMET: falha parcial e ciclo valido; falha em TODAS as estacoes
 * (token ausente ou vencido, a API responde 404) estoura em vez de gravar um
 * bronze vazio que a tela mostraria como "INMET 0", sem acusar queda.
 */
class InmetApiIngestorTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function ingestor(array $falhas, array $leituras = [], ?array $periodo = null): InmetApiIngestor
    {
        config(['medalhao.inmet.uf' => 'MG', 'medalhao.inmet.somente_operantes' => true]);

        $cliente = Mockery::mock(InmetApiClient::class);
        $cliente->shouldReceive('inventario')->andReturn([
            ['CD_ESTACAO' => 'A502', 'SG_ESTADO' => 'MG', 'CD_SITUACAO' => 'Operante'],
            ['CD_ESTACAO' => 'A505', 'SG_ESTADO' => 'MG', 'CD_SITUACAO' => 'Operante'],
            ['CD_ESTACAO' => 'A001', 'SG_ESTADO' => 'DF', 'CD_SITUACAO' => 'Operante'],
        ]);
        $cliente->shouldReceive('leiturasEmLote')
            ->with(['A502', 'A505'], ...($periodo ?? [Mockery::type('string'), Mockery::type('string')]))
            ->andReturn(['leituras' => $leituras, 'falhas' => $falhas]);

        return new InmetApiIngestor($cliente);
    }

    public function test_falha_em_todas_as_estacoes_estoura(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('todas as 2 estacoes falharam (ex.: HTTP 404)');

        $this->ingestor(['A502' => 'HTTP 404', 'A505' => 'HTTP 404'])->coletar();
    }

    public function test_pede_ontem_e_hoje_em_utc_para_a_soma_de_24h(): void
    {
        // 22h30 de Brasilia no dia 10: em UTC ja e dia 11.
        Carbon::setTestNow(Carbon::parse('2026-12-10 22:30', 'America/Sao_Paulo'));

        $payload = $this->ingestor([], [['CD_ESTACAO' => 'A502']], ['2026-12-10', '2026-12-11'])->coletar();

        $this->assertSame('2026-12-11', $payload->meta['dia']);
        $this->assertSame('2026-12-10', $payload->meta['dia_inicial']);
    }

    public function test_falha_parcial_grava_o_ciclo_com_as_falhas_na_meta(): void
    {
        $payload = $this->ingestor(
            ['A505' => 'HTTP 500'],
            [['CD_ESTACAO' => 'A502', 'CHUVA' => '1.2']],
        )->coletar();

        $this->assertSame(2, $payload->meta['estacoes_no_inventario']);
        $this->assertSame(1, $payload->meta['estacoes_com_resposta']);
        $this->assertSame(1, $payload->meta['leituras']);
        $this->assertSame(['A505' => 'HTTP 500'], $payload->meta['falhas']);
    }
}
