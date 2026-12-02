<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Offer;

use Dompdf\Dompdf;
use Dompdf\Options;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Mensura\Service\Calculation\Messages;
use Shopware\Core\Checkout\Document\Service\DocumentConfigLoader;
use Shopware\Core\Framework\Context;
use Twig\Environment;

/**
 * PDF eines Angebots (docs/contract/README.md „Angebot als PDF“): Inhalt aus OfferBuilder, Kopf und Fuß aus den
 * Shopware-Dokumenteinstellungen der Rechnung (Firma, Anschrift, Logo, Bank, Steuernummer), Sprache des Angebots.
 * Kein Preis je Stück, keine Teilungsskizze. Bilder nur eingebettet (dompdf lädt nichts aus dem Netz).
 */
class OfferPdfRenderer
{
    public const TEMPLATE = '@LdMensura/documents/ld-mensura-offer.html.twig';
    public const DOCUMENT_TYPE = 'invoice';

    public function __construct(
        private readonly Environment $twig,
        private readonly DocumentConfigLoader $documentConfigLoader,
        private readonly FilesystemOperator $publicFilesystem,
    ) {
    }

    /** @param array<string, mixed> $offer */
    public function render(array $offer, string $salesChannelId, Context $context): string
    {
        $config = $this->documentConfigLoader->load(self::DOCUMENT_TYPE, $salesChannelId, $context);

        $html = $this->twig->render(self::TEMPLATE, [
            'view' => self::view($offer),
            'company' => $config->jsonSerialize(),
            'logo' => $this->logo($config->getLogo()?->getPath(), $config->getLogo()?->getMimeType()),
        ]);

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Dateiname in der Sprache des Angebots, z. B. „Angebot-AN-10000.pdf“. */
    public static function filename(array $offer): string
    {
        $number = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $offer['number']);

        return self::messages($offer)->text('offer.filename', ['number' => (string) $number]);
    }

    /**
     * Fertig formatierte Texte für die Vorlage (die Vorlage selbst rechnet und übersetzt nichts).
     *
     * @param array<string, mixed> $offer
     *
     * @return array<string, mixed>
     */
    public static function view(array $offer): array
    {
        $m = self::messages($offer);
        $money = static fn (float $amount): string => $offer['currency'] === 'EUR'
            ? $m->money($amount)
            : $m->number($amount, 2) . ' ' . $offer['currency'];
        $date = static fn (?string $ymd): string => $ymd === null ? '' : $m->date(new \DateTimeImmutable($ymd));

        $positions = [];
        foreach ($offer['positions'] as $position) {
            $format = $m->number($position['format']['width']) . ' × ' . $m->number($position['format']['height']) . ' mm';
            if ($position['format']['name'] !== null) {
                $format = $position['format']['name'] . ' (' . $format . ')';
            }
            $rows = [
                [$m->text('offer.material'), $position['material']['name']],
                [$m->text('offer.format'), $format],
                [$m->text('offer.quantity'), $position['motifs'] > 1
                    ? $m->text('offer.quantity_motifs', ['motifs' => $position['motifs'], 'perMotif' => $position['perMotif'], 'quantity' => $position['quantity']])
                    : $m->number($position['quantity']) . ' ' . $m->text('unit.piece')],
                [$m->text('offer.area'), $m->number($position['area'], 2) . ' m²'],
            ];
            foreach ($position['options'] as $option) {
                $rows[] = [$option['groupName'], $option['valueName']];
            }
            $delivery = $position['delivery']['name'];
            if ($position['delivery']['date'] !== null) {
                $delivery .= ', ' . $m->text('offer.delivery_date', ['date' => $date($position['delivery']['date'])]);
            }
            $rows[] = [$m->text('offer.delivery'), $delivery];
            foreach ($position['notes'] as $note) {
                $rows[] = [$note['label'], $note['text']];
            }
            $positions[] = [
                'position' => $position['position'],
                'title' => $position['product']['name'],
                'productNumber' => $position['product']['productNumber'],
                'rows' => $rows,
                'total' => $money((float) $position['total']),
            ];
        }

        return [
            'lang' => substr((string) $offer['language'], 0, 2),
            'title' => $m->text('offer.title'),
            'meta' => array_values(array_filter([
                [$m->text('offer.number'), $offer['number']],
                [$m->text('offer.date'), $date($offer['date'])],
                [$m->text('offer.valid_until'), $date($offer['validUntil'])],
                $offer['customer'] !== null ? [$m->text('offer.customer_number'), $offer['customer']['customerNumber']] : null,
            ])),
            'customer' => $offer['customer'],
            'head' => [$m->text('offer.position'), $m->text('offer.description'), $m->text('offer.total')],
            'positions' => $positions,
            'totals' => array_merge(
                [[$m->text('offer.sum_net'), $money((float) $offer['totals']['net'])]],
                array_map(static fn (array $tax) => [$m->text('offer.tax', ['rate' => $m->plain((float) $tax['rate'])]), $money((float) $tax['amount'])], $offer['totals']['taxes']),
                [[$m->text('offer.sum_gross'), $money((float) $offer['totals']['gross'])]],
            ),
            'notices' => array_column($offer['notices'], 'message'),
        ];
    }

    /** Logo als data-URI (dompdf ohne Netzzugriff), sonst null. */
    private function logo(?string $path, ?string $mimeType): ?string
    {
        if ($path === null || $path === '' || !\in_array($mimeType, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            return null;
        }
        try {
            return 'data:' . $mimeType . ';base64,' . base64_encode($this->publicFilesystem->read($path));
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $offer */
    private static function messages(array $offer): Messages
    {
        return new Messages(str_starts_with(strtolower((string) $offer['language']), 'en') ? 'en' : 'de');
    }
}
