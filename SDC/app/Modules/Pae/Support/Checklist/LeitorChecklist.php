<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support\Checklist;

use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Carrega os itens visiveis no protocolo, com as respostas, para AvaliacaoChecklist. */
final class LeitorChecklist
{
    public static function avaliar(PaeProtocolo $protocolo, ?string $pastaSlug = null): AvaliacaoChecklist
    {
        return self::avaliacao(self::pastas($protocolo, $pastaSlug));
    }

    /**
     * Pastas na ordem da lista, cada uma com os itens visiveis no protocolo (na ordem
     * da tela) e a resposta dele. Com autor, traz tambem quem gravou cada resposta,
     * inclusive conta excluida depois: o nome gravado continua sendo o de quem respondeu.
     *
     * @return Collection<int, PaeChecklistPasta>
     */
    public static function pastas(PaeProtocolo $protocolo, ?string $pastaSlug = null, bool $comAutor = false): Collection
    {
        return PaeChecklistPasta::query()
            ->when($pastaSlug !== null, static fn ($q) => $q->where('slug', $pastaSlug))
            ->with(['itens' => static fn (HasMany $q) => $q
                ->visiveisNo($protocolo)
                ->with(['respostas' => static fn (HasMany $r) => $r
                    ->where('protocolo_id', $protocolo->id)
                    ->when($comAutor, static fn ($r) => $r->with([
                        'atualizador' => static fn (BelongsTo $u) => $u->withTrashed()->select(['id', 'name']),
                    ]))])
                ->orderBy('ordem')])
            ->orderBy('ordem')
            ->get();
    }

    /** @param Collection<int, PaeChecklistPasta> $pastas  como as devolve pastas() */
    public static function avaliacao(Collection $pastas): AvaliacaoChecklist
    {
        return new AvaliacaoChecklist($pastas->flatMap(
            static fn (PaeChecklistPasta $pasta) => $pasta->itens->map(static fn (PaeChecklistItem $item): array => self::linha($pasta, $item)),
        )->all());
    }

    /** @return array<string, ?string> */
    private static function linha(PaeChecklistPasta $pasta, PaeChecklistItem $item): array
    {
        $resposta = $item->respostas->first();

        return [
            'codigo' => $item->codigo,
            'texto' => $item->texto,
            'pasta' => $pasta->nome,
            'pasta_slug' => $pasta->slug,
            'tipo' => $item->tipo->value,
            'gravidade' => $item->gravidade,
            'artigos' => $item->artigos,
            'desfavoravel' => $item->resposta_desfavoravel,
            'resposta' => $resposta?->resposta?->value,
            'observacao' => $resposta?->observacao,
        ];
    }
}
