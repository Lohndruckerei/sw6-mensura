<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Controller\StoreApi;

use Lohndruckerei\Mensura\Event\LineItemReplacedEvent;
use Lohndruckerei\Mensura\Service\Calculation\Alternatives;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\CatalogLoader;
use Lohndruckerei\Mensura\Service\Calculation\ContextFactory;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOf;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfLookup;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfResolver;
use Lohndruckerei\Mensura\Service\Storefront\ConfiguratorData;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\SalesChannel\CartResponse;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Store-API laut docs/contract/store-api.yaml. Alle Preise netto für die Kundengruppe des Kontexts,
 * berechnet ausschließlich hier (nie Preise des Frontends übernehmen). Keine Einkaufspreise.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
class MensuraStoreApiController
{
    private const ID_PATTERN = '/^[0-9a-f]{32}$/';

    public function __construct(
        private readonly CatalogLoader $loader,
        private readonly PriceEngine $engine,
        private readonly ContextFactory $contextFactory,
        private readonly CartService $cartService,
        private readonly ConfiguratorData $configuratorData,
        private readonly RepeatOfLookup $repeatOfLookup,
        private readonly Alternatives $alternatives,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    #[Route(path: '/store-api/ld-mensura/product/{productId}/configurator', name: 'store-api.ld-mensura.configurator', methods: ['GET'])]
    public function configurator(string $productId, SalesChannelContext $context): JsonResponse
    {
        if (preg_match(self::ID_PATTERN, $productId) !== 1) {
            return $this->error(400, 'request.invalid_product_id', 'productId muss eine 32-stellige Hex-ID sein');
        }
        // dieselbe Quelle wie die Produktseite (page.extensions.ldMensuraConfigurator)
        $data = $this->configuratorData->forProduct($productId, $context);
        if ($data === null) {
            return $this->error(404, 'product.not_configurable', 'Produkt hat kein Mensura-Profil');
        }

        return $this->json($data);
    }

    #[Route(path: '/store-api/ld-mensura/calculate', name: 'store-api.ld-mensura.calculate', methods: ['POST'])]
    public function calculate(Request $request, SalesChannelContext $context): JsonResponse
    {
        try {
            $body = $request->toArray();
        } catch (\Throwable) {
            $body = [];
        }

        // alternatives: Preise je Kachel (Darstellung tiles, P1 c/P2 a)
        return $this->run($request, $context, $body['matrix'] ?? false, ($body['alternatives'] ?? false) === true);
    }

    /**
     * Konfigurierte Position in den Warenkorb. Das Backend rechnet erneut (CartProcessor bei jeder Warenkorbberechnung),
     * ungültige Konfigurationen werden mit 400 und dem Berechnungsergebnis abgelehnt.
     */
    #[Route(path: '/store-api/ld-mensura/cart/add', name: 'store-api.ld-mensura.cart-add', methods: ['POST'])]
    public function cartAdd(Request $request, SalesChannelContext $context): Response
    {
        $loaded = $this->loadConfiguration($request, $context);
        if ($loaded instanceof JsonResponse) {
            return $loaded;
        }
        [$configuration, $catalog] = $loaded;
        $result = $this->engine->calculate($configuration, $catalog, $this->contextFactory->fromSalesChannelContext($context));
        if (!$result->isValid()) {
            return $this->json($result->toStoreApi(), 400);
        }

        $cart = $this->cartService->getCart($context->getToken(), $context);
        $replaceId = $this->replaceLineItemId($request);
        $existing = $replaceId !== null ? $cart->getLineItems()->get($replaceId) : null;
        if ($existing !== null && !\is_array($existing->getPayloadValue(LineItemFactory::PAYLOAD_KEY))) {
            $existing = null; // nur eigene Mensura-Positionen ersetzen
        }

        // Ersetzen unter derselben ID (Vertrag „Position ändern“): Payload anderer Plugins (z. B. ldProba) bleibt
        if ($existing !== null && $existing->getReferencedId() === $catalog->productId()) {
            $existing->removePayloadValue(LineItemFactory::PAYLOAD_KEY);
            $existing->removePayloadValue('ldDeliveryDate');
            LineItemFactory::applyResult($existing, $result, $catalog);
            $cart = $this->cartService->recalculate($cart, $context);
            $this->replaced($cart, $existing->getId(), $existing->getId(), $context);

            return $this->cartResult($cart, $existing->getId(), 'update', $existing->getId());
        }

        $lineItem = LineItemFactory::create($result, $catalog);
        $cart = $this->cartService->add($cart, $lineItem, $context);
        if ($existing === null || !$cart->getLineItems()->has($lineItem->getId())) {
            return $this->cartResult($cart, $lineItem->getId(), 'add', null);
        }

        // anderes Produkt: alte Position erst entfernen, wenn die neue sicher im Warenkorb liegt
        $cart = $this->cartService->remove($cart, $existing->getId(), $context);
        $this->replaced($cart, $lineItem->getId(), $existing->getId(), $context);

        return $this->cartResult($cart, $lineItem->getId(), 'update', $existing->getId());
    }

    /** Nach dem Speichern: `ld_mensura.line_item.replaced` (Proba prüft die Datei gegen das neue Format), nur wenn die Position noch da ist */
    private function replaced(Cart $cart, string $lineItemId, string $replacedId, SalesChannelContext $context): void
    {
        if ($cart->getLineItems()->has($lineItemId)) {
            $this->dispatcher->dispatch(new LineItemReplacedEvent($lineItemId, $replacedId, $context), LineItemReplacedEvent::NAME);
        }
    }

    /** Optionale ID der zu ersetzenden Position (32 hex); ungültig oder fehlend = normal hinzufügen. */
    private function replaceLineItemId(Request $request): ?string
    {
        try {
            $id = $request->toArray()['replaceLineItemId'] ?? null;
        } catch (\Throwable) {
            return null;
        }

        return \is_string($id) && preg_match(self::ID_PATTERN, $id) === 1 ? $id : null;
    }

    /**
     * Warenkorb wie bisher (Shopware-Standardantwort), dazu Kopfzeilen: `ld-mensura-line-item-id` (Position der
     * Konfiguration), `ld-mensura-cart-mode` (add|update), bei update `ld-mensura-replaced-line-item-id`.
     */
    private function cartResult(Cart $cart, string $lineItemId, string $mode, ?string $replacedId): CartResponse
    {
        $response = new CartResponse($cart);
        $response->headers->set('ld-mensura-line-item-id', $cart->getLineItems()->has($lineItemId) ? $lineItemId : '');
        $response->headers->set('ld-mensura-cart-mode', $mode);
        if ($replacedId !== null) {
            $response->headers->set('ld-mensura-replaced-line-item-id', $replacedId);
        }

        return $response;
    }

    /** Vorlage (z. B. vom Produktberater) prüfen: gleiche Regeln wie calculate. */
    #[Route(path: '/store-api/ld-mensura/preset/validate', name: 'store-api.ld-mensura.preset-validate', methods: ['POST'])]
    public function presetValidate(Request $request, SalesChannelContext $context): JsonResponse
    {
        return $this->run($request, $context, false);
    }

    /**
     * Frühere Mensura-Positionen des angemeldeten Kunden für „Einstellungen wie Best.-Nr. …“ (N3), neueste zuerst.
     * Mit `orderNumber` + `position` genau diese Position bzw. leer mit `reason` (Prüfung einer Eingabe von Hand).
     * Gäste und nicht angemeldete Kunden: 401. Nur Felder aus dem eingefrorenen Payload `ldMensura`, keine Preise.
     */
    #[Route(path: '/store-api/ld-mensura/repeat/positions', name: 'store-api.ld-mensura.repeat-positions', methods: ['GET'])]
    public function repeatPositions(Request $request, SalesChannelContext $context): JsonResponse
    {
        $customerId = ContextFactory::repeatOfCustomerId($context);
        if ($customerId === null) {
            return $this->error(401, 'customer.not_logged_in', 'Nur für angemeldete Kunden (keine Gäste)');
        }
        $limit = max(1, min(50, (int) $request->query->get('limit', '10')));
        $page = max(1, (int) $request->query->get('page', '1'));
        $orderNumber = $request->query->get('orderNumber');
        $position = $request->query->get('position');

        if ($orderNumber !== null || $position !== null) {
            $parsed = RepeatOf::parse(['orderNumber' => $orderNumber, 'position' => $position, 'source' => RepeatOf::SOURCE_CONFIGURATOR]);
            if ($parsed === null || !RepeatOf::searchable($parsed)) {
                return $this->error(400, 'request.invalid_repeat_filter', 'orderNumber und position (ganze Zahl ab 1) gehören zusammen');
            }
            $decision = (new RepeatOfResolver($this->repeatOfLookup, $customerId))->resolve($parsed);
            $positions = [];
            if ($decision['repeatOf'] !== null) {
                // dieselbe Zeile wie in der Liste (Datum, Produkt, Material, Format, Einstellungen)
                $positions = array_map(RepeatOf::listEntry(...), $this->repeatOfLookup->positionsOfCustomer($customerId, 1, 0, $decision['repeatOf']['lineItemId'])['rows']);
            }

            return $this->json(['apiVersion' => 1, 'total' => \count($positions), 'page' => 1, 'limit' => $limit, 'positions' => $positions]
                + ($decision['reason'] !== null ? ['reason' => $decision['reason']] : []));
        }

        $found = $this->repeatOfLookup->positionsOfCustomer($customerId, $limit, ($page - 1) * $limit);

        return $this->json([
            'apiVersion' => 1,
            'total' => $found['total'],
            'page' => $page,
            'limit' => $limit,
            'positions' => array_map(RepeatOf::listEntry(...), $found['rows']),
        ]);
    }

    private function run(Request $request, SalesChannelContext $context, mixed $matrix, bool $alternatives = false): JsonResponse
    {
        $loaded = $this->loadConfiguration($request, $context);
        if ($loaded instanceof JsonResponse) {
            return $loaded;
        }
        [$configuration, $catalog] = $loaded;
        $calculationContext = $this->contextFactory->fromSalesChannelContext($context, $catalog->productTaxId());
        $result = $this->engine->calculate($configuration, $catalog, $calculationContext, $matrix === true);
        if ($alternatives) {
            // derselbe, einmal geladene Katalog (Katalog-Cache) für alle Möglichkeiten
            $tiles = $this->alternatives->build($result, $catalog, $calculationContext);
            if ($tiles !== null) {
                $result->setAlternatives($tiles);
            }
        }

        return $this->json($result->toStoreApi());
    }

    /**
     * `configuration` aus dem Anfrage-Body lesen und den Katalog des Produkts laden.
     *
     * @return array{0: array<string, mixed>, 1: Catalog}|JsonResponse Fehlerantwort (400/404), wenn das nicht geht
     */
    private function loadConfiguration(Request $request, SalesChannelContext $context): array|JsonResponse
    {
        try {
            $configuration = $request->toArray()['configuration'] ?? null;
        } catch (\Throwable) {
            return $this->error(400, 'request.invalid_json', 'Anfrage ist kein gültiges JSON');
        }
        if (!\is_array($configuration) || !\is_string($configuration['productId'] ?? null) || preg_match(self::ID_PATTERN, $configuration['productId']) !== 1) {
            return $this->error(400, 'request.invalid_configuration', 'configuration.productId fehlt oder ist ungültig');
        }
        $catalog = $this->loader->loadForSalesChannel($configuration['productId'], $context);
        if ($catalog === null) {
            return $this->error(404, 'product.not_configurable', 'Produkt hat kein Mensura-Profil');
        }

        return [$configuration, $catalog];
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
        $response->setData($data);

        return $response;
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return $this->json(['errors' => [['status' => (string) $status, 'code' => $code, 'detail' => $message]]], $status);
    }
}
