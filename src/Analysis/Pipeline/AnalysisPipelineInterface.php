<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Pipeline;

use AiMessDetector\Analysis\AnalyzerInterface;

/**
 * Main entry point for code analysis.
 *
 * Coordinates the analysis pipeline:
 * 1. Discovery - Find PHP files to analyze
 * 2. Collection - Parse files and collect metrics (parallel or sequential)
 * 3. Build dependency graph
 * 4. Aggregation - Aggregate metrics at class/namespace/project level
 * 5. Global collectors - Compute cross-file metrics (coupling, distance, etc.)
 * 6. Rule execution - Run rules against collected metrics
 * 7. Return analysis result
 *
 * Extends AnalyzerInterface for backward compatibility with existing code.
 */
interface AnalysisPipelineInterface extends AnalyzerInterface {}
