<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Demo;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * Demo-Befehle legen nur an, was fehlt (G18 a, 04.12.2026): Echte Daten (Sortiment-Import) können dieselbe ID oder
 * denselben technischen Namen haben (z. B. acryl, aluverbund) und dürfen von der Demo nie überschrieben werden.
 * Vorhandene Datensätze – gleiche ID oder gleicher technischer Name – bleiben unberührt, samt ihren Unterdatensätzen
 * im Payload. Mit `$uniqueBy` zählt auch ein Datensatz mit gleichen Werten dieser Felder als vorhanden (z. B. Set-Gruppe
 * gleiches Set + gleiche Gruppe, Staffel gleiche Kundengruppe + gleiches Material), denn der Import vergibt eigene IDs.
 * Übersprungenes steht in `$skipped` (Ausgabe am Ende des Befehls).
 *
 * Erwartet `$this->registry` (DefinitionInstanceRegistry).
 */
trait InsertsMissingOnly
{
    /** @var array<string, int> Entität → übersprungene Datensätze */
    private array $skipped = [];

    /**
     * @param list<array<string, mixed>> $payload
     * @param list<string>               $uniqueBy
     */
    private function upsert(string $entity, array $payload, Context $context, array $uniqueBy = []): void
    {
        if ($payload === []) {
            return;
        }
        $repository = $this->registry->getRepository($entity);
        $ids = array_values(array_filter(array_map(static fn (array $row) => $row['id'] ?? null, $payload), 'is_string'));
        $existing = $ids === [] ? [] : array_flip($repository->searchIds(new Criteria($ids), $context)->getIds());
        $takenNames = [];
        $names = array_values(array_filter(array_map(static fn (array $row) => $row['technicalName'] ?? null, $payload), 'is_string'));
        if ($names !== [] && $this->registry->getByEntityName($entity)->getFields()->has('technicalName')) {
            $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('technicalName', $names));
            foreach ($repository->search($criteria, $context)->getEntities() as $record) {
                $takenNames[(string) $record->get('technicalName')] = true;
            }
        }
        $missing = array_values(array_filter($payload, static fn (array $row) => !isset($existing[$row['id'] ?? ''])
            && !isset($takenNames[$row['technicalName'] ?? ''])));
        if ($uniqueBy !== []) {
            $missing = array_values(array_filter($missing, static function (array $row) use ($repository, $uniqueBy, $context): bool {
                $criteria = new Criteria();
                foreach ($uniqueBy as $field) {
                    $criteria->addFilter(new EqualsFilter($field, $row[$field] ?? null));
                }

                return $repository->searchIds($criteria, $context)->getTotal() === 0;
            }));
        }
        if (\count($missing) < \count($payload)) {
            $this->skipped[$entity] = ($this->skipped[$entity] ?? 0) + \count($payload) - \count($missing);
        }
        if ($missing !== []) {
            $repository->upsert($missing, $context);
        }
    }

    /** Hinweiszeile zu übersprungenen Datensätzen, null = nichts übersprungen */
    private function skippedLine(): ?string
    {
        if ($this->skipped === []) {
            return null;
        }
        $parts = [];
        foreach ($this->skipped as $entity => $count) {
            $parts[] = $entity . ' ' . $count;
        }

        return 'Schon vorhanden, nicht angefasst: ' . implode(', ', $parts);
    }
}
