<?php

declare(strict_types=1);

namespace Shopware\Core\Checkout\Cart\Error;

/*
 * Nachbildung von Shopwares Cart-Error für Unit-Tests ohne Shopware: wie das Original abstrakt und von \Exception
 * abgeleitet (darum zählen die Eigenschaften code, message, file, line der Elternklasse mit).
 */
if (!class_exists(Error::class)) {
    abstract class Error extends \Exception implements \JsonSerializable
    {
        final public const LEVEL_NOTICE = 0;
        final public const LEVEL_WARNING = 10;
        final public const LEVEL_ERROR = 20;

        abstract public function getId(): string;

        abstract public function getMessageKey(): string;

        abstract public function getLevel(): int;

        abstract public function blockOrder(): bool;

        /** @return array<string, mixed> */
        abstract public function getParameters(): array;

        public function jsonSerialize(): array
        {
            return get_object_vars($this);
        }
    }
}
