<?php

namespace App\Domain;

use Closure;
use InvalidArgumentException;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use TypeError;

/**
 * Builds pages and tags from their files, skipping the ones whose metadata is missing or invalid.
 */
class DocumentReader
{
    public function __construct(private SkippedFiles $skippedFiles = new SkippedFiles) {}

    /**
     * @template TBuilt
     *
     * @param  Closure(FrontMatterDocument): TBuilt  $build
     * @param  list<string>  $requiredMetadata
     * @return TBuilt|null
     */
    public function read(string $filePath, string $contents, Closure $build, array $requiredMetadata = []): mixed
    {
        try {
            $document = FrontMatterDocument::parse($contents);
            $missing = array_filter($requiredMetadata, fn (string $key) => ! isset($document->metadata[$key]));

            if ($missing === []) {
                return $build($document);
            }

            $reason = 'Missing metadata: '.implode(', ', $missing).'.';
        } catch (InvalidFrontMatterException $exception) {
            $reason = 'Invalid metadata: '.($exception->getPrevious() ?? $exception)->getMessage();
        } catch (InvalidArgumentException $exception) {
            $reason = 'Invalid metadata: '.$exception->getMessage();
        } catch (TypeError) {
            $reason = 'Invalid metadata: a value has the wrong type.';
        }

        $this->skippedFiles->add($filePath, $reason);

        return null;
    }
}
