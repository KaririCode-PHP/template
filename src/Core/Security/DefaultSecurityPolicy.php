<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Contract\SecurityPolicy;
use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\ValueObject\CompilationResult;

/**
 * Conservative allow-list policy for untrusted templates.
 *
 * Tags:      control flow, set, blocks, macros, components and directives;
 *            NOT extends/include/import (no access to other templates).
 * Filters:   pure formatting filters; NOT raw (would bypass escaping).
 * Functions: pure helpers; NOT dump (exposes internal state).
 * Methods:   none — templates read data, they do not call into objects.
 *
 * Constructor arguments replace the defaults, e.g. to allow `raw` for a
 * trusted editor role: `new DefaultSecurityPolicy(allowedFilters: [...DefaultSecurityPolicy::FILTERS, 'raw'])`.
 *
 * Preconditions: allow-lists name tags, filters, functions and methods exactly as the
 * compiler records them.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; enforce() throws SecurityException on the first violation.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Extension\CoreExtension;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 * use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
 * use KaririCode\Template\Exception\SecurityException;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $extensions = new ExtensionRegistry();
 * $extensions->register(new CoreExtension());
 * $compiled = (new TemplateCompiler(extensions: $extensions))
 *     ->compile(TemplateSource::fromString('bio', '{{ bio|raw }}'));
 *
 * (new DefaultSecurityPolicy(allowedFilters: ['raw']))->enforce($compiled);
 * try {
 *     (new DefaultSecurityPolicy())->enforce($compiled);
 * } catch (SecurityException) {
 *     $refused = true;
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — default adapter behind the SecurityPolicy port.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): deny by default; every rejection is a coded SecurityException.
 *
 * References: SPEC-001 §8.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html#allow-list-vs-block-list
 *
 * @api
 */
final class DefaultSecurityPolicy implements SecurityPolicy
{
    public const array TAGS = [
        'if', 'for', 'set', 'spaceless', 'block', 'macro', 'component', 'slot', 't:if', 't:foreach', 't:class',
    ];

    public const array FILTERS = [
        'upper', 'lower', 'title', 'capitalize', 'trim', 'ucfirst', 'lcfirst', 'nl2br', 'striptags', 'truncate',
        'replace', 'e', 'escape', 'url_encode', 'kebab', 'snake', 'camel', 'pascal', 'number_format', 'abs', 'round',
        'date', 'length', 'first', 'last', 'keys', 'values', 'sort', 'rsort', 'unique', 'reverse', 'merge', 'join',
        'split', 'slice', 'batch', 'chunk', 'default', 'json', 'markdown',
    ];

    public const array FUNCTIONS = ['date', 'range', 'random', 'max', 'min', 'cycle', 'attribute'];

    /**
     * @param list<string> $allowedTags
     * @param list<string> $allowedFilters
     * @param list<string> $allowedFunctions
     * @param list<string> $allowedMethods
     */
    public function __construct(
        public readonly array $allowedTags = self::TAGS,
        public readonly array $allowedFilters = self::FILTERS,
        public readonly array $allowedFunctions = self::FUNCTIONS,
        public readonly array $allowedMethods = [],
    ) {}

    #[\Override]
    public function enforce(CompilationResult $compiled): void
    {
        foreach ($compiled->usedTags as $tag) {
            in_array($tag, $this->allowedTags, true) || throw SecurityException::disallowedTag($tag);
        }

        foreach ($compiled->usedFilters as $filter) {
            in_array($filter, $this->allowedFilters, true) || throw SecurityException::disallowedFilter($filter);
        }

        foreach ($compiled->usedFunctions as $function) {
            in_array($function, $this->allowedFunctions, true) || throw SecurityException::disallowedFunction($function);
        }

        foreach ($compiled->usedMethods as $method) {
            in_array($method, $this->allowedMethods, true) || throw SecurityException::disallowedMethod($method);
        }
    }
}
