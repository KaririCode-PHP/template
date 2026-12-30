<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Exception;

use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\ComponentException;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\Exception\TokenizationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// ── Unit: RuleConstructorsTest ───────────────────────────────────────
// One named constructor per rule: its code, its message, its position
// and the data a handler reads (Specification 4.8.1 §8.4; ADR-012).
// ─────────────────────────────────────────────────────────────────────

#[CoversClass(CompilationException::class)]
#[CoversClass(SyntaxException::class)]
#[CoversClass(TokenizationException::class)]
#[CoversClass(ComponentException::class)]
#[CoversClass(RenderException::class)]
#[CoversClass(SecurityException::class)]
final class RuleConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): CompilationException, TmCode, string}> */
    public static function compileTimeRules(): iterable
    {
        yield 'expressionEmpty' => [static fn(): CompilationException => SyntaxException::expressionEmpty(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (empty expression) at line 3'];
        yield 'positionalAfterNamed' => [static fn(): CompilationException => SyntaxException::positionalAfterNamed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (positional argument after named argument) at line 3'];
        yield 'testUnknown' => [static fn(): CompilationException => SyntaxException::testUnknown(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unknown test) at line 3'];
        yield 'parentOutsideBlock' => [static fn(): CompilationException => SyntaxException::parentOutsideBlock(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (parent() is only valid as {{ parent() }} inside an overriding block) at line 3'];
        yield 'outputTagEmpty' => [static fn(): CompilationException => SyntaxException::outputTagEmpty(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (empty output tag) at line 3'];
        yield 'filterWithoutExpression' => [static fn(): CompilationException => SyntaxException::filterWithoutExpression(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (missing expression before filter) at line 3'];
        yield 'filterChainMalformed' => [static fn(): CompilationException => SyntaxException::filterChainMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (malformed filter chain) at line 3'];
        yield 'setWithoutVariable' => [static fn(): CompilationException => SyntaxException::setWithoutVariable(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (set expects a variable name) at line 3'];
        yield 'setMalformed' => [static fn(): CompilationException => SyntaxException::setMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (expected "=" or end of set tag) at line 3'];
        yield 'blockWithoutName' => [static fn(): CompilationException => SyntaxException::blockWithoutName(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (block expects a name) at line 3'];
        yield 'includeIgnoreMalformed' => [static fn(): CompilationException => SyntaxException::includeIgnoreMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (expected "ignore missing") at line 3'];
        yield 'macroSignatureMalformed' => [static fn(): CompilationException => SyntaxException::macroSignatureMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (macro expects name(parameters)) at line 3'];
        yield 'macroParameterInvalid' => [static fn(): CompilationException => SyntaxException::macroParameterInvalid(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (invalid macro parameter) at line 3'];
        yield 'importMalformed' => [static fn(): CompilationException => SyntaxException::importMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (expected import "template" as alias) at line 3'];
        yield 'fromImportMalformed' => [static fn(): CompilationException => SyntaxException::fromImportMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (expected from "template" import names) at line 3'];
        yield 'importedNameInvalid' => [static fn(): CompilationException => SyntaxException::importedNameInvalid(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (invalid imported macro name) at line 3'];
        yield 'spacelessWithArguments' => [static fn(): CompilationException => SyntaxException::spacelessWithArguments(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (spaceless takes no arguments) at line 3'];
        yield 'slotWithoutName' => [static fn(): CompilationException => SyntaxException::slotWithoutName(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (slot requires a name attribute) at line 3'];
        yield 'propInterpolated' => [static fn(): CompilationException => SyntaxException::propInterpolated(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (use :prop="expression" for dynamic component props) at line 3'];
        yield 'loopWithoutCollection' => [static fn(): CompilationException => SyntaxException::loopWithoutCollection(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (missing loop collection) at line 3'];
        yield 'foreachMalformed' => [static fn(): CompilationException => SyntaxException::foreachMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (expected "items as item" or "items as key => item") at line 3'];
        yield 'forInMalformed' => [static fn(): CompilationException => SyntaxException::forInMalformed(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (expected "item in items" or "key, item in items") at line 3'];
        yield 'stringLiteralRequired' => [static fn(): CompilationException => SyntaxException::stringLiteralRequired(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (a string literal is required) at line 3'];
        yield 'expressionRequired' => [static fn(): CompilationException => SyntaxException::expressionRequired(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (an expression is required) at line 3'];
        yield 'argumentEmpty' => [static fn(): CompilationException => SyntaxException::argumentEmpty(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (empty argument) at line 3'];
        yield 'expressionTooDeep' => [static fn(): CompilationException => SyntaxException::expressionTooDeep(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (more than 256 levels of operators, brackets and filters) at line 3'];
        yield 'nestingTooDeep' => [static fn(): CompilationException => SyntaxException::nestingTooDeep(node: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Nesting too deep (content inside more than 256 blocks, elements and components) at line 3'];
        yield 'numberNotOctal' => [static fn(): CompilationException => SyntaxException::numberNotOctal(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (a number that starts with 0 is octal and has no digit 8 or 9) at line 3'];
        yield 'parenthesesUnbalanced' => [static fn(): CompilationException => SyntaxException::parenthesesUnbalanced(expression: 'x', line: 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unbalanced parentheses) at line 3'];
        yield 'expressionInvalid' => [static fn(): CompilationException => SyntaxException::expressionInvalid('x', 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression at line 3'];
        yield 'tokenUnexpected' => [static fn(): CompilationException => SyntaxException::tokenUnexpected(expression: 'x', line: 3, found: TokenType::End), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unexpected end of expression) at line 3'];
        yield 'openingParenthesisMissing' => [static fn(): CompilationException => SyntaxException::openingParenthesisMissing(expression: 'x', line: 3, found: TokenType::Name), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unexpected name token expected "(") at line 3'];
        yield 'closingParenthesisMissing' => [static fn(): CompilationException => SyntaxException::closingParenthesisMissing(expression: 'x', line: 3, found: TokenType::Name), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unexpected name token expected ")") at line 3'];
        yield 'closingBracketMissing' => [static fn(): CompilationException => SyntaxException::closingBracketMissing(expression: 'x', line: 3, found: TokenType::Name), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unexpected name token expected "]") at line 3'];
        yield 'closingBraceMissing' => [static fn(): CompilationException => SyntaxException::closingBraceMissing(expression: 'x', line: 3, found: TokenType::Name), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unexpected name token expected "}") at line 3'];
        yield 'colonMissing' => [static fn(): CompilationException => SyntaxException::colonMissing(expression: 'x', line: 3, found: TokenType::Name), TmCode::InvalidExpression, '[TM_7014] Invalid expression (unexpected name token expected ":") at line 3'];
        yield 'tagUnexpected' => [static fn(): CompilationException => SyntaxException::tagUnexpected('frob', 3), TmCode::UnexpectedTag, '[TM_7012] Unexpected tag at line 3'];
        yield 'extendsNotFirst' => [static fn(): CompilationException => SyntaxException::extendsNotFirst(3), TmCode::UnexpectedTag, '[TM_7012] Unexpected tag (extends must be the first tag, used once) at line 3'];
        yield 'tagUnknown' => [static fn(): CompilationException => SyntaxException::tagUnknown('frob', 3), TmCode::UnexpectedTag, '[TM_7012] Unexpected tag (expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim) at line 3'];
        yield 'unclosedBlock' => [static fn(): CompilationException => SyntaxException::unclosedBlock('if', 3), TmCode::UnclosedBlock, '[TM_7013] Unclosed block or element at line 3'];
        yield 'unknownFilter' => [static fn(): CompilationException => SyntaxException::unknownFilter('nope', 3), TmCode::UnknownFilter, '[TM_7017] Unknown filter at line 3'];
        yield 'unknownFunction' => [static fn(): CompilationException => SyntaxException::unknownFunction('nope', 3), TmCode::UnknownFunction, '[TM_7018] Unknown function or macro at line 3'];
        yield 'unclosedDelimiter' => [static fn(): CompilationException => TokenizationException::unclosedDelimiter('{{', 3), TmCode::UnclosedDelimiter, '[TM_7010] Unclosed delimiter at line 3'];
        yield 'malformedTag' => [static fn(): CompilationException => TokenizationException::malformedTag('<x-', 3), TmCode::MalformedTag, '[TM_7011] Malformed component tag at line 3'];
        yield 'directiveTagMalformed' => [static fn(): CompilationException => TokenizationException::directiveTagMalformed('<p "', 3), TmCode::MalformedTag, '[TM_7011] Malformed tag with a directive at line 3'];
        yield 'directiveWithoutQuotes' => [static fn(): CompilationException => TokenizationException::directiveWithoutQuotes('t:if', 3), TmCode::MalformedTag, '[TM_7011] Directive without an expression in quotes at line 3'];
        yield 'nameInterrupted' => [static fn(): CompilationException => TokenizationException::nameInterrupted('<d{# a #}iv', 3), TmCode::MalformedTag, '[TM_7011] Tag name that goes on behind template syntax (write a space before the syntax, or the whole name without it) at line 3'];
        yield 'blockConditional' => [static fn(): CompilationException => SyntaxException::blockConditional('body', 3), TmCode::UnexpectedTag, '[TM_7012] Unexpected tag (a block that overrides one of the parent applies whatever stands around it; write the condition or the loop inside the block) at line 3'];
        yield 'branchesOpposed' => [static fn(): CompilationException => SyntaxException::branchesOpposed('<p>', 3), TmCode::UnclosedBlock, '[TM_7013] Unclosed block or element (one branch of a condition opens it and another one closes it) at line 3'];
        yield 'closingTagMisplaced' => [static fn(): CompilationException => SyntaxException::closingTagMisplaced('<p>', 3), TmCode::UnclosedBlock, '[TM_7013] Unclosed block or element (a browser does not end it at its closing tag: what stands in it leaves open a tag, a comment, a script, a quoted value or an element, or closes one that it has not opened) at line 3'];
        yield 'directiveUnknown' => [static fn(): CompilationException => SyntaxException::directiveUnknown('t:fi', 3), TmCode::UnexpectedTag, '[TM_7012] Unknown directive (expected t:if, t:foreach or t:class) at line 3'];
        yield 'directiveRepeated' => [static fn(): CompilationException => SyntaxException::directiveRepeated('t:if', 3), TmCode::UnexpectedTag, '[TM_7012] Directive given twice in one tag at line 3'];
        yield 'directiveMisplaced' => [static fn(): CompilationException => SyntaxException::directiveMisplaced('t:if', 3), TmCode::UnexpectedTag, '[TM_7012] Misplaced directive (t:if, t:foreach and t:class belong in the opening tag of an element) at line 3'];
        yield 'outputInJavaScriptString' => [static fn(): CompilationException => CompilationException::outputInJavaScriptString(3), TmCode::UnsafeOutputPosition, '[TM_7070] Output inside a JavaScript string (values are written as JSON literals; move the output out of it) at line 3'];
        yield 'outputInTemplateLiteral' => [static fn(): CompilationException => CompilationException::outputInTemplateLiteral(3), TmCode::UnsafeOutputPosition, '[TM_7070] Output inside a JavaScript template literal (values are written as JSON literals; move the output out of it) at line 3'];
        yield 'outputInRegularExpression' => [static fn(): CompilationException => CompilationException::outputInRegularExpression(3), TmCode::UnsafeOutputPosition, '[TM_7070] Output inside a JavaScript regular expression (values are written as JSON literals; move the output out of it) at line 3'];
        yield 'outputInSrcDoc' => [static fn(): CompilationException => CompilationException::outputInSrcDoc(3), TmCode::UnsafeOutputPosition, '[TM_7070] Output inside srcdoc, but neither in the text of its document nor in a quoted value of a plain attribute (no escaping is safe there; load the document with src, or move the output into its text) at line 3'];
        yield 'outputInReference' => [static fn(): CompilationException => CompilationException::outputInReference(3), TmCode::UnsafeOutputPosition, '[TM_7070] Output behind an unfinished character reference (a browser would read both as one character; write &amp; for the &) at line 3'];
        yield 'outputInSeveralPlaces' => [static fn(): CompilationException => CompilationException::outputInSeveralPlaces(3), TmCode::UnsafeOutputPosition, '[TM_7070] Output whose place in the markup depends on a condition or on another output (no escaping is safe at all of its places; write the output in each branch, or &lt; for a less-than sign in a text) at line 3'];
        yield 'markupInTooManyPlaces' => [static fn(): CompilationException => CompilationException::markupInTooManyPlaces(3), TmCode::UnsafeOutputPosition, '[TM_7070] Conditions or outputs that leave the markup at too many places (end the branches of a condition at the same place) at line 3'];
        yield 'includeOutsideText' => [static fn(): CompilationException => CompilationException::includeOutsideText(3), TmCode::MarkupOutsideText, '[TM_7071] Runtime include outside HTML text (its markup is escaped for text; place it between elements) at line 3'];
        yield 'componentOutsideText' => [static fn(): CompilationException => CompilationException::componentOutsideText(3), TmCode::MarkupOutsideText, '[TM_7071] Component outside HTML text (its markup is escaped for text; place it between elements) at line 3'];
        yield 'slotOutsideText' => [static fn(): CompilationException => CompilationException::slotOutsideText(3), TmCode::MarkupOutsideText, '[TM_7071] Slot outside HTML text (its markup is escaped for text; place it between elements) at line 3'];
    }

    /** @param \Closure(): CompilationException $build */
    #[Test]
    #[DataProvider('compileTimeRules')]
    public function eachCompileTimeRuleStatesItsCaseAndLine(\Closure $build, TmCode $code, string $message): void
    {
        $exception = $build();

        self::assertSame($code, $exception->errorCode);
        self::assertSame($message, $exception->getMessage());
        self::assertSame(3, $exception->position?->line);
        self::assertSame('<template>', $exception->position?->file);
    }

    /** @return iterable<string, array{\Closure(): CompilationException, string}> */
    public static function importRules(): iterable
    {
        yield 'importNeedsCompiler' => [static fn(): CompilationException => CompilationException::importNeedsCompiler('lib'), '[TM_7019] Cannot import macros (imports must be resolved by TemplateCompiler (Loader required))'];
        yield 'importNeedsLoader' => [static fn(): CompilationException => CompilationException::importNeedsLoader('lib'), '[TM_7019] Cannot import macros (imports require a Loader)'];
        yield 'importedMacroMissing' => [static fn(): CompilationException => CompilationException::importedMacroMissing('lib'), '[TM_7019] Cannot import macros (a requested macro is not defined)'];
    }

    /** @param \Closure(): CompilationException $build */
    #[Test]
    #[DataProvider('importRules')]
    public function eachImportRuleStatesItsCase(\Closure $build, string $message): void
    {
        $exception = $build();

        self::assertSame(TmCode::ImportFailed, $exception->errorCode);
        self::assertSame($message, $exception->getMessage());
        self::assertSame('lib', $exception->subject);
        self::assertSame(0, $exception->position?->line);
    }

    #[Test]
    public function aTokenFailureCarriesTheKindOfTokenFound(): void
    {
        self::assertSame(TokenType::End, SyntaxException::tokenUnexpected(expression: 'a +', line: 1, found: TokenType::End)->found);
        self::assertSame(TokenType::Number, SyntaxException::colonMissing(expression: '{a 1}', line: 1, found: TokenType::Number)->found);
        self::assertNull(SyntaxException::expressionEmpty(expression: '', line: 1)->found);
    }

    #[Test]
    public function theKindOfTokenFoundStaysWhenTheTemplateIsNamed(): void
    {
        $exception = SyntaxException::closingParenthesisMissing(expression: '(a', line: 1, found: TokenType::End);

        self::assertSame(TokenType::End, $exception->withTemplate('page')->found);
        self::assertSame(TokenType::End, $exception->withTemplate('part')->withTemplate('page')->found);
    }

    #[Test]
    public function aComponentPropFailureCarriesThePropAndTheTypes(): void
    {
        $missing = ComponentException::requiredPropMissing(name: 'card', prop: 'title');
        self::assertSame('[TM_7051] Invalid component props: required prop "title" is missing', $missing->getMessage());
        self::assertSame(['card', 'title', null, null], [$missing->subject, $missing->prop, $missing->expectedType, $missing->givenType]);

        $other = ComponentException::propOfAnotherType(name: 'card', prop: 'count', expectedType: 'int', givenType: 'string');
        self::assertSame('[TM_7051] Invalid component props: prop "count" expects int, got string', $other->getMessage());
        self::assertSame(['card', 'count', 'int', 'string'], [$other->subject, $other->prop, $other->expectedType, $other->givenType]);
    }

    #[Test]
    public function aContextFailureCarriesTheVariableAndTheTypes(): void
    {
        $missing = RenderException::requiredVariableMissing(template: 'context', variable: 'user');
        self::assertSame('[TM_7021] Context validation failed: required variable "user" is missing', $missing->getMessage());
        self::assertSame(['context', 'user', null, null], [$missing->subject, $missing->variable, $missing->expectedType, $missing->givenType]);

        $other = RenderException::variableOfAnotherType(template: 'context', variable: 'age', expectedType: 'int', givenType: 'string');
        self::assertSame('[TM_7021] Context validation failed: variable "age" expects int, got string', $other->getMessage());
        self::assertSame(['context', 'age', 'int', 'string'], [$other->subject, $other->variable, $other->expectedType, $other->givenType]);

        self::assertSame(64, RenderException::includeDepthExceeded('loop', 64)->maxDepth);
    }

    #[Test]
    public function aCustomPolicyNamesItsRule(): void
    {
        $broken = SecurityException::customRuleBroken('max-loop-depth');

        self::assertSame(TmCode::PolicyViolation, $broken->errorCode);
        self::assertSame('[TM_7030] Security policy violation (rule "max-loop-depth")', $broken->getMessage());
        self::assertSame('max-loop-depth', $broken->ruleName);
        self::assertNull($broken->subject);
    }

    /** @return iterable<string, array{\Closure(): TemplateException, TmCode, string, ?string}> the call, its code, message and subject */
    public static function deprecatedFactories(): iterable
    {
        yield 'importFailed' => [static fn(): TemplateException => CompilationException::importFailed('lib', 'no such file'), TmCode::ImportFailed, '[TM_7019] Cannot import macros (no such file)', 'lib'];
        yield 'unsafeOutputPosition' => [static fn(): TemplateException => CompilationException::unsafeOutputPosition('string', 3), TmCode::UnsafeOutputPosition, '[TM_7070] Output inside a JavaScript string (values are written as JSON literals; move the output out of it) at line 3', null];
        yield 'markupOutsideText' => [static fn(): TemplateException => CompilationException::markupOutsideText('Slot', 3), TmCode::MarkupOutsideText, '[TM_7071] Slot outside HTML text (its markup is escaped for text; place it between elements) at line 3', null];
        yield 'unexpectedTag' => [static fn(): TemplateException => SyntaxException::unexpectedTag('frob', 3), TmCode::UnexpectedTag, '[TM_7012] Unexpected tag at line 3', 'frob'];
        yield 'unexpectedTag with a detail' => [static fn(): TemplateException => SyntaxException::unexpectedTag('frob', 3, 'not here'), TmCode::UnexpectedTag, '[TM_7012] Unexpected tag (not here) at line 3', 'frob'];
        yield 'invalidExpression' => [static fn(): TemplateException => SyntaxException::invalidExpression('a b', 3), TmCode::InvalidExpression, '[TM_7014] Invalid expression at line 3', 'a b'];
        yield 'invalidExpression with a detail' => [static fn(): TemplateException => SyntaxException::invalidExpression('a b', 3, 'two values'), TmCode::InvalidExpression, '[TM_7014] Invalid expression (two values) at line 3', 'a b'];
        yield 'invalidProps' => [static fn(): TemplateException => ComponentException::invalidProps('card', 'no title'), TmCode::InvalidComponentProps, '[TM_7051] Invalid component props: no title', 'card'];
        yield 'contextValidationFailed' => [static fn(): TemplateException => RenderException::contextValidationFailed('page', 'no user'), TmCode::ContextValidationFailed, '[TM_7021] Context validation failed: no user', 'page'];
        yield 'policyViolation' => [static fn(): TemplateException => SecurityException::policyViolation('too deep'), TmCode::PolicyViolation, '[TM_7030] Security policy violation (too deep)', null];
    }

    /** @param \Closure(): TemplateException $build */
    #[Test]
    #[DataProvider('deprecatedFactories')]
    public function aFactoryThatTakesATextWorksUntilItIsRemoved(\Closure $build, TmCode $code, string $message, ?string $subject): void
    {
        $exception = $build();

        self::assertSame([$code, $message, $subject], [$exception->errorCode, $exception->getMessage(), $exception->subject]);
    }

    #[Test]
    public function theFactoriesThatTakeATextAreDeprecated(): void
    {
        foreach ([[CompilationException::class, 'importFailed'], [CompilationException::class, 'located'], [CompilationException::class, 'unsafeOutputPosition'], [CompilationException::class, 'markupOutsideText'], [SyntaxException::class, 'unexpectedTag'], [SyntaxException::class, 'invalidExpression'], [ComponentException::class, 'invalidProps'], [RenderException::class, 'contextValidationFailed'], [SecurityException::class, 'policyViolation']] as [$class, $method]) {
            self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 7\.0\.0/', (string) new \ReflectionMethod($class, $method)->getDocComment(), $method);
        }

        self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Private in 7\.0\.0/', (string) new \ReflectionMethod(CompilationException::class, '__construct')->getDocComment());
    }
}
