<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Extension;

use KaririCode\Template\Contract\Extension;
use KaririCode\Template\Core\Renderer\TraversedItems;
use KaririCode\Template\Core\Security\EscaperService;
use KaririCode\Template\Core\Security\JsonLiteral;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\ValueObject\SafeString;
use League\CommonMark\CommonMarkConverter;

/**
 * Built-in filters, functions and globals.
 *
 * Filters ({{ value|filter }}):
 *   String   upper lower title capitalize trim ucfirst lcfirst nl2br striptags
 *            truncate replace e escape raw url_encode
 *   Naming   kebab snake camel pascal
 *   Number   number_format abs round
 *   Date     date
 *   Array    length first last keys values sort rsort unique reverse merge
 *            join split slice batch chunk
 *   Misc     default json markdown
 *
 * Translation filters (`trans`, `pluralize`) belong to the i18n component:
 * register them at the composition root with Engine::addFilter()
 *
 * Functions: date range random max min cycle attribute dump
 *
 * Every filter tolerates null (a missing variable renders as an empty
 * string instead of throwing TypeError) and is multibyte-safe. Filters that
 * produce markup (raw, e/escape, nl2br, markdown) and the dump() function
 * return SafeString, so auto-escaping never double-encodes their output.
 *
 * Preconditions: registered by TemplateEngine by default.
 *
 * Thread-safety: immutable.
 *
 * Side effects: filters are pure, except that random() reads the CSPRNG and date() reads
 * the system clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Extension\CoreExtension;
 *
 * $core = new CoreExtension();
 *
 * $upper = $core->filters['upper'];
 * $truncate = $core->filters['truncate'];
 *
 * assert($upper('ação') === 'AÇÃO');
 * assert(str_starts_with($truncate('Wireless keyboard', 8), 'Wireless'));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — filters are format-independent values.
 *
 * Spec V4.3.3 §28 #11 (Immutability by Default): pure closures, no shared mutable state.
 *
 * References: SPEC-001 §4.
 *
 * @see https://twig.symfony.com/doc/3.x/filters/index.html
 *
 * @api
 */
final class CoreExtension implements Extension
{
    public readonly string $name;

    /** @var array<string, callable> */
    public readonly array $filters;

    /** @var array<string, callable> */
    public readonly array $functions;

    /** @var array<string, mixed> */
    public readonly array $globals;

    public function __construct(
        private readonly EscaperService $escaper = new EscaperService(),
    ) {
        $this->name      = 'core';
        $this->filters   = $this->buildFilters();
        $this->functions = self::buildFunctions();
        $this->globals   = ['_version' => '4.0.0'];
    }

    /**
     * The filters by group; each group stays within the §13 budgets.
     *
     * @return array<string, callable>
     */
    private function buildFilters(): array
    {
        return [
            ...$this->stringFilters(),
            ...self::scalarFilters(),
            ...self::accessFilters(),
            ...self::collectionFilters(),
            ...self::miscFilters(),
        ];
    }

    /** @return array<string, callable> */
    private function stringFilters(): array
    {
        $escaper = $this->escaper;

        return [
            'upper'      => static fn(mixed $v): string => mb_strtoupper(self::str($v)),
            'lower'      => static fn(mixed $v): string => mb_strtolower(self::str($v)),
            'title'      => static fn(mixed $v): string => mb_convert_case(self::str($v), MB_CASE_TITLE),
            'capitalize' => static fn(mixed $v): string => self::ucfirst(mb_strtolower(self::str($v))),
            'trim'       => static fn(mixed $v, string $chars = " \t\n\r\0\x0B"): string => trim(self::str($v), $chars),
            'ucfirst'    => static fn(mixed $v): string => self::ucfirst(self::str($v)),
            'lcfirst'    => static fn(mixed $v): string => mb_strtolower(mb_substr(self::str($v), 0, 1)) . mb_substr(self::str($v), 1),
            'striptags'  => static fn(mixed $v): string => strip_tags(self::str($v)),
            'nl2br'      => static fn(mixed $v): SafeString => new SafeString(
                nl2br(htmlspecialchars(self::str($v), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            ),
            'e'          => static fn(mixed $v, string $strategy = 'html'): SafeString => new SafeString(
                $escaper->escape($v, self::strategy($strategy)),
            ),
            'escape'     => static fn(mixed $v, string $strategy = 'html'): SafeString => new SafeString(
                $escaper->escape($v, self::strategy($strategy)),
            ),
            'raw'        => static fn(mixed $v): SafeString => new SafeString(self::str($v)),
            'url_encode' => static fn(mixed $v): string => rawurlencode(self::str($v)),
            'replace'    => static fn(mixed $v, array $pairs): string => strtr(self::str($v), self::stringMap($pairs)),
            'truncate'   => static function (mixed $v, int $length = 100, string $suffix = '…'): string {
                $string = self::str($v);

                if (mb_strlen($string) <= $length) {
                    return $string;
                }

                $cut   = mb_substr($string, 0, $length);
                $space = mb_strrpos($cut, ' ');

                return rtrim($space !== false ? mb_substr($cut, 0, $space) : $cut) . $suffix;
            },
        ];
    }

    /** @return array<string, callable> naming conventions, numbers and dates */
    private static function scalarFilters(): array
    {
        return [
            'kebab'  => static fn(mixed $v): string => self::delimit(self::str($v), '-'),
            'snake'  => static fn(mixed $v): string => self::delimit(self::str($v), '_'),
            'camel'  => static fn(mixed $v): string => lcfirst(self::studly(self::str($v))),
            'pascal' => static fn(mixed $v): string => self::studly(self::str($v)),

            // ── Number ───────────────────────────────────────────────────────────
            'number_format' => static fn(mixed $v, int $decimals = 0, string $point = '.', string $thousands = ','): string
                => number_format(self::num($v), $decimals, $point, $thousands),
            'abs'           => static fn(mixed $v): int|float => abs(is_int($v) ? $v : self::num($v)),
            'round'         => static fn(mixed $v, int $precision = 0): float => round(self::num($v), $precision),

            // ── Date ─────────────────────────────────────────────────────────────
            'date' => static function (mixed $v, string $format = 'Y-m-d'): string {
                if ($v === null || $v === '') {
                    return '';
                }

                if ($v instanceof \DateTimeInterface) {
                    return $v->format($format);
                }

                return is_int($v) ? date($format, $v) : (new \DateTimeImmutable(self::str($v)))->format($format);
            },
        ];
    }

    /** @return array<string, callable> size and element access on strings and arrays */
    private static function accessFilters(): array
    {
        return [
            'length'  => static fn(mixed $v): int => match (true) {
                is_string($v)    => mb_strlen($v),
                is_countable($v) => count($v),
                $v === null      => 0,
                default          => mb_strlen(self::str($v)),
            },
            'first'   => static fn(mixed $v): mixed => is_string($v) ? mb_substr($v, 0, 1) : self::first($v),
            'last'    => static fn(mixed $v): mixed => is_string($v) ? mb_substr($v, -1) : (($items = self::arr($v)) === [] ? null : $items[array_key_last($items)]),
            'keys'    => static fn(mixed $v): array => array_keys(self::arr($v)),
            'values'  => static fn(mixed $v): array => array_values(self::arr($v)),
        ];
    }

    /** @return array<string, callable> */
    private static function collectionFilters(): array
    {
        return [
            'sort'    => static function (mixed $v): array {
                $items = self::arr($v);
                sort($items);

                return $items;
            },
            'rsort'   => static function (mixed $v): array {
                $items = self::arr($v);
                rsort($items);

                return $items;
            },
            'unique'  => static fn(mixed $v): array => array_values(array_unique(self::arr($v), SORT_REGULAR)),
            'reverse' => static fn(mixed $v): array|string => is_string($v)
                ? implode('', array_reverse(mb_str_split($v)))
                : array_reverse(self::arr($v), true),
            'merge'   => static fn(mixed $a, mixed $b): array => array_merge(self::arr($a), self::arr($b)),
            'join'    => static fn(mixed $v, string $glue = ''): string => implode($glue, array_map(self::str(...), self::arr($v))),
            'split'   => static fn(mixed $v, string $delimiter = ','): array
                => $delimiter === '' ? mb_str_split(self::str($v)) : explode($delimiter, self::str($v)),
            'slice'   => static fn(mixed $v, int $start, ?int $length = null): array|string => is_string($v)
                ? mb_substr($v, $start, $length)
                : array_slice(self::arr($v), $start, $length),
            'batch'   => static fn(mixed $v, int $size): array => array_chunk(self::arr($v), max(1, $size)),
            'chunk'   => static fn(mixed $v, int $size): array => array_chunk(self::arr($v), max(1, $size), true),
        ];
    }

    /** @return array<string, callable> */
    private static function miscFilters(): array
    {
        return [
            'default' => static fn(mixed $v, mixed $default = ''): mixed => $v === null || $v === '' || $v === [] ? $default : $v,
            'json'    => static fn(mixed $v, bool $pretty = false): string => JsonLiteral::of(
                $v,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | ($pretty ? JSON_PRETTY_PRINT : 0),
            ),
            'markdown'  => static fn(mixed $v): SafeString => new SafeString(self::markdown(self::str($v))),
        ];
    }

    /** @return array<string, callable> */
    private static function buildFunctions(): array
    {
        return [
            'date'      => static fn(string $format = 'Y-m-d H:i:s'): string => (new \DateTimeImmutable())->format($format),
            'range'     => static fn(int|float|string $start, int|float|string $end, int|float $step = 1): array => range($start, $end, $step),
            'random'    => static fn(int $min = 0, int $max = PHP_INT_MAX): int => random_int($min, $max),
            'max'       => static fn(mixed ...$values): mixed => ($list = self::spread($values)) === [] ? null : max($list),
            'min'       => static fn(mixed ...$values): mixed => ($list = self::spread($values)) === [] ? null : min($list),
            // The remainder of a negative number is negative in PHP; -1 is the last value.
            'cycle'     => static fn(mixed $values, int $position): mixed => ($list = array_values(self::arr($values))) === []
                ? null
                : $list[($position % count($list) + count($list)) % count($list)],
            'attribute' => static fn(mixed $subject, string|int $key): mixed => match (true) {
                is_array($subject) || $subject instanceof \ArrayAccess => $subject[$key] ?? null,
                is_object($subject)                                    => $subject->{$key} ?? null,
                default                                                => null,
            },
            'dump'      => static fn(mixed ...$values): SafeString => new SafeString(implode('', array_map(
                static fn(mixed $value): string => '<pre class="kariricode-dump">'
                    . htmlspecialchars(var_export($value, true), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>',
                $values,
            ))),
        ];
    }


    // ── Helpers ──────────────────────────────────────────────────────────

    private static function str(mixed $value): string
    {
        return match (true) {
            $value === null                                  => '',
            is_bool($value)                                  => $value ? '1' : '',
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            is_array($value)                                 => implode(', ', array_map(self::str(...), $value)),
            default                                          => '',
        };
    }

    /** The first item, or null. A generator is read no further, so a loop after it still gets every item. */
    private static function first(mixed $value): mixed
    {
        while ($value instanceof \IteratorAggregate) {
            $value = $value->getIterator();
        }

        if (!$value instanceof \Iterator) {
            $items = self::arr($value);

            return $items === [] ? null : $items[array_key_first($items)];
        }

        $value->rewind();

        return $value->valid() ? $value->current() : null;
    }

    /** @return array<array-key, mixed> */
    private static function arr(mixed $value): array
    {
        return match (true) {
            is_array($value)                => $value,
            $value instanceof \Traversable => TraversedItems::of($value)->asArray(),
            $value === null                 => [],
            default                         => [$value],
        };
    }

    /**
     * max()/min() accept either a single collection or several values; an
     * empty input yields null instead of PHP's ValueError.
     *
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private static function spread(array $values): array
    {
        $values = array_values($values);

        return count($values) === 1 ? self::arr($values[0]) : $values;
    }

    private static function ucfirst(string $value): string
    {
        return mb_strtoupper(mb_substr($value, 0, 1)) . mb_substr($value, 1);
    }

    private static function studly(string $value): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+|(?<=\p{Ll})(?=\p{Lu})/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : $words;

        return implode('', array_map(static fn(string $word): string => self::ucfirst(mb_strtolower($word)), $words));
    }

    private static function delimit(string $value, string $delimiter): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+|(?<=\p{Ll})(?=\p{Lu})/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : $words;

        return mb_strtolower(implode($delimiter, $words));
    }

    private static function strategy(string $name): EscapeStrategy
    {
        return match (strtolower($name)) {
            'html_attr' => EscapeStrategy::HtmlAttr,
            'js'        => EscapeStrategy::Js,
            'css'       => EscapeStrategy::Css,
            'url'       => EscapeStrategy::Url,
            default     => EscapeStrategy::Html,
        };
    }

    private static function markdown(string $source): string
    {
        if (class_exists(CommonMarkConverter::class)) {
            return (new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]))->convert($source)->getContent();
        }

        return nl2br(htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * @param array<mixed> $pairs
     *
     * @return array<string, string>
     */
    private static function stringMap(array $pairs): array
    {
        $map = [];

        foreach (array_keys($pairs) as $search) {
            $map[(string) $search] = self::str($pairs[$search]);
        }

        return $map;
    }

}
