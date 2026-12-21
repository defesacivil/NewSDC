<?php

declare(strict_types=1);

namespace App\Policies;

use App\Modules\Rat\Models\RatOcorrencia;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Policy para o módulo RAT (Relatório de Atendimento a Emergência).
 *
 * Controla acesso granular por recurso, incluindo regra de negócio:
 * o criador pode editar o próprio rascunho mesmo sem permissão explícita.
 */
class RatPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('rat.protocolos.view');
    }

    public function view(User $user, RatOcorrencia $ocorrencia): bool
    {
        return $user->can('rat.protocolos.view');
    }

    public function create(User $user): bool
    {
        return $user->can('rat.protocolos.create');
    }

    /**
     * Edição: criador pode editar o próprio rascunho;
     * demais usuários precisam da permissão explícita.
     */
    public function update(User $user, RatOcorrencia $ocorrencia): Response
    {
        // Rascunho = RAT ainda nao finalizado (status != 1). Comparacao numerica:
        // created_by pode chegar do banco como string, e com === a regra nunca
        // valia. E esta excecao que deixa o cargo so com rat.protocolos.create
        // (ex.: operator) salvar e anexar no RAT que ele mesmo abriu.
        if (! $ocorrencia->isFinalizada() && (int) $user->id === (int) $ocorrencia->created_by) {
            return Response::allow();
        }

        return $this->checkPermissionOrDeny($user, 'rat.protocolos.edit');
    }

    public function delete(User $user, RatOcorrencia $ocorrencia): Response
    {
        return $this->checkPermissionOrDeny($user, 'rat.protocolos.delete');
    }

    public function finalize(User $user, RatOcorrencia $ocorrencia): Response
    {
        if ($ocorrencia->isFinalizada()) {
            return Response::deny('Este protocolo já está finalizado.');
        }

        return $this->checkPermissionOrDeny($user, 'rat.protocolos.finalizar');
    }

    public function export(User $user): bool
    {
        return $user->can('rat.protocolos.export');
    }
}
