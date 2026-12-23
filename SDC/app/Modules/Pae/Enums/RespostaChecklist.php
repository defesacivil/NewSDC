<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/** Resposta do analista a um item do checklist GMG 83. */
enum RespostaChecklist: string
{
    case Sim = 'sim';
    case Nao = 'nao';
    case NaoAplicavel = 'nao_aplicavel';

    /** Como o botao da tela (PaeChecklistItem.vue). */
    public function rotulo(): string
    {
        return match ($this) {
            self::Sim => 'Sim',
            self::Nao => 'Não',
            self::NaoAplicavel => 'Não se aplica',
        };
    }
}
