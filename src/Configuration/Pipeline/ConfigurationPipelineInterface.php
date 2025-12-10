<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration\Pipeline;

use AiMessDetector\Configuration\Pipeline\Stage\ConfigurationStageInterface;

interface ConfigurationPipelineInterface
{
    /**
     * Резолвит полную конфигурацию через все этапы.
     */
    public function resolve(ConfigurationContext $context): ResolvedConfiguration;

    /**
     * Добавляет этап в pipeline (для плагинов).
     */
    public function addStage(ConfigurationStageInterface $stage): void;

    /**
     * Возвращает все зарегистрированные этапы (отсортированные по приоритету).
     *
     * @return list<ConfigurationStageInterface>
     */
    public function stages(): array;
}
