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
 * Mindestpreis je Position einheitlich (umg-30-5 Punkt 6):
 *   bin/console ld-mensura:minimum-prices                zeigen, welche Mindestpreise steigen würden (Probelauf, Standard)
 *   bin/console ld-mensura:minimum-prices --anwenden     Vorschläge schreiben (nur anheben, nie senken)
 *   bin/console ld-mensura:minimum-prices --tsv=datei    Vorschläge zusätzlich als TSV (z. B. für die Sortiment-Vorlage)
 */
#[AsCommand(name: 'ld-mensura:minimum-prices', description: 'Mensura: Mindestpreis je Position vorschlagen – MAX(bisher; 17,00 €; Mindest-EK ÷ (1 − Zielmarge))')]
class MinimumPriceCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfig,
        private readonly EntityRepository $materialRepository,
        private readonly EntityRepository $calculationRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('anwenden', null, InputOption::VALUE_NONE, 'Vorschläge schreiben (nur anheben)');
        $this->addOption('tsv', null, InputOption::VALUE_REQUIRED, 'Vorschläge als TSV-Datei schreiben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $positionMinimum = $this->systemConfig->get('LdMensura.config.positionMinimumSale');
        $positionMinimum = is_numeric($positionMinimum) ? (float) $positionMinimum : MarginGuard::DEFAULT_POSITION_MINIMUM_SALE;
        $targetMargin = MarginGuard::percent($this->systemConfig->get('LdMensura.config.targetMargin')) ?? MarginGuard::DEFAULT_TARGET_MARGIN;

        $calculations = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, `technical_name` AS technicalName, `minimum_price_purchase` AS minimumPricePurchase,
                    `minimum_price_sale` AS minimumPriceSale, `margin_max` AS marginMax
             FROM `ld_mensura_calculation` WHERE `active` = 1 ORDER BY `technical_name`',
        );
        $materials = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(m.`id`)) AS id, m.`technical_name` AS technicalName, m.`minimum_price_purchase` AS minimumPricePurchase,
                    m.`minimum_price_sale` AS minimumPriceSale, GROUP_CONCAT(LOWER(HEX(cm.`calculation_id`))) AS calculationIds
             FROM `ld_mensura_material` m JOIN `ld_mensura_calculation_material` cm ON cm.`material_id` = m.`id`
             WHERE m.`active` = 1 GROUP BY m.`id` ORDER BY m.`technical_name`',
        );
        foreach ($materials as &$material) {
            $material['calculationIds'] = explode(',', (string) $material['calculationIds']);
        }
        unset($material);
        // Mindestpreis des Lieferanten je Material: erst mit einem EK-Abgleich (zurückgestellt, Benutzer 09.12.2026)
        $supplierMinimum = [];

        $rows = MinimumPriceProposal::propose($calculations, $materials, $supplierMinimum, $positionMinimum, $targetMargin);
        $raises = array_values(array_filter($rows, static fn (array $r): bool => $r['raises']));
        $money = static fn (?float $v): string => $v === null ? '–' : number_format($v, 2, ',', '.');
        $source = ['material' => 'Material', 'supplier' => 'Lieferant', 'calculation' => 'Kalkulation'];
        $io->table(
            ['Ziel', 'Name', 'Kalkulation', 'Mindest-EK', 'aus', 'Mindest-VK bisher', 'Vorschlag'],
            array_map(static fn (array $r): array => [
                $r['target'] === 'material' ? 'Material' : 'Kalkulation', $r['technicalName'], $r['calculation'],
                $money($r['minimumPurchase']), $source[$r['purchaseSource']] ?? '–', $money($r['current']), $money($r['suggestion']),
            ], $raises) ?: [['–', '', '', '', '', '', 'nichts anzuheben']],
        );

        $tsv = (string) $input->getOption('tsv');
        if ($tsv !== '') {
            $lines = ["ziel\tname\tkalkulation\tmindest_ek\tquelle_ek\tmindest_vk_bisher\tvorschlag\tzielmarge"];
            foreach ($raises as $r) {
                $lines[] = implode("\t", [$r['target'], $r['technicalName'], $r['calculation'], $r['minimumPurchase'] ?? '', $r['purchaseSource'] ?? '', $r['current'] ?? '', $r['suggestion'], $r['targetMargin']]);
            }
            file_put_contents($tsv, implode("\n", $lines) . "\n");
        }

        if (!$input->getOption('anwenden')) {
            $io->success(\sprintf('Probelauf: %d von %d Mindestpreisen würden steigen (Mindestpreis je Position %s €, Zielmarge %s %%). Nichts geschrieben.', \count($raises), \count($rows), $money($positionMinimum), $targetMargin));

            return self::SUCCESS;
        }
        $context = Context::createDefaultContext();
        $byTarget = ['material' => [], 'calculation' => []];
        foreach ($raises as $r) {
            $byTarget[$r['target']][] = ['id' => $r['id'], 'minimumPriceSale' => $r['suggestion']];
        }
        if ($byTarget['material'] !== []) {
            $this->materialRepository->update($byTarget['material'], $context);
        }
        if ($byTarget['calculation'] !== []) {
            $this->calculationRepository->update($byTarget['calculation'], $context);
        }
        $io->success(\sprintf('%d Mindestpreise angehoben (%d Materialien, %d Kalkulationen).', \count($raises), \count($byTarget['material']), \count($byTarget['calculation'])));

        return self::SUCCESS;
    }
}
