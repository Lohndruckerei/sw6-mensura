<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Controller\Admin;

use Lohndruckerei\Mensura\Core\Content\Material\MaterialEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\ContainsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lesedienste für andere Plugins (INTEGRATION.md Abschnitt 12, E-4c, Benutzer 22.12.2026): Fremde Plugins lesen
 * Mensura-Daten nur hier, nie aus den Tabellen oder Entitäten. Antwort mit `schema`, Felder werden nur ergänzt.
 *
 * - POST /api/_action/ld-mensura/read/materials – Materialien (ID, technischer Name, Name, aktiv), ohne Preise
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class MensuraReadApiController
{
    public const MATERIALS_SCHEMA = 1;
    public const MAX_LIMIT = 500;

    public function __construct(private readonly EntityRepository $materialRepository)
    {
    }

    #[Route(
        path: '/api/_action/ld-mensura/read/materials',
        name: 'api.action.ld-mensura.read.materials',
        methods: ['POST'],
        defaults: ['_acl' => ['ld_mensura_material:read']],
    )]
    public function materials(Request $request, Context $context): JsonResponse
    {
        $ids = $request->request->all()['ids'] ?? null;
        $term = trim((string) $request->request->get('term', ''));
        $limit = max(1, min(self::MAX_LIMIT, (int) $request->request->get('limit', self::MAX_LIMIT)));

        if ($ids !== null && (!\is_array($ids) || array_filter($ids, static fn ($id) => !\is_string($id) || !Uuid::isValid($id)) !== [])) {
            return new JsonResponse(['errors' => [['code' => 'LD_MENSURA__INVALID_IDS', 'detail' => 'ids must be a list of UUIDs']]], 400);
        }

        $criteria = new Criteria($ids === null ? null : array_values(array_unique(array_map('strtolower', $ids))));
        $criteria->setLimit($limit);
        $criteria->addSorting(new FieldSorting('name'), new FieldSorting('technicalName'));
        if ($term !== '') {
            $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
                new ContainsFilter('name', $term),
                new ContainsFilter('technicalName', $term),
            ]));
        }

        $materials = [];
        /** @var MaterialEntity $material */
        foreach ($this->materialRepository->search($criteria, $context)->getEntities() as $material) {
            $materials[] = [
                'id' => $material->getId(),
                'key' => $material->getTechnicalName(),
                'name' => $material->getTranslation('name') ?? $material->getName(),
                'active' => $material->isActive(),
            ];
        }

        return new JsonResponse(['schema' => self::MATERIALS_SCHEMA, 'materials' => $materials]);
    }
}
