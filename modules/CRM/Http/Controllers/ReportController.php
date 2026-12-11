<?php

declare(strict_types=1);

namespace Modules\CRM\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\PermissionResolver;
use Modules\DocType\Services\RecordRepository;

/**
 * Fixed sales reports from the technical design: pipeline by stage, rep
 * performance, lead sources and conversion, lost reasons, this month's
 * forecast. Every number respects the user's record permissions.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
        private readonly PermissionResolver $permissions,
    ) {}

    public function sales(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $locale = app()->getLocale();

        $deal = $this->registry->get('Deal');
        $lead = $this->registry->get('Lead');
        $deals = fn () => $this->records->query($deal, $user);

        $stages = $this->registry->options($deal->field('stage'), $locale);

        $pipeline = array_map(fn (array $stage) => [
            ...$stage,
            'count' => $deals()->where('stage', $stage['value'])->count(),
            'amount' => (float) $deals()->where('stage', $stage['value'])->sum('amount'),
        ], $stages);

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $openThisMonth = $deals()
            ->whereNotIn('stage', ['won', 'lost'])
            ->whereBetween('expected_close', [$monthStart, $monthEnd])
            ->get(['amount', 'probability']);

        $forecast = [
            'open_count' => $openThisMonth->count(),
            'open_amount' => (float) $openThisMonth->sum('amount'),
            'weighted' => round((float) $openThisMonth->sum(fn ($d) => (float) $d->getAttribute('amount') * (float) $d->getAttribute('probability') / 100), 2),
            'won_amount' => (float) $deals()->where('stage', 'won')->whereBetween('updated_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'),
        ];

        $reps = $deals()->toBase()
            ->select('owner_id')
            ->selectRaw("sum(case when stage not in ('won', 'lost') then 1 else 0 end) as open_count")
            ->selectRaw("sum(case when stage = 'won' then 1 else 0 end) as won_count")
            ->selectRaw("sum(case when stage = 'won' then amount else 0 end) as won_amount")
            ->selectRaw("sum(case when stage = 'lost' then 1 else 0 end) as lost_count")
            ->groupBy('owner_id')
            ->get();

        $names = User::query()->whereIn('id', $reps->pluck('owner_id')->filter())->pluck('name', 'id');

        $sources = [];

        if ($this->permissions->can($lead, $user, PermissionResolver::READ)) {
            $sourceLabels = array_column($this->registry->options($lead->field('source'), $locale), 'label', 'value');

            $sources = $this->records->query($lead, $user)->toBase()
                ->select('source')
                ->selectRaw('count(*) as total')
                ->selectRaw("sum(case when status = 'qualified' then 1 else 0 end) as qualified")
                ->groupBy('source')
                ->orderByDesc('total')
                ->get()
                ->map(fn (object $row) => [
                    'source' => $sourceLabels[$row->source] ?? ($row->source ?? '—'),
                    'total' => (int) $row->total,
                    'qualified' => (int) $row->qualified,
                    'rate' => $row->total > 0 ? round($row->qualified / $row->total * 100, 1) : 0,
                ])
                ->values()
                ->all();
        }

        $lostReasons = $deals()->toBase()
            ->where('stage', 'lost')
            ->select('lost_reason_id')
            ->selectRaw('count(*) as total')
            ->groupBy('lost_reason_id')
            ->orderByDesc('total')
            ->get();

        $reasonLabels = $this->records->query($this->registry->get('LostReason'), $user)
            ->whereIn('id', $lostReasons->pluck('lost_reason_id')->filter())
            ->pluck('reason', 'id');

        return Inertia::render('Reports/Sales', [
            'pipeline' => $pipeline,
            'forecast' => $forecast,
            'reps' => $reps->map(fn (object $row) => [
                'name' => $names[$row->owner_id] ?? '—',
                'open_count' => (int) $row->open_count,
                'won_count' => (int) $row->won_count,
                'won_amount' => (float) $row->won_amount,
                'lost_count' => (int) $row->lost_count,
            ])->sortByDesc('won_amount')->values(),
            'sources' => $sources,
            'lost_reasons' => $lostReasons->map(fn (object $row) => [
                'reason' => $reasonLabels[$row->lost_reason_id] ?? '—',
                'total' => (int) $row->total,
            ])->values(),
        ]);
    }
}
