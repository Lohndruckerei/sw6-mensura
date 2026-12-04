<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\ListPrice;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *   bin/console mensura:prices:sync --dry-run   zeigen, was sich ändern würde
 *   bin/console mensura:prices:sync             Listenpreise „ab“ an die Produkte schreiben (F2)
 */
#[AsCommand(name: 'mensura:prices:sync', description: 'Mensura: Listenpreis „ab“ (Startkonfiguration) als Shopware-Preis an die Produkte schreiben')]
class ListPriceSyncCommand extends Command
{
    public function __construct(private readonly ListPriceSync $sync)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'nur zeigen, nichts schreiben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $report = $this->sync->sync($dryRun);
        $format = static fn (?float $v) => $v === null ? '–' : number_format($v, 2, ',', '.');
        $rows = [];
        $count = [];
        foreach ($report as $entry) {
            $key = str_starts_with($entry['status'], 'skipped') ? 'skipped' : $entry['status'];
            $count[$key] = ($count[$key] ?? 0) + 1;
            if ($entry['status'] !== 'unchanged') {
                $rows[] = [$entry['productNumber'], $format($entry['oldNet']), $format($entry['net']), $format($entry['gross']), $entry['status']];
            }
        }
        $io->table(['Artikel', 'bisher netto', 'neu netto', 'neu brutto', 'Status'], $rows === [] ? [['–', '', '', '', 'nichts zu ändern']] : $rows);
        ksort($count);
        $io->success(($dryRun ? 'Probelauf: ' : '') . implode(', ', array_map(static fn ($k, $v) => "$k $v", array_keys($count), $count)));

        return self::SUCCESS;
    }
}
