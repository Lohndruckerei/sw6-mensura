<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Recht „Einrichtung ansehen“ `ld_mensura.setup_view` (F3, Benutzer 22.12.2026, Ordo-Vertrag 1.46 Abschnitt 5.29.2,
 * INTEGRATION.md 13): `ld_mensura.viewer` hängt jetzt davon ab. Rollen, die schon „Ansehen“ haben, bekommen den neuen
 * Schlüssel, damit Menüeintrag und Einrichtung für sie sichtbar bleiben. Die Entity-Rechte (nur lesen) haben diese Rollen
 * schon. Wiederholbar: Rollen mit dem Schlüssel bleiben unverändert.
 */
class Migration1794201600SetupViewPrivilege extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201600;
    }

    public function update(Connection $connection): void
    {
        $roles = $connection->fetchAllKeyValue(
            "SELECT `id`, `privileges` FROM `acl_role` WHERE JSON_CONTAINS(`privileges`, '\"ld_mensura.viewer\"')
               AND NOT JSON_CONTAINS(`privileges`, '\"ld_mensura.setup_view\"')"
        );
        foreach ($roles as $id => $privileges) {
            $list = json_decode((string) $privileges, true, 512, \JSON_THROW_ON_ERROR);
            $list[] = 'ld_mensura.setup_view';
            $connection->executeStatement(
                'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                ['privileges' => json_encode(array_values($list), \JSON_THROW_ON_ERROR), 'id' => $id],
            );
        }
    }
}
