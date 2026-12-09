<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Extension;

use Lohndruckerei\Mensura\Core\Checkout\OrderLineItem\MensuraOrderLineItemDefinition;
use Lohndruckerei\Mensura\Core\Checkout\OrderLineItem\MensuraOrderLineItemLogisticsDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * `orderLineItem.extensions.ldMensura` → Rechenweg-Schnappschuss (nur Admin-API, kein ApiAware).
 *
 * `CascadeDelete(false)`: löschen ja, mitklonen nein. Unsere Tabellen sind nicht versioniert; legt Shopware eine
 * Bestellversion an (z. B. „document“ beim Erstellen einer Rechnung), würde der Klon die vorhandene Zeile mit
 * derselben `id` überschreiben und an die Version hängen – dann fehlte der Schnappschuss an der Live-Bestellung.
 */
class OrderLineItemExtension extends EntityExtension
{
    public function extendFields(FieldCollection $collection): void
    {
        $collection->add(
            (new OneToOneAssociationField('ldMensura', 'id', 'order_line_item_id', MensuraOrderLineItemDefinition::class, false))
                ->addFlags(new CascadeDelete(false)),
        );
        // Logistik-Schnappschuss (KONZEPT 3d.5): eigenes Recht ld_mensura.logistics, nie mitgeladen ohne Anfrage
        $collection->add(
            (new OneToOneAssociationField('ldMensuraLogistics', 'id', 'order_line_item_id', MensuraOrderLineItemLogisticsDefinition::class, false))
                ->addFlags(new CascadeDelete(false)),
        );
    }

    public function getEntityName(): string
    {
        return OrderLineItemDefinition::ENTITY_NAME;
    }
}
