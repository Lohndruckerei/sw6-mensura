<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Versandklasse, längste Seite und Abholung einer Position (INTEGRATION.md Abschnitt 1, Vertrag 03.12.2026 mit Vectura).
 *
 * - `shippingClass`: der erste gesetzte Wert gewinnt – gewählte Optionswerte (in Set-Reihenfolge, Lieferzeit zuletzt),
 *   dann Material, dann Kalkulation; unbekannte Werte zählen als nicht gesetzt
 * - `longestSide` (mm): Endformat inkl. Formatzugaben der gewählten Werte; bei `roll` die kürzere Seite (Rollenbreite),
 *   sonst die längere; bei Teilung das größte Teil des Plans (nach derselben Regel)
 * - `pickupAllowed`: gepflegt am Material
 */
final class ShippingClass
{
    public const PLATE = 'plate';
    public const FLAT = 'flat';
    public const ROLL = 'roll';
    public const PARCEL = 'parcel';
    /** Neue Werte nur ergänzen, bestehende ändern ihre Bedeutung nie (Vertrag). */
    public const CLASSES = [self::PLATE, self::FLAT, self::ROLL, self::PARCEL];

    public static function isValid(mixed $value): bool
    {
        return \is_string($value) && \in_array($value, self::CLASSES, true);
    }

    /**
     * @return array{shippingClass: ?string, longestSide: ?int, pickupAllowed: ?bool}
     */
    public static function forConfiguration(NormalizedConfiguration $config, Catalog $catalog): array
    {
        $class = self::resolve($config, $catalog);
        $material = $catalog->material($config->materialId) ?? [];
        $pickup = $material['pickupAllowed'] ?? null;

        return [
            'shippingClass' => $class,
            'longestSide' => self::longestSide($config, $catalog, $class),
            'pickupAllowed' => \is_bool($pickup) ? $pickup : null,
        ];
    }

    public static function resolve(NormalizedConfiguration $config, Catalog $catalog): ?string
    {
        $values = array_values($config->options);
        if ($config->deliveryValueId !== null) {
            $values[] = $config->deliveryValueId;
        }
        foreach ($values as $valueId) {
            $class = $catalog->value($valueId)['shippingClass'] ?? null;
            if (self::isValid($class)) {
                return $class;
            }
        }
        foreach ([$catalog->material($config->materialId), $catalog->calculation($config->calculationId)] as $entity) {
            $class = $entity['shippingClass'] ?? null;
            if (self::isValid($class)) {
                return $class;
            }
        }

        return null;
    }

    public static function longestSide(NormalizedConfiguration $config, Catalog $catalog, ?string $class): ?int
    {
        $side = static fn (float $width, float $height): float => $class === self::ROLL ? min($width, $height) : max($width, $height);

        $pieces = $config->panelization['plan']['pieces'] ?? null;
        if (!empty($config->panelization['required']) && \is_array($pieces) && $pieces !== []) {
            $longest = 0.0;
            foreach ($pieces as $piece) {
                $longest = max($longest, $side((float) ($piece['width'] ?? 0), (float) ($piece['height'] ?? 0)));
            }

            return $longest > 0 ? (int) round($longest) : null;
        }

        if ($config->width <= 0 || $config->height <= 0) {
            return null;
        }
        [$width, $height] = (new PriceEngine())->dimensions($config, $catalog);

        return (int) round($side($width, $height));
    }
}
