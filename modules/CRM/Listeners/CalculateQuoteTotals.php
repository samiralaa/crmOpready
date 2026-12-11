<?php

declare(strict_types=1);

namespace Modules\CRM\Listeners;

use Modules\DocType\Events\DocumentSaving;
use Modules\DocType\Services\RecordRepository;

/**
 * Quote amounts are always computed on the server:
 *   line amount = qty × rate
 *   subtotal    = Σ line amounts
 *   tax         = (subtotal − discount) × tax rate
 *   total       = subtotal − discount + tax
 */
class CalculateQuoteTotals
{
    public function __construct(private readonly RecordRepository $records) {}

    public function handle(DocumentSaving $event): void
    {
        if (! $event->is('Quote')) {
            return;
        }

        $quote = $event->record;
        $pending = $quote->childRows('items');
        $rows = $pending ?? $this->records->childRows($event->doctype, $quote, 'items');

        $subtotal = 0.0;

        foreach ($rows as $index => $row) {
            $amount = round((float) ($row['qty'] ?? 0) * (float) ($row['rate'] ?? 0), 2);
            $rows[$index]['amount'] = $amount;
            $subtotal += $amount;
        }

        if ($pending !== null) {
            $quote->setChildRows('items', $rows);
        }

        $discount = round($subtotal * (float) ($quote->getAttribute('discount_percent') ?? 0) / 100, 2);
        $taxable = $subtotal - $discount;
        $tax = round($taxable * (float) ($quote->getAttribute('tax_rate') ?? 0) / 100, 2);

        $quote->setAttribute('subtotal', round($subtotal, 2));
        $quote->setAttribute('tax_amount', $tax);
        $quote->setAttribute('total', round($taxable + $tax, 2));
    }
}
