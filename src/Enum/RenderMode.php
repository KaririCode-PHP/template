<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * Renderer selection for TemplateEngine::render().
 *
 *   Sync     full output, buffered once (default)
 *   Stream   render() behaves as Sync; stream() yields the buffered output
 *            in chunks (memory O(output); incremental execution is V4.1)
 *   Sandbox  SecurityPolicy checked first; method calls and getters off
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new TemplateEngine($loader, new EngineOptions(mode: RenderMode::Sandbox));
 *
 * ARFA 1.3 P4: Protocol Agnosticism — selects the renderer adapter per engine.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * @see \KaririCode\Template\Core\Renderer\SandboxRenderer
 *
 * @api
 */
enum RenderMode
{
    case Sync;
    case Stream;
    case Sandbox;
}
