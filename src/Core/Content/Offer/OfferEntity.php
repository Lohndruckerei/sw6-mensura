<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Offer;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OfferEntity extends Entity
{
    use EntityIdTrait;

    protected string $offerNumber;

    protected string $salesChannelId;

    protected string $languageId;

    protected string $currencyId;

    protected ?string $customerId = null;

    protected ?string $customerGroupId = null;

    protected string $productId;

    protected \DateTimeInterface $offerDate;

    protected \DateTimeInterface $validUntil;

    protected float $netTotal;

    protected float $grossTotal;

    /** @var array<string, mixed> */
    protected array $configuration = [];

    /** @var array<string, mixed> */
    protected array $content = [];

    public function getOfferNumber(): string
    {
        return $this->offerNumber;
    }

    public function setOfferNumber(string $offerNumber): void
    {
        $this->offerNumber = $offerNumber;
    }

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    public function setSalesChannelId(string $salesChannelId): void
    {
        $this->salesChannelId = $salesChannelId;
    }

    public function getLanguageId(): string
    {
        return $this->languageId;
    }

    public function setLanguageId(string $languageId): void
    {
        $this->languageId = $languageId;
    }

    public function getCurrencyId(): string
    {
        return $this->currencyId;
    }

    public function setCurrencyId(string $currencyId): void
    {
        $this->currencyId = $currencyId;
    }

    public function getCustomerId(): ?string
    {
        return $this->customerId;
    }

    public function setCustomerId(?string $customerId): void
    {
        $this->customerId = $customerId;
    }

    public function getCustomerGroupId(): ?string
    {
        return $this->customerGroupId;
    }

    public function setCustomerGroupId(?string $customerGroupId): void
    {
        $this->customerGroupId = $customerGroupId;
    }

    public function getProductId(): string
    {
        return $this->productId;
    }

    public function setProductId(string $productId): void
    {
        $this->productId = $productId;
    }

    public function getOfferDate(): \DateTimeInterface
    {
        return $this->offerDate;
    }

    public function setOfferDate(\DateTimeInterface $offerDate): void
    {
        $this->offerDate = $offerDate;
    }

    public function getValidUntil(): \DateTimeInterface
    {
        return $this->validUntil;
    }

    public function setValidUntil(\DateTimeInterface $validUntil): void
    {
        $this->validUntil = $validUntil;
    }

    public function getNetTotal(): float
    {
        return $this->netTotal;
    }

    public function setNetTotal(float $netTotal): void
    {
        $this->netTotal = $netTotal;
    }

    public function getGrossTotal(): float
    {
        return $this->grossTotal;
    }

    public function setGrossTotal(float $grossTotal): void
    {
        $this->grossTotal = $grossTotal;
    }

    /** @return array<string, mixed> */
    public function getConfiguration(): array
    {
        return $this->configuration;
    }

    /** @param array<string, mixed> $configuration */
    public function setConfiguration(array $configuration): void
    {
        $this->configuration = $configuration;
    }

    /** @return array<string, mixed> */
    public function getContent(): array
    {
        return $this->content;
    }

    /** @param array<string, mixed> $content */
    public function setContent(array $content): void
    {
        $this->content = $content;
    }
}
