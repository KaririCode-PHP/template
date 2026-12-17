<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Core\Loader\ArrayLoader;
use PHPUnit\Framework\TestCase;

abstract class EngineTestCase extends TestCase
{
    /** @param array<string, string> $templates */
    protected function engine(
        array $templates,
        FormatType $format = FormatType::Html,
        EngineOptions $options = new EngineOptions(),
    ): TemplateEngine {
        return new TemplateEngine(new ArrayLoader($templates, $format), $options);
    }

    /**
     * @param array<string, mixed>  $context
     * @param array<string, string> $partials
     */
    protected function render(string $source, array $context = [], array $partials = [], FormatType $format = FormatType::Html): string
    {
        return $this->engine(['main' => $source, ...$partials], $format)->render('main', $context)->output;
    }
}
