<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * Transforms a TemplateSource into executable PHP via a multi-stage pipeline.
 *
 * Pipeline (built on KaririCode\Parser infrastructure):
 *   TemplateLexer → TemplateParser → AST → Optimizer(s) → CodeGenerator → CompilationResult
 *
 * The compiled PHP code is a pure function of the source — no hidden mutable state.
 *
 * Preconditions: compile() is deterministic for a source and the dependencies it reads.
 *
 * Side effects: implementations may read dependencies through a Loader.
 *
 * Example:
 *
 *     $compiled = $compiler->compile(TemplateSource::fromString('page', '{{ title }}'));
 *
 * ARFA 1.3 P1: Immutable State Transformation — TemplateSource in, new CompilationResult out.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
interface Compiler
{
    /**
     * Compile and return an immutable CompilationResult.
     * Throws CompilationException (or subtype) on any syntactic/semantic error.
     */
    public function compile(TemplateSource $source): CompilationResult;

    /** Returns true when all registered CodeGenerators support the given format key. */
    public function supportsFormat(FormatType $format): bool;
}
