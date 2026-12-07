<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

trait BelongsToOrganization
{
    protected static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $builder) {
            $context = app(TenantContext::class);

            if (!$context->hasOrganization()) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where(
                $builder->getModel()->qualifyColumn('organization_id'),
                $context->organization()->id
            );
        });

        static::creating(function (Model $model) {
            $context = app(TenantContext::class);

            if (!$context->hasOrganization()) {
                throw new LogicException(
                    'Não é possível cadastrar registros sem uma organização definida.'
                );
            }

            $model->organization_id = $context->organization()->id;
        });

        static::updating(function (Model $model) {
            $context = app(TenantContext::class);

            if (!$context->hasOrganization()) {
                throw new LogicException(
                    'Não é possível atualizar registros sem uma organização definida.'
                );
            }

            if ((int) $model->getOriginal('organization_id') !==
                (int) $context->organization()->id) {
                throw new LogicException(
                    'O registro não pertence à organização atual.'
                );
            }

            if ((int) $model->organization_id !==
                (int) $context->organization()->id) {
                throw new LogicException(
                    'Não é permitido alterar a organização do registro.'
                );
            }
        });

        static::deleting(function (Model $model) {
            $context = app(TenantContext::class);

            if (!$context->hasOrganization()) {
                throw new LogicException(
                    'Não é possível excluir registros sem uma organização definida.'
                );
            }

            $organizationId = $context->organization()->id;

            if (
                (int) $model->getOriginal('organization_id') !== (int) $organizationId ||
                (int) $model->organization_id !== (int) $organizationId
            ) {
                throw new LogicException(
                    'Não é permitido excluir registros de outra organização.'
                );
            }
        });
    }

    /**
     * Sincroniza uma relação N:N preservando organization_id na tabela pivô.
     *
     * @param \Illuminate\Database\Eloquent\Relations\BelongsToMany $relation
     * @param array<int, int|string> $ids
     */
    public function syncWithOrganization(\Illuminate\Database\Eloquent\Relations\BelongsToMany $relation, array $ids): void
    {
        $syncData = [];

        foreach ($ids as $id) {
            $syncData[(int) $id] = [
                'organization_id' => $this->organization_id,
            ];
        }

        $relation->sync($syncData);
    }
}