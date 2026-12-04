<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Aufräumen vor bzw. nach dem Import echter Daten (G18 a, KONZEPT 3e):
 *
 *   bin/console mensura:import:cleanup --prefix=ld- --empty-profiles --demo-remnants          Probelauf: Zählung je Entität
 *   bin/console mensura:import:cleanup --prefix=ld- --empty-profiles --demo-remnants --write  löschen, in einer Transaktion
 *
 * `--prefix` siehe PrefixCleanup, `--demo-remnants` (feste Liste) siehe DemoRemnants. Nur Mensura-Entitäten, nur über
 * die DAL. Konflikte (Regeln, die auf zu löschende Werte zeigen) verhindern `--write`.
 */
#[AsCommand(name: 'mensura:import:cleanup', description: 'Mensura: importierte Daten mit Präfix und Demo-Reste entfernen (Probelauf, mit --write löschen)')]
class ImportCleanupCommand extends Command
{
    /** Gelesene Felder je Entität (zusätzlich zur ID) */
    private const FIELDS = [
        'ld_mensura_calculation' => ['technicalName', 'optionSetId'],
        'ld_mensura_material' => ['technicalName', 'optionSetId'],
        'ld_mensura_option_set' => ['technicalName'],
        'ld_mensura_option_group' => ['technicalName'],
        'ld_mensura_option_value' => ['optionGroupId', 'technicalName', 'optionSetId'],
        'ld_mensura_product_profile_option' => ['optionGroupId', 'materialId', 'productProfileId', 'valueIds', 'defaultValueId'],
        'ld_mensura_product_profile_material' => ['calculationId', 'materialId', 'productProfileId'],
    ];

    public function __construct(
        private readonly DefinitionInstanceRegistry $registry,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('prefix', null, InputOption::VALUE_REQUIRED, 'Präfix des technischen Namens, z. B. ld-')
            ->addOption('empty-profiles', null, InputOption::VALUE_NONE, 'mit --prefix: auch Produktprofile ohne jedes Profil-Material löschen')
            ->addOption('demo-remnants', null, InputOption::VALUE_NONE, 'Demo-Reste der festen Liste entfernen (Werte, Gruppe kanten, Sets plattenveredelung-*)')
            ->addOption('write', null, InputOption::VALUE_NONE, 'löschen (ohne: nur Probelauf)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $context = Context::createCLIContext();
        $prefix = $input->getOption('prefix');
        $demo = (bool) $input->getOption('demo-remnants');
        $write = (bool) $input->getOption('write');
        if ($prefix === null && !$demo) {
            $io->error('Nichts gewählt: --prefix=<präfix> und/oder --demo-remnants angeben.');

            return self::FAILURE;
        }

        try {
            $plan = ImportCleanup::plan($this->rows($context), $prefix === null ? null : (string) $prefix, (bool) $input->getOption('empty-profiles'), $demo);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        $io->section($write ? 'Aufräumen (mit --write)' : 'Probelauf (nichts gelöscht; löschen mit --write)');
        $table = [];
        foreach ($plan['delete'] as $entity => $ids) {
            $table[] = [$entity, \count($ids)];
        }
        foreach ($plan['cascade'] as $entity => $count) {
            $table[] = [$entity . ' (Zuordnung, mit gelöscht)', $count];
        }
        $io->table(['Entität', 'Datensätze'], $table === [] ? [['–', 0]] : $table);
        if ($plan['emptyProfiles'] !== []) {
            $io->writeln('Leere Produktprofile: ' . implode(', ', $plan['emptyProfiles']));
        }
        if ($plan['kept'] !== []) {
            $io->writeln('<comment>Bleibt stehen (Geschütztes hängt daran):</comment>');
            $io->listing($plan['kept']);
        }
        if ($plan['hints'] !== []) {
            $io->writeln('<comment>Hinweise:</comment>');
            $io->listing($plan['hints']);
        }
        if ($plan['conflicts'] !== []) {
            $io->error(array_merge(['Konflikte – so wird nichts gelöscht:'], $plan['conflicts']));

            return self::FAILURE;
        }
        $total = array_sum(array_map('count', $plan['delete']));
        if (!$write || $total === 0) {
            $io->success($total === 0 ? 'Nichts zu löschen.' : \sprintf('Probelauf: %d Datensätze würden gelöscht.', $total));

            return self::SUCCESS;
        }

        try {
            $this->connection->transactional(function () use ($plan, $context): void {
                foreach ($plan['delete'] as $entity => $ids) {
                    foreach (array_chunk($ids, 250) as $chunk) {
                        $this->registry->getRepository($entity)->delete(array_map(static fn (string $id) => ['id' => $id], $chunk), $context);
                    }
                }
            });
        } catch (\Throwable $e) {
            $io->error('Löschen fehlgeschlagen, nichts gelöscht (Transaktion zurückgerollt): ' . $e->getMessage());

            return self::FAILURE;
        }

        // Gegenprobe: nichts mehr zu löschen (Geschütztes bleibt wie gemeldet)
        $again = ImportCleanup::plan($this->rows($context), $prefix === null ? null : (string) $prefix, false, $demo);
        $left = array_sum(array_map('count', $again['delete']));
        if ($left > 0) {
            $io->error(\sprintf('Gegenprobe: noch %d Datensätze zu löschen.', $left));

            return self::FAILURE;
        }
        $io->success(\sprintf('%d Datensätze gelöscht, Gegenprobe 0.', $total));

        return self::SUCCESS;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function rows(Context $context): array
    {
        $rows = [];
        foreach (array_merge(array_keys(PrefixCleanup::ROOTS), array_keys(PrefixCleanup::DEPENDENTS)) as $entity) {
            if ($this->registry->has($entity)) {
                $rows[$entity] = $this->read($entity, self::FIELDS[$entity] ?? array_keys(PrefixCleanup::DEPENDENTS[$entity] ?? []), $context);
            }
        }
        $rows['ld_mensura_product_profile'] = [];
        $criteria = (new Criteria())->addAssociation('product');
        foreach ($this->registry->getRepository('ld_mensura_product_profile')->search($criteria, $context)->getEntities() as $profile) {
            $rows['ld_mensura_product_profile'][] = ['id' => $profile->getUniqueIdentifier(), 'label' => (string) ($profile->get('product')?->get('productNumber') ?? $profile->getUniqueIdentifier())];
        }
        // Zuordnung Kalkulation ↔ Material (Mapping ohne eigene ID): nur lesen und zählen, die Datenbank löscht sie mit
        $rows['ld_mensura_calculation_material'] = array_map(
            static fn (array $row) => ['calculationId' => (string) $row['calculationId'], 'materialId' => (string) $row['materialId']],
            $this->connection->fetchAllAssociative('SELECT LOWER(HEX(calculation_id)) AS calculationId, LOWER(HEX(material_id)) AS materialId FROM ld_mensura_calculation_material'),
        );

        return $rows;
    }

    /**
     * @param list<string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function read(string $entity, array $fields, Context $context): array
    {
        $rows = [];
        foreach ($this->registry->getRepository($entity)->search(new Criteria(), $context)->getEntities() as $record) {
            $row = ['id' => $record->getUniqueIdentifier()];
            foreach ($fields as $field) {
                $row[$field] = $record->has($field) ? $record->get($field) : null;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
