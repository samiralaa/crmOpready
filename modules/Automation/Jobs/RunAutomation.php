<?php

declare(strict_types=1);

namespace Modules\Automation\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Automation\Services\RuleEngine;

/**
 * Runs the matched rules after the change that triggered them is saved
 * (inline with the sync queue, in a worker with a real queue).
 */
class RunAutomation implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>  $ruleIds
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly array $ruleIds,
        public readonly ?string $doctype,
        public readonly ?int $recordId,
        public readonly ?int $conversationId = null,
        public readonly array $extra = [],
    ) {
        $this->afterCommit();
    }

    public function handle(RuleEngine $engine): void
    {
        $engine->runMany($this->ruleIds, $this->doctype, $this->recordId, $this->conversationId, $this->extra);
    }
}
