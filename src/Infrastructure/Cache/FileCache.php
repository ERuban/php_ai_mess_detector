<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Cache;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * File-based cache implementation with sharding and atomic writes.
 */
final class FileCache implements CacheInterface
{
    private const EXTENSION = '.cache';

    public function __construct(
        private readonly string $directory,
    ) {}

    public function get(string $key): mixed
    {
        $path = $this->getPath($key);

        if (!is_file($path)) {
            return null;
        }

        $content = @file_get_contents($path);

        if ($content === false) {
            return null;
        }

        try {
            return $this->deserialize($content);
        } catch (Throwable) {
            // Corrupted cache entry - delete it
            @unlink($path);

            return null;
        }
    }

    /**
     * @throws CacheWriteException if write operation fails
     */
    public function set(string $key, mixed $value): void
    {
        $path = $this->getPath($key);
        $dir = \dirname($path);

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw CacheWriteException::failedToCreateDirectory($dir);
        }

        // Atomic write: write to temp file, then rename
        $tmp = $path . '.tmp.' . getmypid();

        if (@file_put_contents($tmp, $this->serialize($value)) === false) {
            throw CacheWriteException::failedToWriteFile($tmp);
        }

        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw CacheWriteException::failedToRename($tmp, $path);
        }
    }

    public function has(string $key): bool
    {
        return is_file($this->getPath($key));
    }

    public function delete(string $key): void
    {
        $path = $this->getPath($key);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function clear(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
    }

    /**
     * Get the cache directory.
     */
    public function getDirectory(): string
    {
        return $this->directory;
    }

    /**
     * Get path for a cache key with sharding.
     * Uses first 2 characters of key as subdirectory.
     */
    private function getPath(string $key): string
    {
        $shard = substr($key, 0, 2);

        return $this->directory . '/' . $shard . '/' . $key . self::EXTENSION;
    }

    private function serialize(mixed $value): string
    {
        // Use igbinary if available for better performance
        if (\function_exists('igbinary_serialize')) {
            $result = igbinary_serialize($value);

            return $result !== null ? $result : serialize($value);
        }

        return serialize($value);
    }

    private function deserialize(string $data): mixed
    {
        // Use igbinary if available
        if (\function_exists('igbinary_unserialize')) {
            $result = @igbinary_unserialize($data);

            // igbinary_unserialize returns null on failure
            // but null is also a valid cached value, so check if data could be valid null
            if ($result === null && $data !== igbinary_serialize(null)) {
                throw new RuntimeException('Failed to unserialize data with igbinary');
            }

            return $result;
        }

        // Suppress warnings and use error handler to detect failures
        $result = @unserialize($data);

        // unserialize returns false on failure, but false is also a valid value
        // Check if the data could legitimately be false
        if ($result === false && $data !== serialize(false)) {
            throw new RuntimeException('Failed to unserialize data');
        }

        return $result;
    }
}
