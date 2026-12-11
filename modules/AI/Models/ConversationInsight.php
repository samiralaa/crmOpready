<?php

declare(strict_types=1);

namespace Modules\AI\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Messaging\Models\Conversation;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int|null $last_message_id
 * @property string $summary
 * @property list<string>|null $key_points
 * @property string|null $intent
 * @property string|null $sentiment
 * @property int $score
 * @property string $temperature
 * @property list<string>|null $reasons
 * @property string|null $next_step
 * @property list<string>|null $replies
 * @property string|null $language
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int|null $created_by
 * @property Carbon $created_at
 */
class ConversationInsight extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'key_points' => 'array',
            'reasons' => 'array',
            'replies' => 'array',
            'score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'summary' => $this->summary,
            'key_points' => $this->key_points ?? [],
            'intent' => $this->intent,
            'sentiment' => $this->sentiment,
            'score' => $this->score,
            'temperature' => $this->temperature,
            'reasons' => $this->reasons ?? [],
            'next_step' => $this->next_step,
            'replies' => $this->replies ?? [],
            'language' => $this->language,
            'model' => $this->model,
            'at' => $this->created_at->toIso8601String(),
            'last_message_id' => $this->last_message_id,
        ];
    }
}
