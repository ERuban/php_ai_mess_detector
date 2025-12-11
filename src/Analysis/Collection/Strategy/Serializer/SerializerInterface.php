<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy\Serializer;

/**
 * Интерфейс для сериализации данных при межпроцессном взаимодействии.
 *
 * Используется в параллельных стратегиях для преобразования данных
 * в строковое представление и обратно.
 */
interface SerializerInterface
{
    /**
     * Проверяет, доступен ли сериализатор в текущем окружении.
     *
     * Например, для IgbinarySerializer проверяет наличие ext-igbinary.
     */
    public function isAvailable(): bool;

    /**
     * Возвращает приоритет сериализатора.
     *
     * Больший приоритет означает лучшую производительность.
     * Используется для автоматического выбора оптимального сериализатора.
     *
     * @return int Приоритет (0 = низкий, 100+ = высокий)
     */
    public function getPriority(): int;

    /**
     * Сериализует данные в строку.
     *
     * @param mixed $data Данные для сериализации
     *
     * @return string Сериализованное представление
     */
    public function serialize(mixed $data): string;

    /**
     * Десериализует строку обратно в данные.
     *
     * @param string $data Сериализованная строка
     *
     * @return mixed Восстановленные данные
     */
    public function unserialize(string $data): mixed;
}
