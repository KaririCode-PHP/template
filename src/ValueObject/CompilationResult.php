<?php

declare(strict_types=1);

namespace KaririCode\Template\ValueObject;

use KaririCode\Template\Enum\FormatType;

/**
 * Immutable output of a compilation.
 *
 * Carries the generated PHP, the source hash, the format, and metadata:
 * referenced templates (`dependencies`), the cache keys of templates merged
 * at compile time (`dependencyHashes`, used by CacheStrategy::Smart), and
 * the tags, functions, filters and methods the template uses (evaluated by
 * the sandbox SecurityPolicy before execution).
 *
 * Preconditions: built by TemplateCompiler::compile().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $source = TemplateSource::fromString('cart', '{% for item in items %}{{ item|upper }}{% endfor %}');
 * $compiled = (new TemplateCompiler())->compile($source);
 *
 * assert($compiled->usedTags === ['for']);
 * assert($compiled->usedFilters === ['upper']);
 * assert($compiled->templateName === 'cart');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — a compiled template never changes.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-004): TemplateCompiler stamps `compiledAt`
 * when it builds the result.
 *
 * References: ADR-007; SPEC-001 §3.
 *
 * @see \KaririCode\Template\Contract\SecurityPolicy
 *
 * @api
 */
final readonly class CompilationResult
{
    /**
     * @param list<string>          $dependencies
     * @param list<string>          $usedTags
     * @param list<string>          $usedFunctions
     * @param list<string>          $usedFilters
     * @param list<string>          $usedMethods
     * @param array<string, string> $dependencyHashes template name → TemplateSource::$cacheKey
     */
    public function __construct(
        public string $compiledCode,
        public string $sourceHash,
        public FormatType $format,
        public array $dependencies = [],
        public array $usedTags = [],
        public array $usedFunctions = [],
        public float $compiledAt = 0.0,
        public array $usedFilters = [],
        public array $usedMethods = [],
        public array $dependencyHashes = [],
        public string $templateName = '<template>',
    ) {}
}
