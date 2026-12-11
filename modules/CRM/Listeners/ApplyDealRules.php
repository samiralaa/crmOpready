<?php

declare(strict_types=1);

namespace Modules\CRM\Listeners;

use Illuminate\Validation\ValidationException;
use Modules\DocType\Events\DocumentSaving;

/**
 * Business rules for deals:
 *  - a lost deal needs a lost reason;
 *  - the closing probability follows the stage unless someone set it by hand.
 */
class ApplyDealRules
{
    /** Default probability (%) per stage. */
    public const PROBABILITY = [
        'new' => 10,
        'qualification' => 20,
        'proposal' => 50,
        'negotiation' => 75,
        'won' => 100,
        'lost' => 0,
    ];

    public function handle(DocumentSaving $event): void
    {
        if (! $event->is('Deal')) {
            return;
        }

        $deal = $event->record;
        $stage = (string) $deal->getAttribute('stage');

        if ($stage === 'lost' && empty($deal->getAttribute('lost_reason_id'))) {
            throw ValidationException::withMessages([
                'lost_reason_id' => __('crm.lost_reason_required'),
            ]);
        }

        if ($stage !== 'lost' && $deal->getAttribute('lost_reason_id') !== null && $deal->isDirty('stage')) {
            $deal->setAttribute('lost_reason_id', null);
        }

        $stageChanged = ! $deal->exists || $deal->isDirty('stage');
        $probabilitySetByHand = $deal->isDirty('probability') && $deal->getAttribute('probability') !== null;

        if (in_array($stage, ['won', 'lost'], true) || ($stageChanged && ! $probabilitySetByHand)) {
            $deal->setAttribute('probability', self::PROBABILITY[$stage] ?? null);
        }
    }
}
