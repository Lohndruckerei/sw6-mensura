<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Demo;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Legt das Musterprodukt „Weiße Folie mit Druck (Muster)“ an (FolieMusterCatalog, docs/FOLIEN.md): Kalkulation,
 * 10 Folien mit Rollenbreiten, Laminate/Schnitte/Produktionszeiten als neue Werte der gemeinsamen Gruppen, Gruppen
 * „Teilung“ (nur bei Übergröße) und „Daten“, Optionsset, Produktprofil und Shopware-Produkt.
 * Gemeinsame Gruppen (veredelung, schnitt, lieferzeit) werden nicht überschrieben, nur um Werte ergänzt.
 * Mehrfach ausführbar (upsert mit festen IDs). Voraussetzung: `mensura:demo:seed` (gemeinsame Gruppen).
 *
 *   bin/console mensura:demo:folie
 */
#[AsCommand(name: 'mensura:demo:folie', description: 'Mensura: Musterprodukt „Weiße Folie mit Druck“ (Teilung, Rollenbreiten) anlegen')]
class FolieMusterCommand extends Command
{
    public function __construct(
        private readonly DefinitionInstanceRegistry $registry,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $context = Context::createCLIContext();
        $german = FolieMusterCatalog::catalog('de');
        $english = FolieMusterCatalog::catalog('en');

        $missing = [];
        foreach (FolieMusterCatalog::groups() as $name => $definition) {
            if (!$definition[8] && $this->registry->getRepository('ld_mensura_option_group')->searchIds(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria([FolieMusterCatalog::groupId($name)]), $context)->getTotal() === 0) {
                $missing[] = $name;
            }
        }
        if ($missing !== []) {
            $io->error('Gemeinsame Gruppen fehlen (' . implode(', ', $missing) . '). Bitte zuerst bin/console mensura:demo:seed ausführen.');

            return self::FAILURE;
        }

        $this->seedProduct($context);

        $this->upsert('ld_mensura_option_set', [['id' => FolieMusterCatalog::id('set'), 'technicalName' => 'folie-druck-muster', 'name' => 'Folie mit Druck (Muster)']], $context);

        // Gruppen: neue vollständig, gemeinsame nur um Werte ergänzen (Namen/Hilfetexte bleiben)
        $newValues = FolieMusterCatalog::values();
        foreach (FolieMusterCatalog::groups() as $name => $definition) {
            $groupId = FolieMusterCatalog::groupId($name);
            $values = [];
            foreach (array_keys($newValues[$name] ?? []) as $valueName) {
                $valueId = FolieMusterCatalog::valueId($name, $valueName);
                $value = $german['values'][$valueId];
                $values[] = array_filter([
                    'id' => $valueId,
                    'optionGroupId' => $groupId,
                    'technicalName' => $valueName,
                    'position' => $value['position'],
                    'deliveryDays' => $value['deliveryDays'],
                    'printMargin' => $value['printMargin'],
                    'panelMode' => $value['panelMode'],
                    'minDeliveryDays' => $value['minDeliveryDays'],
                    'translations' => ['de-DE' => ['name' => $value['name']], 'en-GB' => ['name' => $english['values'][$valueId]['name']]],
                ], static fn ($v) => $v !== null);
            }
            if ($definition[8]) {
                $group = $german['groups'][$groupId];
                $this->upsert('ld_mensura_option_group', [array_filter([
                    'id' => $groupId,
                    'technicalName' => $name,
                    'type' => $group['type'],
                    'scope' => 'position',
                    'displayType' => $group['displayType'],
                    'required' => true,
                    'position' => $group['position'],
                    'visibleWhen' => $group['visibleWhen'],
                    'translations' => [
                        'de-DE' => ['name' => $group['name'], 'helpText' => $group['helpText']],
                        'en-GB' => ['name' => $english['groups'][$groupId]['name'], 'helpText' => $english['groups'][$groupId]['helpText']],
                    ],
                ], static fn ($v) => $v !== null)], $context);
            }
            if ($values !== []) {
                $this->upsert('ld_mensura_option_value', $values, $context);
            }
        }

        $setGroups = [];
        foreach (reset($german['sets'])['groups'] as $row) {
            $setGroups[] = ['id' => $row['id'], 'optionSetId' => FolieMusterCatalog::id('set'), 'optionGroupId' => $row['optionGroupId'], 'position' => $row['position']];
        }
        $this->upsert('ld_mensura_option_set_group', $setGroups, $context);

        $materials = [];
        foreach ($german['materials'] as $id => $material) {
            $translations = [
                'de-DE' => ['name' => $material['name'], 'description' => $material['description'], 'badges' => $material['badges']],
                'en-GB' => ['name' => $english['materials'][$id]['name'], 'description' => $english['materials'][$id]['description'], 'badges' => $english['materials'][$id]['badges']],
            ];
            unset($material['name'], $material['description'], $material['badges'], $material['mediaUrl']);
            $materials[] = array_filter($material, static fn ($v) => $v !== null) + ['translations' => $translations];
        }
        $this->upsert('ld_mensura_material', $materials, $context);

        $calculation = reset($german['calculations']);
        $calculation['materials'] = array_map(static fn (string $id) => ['id' => $id], $calculation['materialIds']);
        $calculation['optionValues'] = array_map(static fn (array $row) => array_filter($row, static fn ($v) => $v !== null), $calculation['optionValues']);
        unset($calculation['materialIds'], $calculation['priceTables']);
        $this->upsert('ld_mensura_calculation', [array_filter($calculation, static fn ($v) => $v !== null)], $context);

        $profile = FolieMusterCatalog::profile();
        $profile['productVersionId'] = Defaults::LIVE_VERSION;
        $profile['options'] = array_map(static fn (array $row) => array_filter($row, static fn ($v) => $v !== null), $profile['options']);
        $this->upsert('ld_mensura_product_profile', [array_filter($profile, static fn ($v) => $v !== null)], $context);

        $io->success(\sprintf(
            'Musterprodukt angelegt: %s (%s), %d Folien. Preise außer der Standardfolie sind Testwerte.',
            FolieMusterCatalog::PRODUCT_NUMBER,
            FolieMusterCatalog::PRODUCT_ID,
            \count($materials),
        ));

        return self::SUCCESS;
    }

    private function seedProduct(Context $context): void
    {
        $taxId = $this->connection->fetchOne('SELECT LOWER(HEX(id)) FROM tax ORDER BY tax_rate = 19 DESC, position LIMIT 1');
        $salesChannels = $this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM sales_channel WHERE type_id = UNHEX(?)', [Defaults::SALES_CHANNEL_TYPE_STOREFRONT]);
        $categories = $this->connection->fetchFirstColumn('SELECT DISTINCT LOWER(HEX(navigation_category_id)) FROM sales_channel WHERE type_id = UNHEX(?)', [Defaults::SALES_CHANNEL_TYPE_STOREFRONT]);
        // zusätzlich in die Kategorie „Mensura-Demo“ (falls vorhanden), damit das Muster im Shop-Menü erscheint
        $categories = array_values(array_unique(array_merge($categories, $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(category_id)) FROM category_translation WHERE name = ?',
            ['Mensura-Demo'],
        ))));
        $descriptionDe = '<p>Selbstklebende weiße Folie mit Digitaldruck für innen und außen, als Rolle, rechteckig durchgeschnitten oder als Konturschnitt.</p>'
            . '<p>Formate breiter als die Folie werden in Bahnen mit Überlappung gedruckt – automatisch mit möglichst wenig Verschnitt, nach Ihrer Vorgabe (Anzahl Bahnen, Richtung) oder individuell nach Absprache.</p>'
            . '<p><strong>Auslüftzeit:</strong> Lösemitteldrucke werden erst 24–72 Stunden nach dem Druck laminiert, damit das Lösemittel entweichen kann. Bei verkürzter Produktionszeit ist das nicht immer möglich; es kann später zu Blasen kommen. Für Fahrzeugverklebungen mit Laminat empfehlen wir, die Produktionszeit nicht zu verkürzen.</p>'
            . '<p><em>Musterprodukt für Tests – Preise außer der Standardfolie sind Testwerte.</em></p>';
        $descriptionEn = '<p>Self-adhesive white film with digital print for indoor and outdoor use, on roll, cut through or contour cut. Sizes wider than the film are printed in overlapping panels.</p>'
            . '<p><strong>Outgassing:</strong> solvent prints are laminated 24–72 hours after printing. A shorter production time may cause bubbles later.</p>'
            . '<p><em>Sample product for testing – prices except the standard film are test values.</em></p>';
        $this->upsert('product', [[
            'id' => FolieMusterCatalog::PRODUCT_ID,
            'productNumber' => FolieMusterCatalog::PRODUCT_NUMBER,
            'active' => true,
            'stock' => 999999,
            'maxPurchase' => 999999,
            'taxId' => $taxId,
            'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => round(15.70 * 1.19, 2), 'net' => 15.70, 'linked' => true]],
            'translations' => [
                'de-DE' => ['name' => 'Weiße Folie mit Druck (Muster)', 'description' => $descriptionDe],
                'en-GB' => ['name' => 'White film with print (sample)', 'description' => $descriptionEn],
            ],
            'categories' => array_map(static fn (string $id) => ['id' => $id], $categories),
            'visibilities' => array_map(static fn (string $id) => [
                'id' => FolieMusterCatalog::id('visibility.' . $id),
                'salesChannelId' => $id,
                'visibility' => 30,
            ], $salesChannels),
        ]], $context);
    }

    /** @param list<array<string, mixed>> $payload */
    private function upsert(string $entity, array $payload, Context $context): void
    {
        $this->registry->getRepository($entity)->upsert($payload, $context);
    }
}
