<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Unit;
use LogicException;

class TenantContext
{
    private ?Organization $organization = null;

    private ?Unit $unit = null;

    public function setOrganization(Organization $organization): void
    {
        $this->organization = $organization;
        PostgresRls::setOrganization($organization->id);
    }

    public function setUnit(?Unit $unit): void
    {
        $this->unit = $unit;
    }

    public function clear(): void
    {
        $this->organization = null;
        $this->unit = null;
        PostgresRls::reset();
    }

    public function organization(): Organization
    {
        if ($this->organization === null) {
            throw new LogicException('Organização não definida no contexto.');
        }

        return $this->organization;
    }

    public function organizationId(): ?int
    {
        return $this->organization?->id;
    }

    public function unit(): Unit
    {
        if ($this->unit === null) {
            throw new LogicException('Unidade não definida no contexto.');
        }

        return $this->unit;
    }

    public function unitId(): ?int
    {
        return $this->unit?->id;
    }

    public function hasOrganization(): bool
    {
        return $this->organization !== null;
    }

    public function hasUnit(): bool
    {
        return $this->unit !== null;
    }

    /**
     * Executa uma rotina dentro do escopo de uma organização e restaura o contexto anterior ao final.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function runForOrganization(Organization $organization, callable $callback): mixed
    {
        $previousOrganization = $this->organization;
        $previousUnit = $this->unit;

        $this->setOrganization($organization);
        $this->setUnit(null);

        try {
            return $callback();
        } finally {
            if ($previousOrganization !== null) {
                $this->setOrganization($previousOrganization);
                $this->setUnit($previousUnit);
            } else {
                $this->clear();
            }
        }
    }
}
