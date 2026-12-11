<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $quote['number'] }} — {{ $organization }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,600,700&display=swap" rel="stylesheet" />
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'IBM Plex Sans Arabic', system-ui, sans-serif; color: #171717; margin: 0; background: #f5f5f5; font-size: 13px; }
        .page { max-width: 820px; margin: 24px auto; background: #fff; padding: 40px 48px; border: 1px solid #e5e5e5; }
        .toolbar { max-width: 820px; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar button, .toolbar a { font: inherit; border: 0; border-radius: 6px; padding: 8px 14px; cursor: pointer; text-decoration: none; }
        .primary { background: #171717; color: #fff; }
        .secondary { background: #e5e5e5; color: #171717; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #171717; padding-bottom: 16px; margin-bottom: 24px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #737373; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px; }
        .meta h3 { font-size: 12px; color: #737373; margin: 0 0 6px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: start; font-size: 12px; color: #525252; background: #f5f5f5; padding: 8px 10px; }
        td { padding: 10px; border-bottom: 1px solid #ededed; vertical-align: top; }
        .num { text-align: end; direction: ltr; unicode-bidi: plaintext; white-space: nowrap; }
        .totals { margin-top: 16px; margin-inline-start: auto; width: 320px; }
        .totals td { border: 0; padding: 6px 10px; }
        .totals tr.grand td { border-top: 2px solid #171717; font-weight: 700; font-size: 15px; }
        .terms { margin-top: 32px; padding-top: 16px; border-top: 1px solid #ededed; white-space: pre-line; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page { border: 0; margin: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        @unless ($shared ?? false)
            <a class="secondary" href="/app/quote/{{ $quote['id'] }}">رجوع</a>
        @endunless
        <button class="primary" type="button" onclick="window.print()">طباعة / حفظ PDF</button>
    </div>

    <div class="page">
        <header>
            <div>
                <h1>عرض سعر</h1>
                <div class="muted"><span dir="ltr">{{ $quote['number'] }}</span>@if ($status) · {{ $status }}@endif</div>
            </div>
            <div style="text-align: end">
                <strong style="font-size: 16px">{{ $company }}</strong>
                <div class="muted">التاريخ: <span dir="ltr">{{ \Illuminate\Support\Carbon::parse($quote['created_at'])->format('Y-m-d') }}</span></div>
                @if (! empty($values['valid_until']))
                    <div class="muted">صالح حتى: <span dir="ltr">{{ $values['valid_until'] }}</span></div>
                @endif
            </div>
        </header>

        <div class="meta">
            <div>
                <h3>مقدم إلى</h3>
                <strong>{{ $organization }}</strong>
                @if ($contact)<div>{{ $contact }}</div>@endif
            </div>
            <div>
                <h3>العملة</h3>
                {{ $currency }}
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width: 40px">#</th>
                    <th>الوصف</th>
                    <th class="num">الكمية</th>
                    <th class="num">السعر</th>
                    <th class="num">المبلغ</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($values['items'] ?? [] as $index => $item)
                    <tr>
                        <td class="muted">{{ $index + 1 }}</td>
                        <td>{{ $item['description'] }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format((float) $item['qty'], 2), '0'), '.') }}</td>
                        <td class="num">{{ number_format((float) $item['rate'], 2) }}</td>
                        <td class="num">{{ number_format((float) $item['amount'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            <tr><td>الإجمالي قبل الخصم</td><td class="num">{{ number_format((float) ($values['subtotal'] ?? 0), 2) }}</td></tr>
            @if ((float) ($values['discount_percent'] ?? 0) > 0)
                <tr><td>الخصم ({{ rtrim(rtrim(number_format((float) $values['discount_percent'], 2), '0'), '.') }}%)</td><td class="num">-{{ number_format($discount, 2) }}</td></tr>
            @endif
            <tr><td>الضريبة ({{ rtrim(rtrim(number_format((float) ($values['tax_rate'] ?? 0), 2), '0'), '.') }}%)</td><td class="num">{{ number_format((float) ($values['tax_amount'] ?? 0), 2) }}</td></tr>
            <tr class="grand"><td>الإجمالي</td><td class="num">{{ number_format((float) ($values['total'] ?? 0), 2) }}</td></tr>
        </table>

        @if (! empty($values['terms']))
            <div class="terms">
                <strong>الشروط</strong>
                <div>{{ $values['terms'] }}</div>
            </div>
        @endif
    </div>
</body>
</html>
