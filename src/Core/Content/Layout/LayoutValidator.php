<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Layout;

use Lohndruckerei\Mensura\Service\Calculation\Layout;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Darstellung beim Schreiben prüfen (Produktprofil, Material): nur Werte aus Layout::LAYOUTS oder leer.
 */
class LayoutValidator implements EventSubscriberInterface
{
    private const ENTITIES = ['ld_mensura_product_profile', 'ld_mensura_material'];

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommands() as $command) {
            if (!\in_array($command->getEntityName(), self::ENTITIES, true)) {
                continue;
            }
            if (!$command instanceof InsertCommand && !$command instanceof UpdateCommand) {
                continue;
            }
            $payload = $command->getPayload();
            if (!\array_key_exists('layout', $payload) || $payload['layout'] === null || Layout::isValid($payload['layout'])) {
                continue;
            }
            $message = \sprintf('Ungültige Darstellung „%s“. Erlaubt: %s.', (string) $payload['layout'], implode(', ', Layout::LAYOUTS));
            $violations = new ConstraintViolationList([
                new ConstraintViolation($message, $message, [], null, '/layout', $payload['layout']),
            ]);
            $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
        }
    }
}
