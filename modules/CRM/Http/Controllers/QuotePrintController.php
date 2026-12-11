<?php

declare(strict_types=1);

namespace Modules\CRM\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;

/**
 * Printable quote (Arabic, right to left). The browser's "Save as PDF"
 * turns it into a PDF with correct Arabic shaping. The same page can be
 * shared with the customer through a signed link (e.g. on WhatsApp).
 */
class QuotePrintController extends Controller
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
    ) {}

    public function __invoke(Request $request, string $id): View
    {
        /** @var User $user */
        $user = $request->user();

        return $this->render($user, (int) $id, shared: false);
    }

    /**
     * Customer view through a signed link: no sign-in, read as the quote's
     * owner (or a system manager), valid for 30 days.
     */
    public function shared(string $id): View
    {
        $ownerId = DB::table($this->registry->get('Quote')->table)->whereNull('deleted_at')->where('id', (int) $id)->value('owner_id');

        $actor = User::query()->where('is_active', true)->find($ownerId)
            ?? User::role(Roles::SYSTEM_MANAGER)->where('is_active', true)->orderBy('id')->firstOrFail();

        return $this->render($actor, (int) $id, shared: true);
    }

    public static function shareUrl(int $id): string
    {
        return URL::temporarySignedRoute('crm.quote.shared', now()->addDays(30), ['id' => $id]);
    }

    private function render(User $user, int $id, bool $shared): View
    {
        $registry = $this->registry;
        $records = $this->records;
        $locale = app()->getLocale();

        $definition = $registry->get('Quote');
        $quote = $records->serialize($definition, $user, $records->find($definition, $user, $id), withTables: true);
        $values = $quote['values'];

        $title = function (string $doctype, mixed $id) use ($registry, $records, $user): ?string {
            if ($id === null) {
                return null;
            }

            $target = $registry->get($doctype);

            return $records->query($target, $user)->whereKey($id)->value($target->titleField);
        };

        $statusLabels = array_column($registry->options($definition->field('status'), $locale), 'label', 'value');
        $currencyLabels = array_column($registry->options($definition->field('currency'), $locale), 'label', 'value');

        return view('crm::quote-print', [
            'company' => tenant('name'),
            'quote' => $quote,
            'values' => $values,
            'organization' => $title('Organization', $values['organization_id'] ?? null),
            'contact' => $title('Contact', $values['contact_id'] ?? null),
            'status' => $statusLabels[$values['status'] ?? ''] ?? null,
            'currency' => $currencyLabels[$values['currency'] ?? ''] ?? ($values['currency'] ?? ''),
            'discount' => round((float) ($values['subtotal'] ?? 0) * (float) ($values['discount_percent'] ?? 0) / 100, 2),
            'shared' => $shared,
        ]);
    }
}
