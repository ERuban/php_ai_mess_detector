<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

use RuntimeException;

/**
 * Inter-process communication channel using temporary files.
 *
 * Used to pass data between parent and child processes in parallel collection.
 */
final class IpcChannel
{
    private function __construct(
        private readonly string $path,
    ) {}

    /**
     * Creates a new IPC channel with unique temporary file.
     */
    public static function create(): self
    {
        $path = sys_get_temp_dir() . '/aimd_' . uniqid('', true) . '.sock';

        return new self($path);
    }

    /**
     * Sends data through the channel.
     *
     * Data is serialized and written atomically with file locking.
     */
    public function send(mixed $data): void
    {
        $serialized = serialize($data);
        $result = file_put_contents($this->path, $serialized, \LOCK_EX);

        if ($result === false) {
            throw new RuntimeException("Failed to write to IPC channel: {$this->path}");
        }
    }

    /**
     * Receives data from the channel.
     *
     * @throws RuntimeException if file cannot be read
     */
    public function receive(): mixed
    {
        if (!file_exists($this->path)) {
            throw new RuntimeException("IPC channel file does not exist: {$this->path}");
        }

        $serialized = file_get_contents($this->path);

        if ($serialized === false) {
            throw new RuntimeException("Failed to read from IPC channel: {$this->path}");
        }

        return unserialize($serialized);
    }

    /**
     * Sends an error message through the channel.
     */
    public function sendError(string $message): void
    {
        $this->send(['__error__' => $message]);
    }

    /**
     * Receives an error message from the channel.
     *
     * Returns null if no error was sent.
     */
    public function receiveError(): ?string
    {
        $data = $this->receive();

        if (\is_array($data) && isset($data['__error__']) && \is_string($data['__error__'])) {
            return $data['__error__'];
        }

        return null;
    }

    /**
     * Closes and cleans up the channel.
     *
     * Removes the temporary file from filesystem.
     */
    public function close(): void
    {
        if (file_exists($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * Returns the channel's file path (for debugging).
     */
    public function getPath(): string
    {
        return $this->path;
    }
}
