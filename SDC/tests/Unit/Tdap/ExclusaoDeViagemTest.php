<?php

declare(strict_types=1);

namespace Tests\Unit\Tdap;

use App\Modules\Tdap\Models\CronoViagem;
use Tests\TestCase;

/** Regra unica de exclusao: o service recusa e a ficha desabilita pelo mesmo motivo. */
class ExclusaoDeViagemTest extends TestCase
{
    private function viagem(?int $validado, ?string $confirmadoEm = null): CronoViagem
    {
        return (new CronoViagem)->setDateFormat('Y-m-d H:i:s')->forceFill([
            'validado' => $validado,
            'confirmado_em' => $confirmadoEm,
        ]);
    }

    public function test_pendente_e_rejeitada_sem_atesto_podem_ser_excluidas(): void
    {
        $this->assertNull($this->viagem(null)->motivoParaNaoExcluir(false));
        $this->assertNull($this->viagem(CronoViagem::STATUS_REJEITADA)->motivoParaNaoExcluir(false));
    }

    public function test_aprovada_atestada_ou_de_cronograma_encerrado_nao_pode(): void
    {
        $this->assertStringContainsString('aprovada', (string) $this->viagem(CronoViagem::STATUS_APROVADA)->motivoParaNaoExcluir(false));
        $this->assertStringContainsString('atestada', (string) $this->viagem(null, '2026-12-01 10:00:00')->motivoParaNaoExcluir(false));
        $this->assertStringContainsString('encerrado', (string) $this->viagem(null)->motivoParaNaoExcluir(true));
    }
}
