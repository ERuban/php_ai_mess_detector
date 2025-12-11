<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy\Serializer;

/**
 * Стандартный PHP сериализатор.
 *
 * Использует встроенные функции serialize()/unserialize().
 * Всегда доступен, но медленнее альтернатив (например, igbinary).
 */
final class PhpSerializer implements SerializerInterface
{
    /**
     * PHP serialize/unserialize всегда доступны.
     */
    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Низкий приоритет — используется как fallback.
     */
    public function getPriority(): int
    {
        return 0;
    }

    /**
     *
     */
    public function serialize(mixed $data): string
    {
        return serialize($data);
    }

    /**
     *
     */
    public function unserialize(string $data): mixed
    {
        return unserialize($data);
    }
}
