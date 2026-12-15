<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Segundo passo da refatoracao do PAE: apaga o que a migration
 * 2026_12_15_120000_refatora_pae_checklist_anexos deixou de usar.
 *
 * Entra num deploy SEGUINTE ao dela, com a versao nova ja estavel: enquanto o
 * codigo antigo puder voltar por rollback, ele precisa destas tabelas.
 *
 * Sem down(): tabela removida nao volta com dados. O retorno e pelo backup.
 */
return new class extends Migration
{
    private const CONVERTIDAS = [
        'pae_form_anexos',
        'pae_form_apontamentos',
        'pae_form_conclusao',
        'pae_forms',
        'pae_admissibilidade_itens',
    ];

    /** Saem sem conversao: com dado dentro, a migration para em vez de apagar. */
    private const SO_VAZIAS = [
        'pae_simulado_relatorios',
        'pae_simulado_avaliacoes',
        'pae_dco_documentos',
        'pae_dco_avaliacoes',
        'pae_evacuacao_conferencias',
        'pae_fichas_anexo_b',
        'pae_datas_ciclos',
        'pae_polif',
        'pae_form_templates',
    ];

    public function up(): void
    {
        // metodo_construtivo: a primeira versao daquela migration ainda nao levava estes campos.
        if (! Schema::hasTable('pae_anexos') || ! Schema::hasColumn('pae_protocolos', 'metodo_construtivo')) {
            throw new RuntimeException('Rode antes a versao atual da migration 2026_12_15_120000_refatora_pae_checklist_anexos: ela converte os dados que esta apaga.');
        }

        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('LOCK TABLE '.implode(', ', [...self::CONVERTIDAS, ...self::SO_VAZIAS]).' IN SHARE MODE');

        $this->exigirNadaPerdido();
        $this->trazerAnexosDaTroca();

        Schema::table('pae_ccpae', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('dco_avaliacao_id');
            $table->dropConstrainedForeignId('dco_documento_id');
            $table->dropConstrainedForeignId('simulado_avaliacao_id');
            $table->dropConstrainedForeignId('simulado_relatorio_id');
        });
        foreach ([...self::CONVERTIDAS, ...self::SO_VAZIAS] as $tabela) {
            Schema::drop($tabela);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('As tabelas antigas do PAE nao voltam por rollback: restaure o backup feito antes desta migration.');
    }

    private function exigirNadaPerdido(): void
    {
        $comDados = [];
        foreach (self::SO_VAZIAS as $tabela) {
            $total = DB::table($tabela)->count();
            if ($total > 0) {
                $comDados[] = "{$tabela} ({$total})";
            }
        }

        $avulsos = DB::table('pae_forms')->whereNull('pae_protocolo_id')->count();
        if ($avulsos > 0) {
            $comDados[] = "pae_forms sem protocolo ({$avulsos})";
        }

        if ($comDados !== []) {
            throw new RuntimeException(
                'Limpeza do PAE interrompida, nada foi apagado. Ha dados sem conversao em: '
                .implode(', ', $comDados).'. Exporte ou trate esses registros antes. O sistema segue funcionando sem esta migration.'
            );
        }
    }

    /**
     * Enquanto o deploy anterior trocava a versao, a antiga ainda podia enviar ou
     * remover anexos nas tabelas dela. O caminho do arquivo e unico e faz a ponte.
     */
    private function trazerAnexosDaTroca(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO pae_anexos (protocolo_id, categoria, nome_original, nome_arquivo, mime_type,
                tamanho_bytes, path, disk, descricao, uploaded_by, created_at, updated_at, deleted_at)
            SELECT f.pae_protocolo_id, a.categoria, a.nome_original, a.nome_arquivo, a.mime_type,
                a.tamanho_bytes, a.path, a.disk, a.descricao, a.uploaded_by, a.created_at, a.updated_at,
                COALESCE(a.deleted_at, f.deleted_at)
            FROM pae_form_anexos a
            JOIN pae_forms f ON f.id = a.pae_form_id
            WHERE NOT EXISTS (SELECT 1 FROM pae_anexos n WHERE n.path = a.path)
            ORDER BY a.id
            SQL);
        DB::statement(<<<'SQL'
            UPDATE pae_anexos n
            SET deleted_at = a.deleted_at
            FROM pae_form_anexos a
            WHERE a.path = n.path AND a.deleted_at IS NOT NULL AND n.deleted_at IS NULL
            SQL);
    }
};
