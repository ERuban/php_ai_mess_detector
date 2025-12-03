<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Violation;

final readonly class SymbolPath
{
    private function __construct(
        public ?string $namespace,
        public ?string $type,
        public ?string $member,
        private ?string $filePath = null,
    ) {}

    public static function forMethod(string $namespace, string $class, string $method): self
    {
        return new self(
            namespace: $namespace !== '' ? $namespace : null,
            type: $class,
            member: $method,
        );
    }

    public static function forClass(string $namespace, string $class): self
    {
        return new self(
            namespace: $namespace !== '' ? $namespace : null,
            type: $class,
            member: null,
        );
    }

    public static function forNamespace(string $namespace): self
    {
        return new self(
            namespace: $namespace !== '' ? $namespace : null,
            type: null,
            member: null,
        );
    }

    public static function forFile(string $path): self
    {
        return new self(
            namespace: null,
            type: null,
            member: null,
            filePath: $path,
        );
    }

    public static function forGlobalFunction(string $namespace, string $function): self
    {
        return new self(
            namespace: $namespace !== '' ? $namespace : null,
            type: null,
            member: $function,
        );
    }

    /**
     * Returns canonical string representation for baseline.
     *
     * Examples:
     * - App\Service\UserService::calculateTotal — method
     * - App\Service\UserService — class
     * - file:src/Service/UserService.php — file
     * - App\Service — namespace
     * - App\Utils::helper — namespaced function
     * - ::globalFunction — global function (no namespace)
     */
    public function toCanonical(): string
    {
        if ($this->filePath !== null) {
            return 'file:' . $this->filePath;
        }

        // Global function (no type, has member)
        if ($this->member !== null && $this->type === null) {
            if ($this->namespace !== null) {
                return $this->namespace . '::' . $this->member;
            }

            return '::' . $this->member;
        }

        $parts = [];

        if ($this->namespace !== null) {
            $parts[] = $this->namespace;
        }

        if ($this->type !== null) {
            if ($parts !== []) {
                $parts[] = '\\';
            }
            $parts[] = $this->type;
        }

        if ($this->member !== null) {
            $parts[] = '::';
            $parts[] = $this->member;
        }

        return implode('', $parts);
    }
}
