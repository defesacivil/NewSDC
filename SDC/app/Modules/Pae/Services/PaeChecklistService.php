<?php

declare(strict_types=1);

namespace App\Modules\Pae\Services;

use App\Models\User;
use App\Modules\Pae\Domain\Workflows\PaeProtocoloWorkflow;
use App\Modules\Pae\Enums\RespostaChecklist;
use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeChecklistResposta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\EdicaoChecklist;
use App\Modules\Pae\Support\Checklist\LeitorChecklist;
use App\Modules\Pae\Support\ProcessoPae;
use App\Modules\Pae\Support\TimelinePae;
use App\Modules\Pae\Support\TravaProtocolo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checklist de analise GMG 83 por pasta da lista do protocolo.
 * Respostas sao mutaveis (uma linha por item); o historico fica na timeline.
 */
final class PaeChecklistService
{
    public function __construct(private readonly PaeProtocoloWorkflow $workflow)
    {
    }

    /** @return array<string, mixed> */
    public function pasta(PaeProtocolo $protocolo, PaeChecklistPasta $pasta): array
    {
        $anterior = $this->respostasDoCicloAnterior($protocolo, $pasta);
        $grupos = $pasta->itens()
            ->visiveisNo($protocolo)
            // Conta excluida depois de responder continua com o nome, como na impressao (LeitorChecklist).
            ->with(['respostas' => static fn (HasMany $q) => $q->where('protocolo_id', $protocolo->id)->with([
                'atualizador' => static fn (BelongsTo $u) => $u->withTrashed()->select(['id', 'name']),
            ])])
            ->orderBy('ordem')
            ->get()
            ->groupBy('grupo')
            ->map(fn (Collection $itens, string $titulo): array => [
                'titulo' => $titulo,
                'itens' => $itens->map(fn (PaeChecklistItem $item): array => $this->paraTela($item, $anterior))->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'slug' => $pasta->slug,
            'nome' => $pasta->nome,
            'titulo' => $pasta->titulo,
            'grupos' => $grupos,
            'pendencias' => $pasta->consolidaPendencias() ? LeitorChecklist::avaliar($protocolo)->pendencias() : null,
        ];
    }

    /**
     * @param  list<array{codigo: string, resposta?: ?string, observacao?: ?string}>  $respostas
     */
    public function salvar(PaeProtocolo $protocolo, PaeChecklistPasta $pasta, array $respostas, User $user): void
    {
        $itens = $pasta->itens()
            ->visiveisNo($protocolo)
            ->whereIn('codigo', array_column($respostas, 'codigo'))
            ->get()
            ->keyBy('codigo');
        $this->validar($itens, $respostas);

        DB::transaction(function () use ($protocolo, $pasta, $itens, $respostas, $user): void {
            $locked = TravaProtocolo::tomar($protocolo, $user);
            $bloqueio = EdicaoChecklist::bloqueio($locked, $pasta);
            if ($bloqueio !== null) {
                throw ValidationException::withMessages(['protocolo' => $bloqueio]);
            }

            $preenchidas = [];
            $vazias = [];
            foreach ($respostas as $resposta) {
                $itemId = $itens->get($resposta['codigo'])->id;
                $valor = $resposta['resposta'] ?? null;
                $observacao = trim((string) ($resposta['observacao'] ?? ''));

                if ($valor === null && $observacao === '') {
                    $vazias[] = $itemId;
                    continue;
                }

                $preenchidas[] = [
                    'protocolo_id' => $locked->id,
                    'item_id' => $itemId,
                    'resposta' => $valor,
                    'observacao' => $observacao === '' ? null : $observacao,
                    'updated_by' => $user->id,
                ];
            }

            $locked->checklistRespostas()->whereIn('item_id', $vazias)->delete();
            PaeChecklistResposta::query()->upsert($preenchidas, ['protocolo_id', 'item_id'], ['resposta', 'observacao', 'updated_by']);

            TimelinePae::registrar(
                $locked,
                'checklist_gmg83',
                sprintf('Checklist GMG 83 atualizado: %s (%d item(ns)).', $pasta->nome, count($respostas)),
                $user,
            );

            if ($pasta->ehTriagem() && $locked->status->ehEntrada()) {
                $locked->registrarMudancaNaTriagem();
                $this->workflow->iniciarTriagem($locked, $user);
            }
        });
    }

    /**
     * @param  Collection<string, PaeChecklistItem>  $itens
     * @param  list<array<string, mixed>>  $respostas
     */
    private function validar(Collection $itens, array $respostas): void
    {
        $erros = [];
        foreach ($respostas as $indice => $resposta) {
            $item = $itens->get($resposta['codigo']);
            if ($item === null) {
                $erros["respostas.{$indice}.codigo"] = 'Item que não pertence a esta pasta do checklist.';
                continue;
            }

            if (! $item->tipo->aceita(RespostaChecklist::tryFrom((string) ($resposta['resposta'] ?? '')))) {
                $erros["respostas.{$indice}.resposta"] = "Resposta inválida para o item {$item->codigo}.";
            }
            if (mb_strlen((string) ($resposta['observacao'] ?? '')) > $item->tipo->limiteDaObservacao()) {
                $erros["respostas.{$indice}.observacao"] = "A observação do item {$item->codigo} passa de {$item->tipo->limiteDaObservacao()} caracteres.";
            }
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
    }

    /**
     * O checklist recomeca vazio a cada ciclo (ProcessoPae); o que a versao anterior
     * respondeu aparece ao lado, so para consulta. O Anexo J vem copiado da triagem.
     *
     * @return array{versao: string, respostas: Collection<int, PaeChecklistResposta>}|null
     */
    private function respostasDoCicloAnterior(PaeProtocolo $protocolo, PaeChecklistPasta $pasta): ?array
    {
        $versao = $pasta->ehTriagem() ? null : ProcessoPae::anterior($protocolo);
        if ($versao === null) {
            return null;
        }

        return [
            'versao' => $versao->num_protocolo,
            'respostas' => PaeChecklistResposta::query()
                ->where('protocolo_id', $versao->id)
                ->whereIn('item_id', $pasta->itens()->select('id'))
                ->get(['item_id', 'resposta', 'observacao'])
                ->keyBy('item_id'),
        ];
    }

    /**
     * @param  array{versao: string, respostas: Collection<int, PaeChecklistResposta>}|null  $anterior
     * @return array<string, mixed>
     */
    private function paraTela(PaeChecklistItem $item, ?array $anterior): array
    {
        $resposta = $item->respostas->first();
        $doCicloAnterior = $anterior['respostas'][$item->id] ?? null;

        return [
            'codigo' => $item->codigo,
            'texto' => $item->texto,
            'base' => $item->base_legal,
            'gravidade' => $item->gravidade,
            'artigos' => $item->artigos,
            'tipo' => $item->tipo->value,
            'limite' => $item->tipo->limiteDaObservacao(),
            'desfavoravel' => $item->resposta_desfavoravel,
            'resposta' => $resposta?->resposta?->value,
            'observacao' => $resposta?->observacao,
            'atualizado_em' => $resposta?->updated_at?->toIso8601String(),
            'atualizado_por' => $resposta?->atualizador?->name,
            'anterior' => $doCicloAnterior === null ? null : [
                'versao' => $anterior['versao'],
                'resposta' => $doCicloAnterior->resposta?->value,
                'observacao' => $doCicloAnterior->observacao,
            ],
        ];
    }
}
