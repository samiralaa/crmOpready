<?php

declare(strict_types=1);

namespace Modules\CRM\Listeners;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\DocType\Events\StatusChanged;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;

/**
 * When a lead becomes "qualified": create (or reuse) the organization, a
 * contact and a deal, and link all three back to the lead. Runs inside the
 * lead's save transaction, so it all succeeds or nothing does.
 */
class ConvertQualifiedLead
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
    ) {}

    public function handle(StatusChanged $event): void
    {
        if (! $event->is('Lead') || $event->to !== 'qualified' || $event->user === null) {
            return;
        }

        $lead = $event->record;

        if ($lead->getAttribute('deal_id') !== null) {
            return; // converted before
        }

        $user = $event->user;
        $company = trim((string) $lead->getAttribute('company_name'));
        $name = (string) $lead->getAttribute('full_name');

        try {
            // Own savepoint: if the user may not create one of these, roll all of them back.
            DB::transaction(function () use ($lead, $user, $company, $name): void {
                $organizationId = null;

                if ($company !== '') {
                    $organizations = $this->registry->get('Organization');
                    $organizationId = $this->records->query($organizations, $user)->where('name', $company)->value('id')
                        ?? $this->records->create($organizations, $user, ['name' => $company])->getKey();
                }

                $contact = $this->records->create($this->registry->get('Contact'), $user, array_filter([
                    'full_name' => $name,
                    'mobile' => $lead->getAttribute('mobile'),
                    'email' => $lead->getAttribute('email'),
                    'organization_id' => $organizationId,
                ], fn ($value) => $value !== null && $value !== ''));

                $deal = $this->records->create($this->registry->get('Deal'), $user, array_filter([
                    'title' => $company !== '' ? $company : $name,
                    'organization_id' => $organizationId,
                    'contact_id' => $contact->getKey(),
                    'stage' => 'qualification',
                ], fn ($value) => $value !== null));

                // Links are read-only for users, so set them directly.
                $deal->forceFill(['lead_id' => $lead->getKey()])->saveQuietly();
                $lead->forceFill([
                    'organization_id' => $organizationId,
                    'contact_id' => $contact->getKey(),
                    'deal_id' => $deal->getKey(),
                ])->saveQuietly();
            });
        } catch (AuthorizationException) {
            // The user may qualify the lead but not create deals: keep the status change only.
        }
    }
}
