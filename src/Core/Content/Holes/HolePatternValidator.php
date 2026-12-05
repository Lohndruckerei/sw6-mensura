<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Holes;

use Lohndruckerei\Mensura\Service\Calculation\Holes;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Bohrungen (I8) beim Schreiben prüfen: Bohrbild des Optionswerts nur aus Holes::PATTERNS oder leer,
 * feste Anzahl je Stück nicht negativ.
 */
class HolePatternValidator implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommands() as $command) {
            if ($command->getEntityName() !== 'ld_mensura_option_value') {
                continue;
            }
            if (!$command instanceof InsertCommand && !$command instanceof UpdateCommand) {
                continue;
            }
            $payload = $command->getPayload();
            $violations = new ConstraintViolationList();
            if (\array_key_exists('hole_pattern', $payload) && $payload['hole_pattern'] !== null && !Holes::isPattern($payload['hole_pattern'])) {
                $message = \sprintf('Ungültiges Bohrbild „%s“. Erlaubt: %s.', (string) $payload['hole_pattern'], implode(', ', Holes::PATTERNS));
                $violations->add(new ConstraintViolation($message, $message, [], null, '/holePattern', $payload['hole_pattern']));
            }
            if (\array_key_exists('hole_count', $payload) && $payload['hole_count'] !== null && (int) $payload['hole_count'] < 0) {
                $message = 'Anzahl der Bohrungen je Stück darf nicht negativ sein.';
                $violations->add(new ConstraintViolation($message, $message, [], null, '/holeCount', $payload['hole_count']));
            }
            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }
}
