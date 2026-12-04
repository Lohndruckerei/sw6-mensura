<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Importierte Mensura-Daten nach Präfix entfernen (G18 a, KONZEPT 3e), siehe PrefixCleanup.
 *
 *   bin/console mensura:import:remove-prefix ld-                          Probelauf: Zählung je Entität
 *   bin/console mensura:import:remove-prefix ld- --empty-profiles --write löschen, in einer Transaktion
 *
 * Nur Mensura-Entitäten, nur über die DAL; Produktprofile und Merkmale bleiben (außer leeren Profilen mit --empty-profiles).
 */
#[AsCommand(name: 'mensura:import:remove-prefix', description: 'Mensura: importierte Daten mit Präfix im technischen Namen entfernen (Probelauf, mit --write löschen)')]
class RemovePrefixCommand extends Command
{
    public function __construct(
        private readonly DefinitionInstanceRegistry $registry,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('prefix', InputArgument::REQUIRED, 'Präfix des technischen Namens, z. B. ld-')
            ->addOption('empty-profiles', null, InputOption::VALUE_NONE, 'auch Produktprofile ohne jedes Profil-Material löschen')
            ->addOption('write', null, InputOption::VALUE_NONE, 'löschen (ohne: nur Probelauf)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $context = Context::createCLIContext();
        $prefix = (string) $input->getArgument('prefix');
        $emptyProfiles = (bool) $input->getOption('empty-profiles');
        $write = (bool) $input->getOption('write');

        try {
            $plan = PrefixCleanup::plan($prefix, $this->rows($context), $emptyProfiles);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        $io->section($write ? \sprintf('Entfernen „%s“ (mit --write)', $prefix) : \sprintf('Probelauf „%s“ (nichts gelöscht; löschen mit --write)', $prefix));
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

        // Gegenprobe: nichts mit Präfix mehr übrig
        $again = PrefixCleanup::plan($prefix, $this->rows($context), false);
        $left = array_sum(array_map('count', $again['delete']));
        if ($left > 0) {
            $io->error(\sprintf('Gegenprobe: noch %d Datensätze mit Präfix bzw. daran hängend.', $left));

            return self::FAILURE;
        }
        $io->success(\sprintf('%d Datensätze gelöscht, Gegenprobe 0.', $total));

        return self::SUCCESS;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function rows(Context $context): array
    {
        $rows = [];
        foreach (PrefixCleanup::ROOTS as $entity => $kind) {
            $rows[$entity] = $this->read($entity, ['technicalName'], $context);
        }
        foreach (PrefixCleanup::DEPENDENTS as $entity => $fields) {
            if ($this->registry->has($entity)) {
                $rows[$entity] = $this->read($entity, array_merge(array_keys($fields), $entity === 'ld_mensura_product_profile_material' ? ['productProfileId'] : []), $context);
            }
        }
        $rows['ld_mensura_product_profile'] = [];
        foreach ($this->search('ld_mensura_product_profile', $context, ['product']) as $profile) {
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
        foreach ($this->search($entity, $context, []) as $record) {
            $row = ['id' => $record->getUniqueIdentifier()];
            foreach ($fields as $field) {
                $row[$field] = $record->has($field) ? $record->get($field) : null;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param list<string> $associations
     *
     * @return iterable<Entity>
     */
    private function search(string $entity, Context $context, array $associations): iterable
    {
        $criteria = new Criteria();
        foreach ($associations as $association) {
            $criteria->addAssociation($association);
        }

        return $this->registry->getRepository($entity)->search($criteria, $context)->getEntities();
    }
}
