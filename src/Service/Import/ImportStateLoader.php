<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;

/**
 * Liest den Bestand für den Sortiment-Import (SortimentImport) in flache Arrays: Schlüssel = technischer Name bzw.
 * Artikelnummer, Felder wie in der DAL, Übersetzungen als `translations.<locale>.<feld>`. Nur lesen.
 */
class ImportStateLoader
{
    private const CALCULATION_FIELDS = [
        'name', 'active', 'unit', 'formatMode', 'widthMin', 'widthMax', 'heightMin', 'heightMax', 'allowRotation', 'minArea',
        'areaScope', 'tierBasis', 'motifMode', 'tierScope', 'bestPriceMode', 'minimumPricePurchase', 'minimumPriceSale',
        'setupPricePurchase', 'setupPriceSale', 'saleRule', 'saleRuleValue', 'marginMin', 'marginMax', 'quantitySteps',
        'priceComponents', 'tiers', 'supplierId', 'supplierCodes', 'optionSetId', 'shippingClass', 'startWidth', 'startHeight',
        'holeSettings', 'areaRounding', 'priceRounding', 'maxMotifs', 'maxQuantity', 'formula',
    ];
    private const MATERIAL_FIELDS = [
        'active', 'position', 'code', 'pricePurchase', 'priceSale', 'minimumPricePurchase', 'minimumPriceSale', 'minArea', 'tierBasis',
        'tiers', 'priceComponents', 'rawFormats', 'panelization', 'panelOverlap', 'widthMax', 'heightMax', 'weightPerSqm',
        'properties', 'supplierCodes', 'shippingClass', 'pickupAllowed', 'layout', 'holeSettings', 'areaRounding',
    ];
    private const GROUP_FIELDS = ['type', 'displayType', 'required', 'scope', 'visibleWhen', 'position', 'holeSettings'];
    private const VALUE_FIELDS = ['optionGroupId', 'code', 'deliveryDays', 'width', 'height', 'printMargin', 'minDeliveryDays', 'position', 'shippingClass', 'holePattern', 'holeCount', 'printSides', 'printWhite', 'printWhiteOrder',
        'widthAdd', 'heightAdd', 'widthFactor', 'heightFactor', 'availability', 'mediaId', 'supplierCodes', 'minFormat',
        'color', 'colorCode', 'input',
    ];
    private const ASSIGNMENT_FIELDS = ['calculationId', 'materialId', 'optionValueId', 'active', 'isDefault', 'position', 'priceComponents', 'conditions', 'tiers', 'minFormat'];
    private const PROFILE_FIELDS = [
        'productId', 'active', 'type', 'layout', 'widthMin', 'widthMax', 'heightMin', 'heightMax', 'minQuantity', 'minimumPriceSale',
        'surchargePercent', 'quantitySteps',
    ];

    /** @var array<string, string> languageId → Locale */
    private array $locales = [];

    public function __construct(
        private readonly DefinitionInstanceRegistry $registry,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @param list<string> $productNumbers Artikelnummern aus dem Template (nur diese Produkte werden gelesen)
     * @param list<string> $mediaFiles     Dateinamen aus „Wert Bild“ (SortimentImport::mediaFile, nur diese Medien)
     *
     * @return array<string, mixed>
     */
    public function load(array $productNumbers, Context $context, array $mediaFiles = []): array
    {
        $this->locales = [];
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(l.id)) AS id, lo.code FROM language l JOIN locale lo ON lo.id = l.locale_id') as $row) {
            $this->locales[(string) $row['id']] = (string) $row['code'];
        }

        $groups = [];
        $groupNames = [];
        foreach ($this->search('ld_mensura_option_group', $context, ['translations']) as $group) {
            $groupNames[$group->getUniqueIdentifier()] = (string) $group->get('technicalName');
            $groups[(string) $group->get('technicalName')] = $this->flat($group, self::GROUP_FIELDS, ['name', 'helpText']);
        }
        $values = [];
        $valueKeys = [];
        foreach ($this->search('ld_mensura_option_value', $context, ['translations']) as $value) {
            $group = $groupNames[(string) $value->get('optionGroupId')] ?? null;
            if ($group === null) {
                continue;
            }
            $valueKeys[$value->getUniqueIdentifier()] = [$group, (string) $value->get('technicalName')];
            $values[$group][(string) $value->get('technicalName')] = $this->flat($value, self::VALUE_FIELDS, ['name', 'badges', 'inputLabel', 'inputPlaceholder']);
        }

        $sets = [];
        foreach ($this->search('ld_mensura_option_set', $context, ['groups']) as $set) {
            $rows = $set->get('groups')?->getElements() ?? [];
            usort($rows, static fn (Entity $a, Entity $b) => ($a->get('position') ?? 0) <=> ($b->get('position') ?? 0));
            $data = ['id' => $set->getUniqueIdentifier(), 'name' => $set->get('name'), '@groups' => [], '@groupRows' => []];
            foreach ($rows as $row) {
                $name = $groupNames[(string) $row->get('optionGroupId')] ?? null;
                if ($name !== null) {
                    $data['@groups'][] = $name;
                    $data['@groupRows'][$name] = $row->getUniqueIdentifier();
                }
            }
            $sets[(string) $set->get('technicalName')] = $data;
        }

        $calculations = [];
        $calculationNames = [];
        $materialCalculations = [];
        foreach ($this->search('ld_mensura_calculation', $context, ['materials']) as $calculation) {
            $name = (string) $calculation->get('technicalName');
            $calculationNames[$calculation->getUniqueIdentifier()] = $name;
            $calculations[$name] = $this->flat($calculation, self::CALCULATION_FIELDS, []);
            foreach ($calculation->get('materials')?->getIds() ?? [] as $materialId) {
                $materialCalculations[(string) $materialId][] = $name;
            }
        }
        $materials = [];
        $materialNames = [];
        foreach ($this->search('ld_mensura_material', $context, ['translations']) as $material) {
            $name = (string) $material->get('technicalName');
            $materialNames[$material->getUniqueIdentifier()] = $name;
            $materials[$name] = $this->flat($material, self::MATERIAL_FIELDS, ['name', 'description', 'badges']);
            $materials[$name]['@calculations'] = $materialCalculations[$material->getUniqueIdentifier()] ?? [];
        }

        $features = [];
        $featureNames = [];
        foreach ($this->search('ld_mensura_feature', $context, ['translations']) as $feature) {
            $featureNames[$feature->getUniqueIdentifier()] = (string) $feature->get('technicalName');
            $features[(string) $feature->get('technicalName')] = $this->flat($feature, ['type', 'featureGroup', 'unit', 'choices', 'position'], ['name', 'helpText']);
        }
        $featureValues = [];
        foreach ($this->search('ld_mensura_feature_value', $context, []) as $featureValue) {
            $feature = $featureNames[(string) $featureValue->get('featureId')] ?? null;
            $material = $featureValue->get('materialId') !== null ? ($materialNames[(string) $featureValue->get('materialId')] ?? null) : null;
            if ($feature !== null && $material !== null) {
                $featureValues[$feature . '|' . $material] = $this->flat($featureValue, ['featureId', 'materialId', 'value'], []);
            }
        }

        $assignments = [];
        foreach ($this->search('ld_mensura_calculation_option_value', $context, []) as $assignment) {
            $calculation = $calculationNames[(string) $assignment->get('calculationId')] ?? null;
            $value = $valueKeys[(string) $assignment->get('optionValueId')] ?? null;
            if ($calculation === null || $value === null) {
                continue;
            }
            $material = $assignment->get('materialId') !== null ? ($materialNames[(string) $assignment->get('materialId')] ?? '?') : '';
            $assignments[$calculation . '|' . $material . '|' . $value[0] . '|' . $value[1]] = $this->flat($assignment, self::ASSIGNMENT_FIELDS, []);
        }

        $businessGroupId = $this->businessGroupId();
        $groupTiers = [];
        if ($businessGroupId !== null) {
            $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('customerGroupId', [$businessGroupId]));
            foreach ($this->registry->getRepository('ld_mensura_customer_group_tier')->search($criteria, $context)->getEntities() as $tier) {
                $level = $tier->get('materialId') !== null ? 'material:' . $tier->get('materialId') : 'calculation:' . $tier->get('calculationId');
                $groupTiers[$level] = $this->flat($tier, ['customerGroupId', 'materialId', 'calculationId', 'priceSale', 'tiers'], []);
            }
        }

        // Kundengruppen (Name in jeder Sprache, klein) und Aufschlagsregeln je Kalkulation (KONZEPT 2c), nur lesen
        $customerGroups = [];
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(customer_group_id)) AS id, name FROM customer_group_translation WHERE name IS NOT NULL') as $row) {
            $customerGroups[mb_strtolower(trim((string) $row['name']))] ??= (string) $row['id'];
        }
        $groupRules = [];
        foreach ($this->search('ld_mensura_customer_group_rule', $context, []) as $rule) {
            if ($rule->get('calculationId') !== null) {
                $groupRules[$rule->get('calculationId') . '|' . $rule->get('customerGroupId')] = $this->flat($rule, ['calculationId', 'customerGroupId', 'surchargePercent', 'priceRounding'], []);
            }
        }

        // Shopware-Medien nur für die Dateinamen aus „Wert Bild“ (Dateiname.Endung, klein → IDs; mehrere = mehrdeutig)
        $media = [];
        if ($mediaFiles !== []) {
            $rows = $this->connection->fetchAllAssociative(
                "SELECT LOWER(HEX(id)) AS id, LOWER(CONCAT(file_name, '.', file_extension)) AS file FROM media WHERE LOWER(CONCAT(file_name, '.', file_extension)) IN (:files)",
                ['files' => array_values(array_unique($mediaFiles))],
                ['files' => ArrayParameterType::STRING],
            );
            foreach ($rows as $row) {
                $media[(string) $row['file']][] = (string) $row['id'];
            }
        }

        $suppliers = [];
        if ($this->registry->has('ld_supplier')) {
            foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, supplier_number FROM ld_supplier WHERE supplier_number IS NOT NULL') as $row) {
                $suppliers[(string) $row['supplier_number']] = (string) $row['id'];
            }
        }

        // Import-Lücke 7: Anwendungsfälle mit Eignungen, Zubehör- und Logistikregeln (Schlüssel wie im Template)
        $useCases = [];
        $useCaseAssignments = [];
        foreach ($this->search('ld_mensura_use_case', $context, ['translations', 'assignments']) as $useCase) {
            $name = (string) $useCase->get('technicalName');
            $useCases[$name] = $this->flat($useCase, ['technicalName', 'active', 'position'], ['name', 'description']);
            foreach ($useCase->get('assignments') ?? [] as $assignment) {
                $profileId = $assignment->get('productProfileId');
                $materialId = $assignment->get('materialId');
                $target = $materialId !== null ? 'material:' . ($materialNames[(string) $materialId] ?? '?') : 'profile-id:' . $profileId;
                $useCaseAssignments[$name . '|' . $target] = $this->flat($assignment, ['useCaseId', 'materialId', 'productProfileId', 'suitability'], []);
            }
        }
        $useCaseNames = array_combine(array_column($useCases, 'id'), array_keys($useCases)) ?: [];
        $accessoryRows = [];
        foreach ($this->search('ld_mensura_accessory_rule', $context, ['translations']) as $rule) {
            $accessoryRows[] = $rule;
            $productNumbers[] = '#id:' . $rule->get('productId');
        }
        $logistics = [];
        foreach ($this->search('ld_mensura_logistics_rule', $context, []) as $rule) {
            $calculation = $rule->get('calculationId') !== null ? ($calculationNames[(string) $rule->get('calculationId')] ?? '?') : '';
            if ($rule->get('optionValueId') !== null) {
                $value = $valueKeys[(string) $rule->get('optionValueId')] ?? ['?', '?'];
                $target = 'option:' . $calculation . '|' . $value[0] . '|' . $value[1];
            } elseif ($rule->get('materialId') !== null) {
                $target = 'material:' . ($materialNames[(string) $rule->get('materialId')] ?? '?');
            } else {
                $target = 'calculation:' . $calculation;
            }
            $data = $this->flat($rule, ['calculationId', 'materialId', 'optionValueId', 'costType', 'form', 'value', 'rampFrom', 'rampTo', 'thresholdBasis', 'thresholdFrom', 'thresholdTo', 'minimumAmount', 'minimumScope', 'validFrom', 'active', 'source', 'note'], []);
            $data['validFrom'] = $data['validFrom'] instanceof \DateTimeInterface ? $data['validFrom']->format('Y-m-d') : null;
            $logistics[$target . '|' . $data['costType'] . '|' . ($data['validFrom'] ?? '')] = $data;
        }

        $products = [];
        $accessoryProductIds = array_values(array_unique(array_map(static fn (string $n) => substr($n, 4), array_filter($productNumbers, static fn (string $n) => str_starts_with($n, '#id:')))));
        $productNumbers = array_values(array_filter(array_unique($productNumbers), static fn (string $n) => $n !== '' && !str_starts_with($n, '#id:')));
        // Artikelnummern der vorhandenen Zubehörregeln (Schlüssel Auslöser|Schlüssel|Artikelnummer)
        $accessoryNumbers = [];
        if ($accessoryProductIds !== []) {
            foreach ($this->registry->getRepository('product')->search(new Criteria($accessoryProductIds), $context)->getEntities() as $product) {
                $accessoryNumbers[$product->getUniqueIdentifier()] = (string) $product->get('productNumber');
            }
        }
        if ($productNumbers !== []) {
            $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('productNumber', $productNumbers));
            $productIds = [];
            foreach ($this->registry->getRepository('product')->search($criteria, $context)->getEntities() as $product) {
                $products[(string) $product->get('productNumber')] = ['id' => $product->getUniqueIdentifier(), 'profile' => null];
                $productIds[$product->getUniqueIdentifier()] = (string) $product->get('productNumber');
            }
            if ($productIds !== []) {
                $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('productId', array_keys($productIds)))->addAssociation('materials')->addAssociation('options');
                foreach ($this->registry->getRepository('ld_mensura_product_profile')->search($criteria, $context)->getEntities() as $profile) {
                    $number = $productIds[(string) $profile->get('productId')] ?? null;
                    if ($number === null) {
                        continue;
                    }
                    $data = $this->flat($profile, self::PROFILE_FIELDS, []);
                    $rows = $profile->get('materials')?->getElements() ?? [];
                    usort($rows, static fn (Entity $a, Entity $b) => ($a->get('position') ?? 0) <=> ($b->get('position') ?? 0));
                    $data['@materials'] = [];
                    $data['@materialRows'] = [];
                    foreach ($rows as $row) {
                        $pair = ($calculationNames[(string) $row->get('calculationId')] ?? '?') . '|'
                            . ($row->get('materialId') !== null ? ($materialNames[(string) $row->get('materialId')] ?? '?') : '');
                        $data['@materials'][] = $pair;
                        $data['@materialRows'][$pair] = $row->getUniqueIdentifier();
                    }
                    // Optionsregeln: Schlüssel „gruppe|material“, Werte als technische Namen (wie im Template)
                    $rows = $profile->get('options')?->getElements() ?? [];
                    usort($rows, static fn (Entity $a, Entity $b) => ($a->get('position') ?? 0) <=> ($b->get('position') ?? 0));
                    $data['@options'] = [];
                    $data['@optionRows'] = [];
                    foreach ($rows as $row) {
                        $key = ($groupNames[(string) $row->get('optionGroupId')] ?? '?') . '|'
                            . ($row->get('materialId') !== null ? ($materialNames[(string) $row->get('materialId')] ?? '?') : '');
                        $name = static fn (?string $id): ?string => $id === null ? null : ($valueKeys[$id][1] ?? '?');
                        $data['@options'][$key] = [
                            'mode' => (string) $row->get('mode'),
                            'values' => array_map(static fn ($id) => $name((string) $id), array_values((array) ($row->get('valueIds') ?? []))),
                            'default' => $name($row->get('defaultValueId')),
                        ];
                        $data['@optionRows'][$key] = $row->getUniqueIdentifier();
                    }
                    $products[$number]['profile'] = $data;
                }
            }
        }

        $profileNumbers = [];
        foreach ($products as $number => $product) {
            if (\is_array($product['profile'] ?? null)) {
                $profileNumbers[(string) $product['profile']['id']] = (string) $number;
            }
        }
        foreach ($useCaseAssignments as $key => $assignment) {
            if (str_contains($key, '|profile-id:')) {
                unset($useCaseAssignments[$key]);
                $number = $profileNumbers[(string) $assignment['productProfileId']] ?? null;
                if ($number !== null) {
                    $useCaseAssignments[explode('|', $key, 2)[0] . '|profile:' . $number] = $assignment;
                }
            }
        }
        $accessories = [];
        foreach ($accessoryRows as $rule) {
            $type = (string) $rule->get('triggerType');
            $trigger = match ($type) {
                'material' => $materialNames[(string) $rule->get('materialId')] ?? null,
                'option_value' => isset($valueKeys[(string) $rule->get('optionValueId')]) ? implode(':', $valueKeys[(string) $rule->get('optionValueId')]) : null,
                'use_case' => $useCaseNames[(string) $rule->get('useCaseId')] ?? null,
                default => null,
            };
            $number = $accessoryNumbers[(string) $rule->get('productId')] ?? null;
            if ($trigger !== null && $number !== null) {
                $accessories[$type . '|' . $trigger . '|' . $number] = $this->flat($rule, ['triggerType', 'materialId', 'optionValueId', 'useCaseId', 'productId', 'quantityRule', 'quantityFactor', 'level', 'active', 'position'], ['name', 'reason']);
            }
        }

        return [
            'useCases' => $useCases,
            'useCaseAssignments' => $useCaseAssignments,
            'accessories' => $accessories,
            'logistics' => $logistics,
            'groups' => $groups,
            'values' => $values,
            'sets' => $sets,
            'calculations' => $calculations,
            'materials' => $materials,
            'assignments' => $assignments,
            'features' => $features,
            'featureValues' => $featureValues,
            'businessGroupId' => $businessGroupId,
            'groupTiers' => $groupTiers,
            'customerGroups' => $customerGroups,
            'groupRules' => $groupRules,
            'media' => $media,
            'suppliers' => $suppliers,
            'products' => $products,
        ];
    }

    /** Kundengruppe „Gewerbe“ (Name in irgendeiner Sprache), nur lesen. */
    private function businessGroupId(): ?string
    {
        $id = $this->connection->fetchOne("SELECT LOWER(HEX(customer_group_id)) FROM customer_group_translation WHERE name = 'Gewerbe' LIMIT 1");

        return \is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param list<string> $associations
     *
     * @return iterable<Entity>
     */
    private function search(string $entity, Context $context, array $associations): iterable
    {
        $criteria = new Criteria();
        foreach ($associations as $association) {
            $criteria->addAssociation($association);
        }

        return $this->registry->getRepository($entity)->search($criteria, $context)->getEntities();
    }

    /**
     * @param list<string> $fields
     * @param list<string> $translated
     *
     * @return array<string, mixed>
     */
    private function flat(Entity $entity, array $fields, array $translated): array
    {
        $data = ['id' => $entity->getUniqueIdentifier()];
        foreach ($fields as $field) {
            $data[$field] = $entity->has($field) ? $entity->get($field) : null;
        }
        if ($translated !== [] && $entity->has('translations')) {
            foreach ($entity->get('translations') ?? [] as $translation) {
                $locale = $this->locales[(string) $translation->get('languageId')] ?? null;
                if ($locale === null) {
                    continue;
                }
                foreach ($translated as $field) {
                    $data['translations.' . $locale . '.' . $field] = $translation->has($field) ? $translation->get($field) : null;
                }
            }
        }

        return $data;
    }
}
