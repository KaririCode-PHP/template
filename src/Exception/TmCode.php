<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/template: block 7000–7099 of the ecosystem
 * registry under the prefix TM, so a log line that starts with `[TM_7012]`
 * names this package and one failure.
 *
 * Error code ranges:
 *   7001-7009  Loading & configuration (not found, invalid name, unsupported format)
 *   7010-7019  Compilation (tokenization, syntax, inheritance, unknown names)
 *   7020-7029  Rendering (execution, context validation, include depth)
 *   7030-7039  Security (sandbox policy)
 *   7040-7049  Extensions (filters, functions)
 *   7050-7059  Components
 *   7060-7069  Cache and compiled files
 *   7070-7079  Output escaping (positions no escaper makes safe, found at compile time)
 *   7000, 7080-7099  reserved
 *
 * Preconditions: a code is stable API (registry rule 4): a case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Exception\TemplateNotFoundException;
 * use KaririCode\Template\Exception\TmCode;
 *
 * $code = TmCode::from(7001);
 *
 * assert($code === TmCode::TemplateNotFound);
 * assert(TmCode::prefix() === 'TM');
 * assert(str_starts_with(TemplateNotFoundException::forName('refund')->getMessage(), '[TM_7001]'));
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — stable, machine-readable codes.
 *
 * Spec V4.3.3 §8.4 (Exception Families): codes from the registry block of kariricode/exception (ADR-011).
 *
 * References: ADR-011; SPEC-001 §6.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum TmCode: int implements ErrorCode
{
    case TemplateNotFound = 7001;
    case InvalidTemplateName = 7002;
    case UnsupportedFormat = 7003;
    case UnclosedDelimiter = 7010;
    case MalformedTag = 7011;
    case UnexpectedTag = 7012;
    case UnclosedBlock = 7013;
    case InvalidExpression = 7014;
    case InheritanceRequiresLoader = 7015;
    case CircularInheritance = 7016;
    case UnknownFilter = 7017;
    case UnknownFunction = 7018;
    case ImportFailed = 7019;
    case RenderFailed = 7020;
    case ContextValidationFailed = 7021;
    case IncludeDepthExceeded = 7022;
    case IncludeUnavailable = 7023;
    case PolicyViolation = 7030;
    case DisallowedFunction = 7031;
    case DisallowedFilter = 7032;
    case DisallowedTag = 7033;
    case DisallowedMethod = 7034;
    case ExtensionAlreadyRegistered = 7040;
    case FilterNotFound = 7041;
    case FunctionNotFound = 7042;
    case InvalidAstProcessor = 7043;
    case InvalidIntegration = 7044;
    case ComponentNotFound = 7050;
    case InvalidComponentProps = 7051;
    case ComponentAlreadyRegistered = 7052;
    case CacheWriteFailed = 7060;
    case CompiledFileRefused = 7061;
    case UnsafeOutputPosition = 7070;
    case MarkupOutsideText = 7071;

    #[\Override]
    public static function prefix(): string
    {
        return 'TM';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(7000, 7099);
    }
}
