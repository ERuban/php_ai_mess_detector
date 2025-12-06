<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis;

/**
 * Main entry point for code analysis.
 *
 * Coordinates the 4-phase analysis pipeline:
 * 1. Collection - Parse files and collect metrics
 * 2. Aggregation - Aggregate metrics at namespace level
 * 3. Analysis - Run rules against collected metrics
 * 4. Reporting - Return analysis result
 */
interface AnalyzerInterface
{
    /**
     * Analyzes the given paths and returns the result.
     *
     * @param string|list<string> $paths File or directory paths to analyze
     */
    public function analyze(string|array $paths): AnalysisResult;
}
