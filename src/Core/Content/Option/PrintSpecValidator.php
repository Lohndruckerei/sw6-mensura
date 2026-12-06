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
            $checks = [
                ['print_sides', '/printSides', 'Seiten', PrintSpec::isSides(...), PrintSpec::SIDES],
                ['print_white', '/printWhite', 'Weißdruck', PrintSpec::isWhite(...), PrintSpec::WHITE],
                ['print_white_order', '/printWhiteOrder', 'Weiß-Reihenfolge', PrintSpec::isWhiteOrder(...), PrintSpec::WHITE_ORDER],
            ];
            foreach ($checks as [$column, $path, $label, $isValid, $allowed]) {
                if (!\array_key_exists($column, $payload) || $payload[$column] === null || $isValid($payload[$column])) {
                    continue;
                }
                $message = \sprintf('Ungültige Angabe „%s“ für %s. Erlaubt: %s oder leer.', (string) $payload[$column], $label, implode(', ', $allowed));
                $violations->add(new ConstraintViolation($message, $message, [], null, $path, $payload[$column]));
            }
            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }
}
