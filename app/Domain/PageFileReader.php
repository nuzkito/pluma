<?php

namespace App\Domain;

use Closure;
use InvalidArgumentException;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use TypeError;

/**
 * Builds pages from their files, skipping the ones whose metadata is missing or invalid.
 */
class PageFileReader
{
    private const array REQUIRED_METADATA = ['title', 'path', 'created_at'];

    public function __construct(private SkippedPages $skippedPages = new SkippedPages) {}

    /**
     * @template TPage
     *
     * @param  Closure(FrontMatterDocument): TPage  $buildPage
     * @return TPage|null
     */
    public function read(string $filePath, string $contents, Closure $buildPage): mixed
    {
        try {
            $document = FrontMatterDocument::parse($contents);
            $missing = array_filter(self::REQUIRED_METADATA, fn (string $key) => ! isset($document->metadata[$key]));

            if ($missing === []) {
                return $buildPage($document);
            }

            $reason = 'Missing metadata: '.implode(', ', $missing).'.';
        } catch (InvalidFrontMatterException $exception) {
            $reason = 'Invalid metadata: '.($exception->getPrevious() ?? $exception)->getMessage();
        } catch (InvalidArgumentException $exception) {
            $reason = 'Invalid metadata: '.$exception->getMessage();
        } catch (TypeError) {
            $reason = 'Invalid metadata: a value has the wrong type.';
        }

        $this->skippedPages->add($filePath, $reason);

        return null;
    }
}
