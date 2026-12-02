<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Offer;

use Lohndruckerei\Mensura\Migration\Migration1794300000Offer;
use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ContextFactory;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Erstellt und speichert ein Angebot (docs/contract/README.md „Angebot als PDF“): rechnet die Konfiguration neu für
 * die Kundengruppe der Sitzung (wie `calculate`), vergibt die Nummer aus dem Nummernkreis `ld_mensura_offer` und
 * speichert Inhalt und Konfiguration – ohne EK. Bei ungültiger Konfiguration wird nichts gespeichert.
 */
class OfferService
{
    public const DEFAULT_VALID_DAYS = 14;

    public function __construct(
        private readonly PriceEngine $engine,
        private readonly ContextFactory $contextFactory,
        private readonly NumberRangeValueGeneratorInterface $numberRange,
        private readonly SystemConfigService $config,
        private readonly EntityRepository $offerRepository,
        private readonly SalesChannelRepository $productRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $configuration
     *
     * @return array{0: array<string, mixed>|null, 1: CalculationResult} Angebot (null bei ungültiger Konfiguration) und Ergebnis
     */
    public function create(array $configuration, Catalog $catalog, SalesChannelContext $context): array
    {
        $calculationContext = $this->contextFactory->fromSalesChannelContext($context, $catalog->productTaxId());
        $result = $this->engine->calculate($configuration, $catalog, $calculationContext);
        if (!$result->isValid()) {
            return [null, $result];
        }

        $salesChannelId = $context->getSalesChannelId();
        $validDays = (int) ($this->config->get('LdMensura.config.offerValidDays', $salesChannelId) ?? self::DEFAULT_VALID_DAYS);
        $date = $calculationContext->now->setTime(0, 0);
        $number = $this->numberRange->getValue(Migration1794300000Offer::NUMBER_RANGE, $context->getContext(), $salesChannelId);

        $offer = OfferBuilder::build($result, $catalog, [
            'number' => $number,
            'date' => $date,
            'validDays' => $validDays > 0 ? $validDays : self::DEFAULT_VALID_DAYS,
            'language' => $context->getLanguageInfo()->localeCode,
            'currency' => $context->getCurrency()->getIsoCode(),
            'taxRate' => $calculationContext->taxRate,
            'product' => $this->product($catalog->productId(), $context),
            'customer' => self::customer($context->getCustomer()),
        ]);

        // Angebote schreibt das Backend selbst (Storefront-Kontext hat keine Schreibrechte auf Plugin-Tabellen)
        $context->getContext()->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($offer, $context, $catalog): void {
            $this->offerRepository->create([[
                'id' => Uuid::randomHex(),
                'offerNumber' => $offer['number'],
                'salesChannelId' => $context->getSalesChannelId(),
                'languageId' => $context->getLanguageId(),
                'currencyId' => $context->getCurrencyId(),
                'customerId' => $context->getCustomer()?->getId(),
                'customerGroupId' => $context->getCurrentCustomerGroup()->getId(),
                'productId' => $catalog->productId(),
                'offerDate' => $offer['date'],
                'validUntil' => $offer['validUntil'],
                'netTotal' => $offer['totals']['net'],
                'grossTotal' => $offer['totals']['gross'],
                'configuration' => $offer['positions'][0]['configuration'],
                'content' => $offer,
            ]], $system);
        });

        return [$offer, $result];
    }

    /** @return array{id: string, productNumber: string, name: string} */
    private function product(string $productId, SalesChannelContext $context): array
    {
        $product = $this->productRepository->search(new Criteria([$productId]), $context)->first();

        return [
            'id' => $productId,
            'productNumber' => (string) $product?->getProductNumber(),
            'name' => (string) ($product?->getTranslation('name') ?? $product?->getName() ?? ''),
        ];
    }

    /**
     * Empfänger nur bei angemeldetem Kunden (Gäste mit Sitzung ohne Konto zählen nicht): Rechnungsadresse.
     *
     * @return array<string, mixed>|null
     */
    private static function customer(?CustomerEntity $customer): ?array
    {
        if ($customer === null || $customer->getGuest()) {
            return null;
        }
        $address = $customer->getActiveBillingAddress() ?? $customer->getDefaultBillingAddress();

        return [
            'customerNumber' => $customer->getCustomerNumber(),
            'company' => $address?->getCompany() ?: $customer->getCompany(),
            'name' => trim($customer->getFirstName() . ' ' . $customer->getLastName()),
            'address' => [
                'street' => (string) $address?->getStreet(),
                'additionalAddressLine1' => $address?->getAdditionalAddressLine1(),
                'zipcode' => (string) $address?->getZipcode(),
                'city' => (string) $address?->getCity(),
                'country' => (string) ($address?->getCountry()?->getTranslation('name') ?? $address?->getCountry()?->getName() ?? ''),
            ],
        ];
    }
}
