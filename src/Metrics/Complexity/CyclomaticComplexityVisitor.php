<?php

declare(strict_types=1);

namespace AiMessDetector\Metrics\Complexity;

use AiMessDetector\Core\Metric\MethodWithMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Metrics\ResettableVisitorInterface;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeVisitorAbstract;

/**
 * Visitor for calculating Cyclomatic Complexity (CC/CCN).
 *
 * CC = 1 + number of decision points
 *
 * Decision points:
 * - if, elseif, while, do-while, for, foreach: +1
 * - case (in switch): +1
 * - catch: +1
 * - && (BooleanAnd), and (LogicalAnd): +1
 * - || (BooleanOr), or (LogicalOr): +1
 * - ?: (ternary): +1
 * - ?? (null coalescing): +1
 * - ?-> (nullsafe): +1
 */
final class CyclomaticComplexityVisitor extends NodeVisitorAbstract implements ResettableVisitorInterface
{
    /** @var array<string, int> Method/function FQN => complexity */
    private array $complexities = [];

    /** @var array<string, array{namespace: ?string, class: ?string, method: string, line: int}> FQN => method info */
    private array $methodInfos = [];

    /** @var list<array{fqn: string, depth: int}> Stack of nested methods/functions */
    private array $methodStack = [];

    private ?string $currentNamespace = null;
    private ?string $currentClass = null;
    private int $closureCounter = 0;

    public function reset(): void
    {
        $this->complexities = [];
        $this->methodInfos = [];
        $this->methodStack = [];
        $this->currentNamespace = null;
        $this->currentClass = null;
        $this->closureCounter = 0;
    }

    /**
     * @return array<string, int>
     */
    public function getComplexities(): array
    {
        return $this->complexities;
    }

    /**
     * Returns structured method metrics for each analyzed method.
     *
     * @return list<MethodWithMetrics>
     */
    public function getMethodsWithMetrics(): array
    {
        $result = [];

        foreach ($this->methodInfos as $fqn => $info) {
            $metrics = new MetricBag();
            $metrics->set('ccn', $this->complexities[$fqn] ?? 1);

            $result[] = new MethodWithMetrics(
                namespace: $info['namespace'],
                class: $info['class'],
                method: $info['method'],
                line: $info['line'],
                metrics: $metrics,
            );
        }

        return $result;
    }

    public function enterNode(Node $node): ?int
    {
        // Track namespace
        if ($node instanceof Node\Stmt\Namespace_) {
            $this->currentNamespace = $node->name?->toString() ?? '';
        }

        // Track class (skip anonymous classes)
        if ($node instanceof Node\Stmt\Class_ && $node->name !== null) {
            $this->currentClass = $node->name->toString();
        }

        if ($node instanceof Node\Stmt\Interface_ && $node->name !== null) {
            $this->currentClass = $node->name->toString();
        }

        if ($node instanceof Node\Stmt\Trait_ && $node->name !== null) {
            $this->currentClass = $node->name->toString();
        }

        if ($node instanceof Node\Stmt\Enum_ && $node->name !== null) {
            $this->currentClass = $node->name->toString();
        }

        // Start of a method
        if ($node instanceof ClassMethod) {
            $fqn = $this->buildMethodFqn($node->name->toString());
            $this->startMethod($fqn, $node->name->toString(), $node->getStartLine());

            return null;
        }

        // Start of a function
        if ($node instanceof Function_) {
            $fqn = $this->buildFunctionFqn($node->name->toString());
            $this->startMethod($fqn, $node->name->toString(), $node->getStartLine());

            return null;
        }

        // Start of a closure
        if ($node instanceof Closure) {
            ++$this->closureCounter;
            $fqn = $this->buildClosureFqn();
            $closureName = '{closure#' . $this->closureCounter . '}';
            $this->startMethod($fqn, $closureName, $node->getStartLine());

            return null;
        }

        // Count decision points
        $this->countDecisionPoint($node);

        return null;
    }

    public function leaveNode(Node $node): ?int
    {
        // End of method
        if ($node instanceof ClassMethod || $node instanceof Function_ || $node instanceof Closure) {
            $this->endMethod();

            return null;
        }

        // Exit class scope
        if ($node instanceof Node\Stmt\Class_ && $node->name !== null) {
            $this->currentClass = null;
        }

        if ($node instanceof Node\Stmt\Interface_) {
            $this->currentClass = null;
        }

        if ($node instanceof Node\Stmt\Trait_) {
            $this->currentClass = null;
        }

        if ($node instanceof Node\Stmt\Enum_) {
            $this->currentClass = null;
        }

        // Exit namespace scope
        if ($node instanceof Node\Stmt\Namespace_) {
            $this->currentNamespace = null;
        }

        return null;
    }

    private function startMethod(string $fqn, string $methodName, int $line): void
    {
        $this->methodStack[] = ['fqn' => $fqn, 'depth' => \count($this->methodStack)];
        // Initialize with base complexity of 1
        $this->complexities[$fqn] = 1;
        // Store method info for later retrieval
        $this->methodInfos[$fqn] = [
            'namespace' => $this->currentNamespace,
            'class' => $this->currentClass,
            'method' => $methodName,
            'line' => $line,
        ];
    }

    private function endMethod(): void
    {
        array_pop($this->methodStack);
    }

    private function countDecisionPoint(Node $node): void
    {
        if ($this->methodStack === []) {
            return;
        }

        $increment = 0;

        // Control flow statements
        if (
            $node instanceof If_
            || $node instanceof ElseIf_
            || $node instanceof While_
            || $node instanceof Do_
            || $node instanceof For_
            || $node instanceof Foreach_
        ) {
            $increment = 1;
        }

        // Case in switch (default doesn't add complexity)
        if ($node instanceof Case_ && $node->cond !== null) {
            $increment = 1;
        }

        // Catch blocks
        if ($node instanceof Catch_) {
            $increment = 1;
        }

        // Boolean operators
        if (
            $node instanceof BooleanAnd
            || $node instanceof LogicalAnd
            || $node instanceof BooleanOr
            || $node instanceof LogicalOr
        ) {
            $increment = 1;
        }

        // Ternary operator
        if ($node instanceof Ternary) {
            $increment = 1;
        }

        // Null coalescing operator
        if ($node instanceof Coalesce) {
            $increment = 1;
        }

        // Nullsafe operators
        if ($node instanceof NullsafeMethodCall || $node instanceof NullsafePropertyFetch) {
            $increment = 1;
        }

        if ($increment > 0) {
            // Add to the innermost method on the stack
            $currentMethod = $this->methodStack[array_key_last($this->methodStack)];
            $this->complexities[$currentMethod['fqn']] += $increment;
        }
    }

    private function buildMethodFqn(string $methodName): string
    {
        $parts = [];

        if ($this->currentNamespace !== null && $this->currentNamespace !== '') {
            $parts[] = $this->currentNamespace;
        }

        if ($this->currentClass !== null) {
            if ($parts !== []) {
                $parts[] = '\\';
            }
            $parts[] = $this->currentClass;
        }

        $parts[] = '::';
        $parts[] = $methodName;

        return implode('', $parts);
    }

    private function buildFunctionFqn(string $functionName): string
    {
        if ($this->currentNamespace !== null && $this->currentNamespace !== '') {
            return $this->currentNamespace . '\\' . $functionName;
        }

        return $functionName;
    }

    private function buildClosureFqn(): string
    {
        $parts = [];

        if ($this->currentNamespace !== null && $this->currentNamespace !== '') {
            $parts[] = $this->currentNamespace;
        }

        if ($this->currentClass !== null) {
            if ($parts !== []) {
                $parts[] = '\\';
            }
            $parts[] = $this->currentClass;
        }

        $parts[] = '::';
        $parts[] = '{closure#' . $this->closureCounter . '}';

        return implode('', $parts);
    }
}
