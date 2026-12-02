<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use Lohndruckerei\Mensura\Service\Integration\MaterialSuppliers;
use PHPUnit\Framework\TestCase;

/**
 * Andockung an den LieferLotse (INTEGRATION.md 3): Lieferant und Materialcodes aus `MaterialSupplierProvider`,
 * eigene Felder als Rückfall. Der Provider wird durch ein einfaches Objekt mit `forMaterials()` ersetzt.
 */
final class MaterialSuppliersTest extends TestCase
{
    private const A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccccccccccccccccccc';

    public function testWithoutLieferLotseOwnFieldsStay(): void
    {
        $material = ['supplierId' => self::A, 'supplierCodes' => [['supplierId' => self::A, 'code' => '29']]];
        $merged = MaterialSuppliers::merge($material, null);

        self::assertSame(self::A, $merged['supplierId']);
        self::assertSame($material['supplierCodes'], $merged['supplierCodes']);
        self::assertSame('mensura', $merged['supplierSource']);
        self::assertNull(MaterialSuppliers::merge(['supplierId' => null], null)['supplierSource']);

        $service = new MaterialSuppliers(null);
        self::assertFalse($service->isAvailable());
        self::assertSame([self::A => $merged], $service->apply([self::A => $material]));
    }

    public function testDefaultSupplierAndCodesFromLieferLotseOwnCodesFillGaps(): void
    {
        $material = [
            'supplierId' => self::A,
            'supplierCodes' => [['supplierId' => self::A, 'code' => 'alt'], ['supplierId' => strtoupper(self::C), 'code' => '77']],
        ];
        $merged = MaterialSuppliers::merge($material, $this->entry(self::B, [
            ['id' => self::B, 'code' => '29.1'],
            ['id' => self::A, 'code' => 'neu'],
            ['id' => self::C, 'code' => null], // Zuordnung ohne Code: eigener Code bleibt
        ]));

        self::assertSame(self::B, $merged['supplierId']);
        self::assertSame('lieferlotse', $merged['supplierSource']);
        self::assertSame([
            ['supplierId' => self::B, 'code' => '29.1'],
            ['supplierId' => self::A, 'code' => 'neu'],
            ['supplierId' => self::C, 'code' => '77'],
        ], $merged['supplierCodes']);
    }

    public function testNoDefaultInLieferLotseKeepsOwnSupplier(): void
    {
        $merged = MaterialSuppliers::merge(['supplierId' => self::A, 'supplierCodes' => null], $this->entry(null, [['id' => self::B, 'code' => '5']]));

        self::assertSame(self::A, $merged['supplierId']);
        self::assertSame('mensura', $merged['supplierSource']);
        self::assertSame([['supplierId' => self::B, 'code' => '5']], $merged['supplierCodes']);
    }

    public function testCodeForOneSupplierAndBrokenProviderFallsBack(): void
    {
        $service = new MaterialSuppliers($this->provider([self::A => $this->entry(self::B, [['id' => self::B, 'code' => '29.1']])]));
        $own = [['supplierId' => self::C, 'code' => '77']];

        self::assertTrue($service->isAvailable());
        self::assertSame('29.1', $service->code(strtoupper(self::A), self::B, $own));
        self::assertSame('77', $service->code(self::A, self::C, $own));
        self::assertNull($service->code(self::A, self::A, $own));

        $broken = new MaterialSuppliers(new class {
            /** @param list<string> $ids */
            public function forMaterials(array $ids): array
            {
                throw new \RuntimeException('Tabelle fehlt');
            }
        });
        self::assertSame('77', $broken->code(self::A, self::C, $own));
    }

    public function testSnapshotUsesLieferLotseSupplierAndMaterialCode(): void
    {
        $data = DemoCatalog::catalog();
        $alu = DemoCatalog::MATERIAL_ALU;
        $calculationId = (string) array_key_first(array_filter($data['calculations'], static fn (array $c) => \in_array($alu, $c['materialIds'] ?? [], true)));
        $data['calculations'][$calculationId]['supplierCodes'] = [['supplierId' => self::B, 'code' => '124']];
        $data['materials'][$alu]['supplierCodes'] = [['supplierId' => self::B, 'code' => 'eigen']];

        $service = new MaterialSuppliers($this->provider([$alu => $this->entry(self::B, [['id' => self::B, 'code' => '29.1']])]));
        $data['materials'] = $service->apply($data['materials']);

        $snapshot = (new PriceEngine())->calculate([
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => $alu,
            'format' => ['width' => 600, 'height' => 400],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => [],
            'deliveryValue' => 'standard',
        ], new Catalog($data), ContractTest::context())->toSnapshot();

        self::assertSame(self::B, $snapshot['supplierId']);
        self::assertSame('lieferlotse', $snapshot['supplierSource']);
        self::assertStringStartsWith('124-29.1', (string) $snapshot['supplierProductNumber']);
        self::assertSame($snapshot['supplierProductNumber'], $snapshot['supplierProductNumbers'][self::B]);
    }

    /**
     * @param list<array<string, mixed>> $suppliers
     *
     * @return array<string, mixed>
     */
    private function entry(?string $default, array $suppliers): array
    {
        return ['materialId' => self::A, 'defaultSupplierId' => $default, 'suppliers' => $suppliers];
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function provider(array $rows): object
    {
        return new class($rows) {
            /** @param array<string, array<string, mixed>> $rows */
            public function __construct(private readonly array $rows)
            {
            }

            /** @param list<string> $ids */
            public function forMaterials(array $ids): array
            {
                return array_intersect_key($this->rows, array_flip($ids));
            }
        };
    }
}
