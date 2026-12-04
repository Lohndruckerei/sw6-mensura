<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Darstellung des Konfigurators im Shop (KONZEPT 3c): kompakt, geführt, einfach (seit 04.12.2026).
 * Gilt für Material (`ld_mensura_material.layout`), Produktprofil und Plugin-Einstellung `storefrontLayout`.
 * Beim Start: Material des Startmaterials vor Produktprofil vor Plugin-Einstellung; unbekannte Werte zählen als nicht gesetzt.
 */
final class Layout
{
    public const COMPACT = 'compact';
    public const GUIDED = 'guided';
    public const SIMPLE = 'simple';
    /** Neue Werte nur ergänzen (Vertrag configurator.schema.json). */
    public const LAYOUTS = [self::COMPACT, self::GUIDED, self::SIMPLE];

    public static function isValid(mixed $value): bool
    {
        return \is_string($value) && \in_array($value, self::LAYOUTS, true);
    }

    /** Gültiger Wert oder null (nicht gesetzt). */
    public static function orNull(mixed $value): ?string
    {
        return self::isValid($value) ? $value : null;
    }
}
