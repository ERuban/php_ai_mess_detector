<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy\Serializer;

use RuntimeException;

/**
 * Сериализатор на основе igbinary расширения.
 *
 * Igbinary обеспечивает:
 * - Более высокую производительность (2-5× быстрее serialize)
 * - Меньший размер данных (~50% от размера serialize)
 *
 * Требует установленное расширение ext-igbinary.
 */
final class IgbinarySerializer implements SerializerInterface
{
    /**
     * Проверяет наличие расширения igbinary.
     */
    public function isAvailable(): bool
    {
        return \extension_loaded('igbinary');
    }

    /**
     * Высокий приоритет — используется по умолчанию при наличии.
     */
    public function getPriority(): int
    {
        return 100;
    }

    /**
     *
     */
    public function serialize(mixed $data): string
    {
        $result = @igbinary_serialize($data);

        if ($result === null) {
            $error = error_get_last();
            throw new RuntimeException(
                \sprintf('Igbinary serialization failed: %s', $error['message'] ?? 'unknown error'),
            );
        }

        return $result;
    }

    /**
     *
     */
    public function unserialize(string $data): mixed
    {
        $result = @igbinary_unserialize($data);

        if ($result === false && $data !== 'b:0;') {
            $error = error_get_last();
            throw new RuntimeException(
                \sprintf('Igbinary unserialization failed: %s', $error['message'] ?? 'unknown error'),
            );
        }

        return $result;
    }
}
