<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sortiment-Import aus dem Artikel-Template (KONZEPT 3e, Frage G16).
 *
 *   bin/console mensura:import:xlsx /pfad/Artikel-Template.xlsx           Probelauf (schreibt nichts)
 *   bin/console mensura:import:xlsx /pfad/Artikel-Template.xlsx --write   schreiben, in einer Transaktion
 *
 * Nur Zeilen mit Status „bestätigt“; nur Mensura-Daten. Mit Fehlern im Bericht wird nichts geschrieben.
 */
#[AsCommand(name: 'mensura:import:xlsx', description: 'Mensura: Sortiment aus dem Artikel-Template importieren (Probelauf, mit --write schreiben)')]
class ImportXlsxCommand extends Command
{
    public function __construct(
        private readonly DefinitionInstanceRegistry $registry,
        private readonly Connection $connection,
        private readonly ImportStateLoader $stateLoader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'Pfad zur xlsx-Datei (Artikel-Template)')
            ->addOption('write', null, InputOption::VALUE_NONE, 'Änderungen schreiben (ohne: nur Probelauf)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $context = Context::createCLIContext();
        $write = (bool) $input->getOption('write');

        try {
            $sheets = XlsxReader::read((string) $input->getArgument('file'));
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        $plan = $this->plan($sheets, $context);
        $io->section($write ? 'Import (mit --write)' : 'Probelauf (nichts geschrieben; schreiben mit --write)');
        foreach ($plan->lines() as $line) {
            $io->writeln($line);
        }

        if ($plan->errorCount() > 0) {
            $io->error(\sprintf('%d Fehler – %s', $plan->errorCount(), $write ? 'nichts geschrieben.' : 'so würde nichts geschrieben.'));

            return self::FAILURE;
        }
        if (!$write) {
            $io->success(\sprintf('Probelauf: %d Datensätze neu oder geändert. Schreiben mit --write.', $plan->changeCount()));

            return self::SUCCESS;
        }
        if ($plan->writes() === []) {
            $io->success('Nichts zu schreiben – Mensura entspricht dem Template.');

            return self::SUCCESS;
        }

        try {
            $this->connection->transactional(function () use ($plan, $context): void {
                foreach ($plan->writes() as $write) {
                    $this->registry->getRepository($write['entity'])->upsert($write['payload'], $context);
                }
            });
        } catch (\Throwable $e) {
            $io->error('Schreiben fehlgeschlagen, nichts geschrieben (Transaktion zurückgerollt): ' . $e->getMessage());

            return self::FAILURE;
        }

        // Gegenprobe: ein zweiter Abgleich muss ohne Änderungen sein (wiederholbar)
        $again = $this->plan($sheets, $context);
        $io->success(\sprintf('%d Datensätze geschrieben. Gegenprobe: %d offene Änderungen.', $plan->changeCount(), $again->changeCount()));

        return $again->changeCount() === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @param array<string, list<array<int, string>>> $sheets */
    private function plan(array $sheets, Context $context): ImportPlan
    {
        // Artikelnummern aus Artikel, Zubehör und Anwendungsfällen (nur diese Produkte werden gelesen)
        $numbers = [];
        foreach (['Artikel', 'Zubehör', 'Anwendungsfälle'] as $sheet) {
            $index = array_search('Artikelnummer', $sheets[$sheet][0] ?? [], true);
            foreach ($index === false ? [] : \array_slice($sheets[$sheet], 2) as $cells) {
                if (trim((string) ($cells[$index] ?? '')) !== '') {
                    $numbers[] = trim((string) $cells[$index]);
                }
            }
        }

        // Bildnamen aus Optionen „Wert Bild“ (nur diese Medien werden gelesen)
        $files = [];
        $column = array_search('Wert Bild', $sheets['Optionen'][0] ?? [], true);
        foreach ($column === false ? [] : \array_slice($sheets['Optionen'], 2) as $cells) {
            $file = SortimentImport::mediaFile((string) ($cells[$column] ?? ''));
            if ($file !== null) {
                $files[] = $file;
            }
        }

        return (new SortimentImport($this->stateLoader->load($numbers, $context, $files)))->plan($sheets);
    }
}
