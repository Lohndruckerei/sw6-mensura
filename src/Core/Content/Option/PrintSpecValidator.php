<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Option;

use Lohndruckerei\Mensura\Service\Calculation\PrintSpec;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Druckangaben des Optionswerts (M25-1) beim Schreiben prüfen: Seiten 1 oder 2, Weißdruck none|partial|full,
 * Weiß-Reihenfolge under|over|only, jeweils oder leer (PrintSpec).
 */
class PrintSpecValidator implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommands() as $command) {
            if ($command->getEntityName() !== OptionValueDefinition::ENTITY_NAME) {
                continue;
            }
            if (!$command instanceof InsertCommand && !$command instanceof UpdateCommand) {
                continue;
            }
            $payload = $command->getPayload();
            $violations = new ConstraintViolationList();
            foreach (PrintSpec::FIELDS as $column => [$field]) {
                $message = \array_key_exists($column, $payload) ? PrintSpec::violation($column, $payload[$column]) : null;
                if ($message !== null) {
                    $violations->add(new ConstraintViolation($message, $message, [], null, '/' . $field, $payload[$column]));
                }
            }
            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }
}
