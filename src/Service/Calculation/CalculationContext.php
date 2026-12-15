<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

use Lohndruckerei\Mensura\Service\Calendar\WorkDays;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfResolver;

/**
 * Rahmen einer Berechnung: Kundengruppe, Sprache, Zeitpunkt und Plugin-Einstellungen.
 * Ohne Shopware-Abhängigkeit, damit die Engine im Unit-Test läuft (fester Zeitpunkt).
 */
final class CalculationContext
{
    public const DISPLAY_DEFAULTS = [
        'showPriceHints' => true,
        'showArea' => true,
        'showPerSqm' => true,
        'showPerPiece' => true,
        'showFromPrice' => true,
    ];

    /**
     * @param list<int>            $workingDays ISO-Wochentage 1 (Mo) … 7 (So)
     * @param list<string>         $holidays    YYYY-MM-DD
     * @param array<string, bool>  $display     Anzeige im Shop (Plugin-Einstellung), je Schalter true = anzeigen;
     *                                          das Produktprofil kann überschreiben
     */
    public function __construct(
        public readonly ?string $customerGroupId = null,
        public readonly string $language = 'de',
        public readonly \DateTimeImmutable $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')),
        public readonly string $currency = 'EUR',
        public readonly ?string $orderCutoff = '11:30',
        public readonly array $workingDays = [1, 2, 3, 4, 5],
        public readonly array $holidays = [],
        public readonly string $storefrontLayout = 'compact',
        public readonly bool $allowLayoutSwitch = true,
        public readonly int $layoutTestShare = 0,
        public readonly array $display = self::DISPLAY_DEFAULTS,
        /** Steuersatz in % für `price.totalGross` (null = unbekannt, dann ohne Bruttopreis) */
        public readonly ?float $taxRate = null,
        /** Umrechnungsfaktor Basiswährung (EUR, in der alle Preise gepflegt sind) → `currency` */
        public readonly float $currencyFactor = 1.0,
        /** Rechnung für eine Warenkorb-Position (Prüfungen nur dort, z. B. hole.file_required) */
        public readonly bool $inCart = false,
        /** Bohrungen je Stück aus der Datei (Payload ldProba.contours.hole.count der Position), null = nicht gezählt */
        public readonly ?int $fileHoleCount = null,
        /** Proba hat die Datei der Position ausgewertet (ldProba.contours.hole vorhanden), auch wenn count null ist */
        public readonly bool $holeFileAnalysed = false,
        /** Zählung je Motiv aus der Datei (ldProba.contours.hole.pages, [{page, motif, count}], Proba 0.8.2) für Bohrungen je Motiv (I8-10 a) */
        public readonly array $fileHolePages = [],
        /** Stück je Motiv (ldProba.distribution, [{page, quantity}], bei 4/4 nur Vorderseiten) */
        public readonly array $fileDistribution = [],
        /** Prüfung von `repeatOf` für den Kunden der Sitzung (N3); null = ohne Prüfung (Administration, Unit-Test) */
        public readonly ?RepeatOfResolver $repeatOf = null,
        /** Mindestmarge % auf den VK (Plugin-Einstellung `minMargin`, KONZEPT 3.5a); die Kalkulation überschreibt mit `marginMin` */
        public readonly float $minMargin = MarginGuard::DEFAULT_MIN_MARGIN,
        /** Zielmarge % auf den VK (Plugin-Einstellung `targetMargin`, KONZEPT 3.5a); die Kalkulation überschreibt mit `marginMax` */
        public readonly float $targetMargin = MarginGuard::DEFAULT_TARGET_MARGIN,
        /** Untergrenze für Kundengruppen-Sätze aktiv (Plugin-Einstellung `minMarginFloorActive`, KONZEPT 3.5a); aus = nur Ampel */
        public readonly bool $minMarginFloorActive = false,
        /** Annahme- und Produktionstage (Ordo `ordo.work_calendar` oder Rückfall); null = aus `workingDays` + `holidays` */
        public readonly ?WorkDays $calendar = null,
    ) {
    }

    /** Derselbe Rahmen für eine Warenkorb-Position mit den Fakten aus ihrem Payload. */
    /**
     * @param list<array<string, mixed>> $fileHolePages
     * @param list<array<string, mixed>> $fileDistribution
     */
    public function forCart(?int $fileHoleCount, bool $holeFileAnalysed = false, array $fileHolePages = [], array $fileDistribution = []): self
    {
        return new self(
            $this->customerGroupId, $this->language, $this->now, $this->currency, $this->orderCutoff, $this->workingDays,
            $this->holidays, $this->storefrontLayout, $this->allowLayoutSwitch, $this->layoutTestShare, $this->display,
            $this->taxRate, $this->currencyFactor, true, $fileHoleCount, $holeFileAnalysed || $fileHoleCount !== null,
            $fileHolePages, $fileDistribution, $this->repeatOf, $this->minMargin, $this->targetMargin,
            $this->minMarginFloorActive, $this->calendar,
        );
    }

    public static function languageFromLocale(?string $locale): string
    {
        return $locale !== null && str_starts_with(strtolower($locale), 'en') ? 'en' : 'de';
    }
}
