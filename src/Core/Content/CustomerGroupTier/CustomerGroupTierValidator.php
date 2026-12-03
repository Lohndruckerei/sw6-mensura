<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\CustomerGroupTier;

use Lohndruckerei\Mensura\Service\Calculation\Tiers;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Gruppenstaffel beim Schreiben prüfen: genau eine Ebene (Material oder Kalkulation), VK je Einheit nur am Material,
 * Staffel nur als VK-Seite (`{"basis": …, "steps": […]}`) – ein `purchase`-Schlüssel wird abgelehnt (keine EK hier).
 */
class CustomerGroupTierValidator implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommands() as $command) {
            if ($command->getEntityName() !== CustomerGroupTierDefinition::ENTITY_NAME) {
                continue;
            }
            if (!$command instanceof InsertCommand && !$command instanceof UpdateCommand) {
                continue;
            }
            $payload = $command->getPayload();
            $messages = [];
            if ($command instanceof InsertCommand) {
                $material = ($payload['material_id'] ?? null) !== null;
                $calculation = ($payload['calculation_id'] ?? null) !== null;
                if ($material === $calculation) {
                    $messages['/materialId'] = 'Gruppenstaffel braucht genau eine Ebene: Material oder Kalkulation.';
                }
                if ($calculation && ($payload['price_sale'] ?? null) !== null) {
                    $messages['/priceSale'] = 'VK je Einheit gibt es nur an der Gruppenstaffel eines Materials.';
                }
            } elseif (($payload['material_id'] ?? null) !== null && ($payload['calculation_id'] ?? null) !== null) {
                $messages['/materialId'] = 'Gruppenstaffel braucht genau eine Ebene: Material oder Kalkulation.';
            }
            if (\array_key_exists('tiers', $payload) && $payload['tiers'] !== null) {
                $error = Tiers::saleSideError(\is_string($payload['tiers']) ? json_decode($payload['tiers'], true) : $payload['tiers']);
                if ($error !== null) {
                    $messages['/tiers'] = $error;
                }
            }
            if ($messages === []) {
                continue;
            }
            $violations = new ConstraintViolationList();
            foreach ($messages as $path => $message) {
                $violations->add(new ConstraintViolation($message, $message, [], null, $path, null));
            }
            $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
        }
    }
}
