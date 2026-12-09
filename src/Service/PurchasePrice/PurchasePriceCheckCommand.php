<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\PurchasePrice;

use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * EK-Abgleich mit dem Lieferanten (umg-30-5 Punkt 5, INTEGRATION.md Abschnitt 10). Nur lesen, nie bestellen.
 *
 *   bin/console ld-mensura:purchase-prices:check --datei=comdatek-ek.tsv --probelauf   zeigen, nichts speichern
 *   bin/console ld-mensura:purchase-prices:check --datei=comdatek-ek.tsv               Stand und Bericht speichern
 *   bin/console ld-mensura:purchase-prices:check --datei=… --uebernehmen               zusätzlich EK der Materialien setzen
 *
 * Die Abfrage über den LieferLotse (Ereignis) folgt nach Freigabe des Vertrags; bis dahin ist die Datei die Quelle.
 */
#[AsCommand(name: 'ld-mensura:purchase-prices:check', description: 'Mensura: Einkaufspreise mit der Preisliste des Lieferanten abgleichen (nur lesen)')]
class PurchasePriceCheckCommand extends Command
{
    public function __construct(private readonly PurchasePriceRun $run)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('datei', null, InputOption::VALUE_REQUIRED, 'Preisliste als TSV (code, min_pos, m2_1, m2_5, m2_20, m2_50)');
        $this->addOption('lieferant', null, InputOption::VALUE_REQUIRED, 'Lieferanten-ID (hex)', DemoCatalog::SUPPLIER_COMDATEK);
        $this->addOption('probelauf', null, InputOption::VALUE_NONE, 'nur zeigen, nichts speichern');
        $this->addOption('uebernehmen', null, InputOption::VALUE_NONE, 'EK der Materialien auf den Stand des Lieferanten setzen (VK bleibt)');
        $this->addOption('alle', null, InputOption::VALUE_NONE, 'auch unveränderte Materialien auflisten');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = (string) $input->getOption('datei');
        if ($file === '' || !is_readable($file)) {
            $io->error('Bitte eine lesbare Preisliste mit --datei=… angeben (die Abfrage über den LieferLotse folgt nach Freigabe des Vertrags).');

            return self::INVALID;
        }
        $parsed = PriceListFile::parse((string) file_get_contents($file));
        foreach ($parsed['errors'] as $error) {
            $io->warning($error);
        }
        $dryRun = (bool) $input->getOption('probelauf');
        $report = $this->run->run((string) $input->getOption('lieferant'), 'datei:' . basename($file), $parsed['prices'], [], $dryRun, (bool) $input->getOption('uebernehmen'));

        $money = static fn (?float $v): string => $v === null ? '–' : number_format($v, 2, ',', '.');
        $levels = static fn (array $changes): string => implode(' · ', array_map(
            static fn (array $c): string => \sprintf('%s: %s → %s', $c['level'] === 'min' ? 'Mindest' : $c['level'] . ' m²', $money($c['before']), $money($c['after'])),
            $changes,
        ));
        $rows = [];
        foreach ($report['items'] as $item) {
            $relevant = $item['status'] === 'missing' || $item['status'] === 'changed' || ($item['againstMensura'] ?? []) !== [] || $input->getOption('alle');
            if (!$relevant) {
                continue;
            }
            $rows[] = [
                $item['code'],
                $item['technicalName'],
                $item['status'],
                $item['status'] === 'missing' ? $item['error'] : $levels($item['sinceLastRun'] ?? []),
                $levels($item['againstMensura'] ?? []),
                isset($item['takenOver']) ? 'ja' : '',
            ];
        }
        $io->table(['Code', 'Material', 'Status', 'seit letztem Lauf', 'gegen EK in Mensura', 'übernommen'], $rows === [] ? [['–', '', '', 'keine Abweichung', '', '']] : $rows);
        if ($report['unknownCodes'] !== []) {
            $io->note('Codes in der Preisliste ohne Material: ' . implode(', ', $report['unknownCodes']));
        }
        $c = $report['count'];
        $io->success(\sprintf(
            '%s%d geprüft, %d neu, %d geändert, %d unverändert, %d weichen vom EK in Mensura ab, %d ohne Preis%s',
            $dryRun ? 'Probelauf: ' : '',
            $c['checked'], $c['new'], $c['changed'], $c['unchanged'], $c['differsFromMensura'], $c['missing'],
            $input->getOption('uebernehmen') ? \sprintf(', %d EK übernommen', $c['takenOver']) : '',
        ));

        return self::SUCCESS;
    }
}
