<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Offer;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Gespeichertes Angebot aus dem Konfigurator (docs/contract/README.md „Angebot als PDF“). Enthält nur VK
 * (`content` = Angebotsinhalt nach offer.schema.json, `configuration` = normalisierte Konfiguration), nie EK.
 * Nicht ApiAware (keine Store-API-Suche); Admin-Lesen über die Rolle „Mensura lesen“.
 * Fremde IDs ohne Fremdschlüssel, damit das Angebot das Löschen von Kunde oder Produkt übersteht.
 */
class OfferDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_mensura_offer';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OfferEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OfferCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('offer_number', 'offerNumber', 64))->addFlags(new Required()),
            (new IdField('sales_channel_id', 'salesChannelId'))->addFlags(new Required()),
            (new IdField('language_id', 'languageId'))->addFlags(new Required()),
            (new IdField('currency_id', 'currencyId'))->addFlags(new Required()),
            new IdField('customer_id', 'customerId'),
            new IdField('customer_group_id', 'customerGroupId'),
            (new IdField('product_id', 'productId'))->addFlags(new Required()),
            (new DateField('offer_date', 'offerDate'))->addFlags(new Required()),
            (new DateField('valid_until', 'validUntil'))->addFlags(new Required()),
            (new FloatField('net_total', 'netTotal'))->addFlags(new Required()),
            (new FloatField('gross_total', 'grossTotal'))->addFlags(new Required()),
            (new JsonField('configuration', 'configuration'))->addFlags(new Required()),
            (new JsonField('content', 'content'))->addFlags(new Required()),
        ]);
    }
}
