<?php

declare(strict_types=1);

namespace Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message template approved by Meta (needed to message a customer outside
 * the 24-hour window).
 *
 * @property int $id
 * @property int $channel_id
 * @property string $name
 * @property string $language
 * @property string|null $category
 * @property string $status
 * @property string|null $body
 * @property int $variables
 */
class WhatsAppTemplate extends Model
{
    protected $table = 'whatsapp_templates';

    protected $guarded = ['id'];

    /**
     * Number of {{n}} placeholders in a template body.
     */
    public static function countVariables(?string $body): int
    {
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', (string) $body, $matches);

        return $matches[1] === [] ? 0 : (int) max($matches[1]);
    }

    /**
     * The body with {{1}}, {{2}}... replaced, for showing what was sent.
     *
     * @param  list<string>  $params
     */
    public function render(array $params): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn (array $m) => $params[(int) $m[1] - 1] ?? $m[0],
            (string) $this->body,
        );
    }
}
