<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Controller\Admin;

use Lohndruckerei\Mensura\Service\PurchasePrice\PurchasePriceRun;
use Lohndruckerei\Mensura\Service\Security\PurchaseFieldGuard;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API EK-Abgleich (umg-30-5 Punkt 5, INTEGRATION.md Abschnitt 10), nur mit Recht `ld_mensura.purchase`:
 * - GET /api/_action/ld-mensura/purchase-price-runs?limit=12  – letzte Läufe (Zeit, Lieferant, Quelle, Zahlen)
 * - GET /api/_action/ld-mensura/purchase-price-runs/{id}      – Bericht eines Laufs (je Material Abweichungen)
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class MensuraPurchasePriceAdminController
{
    public function __construct(private readonly PurchasePriceRun $run)
    {
    }

    #[Route(
        path: '/api/_action/ld-mensura/purchase-price-runs',
        name: 'api.action.ld-mensura.purchase-price-runs',
        defaults: ['_acl' => [PurchaseFieldGuard::PRIVILEGE]],
        methods: ['GET'],
    )]
    public function runs(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->run->runs((int) $request->query->get('limit', 12))]);
    }

    #[Route(
        path: '/api/_action/ld-mensura/purchase-price-runs/{runId}',
        name: 'api.action.ld-mensura.purchase-price-run',
        defaults: ['_acl' => [PurchaseFieldGuard::PRIVILEGE]],
        methods: ['GET'],
    )]
    public function report(string $runId): JsonResponse
    {
        $report = $this->run->report($runId);

        return $report === null ? new JsonResponse(['errors' => [['detail' => 'Lauf nicht gefunden']]], 404) : new JsonResponse(['data' => $report]);
    }
}
