<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Aggregator;

use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Metric\AggregatedMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\SymbolPath;

final class MetricAggregator
{
    /**
     * Aggregates metrics by namespace and stores results in the repository.
     */
    public function aggregate(InMemoryMetricRepository $repository): void
    {
        $namespaces = $repository->getNamespaces();

        foreach ($namespaces as $namespace) {
            $aggregated = $this->aggregateNamespace($namespace, $repository);
            $repository->setAggregated(SymbolPath::forNamespace($namespace), $aggregated);
        }

        // Aggregate project-level metrics
        $projectMetrics = $this->aggregateProject($repository);
        $repository->setAggregated(SymbolPath::forNamespace(''), $projectMetrics);
    }

    private function aggregateNamespace(string $namespace, InMemoryMetricRepository $repository): AggregatedMetrics
    {
        $classCount = 0;
        $methodCount = 0;
        $totalLoc = 0;
        $ccnSum = 0.0;
        $maxCcn = 0;
        $firstFile = '';

        foreach ($repository->forNamespace($namespace) as $symbolInfo) {
            $path = $symbolInfo->symbolPath;

            if ($firstFile === '') {
                $firstFile = $symbolInfo->file;
            }

            // Count classes
            if ($path->type !== null && $path->member === null) {
                $classCount++;
                $metrics = $repository->get($path);
                if ($metrics instanceof MetricBag) {
                    $loc = $metrics->get('loc');
                    if ($loc !== null) {
                        $totalLoc += (int) $loc;
                    }
                }
            }

            // Count methods and their CCN
            if ($path->type !== null && $path->member !== null) {
                $methodCount++;
                $metrics = $repository->get($path);
                if ($metrics instanceof MetricBag) {
                    $ccn = $metrics->get('ccn');
                    if ($ccn !== null) {
                        $ccnSum += $ccn;
                        $maxCcn = max($maxCcn, (int) $ccn);
                    }
                }
            }
        }

        return new AggregatedMetrics(
            namespace: $namespace,
            classCount: $classCount,
            methodCount: $methodCount,
            totalLoc: $totalLoc,
            avgCyclomaticComplexity: $methodCount > 0 ? $ccnSum / $methodCount : 0.0,
            maxCyclomaticComplexity: $maxCcn,
            avgLoc: $classCount > 0 ? $totalLoc / $classCount : 0.0,
            firstFile: $firstFile,
        );
    }

    private function aggregateProject(InMemoryMetricRepository $repository): AggregatedMetrics
    {
        $classCount = 0;
        $methodCount = 0;
        $totalLoc = 0;
        $ccnSum = 0.0;
        $maxCcn = 0;
        $firstFile = '';

        foreach ($repository->all(SymbolType::Class_) as $symbolInfo) {
            if ($firstFile === '') {
                $firstFile = $symbolInfo->file;
            }

            $classCount++;
            $metrics = $repository->get($symbolInfo->symbolPath);
            if ($metrics instanceof MetricBag) {
                $loc = $metrics->get('loc');
                if ($loc !== null) {
                    $totalLoc += (int) $loc;
                }
            }
        }

        foreach ($repository->all(SymbolType::Method) as $symbolInfo) {
            $methodCount++;
            $metrics = $repository->get($symbolInfo->symbolPath);
            if ($metrics instanceof MetricBag) {
                $ccn = $metrics->get('ccn');
                if ($ccn !== null) {
                    $ccnSum += $ccn;
                    $maxCcn = max($maxCcn, (int) $ccn);
                }
            }
        }

        return new AggregatedMetrics(
            namespace: 'project',
            classCount: $classCount,
            methodCount: $methodCount,
            totalLoc: $totalLoc,
            avgCyclomaticComplexity: $methodCount > 0 ? $ccnSum / $methodCount : 0.0,
            maxCyclomaticComplexity: $maxCcn,
            avgLoc: $classCount > 0 ? $totalLoc / $classCount : 0.0,
            firstFile: $firstFile,
        );
    }
}
