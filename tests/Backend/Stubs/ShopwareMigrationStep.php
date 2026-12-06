<?php

declare(strict_types=1);

namespace Shopware\Core\Framework\Migration;

use Doctrine\DBAL\Connection;

/*
 * Nachbildung von Shopwares MigrationStep für Unit-Tests ohne Shopware: nur, um Konstanten einer Migration
 * (z. B. Startwerte) zu lesen. Mit Shopware im Autoloader gilt das Original.
 */
if (!class_exists(MigrationStep::class)) {
    abstract class MigrationStep
    {
        abstract public function getCreationTimestamp(): int;

        abstract public function update(Connection $connection): void;
    }
}
