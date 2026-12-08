<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Calculation\Aggregate\CalculationOptionValue;

use Lohndruckerei\Mensura\Core\Content\Calculation\CalculationDefinition;
use Lohndruckerei\Mensura\Core\Content\Material\MaterialDefinition;
use Lohndruckerei\Mensura\Core\Content\Option\OptionValueDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Optionswert in einer Kalkulation: Verfügbarkeit, Preis und Abhängigkeiten.
 *
 * - `materialId` leer  → gilt für alle Materialien der Kalkulation
 * - `materialId` gesetzt → nur für dieses Material bzw. abweichender Preis dafür.
 *   Gibt es für einen Wert nur Zeilen mit Material, ist er nur bei diesen Materialien wählbar
 *   (z. B. Material A: Veredelung A + B, Material B: nur C + D).
 * - `priceComponents`: [{type: per_area|per_piece|per_motif|per_order|per_perimeter|percent|factor|base_area|per_hole, purchase, sale}]
 *   `base_area` (v0.4.0): ersetzt den Materialpreis je m² samt Material-Staffel (Sticker-Zuschnitt: Bogen 7 €/m² fest);
 *   eine eigene Staffel am Wert (`tiers`) gilt dann für diesen Preis.
 * - `tiers`: Staffel des Werts, altes Format [{from, purchase, sale}|{from, discount}] oder getrennt
 *   {purchase: {basis, steps}, sale: {basis, steps}} (siehe Service\Calculation\Tiers)
 * - `conditions`: {requires: [optionValueId…], excludes: [optionValueId…]}
 */
class CalculationOptionValueDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_mensura_calculation_option_value';

    public const PRICE_COMPONENT_TYPES = ['per_area', 'per_piece', 'per_motif', 'per_order', 'per_perimeter', 'percent', 'factor', 'base_area', 'per_hole'];

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return CalculationOptionValueEntity::class;
    }

    public function getCollectionClass(): string
    {
        return CalculationOptionValueCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('calculation_id', 'calculationId', CalculationDefinition::class))->addFlags(new Required()),
            (new FkField('option_value_id', 'optionValueId', OptionValueDefinition::class))->addFlags(new Required()),
            new FkField('material_id', 'materialId', MaterialDefinition::class),
            new BoolField('active', 'active'),
            new BoolField('is_default', 'isDefault'),
            new IntField('position', 'position'),
            new JsonField('price_components', 'priceComponents'),
            new JsonField('tiers', 'tiers'),
            new JsonField('conditions', 'conditions'),
            // abweichender nicht bedruckbarer Rand (mm) für diese Kalkulation bzw. dieses Material; leer = Wert des Optionswerts
            new IntField('print_margin', 'printMargin', 0),
            // abweichendes Mindestformat {width, height} (mm) für diese Kalkulation bzw. dieses Material; leer = Wert des Optionswerts
            new JsonField('min_format', 'minFormat'),

            new ManyToOneAssociationField('calculation', 'calculation_id', CalculationDefinition::class, 'id', false),
            new ManyToOneAssociationField('optionValue', 'option_value_id', OptionValueDefinition::class, 'id', false),
            new ManyToOneAssociationField('material', 'material_id', MaterialDefinition::class, 'id', false),
        ]);
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'isDefault' => false, 'position' => 0];
    }
}
