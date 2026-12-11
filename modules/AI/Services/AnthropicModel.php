<?php

declare(strict_types=1);

namespace Modules\AI\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\AI\Contracts\LanguageModel;

/**
 * Claude through the Anthropic Messages API. The answer is forced through a
 * single tool whose input schema is the shape we want back.
 */
class AnthropicModel implements LanguageModel
{
    public function structured(AiRequest $request): AiResult
    {
        $config = (array) config('services.ai');
        $key = (string) ($config['anthropic_key'] ?? '');

        if ($key === '') {
            throw new AiException(__('ai.errors.no_key'));
        }

        $model = (string) ($config['model'] ?? 'claude-haiku-5-5');

        try {
            $response = Http::withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => (string) ($config['anthropic_version'] ?? '2026-10-21'),
            ])
                ->acceptJson()
                ->timeout((int) ($config['timeout'] ?? 45))
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => $request->maxTokens,
                    'system' => $request->system,
                    'messages' => [['role' => 'user', 'content' => $request->prompt]],
                    'tools' => [[
                        'name' => $request->task,
                        'description' => 'Return the result in this exact structure.',
                        'input_schema' => $request->schema,
                    ]],
                    'tool_choice' => ['type' => 'tool', 'name' => $request->task, 'disable_parallel_tool_use' => true],
                ]);
        } catch (ConnectionException) {
            throw new AiException(__('ai.errors.unreachable'));
        }

        if ($response->failed()) {
            throw new AiException(__('ai.errors.failed', ['error' => (string) ($response->json('error.message') ?? $response->status())]));
        }

        foreach ((array) $response->json('content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'tool_use' && is_array($block['input'] ?? null)) {
                return new AiResult(
                    data: $block['input'],
                    model: (string) ($response->json('model') ?? $model),
                    inputTokens: (int) $response->json('usage.input_tokens', 0),
                    outputTokens: (int) $response->json('usage.output_tokens', 0),
                );
            }
        }

        throw new AiException(__('ai.errors.no_answer'));
    }
}
