<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Cart\MensuraCartBlockedError;
use Lohndruckerei\Mensura\Service\Cart\MensuraCartError;
use PHPUnit\Framework\TestCase;

/**
 * Warenkorb-Fehler wirklich instanziieren (kein Mock): Shopwares Error erbt von \Exception – eine Eigenschaft wie
 * `readonly $code` gäbe einen Compile Error (Fehler 500 beim Hinzufügen). Im Container mit Shopware läuft der Test
 * gegen die echte Elternklasse, sonst gegen die Nachbildung in Stubs/ShopwareCartError.php (ebenfalls von \Exception).
 */
final class CartErrorTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $vendor = '/var/www/html/vendor/shopware/core/Checkout/Cart/Error/Error.php';
        if (!class_exists(\Shopware\Core\Checkout\Cart\Error\Error::class, false) && is_file('/var/www/html/vendor/autoload.php') && is_file($vendor)) {
            require_once '/var/www/html/vendor/autoload.php';
        }
        require_once __DIR__ . '/Stubs/ShopwareCartError.php';
    }

    public function testBlockedErrorBlocksOrderAndKeepsParameters(): void
    {
        $error = new MensuraCartBlockedError('line-1', 'Aluverbund 3 mm', 'hole.file_required', 'Bitte die Druckdatei hochladen');

        self::assertInstanceOf(\Exception::class, $error);
        self::assertTrue($error->blockOrder());
        self::assertSame(MensuraCartBlockedError::LEVEL_ERROR, $error->getLevel());
        self::assertSame('ld-mensura-position-blocked', $error->getMessageKey());
        self::assertSame('ld-mensura-position-blocked-hole.file_required-line-1', $error->getId());
        self::assertSame(
            ['name' => 'Aluverbund 3 mm', 'reason' => 'Bitte die Druckdatei hochladen', 'code' => 'hole.file_required', 'lineItemId' => 'line-1'],
            $error->getParameters(),
        );
        self::assertSame('Bitte die Druckdatei hochladen', $error->getMessage());
        self::assertSame(0, $error->getCode(), 'Exception::$code bleibt unberührt');
    }

    public function testInvalidErrorDoesNotBlock(): void
    {
        $error = new MensuraCartError('line-2', 'Acryl', 'Format zu groß');

        self::assertFalse($error->blockOrder());
        self::assertSame(['name' => 'Acryl', 'reason' => 'Format zu groß'], $error->getParameters());
    }
}
