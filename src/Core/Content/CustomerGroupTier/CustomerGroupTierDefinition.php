<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\CustomerGroupTier;

use Lohndruckerei\Mensura\Core\Content\Calculation\CalculationDefinition;
use Lohndruckerei\Mensura\Core\Content\Material\MaterialDefinition;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Eigene VK-Staffel einer Kundengruppe an Material oder Kalkulation (KONZEPT 2c, Sortiment G12/G13, vorläufig).
 * Ersetzt für diese Kundengruppe die Basis-VK-Staffel der Ebene; der %-Aufschlag der Kundengruppe wirkt auf den so
 * bestimmten Satz nicht noch einmal.
 *
 * - `materialId` oder `calculationId` (genau eins)
 * - `priceSale`: VK je Einheit (nur Material), ersetzt `material.priceSale`; leer = Basis-VK des Materials
 * - `tiers`: nur die VK-Seite im Format von `tiers.sale`, z. B.
 *   {"basis": "piece_area", "steps": [{"from": 0, "price": 227.6}, {"from": 0.5, "price": 166.1}, {"from": 1, "price": 92.3}]}
 *   leer = keine Staffel (auch nicht die Basis-Staffel)
 *
 * Nur VK, nie EK: die Tabelle hat keine Einkaufsfelder.
 */
class CustomerGroupTierDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_mensura_customer_group_tier';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return CustomerGroupTierEntity::class;
    }

    public function getCollectionClass(): string
    {
        return CustomerGroupTierCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('customer_group_id', 'customerGroupId', CustomerGroupDefinition::class))->addFlags(new Required()),
            new FkField('material_id', 'materialId', MaterialDefinition::class),
            new FkField('calculation_id', 'calculationId', CalculationDefinition::class),
            new FloatField('price_sale', 'priceSale'),
            new JsonField('tiers', 'tiers'),

            new ManyToOneAssociationField('customerGroup', 'customer_group_id', CustomerGroupDefinition::class, 'id', false),
            new ManyToOneAssociationField('material', 'material_id', MaterialDefinition::class, 'id', false),
            new ManyToOneAssociationField('calculation', 'calculation_id', CalculationDefinition::class, 'id', false),
        ]);
    }
}
