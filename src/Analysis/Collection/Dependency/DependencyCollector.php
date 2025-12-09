<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Dependency;

use AiMessDetector\Core\Dependency\Dependency;
use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use SplFileInfo;

/**
 * Collects dependencies from PHP source files.
 *
 * This collector accumulates dependencies across multiple files.
 * Call reset() before starting a new analysis run.
 */
final class DependencyCollector implements DependencyCollectorInterface
{
    private DependencyVisitor $visitor;
    private NodeTraverser $traverser;

    /** @var array<Dependency> */
    private array $dependencies = [];

    public function __construct(?DependencyResolver $resolver = null)
    {
        $resolver ??= new DependencyResolver();
        $this->visitor = new DependencyVisitor($resolver);
        $this->traverser = new NodeTraverser();
        $this->traverser->addVisitor($this->visitor);
    }

    /**
     * @param Node[] $ast
     */
    public function collectFromFile(SplFileInfo $file, array $ast): void
    {
        $this->visitor->setFile($file->getPathname());
        $this->traverser->traverse($ast);

        foreach ($this->visitor->getDependencies() as $dependency) {
            $this->dependencies[] = $dependency;
        }
    }

    /**
     * @return array<Dependency>
     */
    public function getAllDependencies(): array
    {
        return $this->dependencies;
    }

    public function reset(): void
    {
        $this->dependencies = [];
    }
}
