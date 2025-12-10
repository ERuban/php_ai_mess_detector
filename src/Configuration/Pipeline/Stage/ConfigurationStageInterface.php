<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration\Pipeline\Stage;

use AiMessDetector\Configuration\Pipeline\ConfigurationContext;
use AiMessDetector\Configuration\Pipeline\ConfigurationLayer;

interface ConfigurationStageInterface
{
    /**
     * Приоритет этапа. Больше = выполняется позже = выше приоритет.
     */
    public function priority(): int;

    /**
     * Уникальное имя этапа (для диагностики и плагинов).
     */
    public function name(): string;

    /**
     * Применяет этап к контексту.
     *
     * @return ConfigurationLayer|null null если этап не применим
     */
    public function apply(ConfigurationContext $context): ?ConfigurationLayer;
}
