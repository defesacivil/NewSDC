<?php

declare(strict_types=1);

namespace Tests\Feature\Tdap;

use App\Models\Municipio;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\Compdec\Models\Orgao;
use App\Modules\Tdap\Models\CronoCaminhao;
use App\Modules\Tdap\Models\Cronograma;
use App\Modules\Tdap\Models\CronoViagem;
use App\Modules\Tdap\Models\Historico;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Acoes que a ficha do cronograma passou a oferecer (prorrogar, listar/excluir
 * viagem, editar alocacao) e o filtro de datas do historico, que dava 500.
 */
class TdapAcoesDaFichaTest extends TestCase
{
    use DatabaseTransactions;

    private int $municipioId;
    private int $cronogramaId;
    private int $alocacaoId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(12, 0));

        $agora = ['created_at' => now(), 'updated_at' => now()];
        $this->municipioId = Municipio::factory()->create()->id;
        $ata = DB::table('tdap_atas')->insertGetId(['numero' => 'AF-'.random_int(1000, 9999), 'dt_inicio' => now()->subYear()->toDateString(), 'dt_final' => now()->addYear()->toDateString()] + $agora);
        $prestador = DB::table('tdap_prestadores')->insertGetId(['cnpj' => (string) random_int(10000000000000, 99999999999999), 'nome' => 'Prestador AF', 'email' => 'af@t.local'] + $agora);
        $lote = DB::table('tdap_lotes')->insertGetId(['ata_id' => $ata, 'prestador_id' => $prestador, 'numero' => 'L-AF', 'qtd_agua_m3' => 1000, 'valor_m3' => 10] + $agora);
        $caminhao = DB::table('tdap_caminhoes')->insertGetId(['prestador_id' => $prestador, 'placa' => 'AFZ'.random_int(1, 9).'C'.random_int(10, 99), 'capacidade_m3' => 10, 'ativo' => true] + $agora);
        DB::table('tdap_vistorias')->insert(['nome' => 'Vistoriador', 'placa_id' => $caminhao, 'data' => now()->toDateString(), 'capacidade' => 10, 'parecer' => 'aprovada'] + $agora);
        $this->cronogramaId = DB::table('tdap_cronogramas')->insertGetId([
            'numero' => 'CR-AF-'.random_int(1000, 9999), 'ata_id' => $ata, 'lote_id' => $lote,
            'municipio_id' => $this->municipioId, 'prestador_id' => $prestador,
            'dt_inicio' => now()->subDays(10)->toDateString(), 'dt_final' => now()->addDays(10)->toDateString(),
            'ativo' => true, 'ativado_em' => now(), 'fase_tramite' => 'em_execucao',
        ] + $agora);
        $this->alocacaoId = DB::table('tdap_crono_caminhoes')->insertGetId(['cronograma_id' => $this->cronogramaId, 'caminhao_id' => $caminhao, 'agua_prevista' => 100, 'num_viagens' => 10] + $agora);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::where('slug', 'super-admin')->firstOrFail());

        return $user->fresh();
    }

    /** @param list<string> $permissoes */
    private function lotado(array $permissoes, int $municipioId): User
    {
        foreach ($permissoes as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create(['orgao_principal_id' => Orgao::factory()->compdec()->create(['municipio_id' => $municipioId])->id]);
        $user->givePermissionTo($permissoes);

        return $user->fresh();
    }

    private function viagem(?int $validado = null): int
    {
        return DB::table('tdap_crono_viagens')->insertGetId([
            'crono_caminhao_id' => $this->alocacaoId, 'data_registro' => now()->subDay(), 'validado' => $validado,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* ------------------------------------------------ filtro de datas */

    private function eventosEmTresDias(): void
    {
        // O primeiro e o ultimo instante do dia 10 entram; 9 e 11 ficam fora.
        foreach (['2026-03-09 23:59:59', '2026-03-10 00:00:00', '2026-03-10 23:59:59', '2026-03-11 00:00:00'] as $data) {
            Historico::create(['data_evento' => $data, 'tipo_evento' => 'cronograma.teste', 'entity_type' => 'cronograma', 'entity_id' => $this->cronogramaId, 'obs' => "ev {$data}"]);
        }
    }

    public function test_historico_filtra_por_data_na_lista_e_no_csv(): void
    {
        $this->eventosEmTresDias();
        $filtro = ['entity_type' => 'cronograma', 'entity_id' => $this->cronogramaId, 'de' => '2026-03-10', 'ate' => '2026-03-10'];

        $this->actingAs($this->admin());
        $this->get(route('tdap.historicos.index', $filtro))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('historicos.data', 2));

        $csv = $this->get(route('tdap.historicos.export', $filtro))->assertOk()->streamedContent();
        $this->assertSame(2, substr_count($csv, 'ev 2026-03-10'));
        $this->assertStringNotContainsString('ev 2026-03-09', $csv);
        $this->assertStringNotContainsString('ev 2026-03-11', $csv);
    }

    public function test_historico_filtra_por_data_para_usuario_municipal(): void
    {
        $this->eventosEmTresDias();

        $this->actingAs($this->lotado(['tdap.historico.view'], $this->municipioId))
            ->get(route('tdap.historicos.index', ['de' => '2026-03-10', 'ate' => '2026-03-10']))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('historicos.data', 2));
    }

    /* -------------------------------------------------------- viagens */

    public function test_lista_viagens_do_caminhao_com_o_motivo_de_nao_excluir(): void
    {
        $pendente = $this->viagem();
        $aprovada = $this->viagem(CronoViagem::STATUS_APROVADA);

        $dados = collect($this->actingAs($this->admin())
            ->getJson(route('tdap.viagens.do_caminhao', $this->alocacaoId))->assertOk()->json('data'))->keyBy('id');

        $this->assertCount(2, $dados);
        $this->assertNull($dados[$pendente]['motivo_nao_exclusao']);
        $this->assertNotNull($dados[$aprovada]['motivo_nao_exclusao']);
    }

    public function test_lista_de_viagens_respeita_municipio_e_permissao(): void
    {
        $url = route('tdap.viagens.do_caminhao', $this->alocacaoId);

        $this->actingAs($this->lotado(['tdap.viagens.view'], $this->municipioId))->getJson($url)->assertOk();
        $this->actingAs($this->lotado(['tdap.viagens.view'], Municipio::factory()->create()->id))->getJson($url)->assertForbidden();
        $this->actingAs($this->lotado(['tdap.cronogramas.view'], $this->municipioId))->getJson($url)->assertForbidden();
    }

    public function test_excluir_a_viagem_libera_a_remocao_do_caminhao(): void
    {
        $viagem = $this->viagem();
        $this->actingAs($this->admin());

        $this->delete(route('tdap.crono_caminhoes.destroy', $this->alocacaoId))->assertSessionHas('error');
        $this->delete(route('tdap.viagens.destroy', $viagem))->assertSessionHas('success');
        $this->delete(route('tdap.crono_caminhoes.destroy', $this->alocacaoId))->assertSessionHas('success');
        $this->assertSoftDeleted('tdap_crono_caminhoes', ['id' => $this->alocacaoId]);
    }

    /* ------------------------------------------- alocacao e prorrogacao */

    public function test_ficha_entrega_o_que_a_edicao_da_alocacao_usa(): void
    {
        $this->viagem();

        $this->actingAs($this->admin())->get(route('tdap.cronogramas.show', $this->cronogramaId))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('canVerViagens', true)
                ->where('canProrrogar', true)
                ->where('cronograma.data.caminhoes.0.viagens_count', 1)
                ->has('cronograma.data.caminhoes.0.comunidade_id'));
    }

    public function test_modal_de_alocar_recebe_so_caminhoes_ativos_do_prestador(): void
    {
        $agora = ['capacidade_m3' => 8, 'created_at' => now(), 'updated_at' => now()];
        $prestador = Cronograma::findOrFail($this->cronogramaId)->prestador_id;
        $outro = DB::table('tdap_prestadores')->insertGetId(['cnpj' => (string) random_int(10000000000000, 99999999999999), 'nome' => 'Outro AF', 'email' => 'o@t.local', 'created_at' => now(), 'updated_at' => now()]);
        $livre = DB::table('tdap_caminhoes')->insertGetId(['prestador_id' => $prestador, 'placa' => 'AFL1A11', 'ativo' => true] + $agora);
        $inativo = DB::table('tdap_caminhoes')->insertGetId(['prestador_id' => $prestador, 'placa' => 'AFI1A11', 'ativo' => false] + $agora);
        $alheio = DB::table('tdap_caminhoes')->insertGetId(['prestador_id' => $outro, 'placa' => 'AFO1A11', 'ativo' => true] + $agora);
        DB::table('tdap_vistorias')->insert(['nome' => 'V', 'placa_id' => $livre, 'data' => now()->toDateString(), 'capacidade' => 8, 'parecer' => 'aprovada', 'created_at' => now(), 'updated_at' => now()]);

        $url = route('tdap.crono_caminhoes.disponiveis', $this->cronogramaId);
        $this->actingAs($this->admin());
        $ids = collect($this->getJson($url)->assertOk()->json('data'))->pluck('id');
        $this->assertContains($livre, $ids);
        $this->assertNotContains($inativo, $ids);
        $this->assertNotContains($alheio, $ids);

        // O que a lista oferece, o servidor aceita alocar.
        $this->post(route('tdap.crono_caminhoes.store'), [
            'cronograma_id' => $this->cronogramaId, 'caminhao_id' => $livre, 'agua_prevista' => 16, 'num_viagens' => 2,
        ])->assertSessionHas('success');

        $this->actingAs($this->lotado(['tdap.cronogramas.edit'], Municipio::factory()->create()->id))->getJson($url)->assertForbidden();
        $this->actingAs($this->lotado(['tdap.cronogramas.view'], $this->municipioId))->getJson($url)->assertForbidden();
    }

    public function test_edita_a_alocacao(): void
    {
        $this->actingAs($this->admin())->put(route('tdap.crono_caminhoes.update', $this->alocacaoId), [
            'comunidade_id' => null, 'agua_prevista' => 55, 'num_viagens' => 7, 'num_viagens_calculado' => false, 'ordem' => 2,
        ])->assertSessionHas('success');

        $alocacao = CronoCaminhao::findOrFail($this->alocacaoId);
        $this->assertEquals(55.0, (float) $alocacao->agua_prevista);
        $this->assertSame(7, $alocacao->num_viagens);
    }

    public function test_prorroga_a_partir_do_dia_seguinte_ao_fim(): void
    {
        $this->actingAs($this->admin());
        $url = route('tdap.cronogramas.prorrogar', $this->cronogramaId);

        // Com lacuna: recusado como regra de negocio (flash), sem gravar.
        $this->post($url, ['dt_inicio_prorrogacao' => now()->addDays(12)->toDateString(), 'dt_final_prorrogacao' => now()->addDays(20)->toDateString()])
            ->assertSessionHas('error');
        $this->assertNull(Cronograma::findOrFail($this->cronogramaId)->dt_final_prorrogacao);

        $this->post($url, ['dt_inicio_prorrogacao' => now()->addDays(11)->toDateString(), 'dt_final_prorrogacao' => now()->addDays(20)->toDateString()])
            ->assertSessionHas('success');
        $this->assertSame(now()->addDays(20)->toDateString(), Cronograma::findOrFail($this->cronogramaId)->dt_final_efetiva->toDateString());
    }

    /**
     * `data` na vistoria e a data dela, e nao o embrulho do resource: a ficha e
     * a edicao liam `vistoria.data` como o registro e abriam em branco.
     */
    public function test_vistoria_chega_plana_na_ficha_e_na_edicao(): void
    {
        $this->actingAs($this->admin());
        $id = (int) DB::table('tdap_vistorias')->where('nome', 'Vistoriador')->max('id');

        foreach (['tdap.frota.vistorias.show', 'tdap.frota.vistorias.edit'] as $rota) {
            $this->get(route($rota, $id))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('vistoria.id', $id)
                ->where('vistoria.nome', 'Vistoriador')
                ->where('vistoria.data', now()->toDateString()));
        }
    }

    /* ------------------------------------------- vigencia prorrogada */

    /** Original e prorrogacao sao dois periodos: so o intervalo entre eles fica fora. */
    public function test_vigencia_prorrogada_mantem_o_periodo_original(): void
    {
        DB::table('tdap_cronogramas')->where('id', $this->cronogramaId)->update([
            'dt_inicio' => now()->subDays(30)->toDateString(), 'dt_final' => now()->subDays(20)->toDateString(),
            'dt_inicio_prorrogacao' => now()->subDays(10)->toDateString(), 'dt_final_prorrogacao' => now()->addDays(5)->toDateString(),
        ]);
        $esperado = [31 => true, 30 => false, 20 => false, 19 => true, 11 => true, 10 => false, 1 => false];
        $ids = [];
        foreach ($esperado as $diasAtras => $fora) {
            $ids[$diasAtras] = $this->viagem();
            DB::table('tdap_crono_viagens')->where('id', $ids[$diasAtras])->update(['data_registro' => now()->subDays($diasAtras)]);
        }

        foreach ($esperado as $diasAtras => $fora) {
            $viagem = CronoViagem::with('cronoCaminhao.cronograma', 'cronoCaminhao.caminhao')->findOrFail($ids[$diasAtras]);
            $this->assertSame($fora, \App\Modules\Tdap\Resources\CronoViagemResource::make($viagem)->resolve()['fora_da_vigencia'], "{$diasAtras} dias atras");
        }

        $cronograma = Cronograma::findOrFail($this->cronogramaId);
        $this->assertSame(now()->subDays(30)->toDateString(), $cronograma->dt_inicio_efetiva->toDateString());
        $this->assertSame(now()->addDays(5)->toDateString(), $cronograma->dt_final_efetiva->toDateString());
    }

    /* ---------------------------------------------- vistoria na frota */

    public function test_frota_distingue_reprovada_de_vencida(): void
    {
        $this->actingAs($this->admin());
        $caminhao = DB::table('tdap_crono_caminhoes')->where('id', $this->alocacaoId)->value('caminhao_id');
        $placa = DB::table('tdap_caminhoes')->where('id', $caminhao)->value('placa');
        $linha = fn (string $situacao) => collect($this->get(route('tdap.frota.index', ['search' => $placa, 'vistoria' => $situacao]))->assertOk()
            ->viewData('page')['props']['caminhoes']['data'])->firstWhere('id', $caminhao);
        $contar = fn (): array => app(\App\Modules\Tdap\Services\FrotaService::class)->obterEstatisticasDaFrota();
        $antes = $contar();

        // Uma reprovacao mais nova derruba a aprovada que ainda estava no prazo.
        DB::table('tdap_vistorias')->where('placa_id', $caminhao)->update(['data' => now()->subDays(100)->toDateString()]);
        $this->assertEqualsWithDelta(265, $linha('apto')['vistoria']['dias_restantes'], 1);
        DB::table('tdap_vistorias')->insert(['nome' => 'V2', 'placa_id' => $caminhao, 'data' => now()->toDateString(), 'capacidade' => 10, 'parecer' => 'reprovada', 'created_at' => now(), 'updated_at' => now()]);
        $reprovado = $linha('reprovada');
        $this->assertSame('reprovada', $reprovado['situacao_vistoria']);
        $this->assertNull($reprovado['vistoria']['dias_restantes']);
        $this->assertNull($linha('vencida'));
        $this->assertNull($linha('apto'));
        $depois = $contar();
        $this->assertSame($antes['aptos'] - 1, $depois['aptos']);
        $this->assertSame($antes['vistoria_reprovada'] + 1, $depois['vistoria_reprovada']);
        $this->assertSame($antes['vistoria_vencida'], $depois['vistoria_vencida']);

        // Sem a reprovada, sobra a aprovada, agora fora do prazo: vencida.
        DB::table('tdap_vistorias')->where('placa_id', $caminhao)->where('parecer', 'aprovada')->update(['data' => now()->subYears(2)->toDateString()]);
        DB::table('tdap_vistorias')->where('placa_id', $caminhao)->where('parecer', 'reprovada')->update(['deleted_at' => now()]);
        $this->assertSame('vencida', $linha('vencida')['situacao_vistoria']);
        $this->assertNull($linha('reprovada'));
    }
}
