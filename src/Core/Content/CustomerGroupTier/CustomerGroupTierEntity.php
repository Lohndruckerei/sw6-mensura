<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\CustomerGroupTier;

use Lohndruckerei\Mensura\Core\Content\Calculation\CalculationEntity;
use Lohndruckerei\Mensura\Core\Content\Material\MaterialEntity;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class CustomerGroupTierEntity extends Entity
{
    use EntityIdTrait;

    protected string $customerGroupId;
    protected ?string $materialId = null;
    protected ?string $calculationId = null;
    protected ?float $priceSale = null;
    /** @var array<string, mixed>|null */
    protected ?array $tiers = null;
    protected ?CustomerGroupEntity $customerGroup = null;
    protected ?MaterialEntity $material = null;
    protected ?CalculationEntity $calculation = null;

    public function getCustomerGroupId(): string
    {
        return $this->customerGroupId;
    }

    public function setCustomerGroupId(string $customerGroupId): void
    {
        $this->customerGroupId = $customerGroupId;
    }

    public function getMaterialId(): ?string
    {
        return $this->materialId;
    }

    public function setMaterialId(?string $materialId): void
    {
        $this->materialId = $materialId;
    }

    public function getCalculationId(): ?string
    {
        return $this->calculationId;
    }

    public function setCalculationId(?string $calculationId): void
    {
        $this->calculationId = $calculationId;
    }

    public function getPriceSale(): ?float
    {
        return $this->priceSale;
    }

    public function setPriceSale(?float $priceSale): void
    {
        $this->priceSale = $priceSale;
    }

    /** @return array<string, mixed>|null */
    public function getTiers(): ?array
    {
        return $this->tiers;
    }

    /** @param array<string, mixed>|null $tiers */
    public function setTiers(?array $tiers): void
    {
        $this->tiers = $tiers;
    }

    public function getCustomerGroup(): ?CustomerGroupEntity
    {
        return $this->customerGroup;
    }

    public function setCustomerGroup(?CustomerGroupEntity $customerGroup): void
    {
        $this->customerGroup = $customerGroup;
    }

    public function getMaterial(): ?MaterialEntity
    {
        return $this->material;
    }

    public function setMaterial(?MaterialEntity $material): void
    {
        $this->material = $material;
    }

    public function getCalculation(): ?CalculationEntity
    {
        return $this->calculation;
    }

    public function setCalculation(?CalculationEntity $calculation): void
    {
        $this->calculation = $calculation;
    }
}
