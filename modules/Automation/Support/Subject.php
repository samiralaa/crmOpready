<?php

declare(strict_types=1);

namespace Modules\Automation\Support;

use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\Messaging\Models\Conversation;

/**
 * What a rule acts on: a record, a WhatsApp conversation, or both (a chat
 * whose customer is a lead). $context holds the values conditions and
 * {{placeholders}} read.
 */
final class Subject
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public ?DocTypeDefinition $definition,
        public ?DynamicRecord $record,
        public ?Conversation $conversation,
        public array $context,
        public ?int $ownerId,
        public bool $fromChat = false,
    ) {}

    public function label(): string
    {
        if ($this->record !== null) {
            return (string) $this->record->getAttribute('number');
        }

        return $this->conversation !== null ? $this->conversation->phone() : '';
    }

    public function url(): ?string
    {
        if ($this->fromChat && $this->conversation !== null) {
            return '/app/inbox?view=all&c='.$this->conversation->id;
        }

        if ($this->record !== null && $this->definition !== null) {
            return '/app/'.$this->definition->slug().'/'.$this->record->getKey();
        }

        return $this->conversation !== null ? '/app/inbox?view=all&c='.$this->conversation->id : null;
    }

    /**
     * Replace {{field}} with values from the context.
     */
    public function fill(?string $text): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function (array $m): string {
            $value = $this->context[$m[1]] ?? '';

            return is_scalar($value) ? (string) $value : '';
        }, (string) $text);
    }
}
