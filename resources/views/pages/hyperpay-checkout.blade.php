@php
    $isRtl = in_array(app()->getLocale(), ['ar', 'fa', 'ur'], true);
    $currencySymbol = config('filament-modular-subscriptions.main_currency') ?: strtoupper((string) $checkout->currency);
    $companyName = config('filament-modular-subscriptions.company_name');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>{{ __('filament-modular-subscriptions::fms.payments.hyperpay.title', ['id' => $checkout->invoice_id]) }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        @font-face {
            font-family: 'SaudiRiyal';
            src: url('{{ asset('fonts/saudi_riyal/saudi_riyal.woff2') }}') format('woff2'),
                 url('{{ asset('fonts/saudi_riyal/saudi_riyal.woff') }}') format('woff');
            font-display: block;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Cairo', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1rem;
            color: #0f172a;
            background:
                radial-gradient(60rem 60rem at 110% -10%, rgba(5, 150, 105, 0.12), transparent 60%),
                linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
        }

        .card {
            width: 100%;
            max-width: 30rem;
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 1.5rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 24px 48px -16px rgba(15, 23, 42, 0.14);
            padding: 2rem 1.75rem 1.5rem;
        }

        h1 { font-size: 1.3rem; font-weight: 800; margin-bottom: 0.35rem; }

        .intro { color: #475569; font-size: 0.92rem; line-height: 1.7; margin-bottom: 1.25rem; }

        .summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            padding: 0.85rem 1.1rem;
            margin-bottom: 1.25rem;
        }

        .summary .label { font-size: 0.8rem; color: #64748b; font-weight: 600; }

        .summary .value { font-size: 1.1rem; font-weight: 800; }

        .summary .currency { font-family: 'SaudiRiyal', 'Cairo', sans-serif; color: #64748b; margin-inline-start: 0.25rem; }

        .accepted { display: flex; align-items: center; gap: 0.5rem; font-size: 0.8rem; color: #64748b; font-weight: 600; margin-bottom: 0.75rem; }

        .loading { text-align: center; color: #94a3b8; font-size: 0.85rem; padding: 2rem 0; }

        .wpwl-form { max-width: 100% !important; margin: 0 !important; }

        .wpwl-button-pay { background: #059669 !important; border-color: #059669 !important; border-radius: 0.75rem !important; font-weight: 700; }

        .footer { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-top: 1.25rem; font-size: 0.78rem; color: #94a3b8; font-weight: 600; }

        .footer a { color: #64748b; text-decoration: none; }

        .footer a:hover { color: #0f172a; }

        .lock { display: inline-flex; align-items: center; gap: 0.35rem; }

        .lock svg { width: 0.95rem; height: 0.95rem; stroke: currentColor; }
    </style>
</head>
<body>
    <main class="card">
        <h1>{{ __('filament-modular-subscriptions::fms.payments.hyperpay.title', ['id' => $checkout->invoice_id]) }}</h1>
        <p class="intro">{{ __('filament-modular-subscriptions::fms.payments.hyperpay.intro') }}</p>

        <div class="summary">
            <span class="label">{{ __('filament-modular-subscriptions::fms.payments.amount_due') }}</span>
            <span class="value">{{ number_format((float) $checkout->amount, 2) }}<span class="currency">{{ $currencySymbol }}</span></span>
        </div>

        <p class="accepted">{{ __('filament-modular-subscriptions::fms.payments.hyperpay.accepted') }}</p>

        <form action="{{ $resultUrl }}" class="paymentWidgets" data-brands="{{ $brands }}">
            <p class="loading">{{ __('filament-modular-subscriptions::fms.payments.hyperpay.loading') }}</p>
        </form>

        <div class="footer">
            <span class="lock">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                </svg>
                {{ __('filament-modular-subscriptions::fms.payments.secure_redirect_notice') }}
            </span>
            @if (filled($checkout->return_url))
                <a href="{{ $checkout->return_url }}">{{ __('filament-modular-subscriptions::fms.payments.hyperpay.back') }}</a>
            @elseif (filled($companyName))
                <span>{{ $companyName }}</span>
            @endif
        </div>
    </main>

    <script src="{{ $scriptUrl }}" @if ($integrity) integrity="{{ $integrity }}" @endif crossorigin="anonymous"></script>
    <script>
        var wpwlOptions = {
            paymentTarget: '_top',
            locale: @js(app()->getLocale()),
            brandDetection: true,
            brandDetectionType: 'binlist',
            brandDetectionPriority: ['MADA', 'VISA', 'MASTER'],
        };
    </script>
</body>
</html>
