<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Security\SetupViewPrivileges;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

/**
 * Mensura – Produkt-Konfigurator und Flächen-/Preiskalkulation der Lohndruckerei.
 *
 * Konzept: docs/KONZEPT.md · Schnittstellen zu LieferLotse und künftigen Plugins: docs/INTEGRATION.md
 */
class LdMensura extends Plugin
{
    /**
     * Reihenfolge: abhängige Tabellen zuerst.
     */
    public const TABLES = [
        'ld_mensura_order_line_item',
        'ld_mensura_accessory_rule_translation',
        'ld_mensura_accessory_rule',
        'ld_mensura_use_case_assignment',
        'ld_mensura_use_case_translation',
        'ld_mensura_use_case',
        'ld_mensura_feature_value',
        'ld_mensura_feature_translation',
        'ld_mensura_feature',
        'ld_mensura_price_table_row',
        'ld_mensura_price_table',
        'ld_mensura_product_profile_option',
        'ld_mensura_product_profile_material',
        'ld_mensura_product_profile',
        'ld_mensura_product_calculation',
        'ld_mensura_customer_group_tier',
        'ld_mensura_customer_group_rule',
        'ld_mensura_option_set_group',
        'ld_mensura_calculation_option_value',
        'ld_mensura_option_value_translation',
        'ld_mensura_option_value',
        'ld_mensura_option_group_translation',
        'ld_mensura_option_group',
        'ld_mensura_calculation_material',
        'ld_mensura_material_translation',
        'ld_mensura_material',
        'ld_mensura_calculation',
        'ld_mensura_option_set',
    ];

    public function postInstall(InstallContext $installContext): void
    {
        parent::postInstall($installContext);
        $this->completeSetupViewPrivileges();
    }

    public function postUpdate(UpdateContext $updateContext): void
    {
        parent::postUpdate($updateContext);
        $this->completeSetupViewPrivileges();
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->completeSetupViewPrivileges();
    }

    /**
     * Leserechte hinter `ld_mensura.setup_view` für alle Rollen ergänzen (Ordo-Vertrag 5.29.2 Punkt 7, INTEGRATION.md 13):
     * nicht nur über `acl_role.written`, dessen Subscriber-Kette ein fremdes Plugin unterbrechen kann. Wirft nie; Fehler
     * je Rolle werden geloggt, der Plugin-Vorgang läuft weiter.
     */
    private function completeSetupViewPrivileges(): void
    {
        try {
            /** @var Connection $connection */
            $connection = $this->container->get(Connection::class);
            $logger = $this->container->has('logger') ? $this->container->get('logger') : null;
            SetupViewPrivileges::complete($connection, null, $logger instanceof LoggerInterface ? $logger : null);
        } catch (\Throwable) {
            // Der Plugin-Vorgang bricht nie ab; beim nächsten Speichern einer Rolle ergänzt der Subscriber.
        }
    }

    /**
     * Ohne „Daten behalten“ werden alle Mensura-Tabellen entfernt – auch die Rechenweg-Schnappschüsse
     * der Bestellungen (Bestellungen selbst bleiben unverändert).
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }
}
