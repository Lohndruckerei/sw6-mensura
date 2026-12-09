<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Pricing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Calculation\MarginGuard;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Optionen je m² statt pauschal (umg-30-5 Punkt 7):
 *   bin/console ld-mensura:option-prices:per-area               Befunde zeigen (Probelauf, Standard)
 *   bin/console ld-mensura:option-prices:per-area --anwenden    pauschalen VK auf VK je m² umstellen (nur `flat_sale`)
 *   bin/console ld-mensura:option-prices:per-area --tsv=datei   Befunde als TSV (für die Sortiment-Vorlage)
 */
#[AsCommand(name: 'ld-mensura:option-prices:per-area', description: 'Mensura: Optionspreise finden, die pauschal statt je m² rechnen (Laminat, UV-Lack, 4/4, Kontur)')]
class OptionAreaPriceCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfig,
        private readonly EntityRepository $assignmentRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('anwenden', null, InputOption::VALUE_NONE, 'Vorschläge schreiben');
        $this->addOption('tsv', null, InputOption::VALUE_REQUIRED, 'Befunde als TSV-Datei schreiben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $targetMargin = MarginGuard::percent($this->systemConfig->get('LdMensura.config.targetMargin')) ?? MarginGuard::DEFAULT_TARGET_MARGIN;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(a.`id`)) AS id, c.`technical_name` AS calculation, IFNULL(m.`technical_name`, \'\') AS material,
                    g.`technical_name` AS `group`, v.`technical_name` AS value, a.`price_components` AS priceComponents, c.`margin_max` AS marginMax
             FROM `ld_mensura_calculation_option_value` a
             JOIN `ld_mensura_calculation` c ON c.`id` = a.`calculation_id`
             JOIN `ld_mensura_option_value` v ON v.`id` = a.`option_value_id`
             JOIN `ld_mensura_option_group` g ON g.`id` = v.`option_group_id`
             LEFT JOIN `ld_mensura_material` m ON m.`id` = a.`material_id`
             WHERE a.`active` = 1 AND c.`active` = 1 AND a.`price_components` IS NOT NULL
             ORDER BY g.`technical_name`, v.`technical_name`, c.`technical_name`',
        );
        foreach ($rows as &$row) {
            $row['priceComponents'] = json_decode((string) $row['priceComponents'], true);
        }
        unset($row);
        $findings = OptionAreaPriceAudit::audit($rows, $targetMargin);

        $money = static fn (?float $v): string => $v === null ? '–' : number_format($v, 2, ',', '.');
        $io->table(
            ['Kalkulation', 'Material', 'Gruppe:Wert', 'Befund', 'EK €/m²', 'VK pauschal', 'Vorschlag VK €/m²', 'lohnt ab m²'],
            array_map(static fn (array $f): array => [
                $f['calculation'], $f['material'], $f['group'] . ':' . $f['value'],
                $f['kind'] === 'flat_sale' ? 'pauschal statt je m²' : 'EK je m² fehlt',
                $money($f['purchasePerSqm'] ?? null), $money($f['flatSale']), $money($f['salePerSqm'] ?? null), $money($f['breakEvenSqm'] ?? null),
            ], $findings) ?: [['–', '', '', 'alles je m²', '', '', '', '']],
        );
        $tsv = (string) $input->getOption('tsv');
        if ($tsv !== '') {
            $lines = ["kalkulation\tmaterial\tgruppe\twert\tbefund\tek_m2\tvk_pauschal\tvorschlag_vk_m2\tlohnt_ab_m2\tpreisanteile_neu"];
            foreach ($findings as $f) {
                $lines[] = implode("\t", [$f['calculation'], $f['material'], $f['group'], $f['value'], $f['kind'], $f['purchasePerSqm'] ?? '', $f['flatSale'], $f['salePerSqm'] ?? '', $f['breakEvenSqm'] ?? '', $f['after'] !== null ? json_encode($f['after']) : '']);
            }
            file_put_contents($tsv, implode("\n", $lines) . "\n");
        }
        $convertible = array_values(array_filter($findings, static fn (array $f): bool => $f['kind'] === 'flat_sale'));
        if (!$input->getOption('anwenden')) {
            $io->success(\sprintf('Probelauf: %d pauschal statt je m², %d ohne EK je m². Nichts geschrieben.', \count($convertible), \count($findings) - \count($convertible)));

            return self::SUCCESS;
        }
        if ($convertible !== []) {
            $this->assignmentRepository->update(
                array_map(static fn (array $f): array => ['id' => $f['id'], 'priceComponents' => $f['after']], $convertible),
                Context::createDefaultContext(),
            );
        }
        $io->success(\sprintf('%d Optionspreise auf VK je m² umgestellt.', \count($convertible)));

        return self::SUCCESS;
    }
}
