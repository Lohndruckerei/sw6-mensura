<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Shipping;

use Lohndruckerei\Mensura\Service\Calculation\ShippingClass;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Versandklasse beim Schreiben prüfen (Kalkulation, Material, Optionswert): nur Werte aus ShippingClass::CLASSES
 * oder leer. Die Leser (Vectura) behandeln unbekannte Werte zwar wie „nicht gepflegt“, gespeichert wird so etwas nicht.
 */
class ShippingClassValidator implements EventSubscriberInterface
{
    private const ENTITIES = ['ld_mensura_calculation', 'ld_mensura_material', 'ld_mensura_option_value'];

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
            $value = $command->getPayload()['shipping_class'] ?? null;
            if ($value === null || ShippingClass::isValid($value)) {
                continue;
            }
            $message = \sprintf('Ungültige Versandklasse „%s“. Erlaubt: %s.', (string) $value, implode(', ', ShippingClass::CLASSES));
            $violations = new ConstraintViolationList([
                new ConstraintViolation($message, $message, [], null, '/shippingClass', $value),
            ]);
            $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
        }
    }
}
