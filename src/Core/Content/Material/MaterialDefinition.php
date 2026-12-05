<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Material;

use Lohndruckerei\Mensura\Core\Content\Calculation\Aggregate\CalculationMaterial\CalculationMaterialDefinition;
use Lohndruckerei\Mensura\Core\Content\Calculation\Aggregate\CalculationOptionValue\CalculationOptionValueDefinition;
use Lohndruckerei\Mensura\Core\Content\AccessoryRule\AccessoryRuleDefinition;
use Lohndruckerei\Mensura\Core\Content\CustomerGroupTier\CustomerGroupTierDefinition;
use Lohndruckerei\Mensura\Core\Content\Feature\Aggregate\FeatureValue\FeatureValueDefinition;
use Lohndruckerei\Mensura\Core\Content\OptionSet\OptionSetDefinition;
use Lohndruckerei\Mensura\Core\Content\PriceTable\PriceTableDefinition;
use Lohndruckerei\Mensura\Core\Content\UseCase\Aggregate\UseCaseAssignment\UseCaseAssignmentDefinition;
use Lohndruckerei\Mensura\Core\Content\ProductProfile\Aggregate\ProductProfileMaterial\ProductProfileMaterialDefinition;
use Lohndruckerei\Mensura\Core\Content\ProductProfile\Aggregate\ProductProfileOption\ProductProfileOptionDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\RestrictDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Lohndruckerei\Mensura\Core\Content\Calculation\CalculationDefinition;
use Lohndruckerei\Mensura\Core\Content\Material\Aggregate\MaterialTranslation\MaterialTranslationDefinition;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Material (Platte, Folie, Banner …) mit Preis je Einheit der Kalkulation (meist €/m²), EK und VK netto.
 * Mindestpreis, Staffel und Max.-Format überschreiben die Kalkulation, wenn gesetzt.
 */
class MaterialDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_mensura_material';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return MaterialEntity::class;
    }

    public function getCollectionClass(): string
    {
        return MaterialCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('technical_name', 'technicalName', 64))->addFlags(new Required()),
            new StringField('code', 'code', 64),
            new BoolField('active', 'active'),
            new IntField('position', 'position'),

            new FloatField('price_purchase', 'pricePurchase'),
            new FloatField('price_sale', 'priceSale'),
            new FloatField('minimum_price_purchase', 'minimumPricePurchase'),
            new FloatField('minimum_price_sale', 'minimumPriceSale'),
            // Mindestfläche / Flächenrundung (m²) des Materials, überschreiben die Kalkulation (z. B. Folie B ab 0,5 m²)
            new FloatField('min_area', 'minArea'),
            new FloatField('area_rounding', 'areaRounding'),
            new StringField('tier_basis', 'tierBasis', 16),
            new JsonField('tiers', 'tiers'),
            // Preisanteile des Materials, z. B. 0,20 €/Stk bei Mesh-Banner
            new JsonField('price_components', 'priceComponents'),
            // Folge-Set: welche Optionsgruppen nach Wahl dieses Materials erscheinen
            new FkField('option_set_id', 'optionSetId', OptionSetDefinition::class),

            new IntField('sheet_width', 'sheetWidth', 0),
            new IntField('sheet_height', 'sheetHeight', 0),
            new IntField('width_max', 'widthMax', 0),
            new IntField('height_max', 'heightMax', 0),
            new FloatField('weight_per_sqm', 'weightPerSqm'),
            // Modul Teilung: Rohformate [{width, length|null}] (Rolle = Länge leer, Platte = Breite × Länge),
            // Teilung erlaubt, Standard-Überlappung in mm (docs/FOLIEN.md E-F0a/E-F3/E-F4)
            new JsonField('raw_formats', 'rawFormats'),
            new BoolField('panelization', 'panelization'),
            new IntField('panel_overlap', 'panelOverlap', 0),
            // Versand (INTEGRATION.md 1): Versandklasse (ShippingClass::CLASSES) und Abholung erlaubt (leer = nicht gepflegt)
            new StringField('shipping_class', 'shippingClass', 16),
            new BoolField('pickup_allowed', 'pickupAllowed'),
            // Darstellung im Shop für dieses Material (Migration1794200400MaterialLayout, Layout::LAYOUTS, leer = Profil/Plugin)
            new StringField('layout', 'layout', 16),
            // Bohrungen: Einstellungen der Gruppe vom Typ `holes` für dieses Material (Holes::settings)
            new JsonField('hole_settings', 'holeSettings'),
            new JsonField('properties', 'properties'),

            new IdField('supplier_id', 'supplierId'),
            new JsonField('supplier_codes', 'supplierCodes'),

            new FkField('media_id', 'mediaId', MediaDefinition::class),

            new TranslatedField('name'),
            new TranslatedField('description'),
            // Badges für Kacheln, z. B. ["außen", "Bestseller"]
            new TranslatedField('badges'),
            new TranslatedField('customFields'),
            (new TranslationsAssociationField(MaterialTranslationDefinition::class, 'ld_mensura_material_id'))->addFlags(new Required()),

            (new OneToManyAssociationField('priceTables', PriceTableDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('featureValues', FeatureValueDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('useCaseAssignments', UseCaseAssignmentDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('accessoryRules', AccessoryRuleDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),
            // eigene VK-Staffel je Kundengruppe (KONZEPT 2c)
            (new OneToManyAssociationField('customerGroupTiers', CustomerGroupTierDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),

            new ManyToOneAssociationField('media', 'media_id', MediaDefinition::class, 'id', false),
            new ManyToManyAssociationField('calculations', CalculationDefinition::class, CalculationMaterialDefinition::class, 'material_id', 'calculation_id'),
            (new OneToManyAssociationField('calculationOptionValues', CalculationOptionValueDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),
            // Material, das in Produktprofilen verwendet wird, kann nicht gelöscht werden
            (new OneToManyAssociationField('profileMaterials', ProductProfileMaterialDefinition::class, 'material_id'))->addFlags(new RestrictDelete()),
            (new OneToManyAssociationField('profileOptions', ProductProfileOptionDefinition::class, 'material_id'))->addFlags(new CascadeDelete()),
            new ManyToOneAssociationField('optionSet', 'option_set_id', OptionSetDefinition::class, 'id', false),
        ]);
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'position' => 0, 'panelization' => false];
    }
}
