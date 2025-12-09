<?php

declare(strict_types=1);

namespace AiMessDetector\Baseline;

/**
 * Represents a single violation entry in baseline.
 */
final readonly class BaselineEntry
{
    public function __construct(
        public string $rule,
        public string $hash,
        public int $line,
        public string $symbol,
    ) {}

    /**
     * Creates entry from array representation (for deserialization).
     *
     * @param array{rule: string, hash: string, line: int, symbol: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            rule: $data['rule'],
            hash: $data['hash'],
            line: $data['line'],
            symbol: $data['symbol'],
        );
    }

    /**
     * Converts entry to array representation (for serialization).
     *
     * @return array{rule: string, hash: string, line: int, symbol: string}
     */
    public function toArray(): array
    {
        return [
            'rule' => $this->rule,
            'hash' => $this->hash,
            'line' => $this->line,
            'symbol' => $this->symbol,
        ];
    }
}
