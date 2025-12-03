<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Ast;

use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Exception\ParseException;
use PhpParser\Node;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use SplFileInfo;
use Throwable;

/**
 * PHP file parser implementation using nikic/php-parser.
 */
final class PhpFileParser implements FileParserInterface
{
    private readonly Parser $parser;

    public function __construct(?Parser $parser = null)
    {
        $this->parser = $parser ?? (new ParserFactory())->createForNewestSupportedVersion();
    }

    /**
     * @throws ParseException
     *
     * @return Node[]
     */
    public function parse(SplFileInfo $file): array
    {
        $filePath = $file->getPathname();

        if (!$file->isFile()) {
            throw new ParseException($filePath, 'File does not exist or is not a regular file');
        }

        if (!$file->isReadable()) {
            throw new ParseException($filePath, 'File is not readable');
        }

        $content = @file_get_contents($filePath);
        if ($content === false) {
            throw new ParseException($filePath, 'Failed to read file contents');
        }

        try {
            $ast = $this->parser->parse($content);
        } catch (Throwable $e) {
            throw new ParseException($filePath, $e->getMessage(), $e);
        }

        if ($ast === null) {
            throw new ParseException($filePath, 'Parser returned null (syntax error)');
        }

        return $ast;
    }
}
