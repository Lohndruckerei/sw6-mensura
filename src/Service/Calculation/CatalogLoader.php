<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Integration\MaterialSuppliers;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Lädt den Katalog eines Produkts aus der Datenbank (Sprache aus dem Context) in die Form, die die Engine
 * erwartet (siehe Catalog). Gleiches Format wie Demo\DemoCatalog::catalog() – so prüft der Vertragstest
 * dieselbe Engine, die im Shop rechnet.
 *
 * Store-API, Konfigurator und Warenkorb laden über loadForSalesChannel(): der Teil ohne EK (Profil, Gruppen, Werte, Sets)
 * kommt aus dem Katalog-Cache (CatalogCache), der Rest frisch aus der Datenbank. Administration, Testrechner,
 * Bestellungs-Schnappschuss und Listenpreise laden immer ohne Cache (load, loadForCalculation).
 */
class CatalogLoader
{
    private const CALCULATION_FIELDS = [
        'id', 'technicalName', 'name', 'active', 'unit', 'formatMode', 'widthMin', 'widthMax', 'heightMin', 'heightMax',
        'allowRotation', 'minArea', 'areaRounding', 'areaScope', 'maxMotifs', 'maxQuantity', 'optionSetId', 'motifMode', 'tierScope',
        'bestPriceMode', 'priceComponents', 'minimumPricePurchase', 'minimumPriceSale', 'tierBasis', 'tiers',
        'priceRounding', 'setupPricePurchase', 'setupPriceSale', 'quantitySteps', 'supplierId', 'preselect', 'supplierCodes', 'shippingClass',
        'startWidth', 'startHeight', 'holeSettings', 'marginMin', 'marginMax',
    ];
    private const MATERIAL_FIELDS = [
        'id', 'technicalName', 'code', 'active', 'position', 'pricePurchase', 'priceSale', 'minimumPricePurchase',
        'minimumPriceSale', 'minArea', 'areaRounding', 'tierBasis', 'tiers', 'priceComponents', 'optionSetId', 'widthMax', 'heightMax',
        'name', 'description', 'badges', 'supplierId', 'weightPerSqm', 'supplierCodes', 'rawFormats', 'panelization', 'panelOverlap',
        'shippingClass', 'pickupAllowed', 'layout', 'holeSettings',
    ];
    private const GROUP_FIELDS = ['id', 'technicalName', 'name', 'helpText', 'type', 'scope', 'displayType', 'required', 'showPriceHint', 'preselectStandard', 'position', 'visibleWhen', 'holeSettings'];
    private const VALUE_FIELDS = [
        'id', 'optionGroupId', 'technicalName', 'name', 'description', 'badges', 'position', 'widthAdd', 'heightAdd',
        'widthFactor', 'heightFactor', 'deliveryDays', 'width', 'height', 'optionSetId', 'exclusions', 'availability',
        'supplierCodes', 'printMargin', 'panelMode', 'minDeliveryDays', 'shippingClass', 'holePattern', 'holeCount',
        'printSides', 'printWhite', 'printWhiteOrder', 'minFormat', 'color', 'colorCode', 'input', 'inputLabel', 'inputPlaceholder',
        'inputHelpText',
    ];
    private const ASSIGNMENT_FIELDS = ['id', 'optionValueId', 'materialId', 'active', 'isDefault', 'position', 'priceComponents', 'tiers', 'conditions', 'printMargin', 'minFormat'];
    private const PROFILE_FIELDS = [
        'id', 'productId', 'type', 'active', 'layout', 'widthMin', 'widthMax', 'heightMin', 'heightMax', 'minQuantity',
        'maxQuantity', 'minimumPriceSale', 'surchargePercent', 'priceComponents', 'quantitySteps', 'steps', 'defaults', 'display',
    ];

    private const LOGISTICS_FIELDS = [
        'id', 'calculationId', 'materialId', 'optionValueId', 'costType', 'form', 'value', 'rampFrom', 'rampTo',
        'thresholdBasis', 'thresholdFrom', 'thresholdTo', 'minimumAmount', 'minimumScope', 'validFrom', 'active',
    ];

    public function __construct(
        private readonly DefinitionInstanceRegistry $registry,
        private readonly ?MaterialSuppliers $materialSuppliers = null,
        private readonly ?CacheInterface $cache = null,
        private readonly ?Connection $connection = null,
    ) {
    }

    /**
     * Katalog für Store-API, Konfigurator und Warenkorb (nur aktive Profile), mit Katalog-Cache (M26-1 a).
     */
    public function loadForSalesChannel(string $productId, SalesChannelContext $salesChannelContext): ?Catalog
    {
        $context = $salesChannelContext->getContext();
        $key = $this->cacheKey($productId, $salesChannelContext);
        if ($this->cache === null || $key === null) {
            return $this->load($productId, $context);
        }
        $shared = $this->cache->get($key, function (ItemInterface $item) use ($productId, $context): array {
            $item->expiresAfter(CatalogCache::LIFETIME);
            $item->tag(CatalogCache::tags());

            // auch „kein aktives Profil“ zwischenspeichern (leeres Array)
            return CatalogCache::shareable($this->shared($productId, $context, true) ?? []);
        });

        return $shared === [] ? null : $this->complete($shared, $context);
    }

    /**
     * @param bool $onlyActive false nur für den Testrechner der Administration (Profil noch nicht freigeschaltet)
     */
    public function load(string $productId, Context $context, bool $onlyActive = true): ?Catalog
    {
        $shared = $this->shared($productId, $context, $onlyActive);

        return $shared === null ? null : $this->complete($shared, $context);
    }

    /**
     * Katalog für den Testrechner der Administration: eine Kalkulation mit allen ihren Materialien, ohne Produkt.
     * Das „Profil“ ist neutral (keine Einschränkungen, keine Aufschläge); als Produkt-ID dient die Kalkulations-ID.
     */
    public function loadForCalculation(string $calculationId, Context $context): ?Catalog
    {
        if ($this->registry->getRepository('ld_mensura_calculation')->searchIds(new Criteria([$calculationId]), $context)->getTotal() === 0) {
            return null;
        }
        $profileData = array_fill_keys(self::PROFILE_FIELDS, null);
        $profileData['id'] = $calculationId;
        $profileData['productId'] = $calculationId;
        $profileData['active'] = true;
        $profileData['materials'] = [['id' => $calculationId, 'calculationId' => $calculationId, 'materialId' => null, 'position' => 0, 'surchargePercent' => null]];
        $profileData['options'] = [];

        return $this->complete(['product' => ['id' => $calculationId, 'taxId' => null], 'profile' => $profileData] + $this->options($context), $context);
    }

    /**
     * Teil des Katalogs ohne EK (CatalogCache::SHAREABLE): Produktprofil, Steuer-ID, Optionsgruppen, -werte, -sets.
     *
     * @return array<string, mixed>|null null = kein (aktives) Profil
     */
    private function shared(string $productId, Context $context, bool $onlyActive): ?array
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('productId', $productId))
            ->addAssociation('materials')
            ->addAssociation('options')
            ->setLimit(1);
        if ($onlyActive) {
            $criteria->addFilter(new EqualsFilter('active', true));
        }
        $profile = $this->registry->getRepository('ld_mensura_product_profile')->search($criteria, $context)->first();
        if (!$profile instanceof Entity) {
            return null;
        }

        $profileData = $this->fields($profile, self::PROFILE_FIELDS);
        $profileData['materials'] = [];
        foreach ($profile->get('materials') ?? [] as $row) {
            $profileData['materials'][] = $this->fields($row, ['id', 'calculationId', 'materialId', 'position', 'surchargePercent']);
        }
        $profileData['options'] = [];
        foreach ($profile->get('options') ?? [] as $row) {
            $profileData['options'][] = $this->fields($row, ['id', 'optionGroupId', 'materialId', 'mode', 'valueIds', 'defaultValueId', 'preselect', 'position']);
        }
        // Steuer des Produkts (auch geerbt bei Varianten) für den Bruttopreis in der Store-API
        $product = $context->enableInheritance(fn (Context $inherited) => $this->registry->getRepository('product')->search(new Criteria([$productId]), $inherited)->first());
        $taxId = $product instanceof Entity && $product->has('taxId') ? $product->get('taxId') : null;

        return ['product' => ['id' => $productId, 'taxId' => $taxId], 'profile' => $profileData] + $this->options($context);
    }

    /**
     * Alle Optionsgruppen, -werte und -sets (ohne EK).
     *
     * @return array{groups: array<string, mixed>, values: array<string, mixed>, sets: array<string, mixed>}
     */
    private function options(Context $context): array
    {
        $groups = [];
        foreach ($this->registry->getRepository('ld_mensura_option_group')->search(new Criteria(), $context)->getEntities() as $group) {
            $groups[$group->getUniqueIdentifier()] = $this->fields($group, self::GROUP_FIELDS);
        }
        $values = [];
        $criteria = (new Criteria())->addAssociation('media');
        foreach ($this->registry->getRepository('ld_mensura_option_value')->search($criteria, $context)->getEntities() as $value) {
            $data = $this->fields($value, self::VALUE_FIELDS);
            $data['mediaUrl'] = $this->mediaUrl($value->get('media'));
            $values[$data['id']] = $data;
        }
        $sets = [];
        $criteria = (new Criteria())->addAssociation('groups');
        foreach ($this->registry->getRepository('ld_mensura_option_set')->search($criteria, $context)->getEntities() as $set) {
            $data = $this->fields($set, ['id', 'technicalName', 'name']);
            $data['groups'] = [];
            foreach ($set->get('groups') ?? [] as $row) {
                $data['groups'][] = $this->fields($row, ['id', 'optionGroupId', 'position', 'required']);
            }
            $sets[$data['id']] = $data;
        }

        return ['groups' => $groups, 'values' => $values, 'sets' => $sets];
    }

    /** Schlüssel im Katalog-Cache (auch für den Shop-Test tests/Backend/Shop/katalog-cache.php); null = ohne Cache. */
    public function cacheKey(string $productId, SalesChannelContext $salesChannelContext): ?string
    {
        if ($this->cache === null) {
            return null;
        }
        $context = $salesChannelContext->getContext();

        return CatalogCache::key(
            $productId,
            $salesChannelContext->getSalesChannelId(),
            array_values($context->getLanguageIdChain()),
            $salesChannelContext->getCurrentCustomerGroup()->getId(),
            $context->getVersionId(),
            $this->schema(),
        );
    }

    /** Stand der Mensura-Migrationen für den Cache-Schlüssel (eine Migration schreibt ohne DAL-Ereignis). */
    private function schema(): string
    {
        if ($this->connection === null) {
            return '';
        }

        return (string) $this->connection->fetchOne(
            "SELECT CONCAT(COUNT(*), '-', COALESCE(MAX(`update`), '')) FROM `migration` WHERE `class` LIKE :prefix",
            // PHP-Literal mit vier Backslashes = zwei im String = ein maskierter Backslash im LIKE-Muster
            ['prefix' => 'Lohndruckerei\\\\Mensura\\\\Migration%'],
        );
    }

    /**
     * Katalog aus dem Teil ohne EK (shared, ggf. aus dem Cache) und den frisch geladenen Teilen mit EK, Kosten und
     * Aufschlägen: Kalkulationen, Materialien, Kundengruppen-Regeln und -Staffeln, Logistikregeln.
     *
     * @param array<string, mixed> $shared
     */
    private function complete(array $shared, Context $context): ?Catalog
    {
        $profileData = $shared['profile'];
        $calculationIds = array_values(array_unique(array_column($profileData['materials'], 'calculationId')));
        if ($calculationIds === []) {
            return null;
        }

        $criteria = (new Criteria($calculationIds))
            ->addAssociation('materials')
            ->addAssociation('optionValues')
            ->addAssociation('priceTables.rows');
        $calculations = [];
        $materialIds = array_filter(array_column($profileData['materials'], 'materialId'));
        foreach ($this->registry->getRepository('ld_mensura_calculation')->search($criteria, $context)->getEntities() as $calculation) {
            $data = $this->fields($calculation, self::CALCULATION_FIELDS);
            $data['materialIds'] = array_values($calculation->get('materials')?->getIds() ?? []);
            $materialIds = array_merge($materialIds, $data['materialIds']);
            $data['optionValues'] = [];
            foreach ($calculation->get('optionValues') ?? [] as $row) {
                $data['optionValues'][] = $this->fields($row, self::ASSIGNMENT_FIELDS);
            }
            $data['priceTables'] = [];
            foreach ($calculation->get('priceTables') ?? [] as $table) {
                $tableData = $this->fields($table, ['id', 'name', 'materialId', 'optionValueIds', 'priceType', 'active', 'position']);
                $tableData['optionValueIds'] ??= [];
                $tableData['rows'] = [];
                foreach ($table->get('rows') ?? [] as $row) {
                    $tableData['rows'][] = $this->fields($row, ['quantity', 'pricePurchase', 'priceSale']);
                }
                $data['priceTables'][] = $tableData;
            }
            $calculations[$data['id']] = $data;
        }

        $materials = [];
        if ($materialIds !== []) {
            $criteria = (new Criteria(array_values(array_unique($materialIds))))->addAssociation('media');
            foreach ($this->registry->getRepository('ld_mensura_material')->search($criteria, $context)->getEntities() as $material) {
                $data = $this->fields($material, self::MATERIAL_FIELDS);
                $data['mediaUrl'] = $this->mediaUrl($material->get('media'));
                $materials[$data['id']] = $data;
            }
            // Lieferant und Codes aus dem LieferLotse (falls installiert), eigene Felder als Rückfall
            if ($this->materialSuppliers !== null) {
                $materials = $this->materialSuppliers->apply($materials);
            }
        }

        $rules = [];
        foreach ($this->registry->getRepository('ld_mensura_customer_group_rule')->search(new Criteria(), $context)->getEntities() as $rule) {
            $rules[] = $this->fields($rule, ['calculationId', 'customerGroupId', 'surchargePercent', 'priceRounding', 'minimumPriceSale']);
        }

        // Eigene VK-Staffeln je Kundengruppe (KONZEPT 2c) der beteiligten Materialien und Kalkulationen; im
        // Systembereich gelesen wie die Logistikregeln, damit der Preis für jeden Admin-Benutzer gleich ist
        $groupTiers = [];
        $filters = [];
        if ($materials !== []) {
            $filters[] = new EqualsAnyFilter('materialId', array_keys($materials));
        }
        if ($calculations !== []) {
            $filters[] = new EqualsAnyFilter('calculationId', array_keys($calculations));
        }
        if ($filters !== []) {
            $criteria = (new Criteria())->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, $filters));
            $found = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->registry->getRepository('ld_mensura_customer_group_tier')->search($criteria, $system)->getEntities());
            foreach ($found as $row) {
                $groupTiers[] = $this->fields($row, ['id', 'customerGroupId', 'materialId', 'calculationId', 'priceSale', 'tiers']);
            }
        }

        // Logistikregeln (KONZEPT 3d) der beteiligten Kalkulationen, Materialien und aller Optionswerte; Auswahl
        // nach Gültigkeit und Vorrang trifft die Engine. Immer im Systembereich gelesen: Der Preis muss für jeden gleich
        // sein, auch wenn ein Admin-Benutzer ohne `ld_mensura.logistics` neu rechnet; nach außen geht nur der Gesamtpreis.
        $logisticsRules = [];
        $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true));
        $found = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->registry->getRepository('ld_mensura_logistics_rule')->search($criteria, $system)->getEntities());
        foreach ($found as $rule) {
            $data = $this->fields($rule, self::LOGISTICS_FIELDS);
            $data['validFrom'] = $data['validFrom'] instanceof \DateTimeInterface ? $data['validFrom']->format('Y-m-d') : null;
            $relevant = ($data['optionValueId'] !== null && ($data['calculationId'] === null || isset($calculations[$data['calculationId']])))
                || ($data['materialId'] !== null && isset($materials[$data['materialId']]))
                || ($data['optionValueId'] === null && $data['materialId'] === null && isset($calculations[$data['calculationId']]));
            if ($relevant) {
                $logisticsRules[] = $data;
            }
        }

        return new Catalog([
            'product' => $shared['product'],
            'profile' => $profileData,
            'calculations' => $calculations,
            'materials' => $materials,
            'groups' => $shared['groups'],
            'values' => $shared['values'],
            'sets' => $shared['sets'],
            'customerGroupRules' => $rules,
            'customerGroupTiers' => $groupTiers,
            'logisticsRules' => $logisticsRules,
        ]);
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private function fields(Entity $entity, array $fields): array
    {
        $data = [];
        foreach ($fields as $field) {
            $data[$field] = $entity->has($field) ? $entity->get($field) : null;
        }
        if (\array_key_exists('name', $data) && $data['name'] === null && $entity->has('translated')) {
            $data['name'] = $entity->getTranslation('name');
        }
        // Texte der freien Eingabe: wie name mit Rückfall auf die Standardsprache
        foreach (['inputLabel', 'inputPlaceholder', 'inputHelpText'] as $field) {
            if (\array_key_exists($field, $data) && $data[$field] === null && $entity->has('translated')) {
                $data[$field] = $entity->getTranslation($field);
            }
        }

        return $data;
    }

    private function mediaUrl(mixed $media): ?string
    {
        return $media instanceof MediaEntity ? $media->getUrl() : null;
    }
}
