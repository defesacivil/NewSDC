<?php

declare(strict_types=1);

namespace App\Services\Search\Fontes;

use App\Services\Search\FonteSql;

/** Demandas (tasks). */
class FonteDemandas extends FonteSql
{
    public function chave(): string
    {
        return 'demandas';
    }

    /**
     * A mesma permissao da lista de demandas (routes/modules/demandas.php). O
     * slug antigo, demandas.view, nao existe no cadastro: so o super-admin
     * recebia demanda na busca.
     */
    public function permissao(): ?string
    {
        return 'demandas.chamados.view';
    }

    protected function tabela(): string
    {
        return 'tasks';
    }

    protected function colunas(): array
    {
        return ['titulo', 'protocolo'];
    }

    protected function selecionar(): array
    {
        return ['id', 'status'];
    }

    protected function filtroAdicional(array &$bindings): string
    {
        return 'deleted_at IS NULL';
    }

    protected function linha(object $registro): array
    {
        return [
            'id' => $registro->id,
            'title' => $registro->titulo,
            'subtitle' => trim(($registro->protocolo ?? '').' · '.($registro->status ?? ''), ' ·'),
            'url' => route('demandas.show', $registro->id),
            'icon' => 'checkbadge',
            'tag' => 'DEMANDA',
        ];
    }
}
