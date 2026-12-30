<?php

namespace App\Domain;

use Carbon\Carbon;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use Stringable;
use Symfony\Component\Yaml\Yaml;

final readonly class FrontMatterDocument implements Stringable
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public array $metadata,
        public ?string $content = null,
    ) {}

    public static function parse(string $raw): self
    {
        $parsed = (new FrontMatterParser(new SymfonyYamlFrontMatterParser))->parse($raw);

        return new self($parsed->getFrontMatter() ?? [], $parsed->getContent());
    }

    public function date(string $key): ?Carbon
    {
        return isset($this->metadata[$key]) ? Carbon::parse($this->metadata[$key]) : null;
    }

    public function __toString(): string
    {
        $frontMatter = "---\n".Yaml::dump($this->metadata)."---\n";

        return $this->content === null ? $frontMatter : "{$frontMatter}\n{$this->content}";
    }
}
