<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy\Serializer;

use RuntimeException;

/**
 * Выбирает оптимальный доступный сериализатор по приоритету.
 *
 * Автоматически выбирает лучший сериализатор из доступных:
 * 1. IgbinarySerializer (приоритет 100) — если ext-igbinary установлен
 * 2. PhpSerializer (приоритет 0) — всегда доступен как fallback
 */
final class SerializerSelector
{
    /**
     * @param list<SerializerInterface> $serializers Доступные сериализаторы
     */
    public function __construct(
        private readonly array $serializers,
    ) {}

    /**
     * Выбирает лучший доступный сериализатор.
     *
     * Сортирует сериализаторы по приоритету (от большего к меньшему)
     * и возвращает первый доступный.
     *
     * @throws RuntimeException Если ни один сериализатор не доступен (не должно случиться)
     */
    public function select(): SerializerInterface
    {
        $available = array_filter(
            $this->serializers,
            static fn(SerializerInterface $serializer): bool => $serializer->isAvailable(),
        );

        if ($available === []) {
            throw new RuntimeException('No serializer available');
        }

        usort(
            $available,
            static fn(SerializerInterface $a, SerializerInterface $b): int =>
                $b->getPriority() <=> $a->getPriority(),
        );

        return $available[0];
    }

    /**
     * Создаёт селектор со стандартным набором сериализаторов.
     */
    public static function createDefault(): self
    {
        return new self([
            new IgbinarySerializer(),
            new PhpSerializer(),
        ]);
    }
}
