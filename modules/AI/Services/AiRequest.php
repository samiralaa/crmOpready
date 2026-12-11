<?php

declare(strict_types=1);

namespace Modules\AI\Services;

final class AiRequest
{
    /**
     * @param  array<string, mixed>  $schema  JSON schema of the answer
     * @param  array<string, mixed>  $context  the raw data behind the prompt (the demo driver reads it)
     */
    public function __construct(
        public readonly string $task,
        public readonly string $system,
        public readonly string $prompt,
        public readonly array $schema,
        public readonly int $maxTokens = 1500,
        public readonly array $context = [],
    ) {}
}
