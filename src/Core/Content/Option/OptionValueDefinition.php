<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Option;

use Lohndruckerei\Mensura\Core\Content\AccessoryRule\AccessoryRuleDefinition;
use Lohndruckerei\Mensura\Core\Content\Calculation\Aggregate\CalculationOptionValue\CalculationOptionValueDefinition;
use Lohndruckerei\Mensura\Core\Content\Feature\Aggregate\FeatureValue\FeatureValueDefinition;
use Lohndruckerei\Mensura\Core\Content\Option\Aggregate\OptionValueTranslation\OptionValueTranslationDefinition;
use Lohndruckerei\Mensura\Core\Content\OptionSet\OptionSetDefinition;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Wert einer Optionsgruppe (z. B. „4/4 beidseitig“). Preise und Verfügbarkeit hängen an der
 * Kalkulation (CalculationOptionValue), hier nur die Eigenschaften des Werts selbst:
 * Formatzugabe (z. B. Hohlsaum, Beschnitt), Werktage (Gruppe vom Typ `delivery`),
 * allgemeine Ausschlüsse und Lieferantencodes.
 */
class OptionValueDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_mensura_option_value';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OptionValueEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OptionValueCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('option_group_id', 'optionGroupId', OptionGroupDefinition::class))->addFlags(new Required()),
            (new StringField('technical_name', 'technicalName', 64))->addFlags(new Required()),
            new StringField('code', 'code', 64),
            new IntField('position', 'position'),

            new IntField('width_add', 'widthAdd'),
            new IntField('height_add', 'heightAdd'),
            new FloatField('width_factor', 'widthFactor'),
            new FloatField('height_factor', 'heightFactor'),
            new IntField('delivery_days', 'deliveryDays', 0),
            // Festformat (Gruppe vom Typ `format`): Breite/Höhe in mm, z. B. DIN A1 594 × 841
            new IntField('width', 'width', 0),
            new IntField('height', 'height', 0),
            // Folge-Set: welche Optionsgruppen nach Wahl dieses Werts erscheinen
            new FkField('option_set_id', 'optionSetId', OptionSetDefinition::class),
            new ManyToOneAssociationField('optionSet', 'option_set_id', OptionSetDefinition::class, 'id', false),
            new JsonField('exclusions', 'exclusions'),
            // Lieferzeit-Verfügbarkeit (Gruppe vom Typ `delivery`):
            // {"maxQuantity": 50, "maxArea": 20.0, "materialIds": ["…"]} – leer = immer verfügbar
            new JsonField('availability', 'availability'),
            // Modul Teilung: nicht bedruckbarer Rand in mm (z. B. Durchschneiden 100, auf Rolle 30), Art des
            // Teilungswerts (auto/custom/individual), empfohlene Mindest-Produktionszeit in Arbeitstagen (Hinweis)
            new IntField('print_margin', 'printMargin', 0),
            new StringField('panel_mode', 'panelMode', 16),
            new IntField('min_delivery_days', 'minDeliveryDays', 0),
            // Versandklasse des Werts (z. B. „gerollt“/„flach“ bei Folie), technische Eigenschaft wie Formatzugabe
            // und Teilungsart; Werte siehe ShippingClass::CLASSES (INTEGRATION.md 1)
            new StringField('shipping_class', 'shippingClass', 16),
            // Bohrungen (Gruppe vom Typ `holes`): Bohrbild (Holes::PATTERNS) und feste Anzahl je Stück (corners/top/bottom)
            new StringField('hole_pattern', 'holePattern', 16),
            new IntField('hole_count', 'holeCount', 0),
            // Druckangaben (M25-1, INTEGRATION.md 1 „print“): Seiten 1|2, Weißdruck none|partial|full,
            // Weiß-Reihenfolge under|over|only – leer = keine Angabe; Werte siehe PrintSpec
            new IntField('print_sides', 'printSides', 1, 2),
            new StringField('print_white', 'printWhite', 16),
            new StringField('print_white_order', 'printWhiteOrder', 16),

            new JsonField('supplier_codes', 'supplierCodes'),
            // Mindestformat {width, height} (mm, Vertrag minFormat); leer = keine Grenze, je Zuordnung überschreibbar
            new JsonField('min_format', 'minFormat'),
            // Farbfelder (Gruppe swatches): Farbe #rrggbb und Hersteller-Farbnummer (configurator `code`, nicht das Kürzel)
            new StringField('color', 'color', 7),
            new StringField('color_code', 'colorCode', 64),
            // Freie Eingabe (Vertrag input): {required, maxLength, pattern}; gesetzt = Textfeld, Texte übersetzbar
            new JsonField('input', 'input'),
            new FkField('media_id', 'mediaId', MediaDefinition::class),

            new TranslatedField('name'),
            new TranslatedField('description'),
            new TranslatedField('badges'),
            new TranslatedField('inputLabel'),
            new TranslatedField('inputPlaceholder'),
            new TranslatedField('inputHelpText'),
            new TranslatedField('customFields'),
            (new TranslationsAssociationField(OptionValueTranslationDefinition::class, 'ld_mensura_option_value_id'))->addFlags(new Required()),

            new ManyToOneAssociationField('optionGroup', 'option_group_id', OptionGroupDefinition::class, 'id', false),
            new ManyToOneAssociationField('media', 'media_id', MediaDefinition::class, 'id', false),
            (new OneToManyAssociationField('calculationAssignments', CalculationOptionValueDefinition::class, 'option_value_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('featureValues', FeatureValueDefinition::class, 'option_value_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('accessoryRules', AccessoryRuleDefinition::class, 'option_value_id'))->addFlags(new CascadeDelete()),
        ]);
    }

    public function getDefaults(): array
    {
        return ['position' => 0, 'widthAdd' => 0, 'heightAdd' => 0, 'widthFactor' => 1.0, 'heightFactor' => 1.0];
    }
}
