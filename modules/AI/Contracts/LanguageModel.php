<?php

declare(strict_types=1);

namespace Modules\AI\Contracts;

use Modules\AI\Services\AiRequest;
use Modules\AI\Services\AiResult;

/**
 * A language model that answers with structured data (JSON matching a
 * schema). Drivers: "anthropic" (Claude API) and "demo" (no network, for
 * trying the product).
 */
interface LanguageModel
{
    public function structured(AiRequest $request): AiResult;
}
