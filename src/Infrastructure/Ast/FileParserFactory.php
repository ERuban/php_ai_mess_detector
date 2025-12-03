<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Ast;

use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Infrastructure\Cache\CacheInterface;
use AiMessDetector\Infrastructure\Cache\CacheKeyGenerator;

/**
 * Factory for creating file parsers based on configuration.
 */
final class FileParserFactory
{
    public function __construct(
        private readonly PhpFileParser $parser,
        private readonly CacheInterface $cache,
        private readonly CacheKeyGenerator $keyGenerator,
        private readonly AnalysisConfiguration $config,
    ) {}

    /**
     * Create the appropriate file parser based on configuration.
     */
    public function create(): FileParserInterface
    {
        if ($this->config->cacheEnabled) {
            return new CachedFileParser(
                $this->parser,
                $this->cache,
                $this->keyGenerator,
            );
        }

        return $this->parser;
    }
}
