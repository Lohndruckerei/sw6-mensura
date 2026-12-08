<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Option;

use Lohndruckerei\Mensura\Service\Calculation\OptionInput;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Farbfeld und freie Eingabe des Optionswerts (Vertrag swatches/input) beim Schreiben prüfen: Farbe #rrggbb,
 * `input` nur {required, maxLength 1–200, pattern}, Muster nur aus der sicheren Teilmenge (OptionInput::patternViolation,
 * kein ReDoS). So kommt ein ungültiges Muster weder über die Administration noch über die API in den Katalog.
 */
class OptionInputValidator implements EventSubscriberInterface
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
            if (\array_key_exists('color', $payload) && ($message = OptionInput::colorViolation($payload['color'])) !== null) {
                $violations->add(new ConstraintViolation($message, $message, [], null, '/color', $payload['color']));
            }
            if (\array_key_exists('input', $payload)) {
                $raw = $payload['input'];
                $input = \is_string($raw) ? json_decode($raw, true) : $raw;
                $message = \is_string($raw) && $input === null && strtolower(trim($raw)) !== 'null'
                    ? 'Eingabe: kein gültiges JSON'
                    : OptionInput::settingsViolation($input);
                if ($message !== null) {
                    $violations->add(new ConstraintViolation($message, $message, [], null, '/input', $raw));
                }
            }
            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }
}
