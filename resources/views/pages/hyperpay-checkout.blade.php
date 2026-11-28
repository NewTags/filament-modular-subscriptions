@php
    $isRtl = in_array(app()->getLocale(), ['ar', 'fa', 'ur'], true);
    $currencySymbol = config('filament-modular-subscriptions.main_currency') ?: strtoupper((string) $checkout->currency);
    $companyName = config('filament-modular-subscriptions.company_name');
    $theme = array_merge([
        'style' => 'card',
        'font_family' => 'IBM Plex Sans Arabic',
        'font_url' => 'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap',
        'page_background' => '#fafafa',
        'surface' => '#ffffff',
        'text' => '#18181b',
        'muted' => '#71717a',
        'border' => '#e4e4e7',
        'subtle' => '#f4f4f5',
        'card_from' => '#1f2937',
        'card_via' => '#111827',
        'card_to' => '#064e3b',
        'card_glow' => 'rgba(16, 185, 129, 0.22)',
        'card_label' => 'rgba(255, 255, 255, 0.72)',
        'focus' => '#34d399',
        'button' => '#16a34a',
        'button_hover' => '#15803d',
        'error' => '#f87171',
        'error_text' => '#fecaca',
        'placeholder' => '#a1a1aa',
        'radius' => '0.5rem',
    ], array_filter((array) config('filament-modular-subscriptions.payments.checkout_theme', []), fn ($value): bool => filled($value)));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>{{ __('filament-modular-subscriptions::fms.payments.hyperpay.title', ['id' => $checkout->invoice?->number ?? $checkout->invoice_id]) }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @if (filled($theme['font_url']))
        <link href="{{ $theme['font_url'] }}" rel="stylesheet">
    @endif
    <style>
        @font-face {
            font-family: 'SaudiRiyal';
            src: url('{{ asset('fonts/saudi_riyal/saudi_riyal.woff2') }}') format('woff2'),
                 url('{{ asset('fonts/saudi_riyal/saudi_riyal.woff') }}') format('woff');
            font-display: block;
        }

        :root {
            --ink: {{ $theme['text'] }};
            --muted: {{ $theme['muted'] }};
            --line: {{ $theme['border'] }};
            --soft: {{ $theme['subtle'] }};
            --surface: {{ $theme['surface'] }};
            --page: {{ $theme['page_background'] }};
            --card-from: {{ $theme['card_from'] }};
            --card-via: {{ $theme['card_via'] }};
            --card-to: {{ $theme['card_to'] }};
            --card-glow: {{ $theme['card_glow'] }};
            --card-label: {{ $theme['card_label'] }};
            --focus: {{ $theme['focus'] }};
            --pay: {{ $theme['button'] }};
            --pay-hover: {{ $theme['button_hover'] }};
            --error: {{ $theme['error'] }};
            --error-text: {{ $theme['error_text'] }};
            --placeholder: {{ $theme['placeholder'] }};
            --radius: {{ $theme['radius'] }};
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: '{{ $theme['font_family'] }}', ui-sans-serif, system-ui, sans-serif;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1rem;
            color: var(--ink);
            background: var(--page);
        }

        .card {
            width: 100%;
            max-width: 28rem;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 0.75rem;
            box-shadow: 0 1px 2px rgba(24, 24, 27, 0.04), 0 12px 32px -12px rgba(24, 24, 27, 0.12);
            padding: 1.75rem 1.5rem 1.25rem;
        }

        .brand-logo { display: block; max-width: 10rem; max-height: 3.5rem; width: auto; height: auto; object-fit: contain; margin: 0 auto 1.25rem; }

        h1 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.25rem; }

        .intro { color: var(--muted); font-size: 0.9rem; line-height: 1.7; margin-bottom: 1.25rem; }

        .summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--soft);
            border: 1px solid var(--line);
            border-radius: var(--radius);
            padding: 0.8rem 1rem;
            margin-bottom: 1.25rem;
        }

        .summary .label { font-size: 0.82rem; color: var(--muted); font-weight: 500; }

        .summary .value { font-size: 1.15rem; font-weight: 700; direction: ltr; }

        .summary .currency { font-family: 'SaudiRiyal', sans-serif; color: var(--muted); margin-inline-start: 0.25rem; }

        .accepted { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem 0.75rem; font-size: 0.8rem; color: var(--muted); font-weight: 500; margin-bottom: 0.9rem; }

        /* Saudi Payments rules: mada first (rightmost in Arabic), at least 60px wide, never smaller than the other schemes, never in a white box. */
        .accepted .schemes { display: flex; align-items: center; gap: 0.6rem; }

        .accepted .fms-mada-logo { width: 84px; height: auto; display: block; }

        .accepted .schemes .wpwl-brand { display: block; margin: 0; }

        .loading { text-align: center; color: var(--placeholder); font-size: 0.85rem; padding: 2rem 0; }

        /* HyperPay COPYandPAY widget, "card" style, dressed as a Mediano card. */
        .wpwl-container { max-width: 100% !important; margin: 0 !important; padding: 0 !important; background: none !important; border: 0 !important; box-shadow: none !important; }

        .wpwl-form-card {
            position: relative;
            overflow: hidden;
            display: flex !important;
            flex-wrap: wrap;
            column-gap: 0.75rem;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 1.25rem 1.25rem 1.1rem !important;
            border: 0 !important;
            border-radius: 1rem !important;
            background: linear-gradient(135deg, var(--card-from) 0%, var(--card-via) 55%, var(--card-to) 130%) !important;
            box-shadow: 0 18px 40px -18px color-mix(in srgb, var(--card-to) 55%, transparent), inset 0 1px 0 rgba(255, 255, 255, 0.06) !important;
            font-family: inherit !important;
            color: #fff;
        }

        .wpwl-form-card::before,
        .wpwl-form-card::after {
            content: '';
            position: absolute;
            border-radius: 9999px;
            pointer-events: none;
        }

        .wpwl-form-card::before { width: 16rem; height: 16rem; inset-inline-start: -6rem; top: -8rem; background: radial-gradient(circle, var(--card-glow), transparent 70%); }

        .wpwl-form-card::after { width: 12rem; height: 12rem; inset-inline-end: -5rem; bottom: -6rem; background: radial-gradient(circle, rgba(255, 255, 255, 0.07), transparent 70%); }

        .wpwl-form-card > .wpwl-group { position: relative; z-index: 1; width: 100% !important; float: none !important; margin: 0 0 0.85rem !important; padding: 0 !important; }

        .wpwl-group-brand { order: 1; }
        .wpwl-group-cardNumber { order: 2; }
        .wpwl-group-cardHolder { order: 3; }
        .wpwl-group-expiry { order: 4; }
        .wpwl-group-cvv { order: 5; }
        .wpwl-group-submit, .wpwl-group-button { order: 9; }

        .wpwl-form-card > .wpwl-group-expiry, .wpwl-form-card > .wpwl-group-cvv { width: calc(50% - 0.375rem) !important; }

        .wpwl-label { color: var(--card-label) !important; font-size: 0.8rem !important; font-weight: 500 !important; margin-bottom: 0.35rem !important; padding: 0 !important; width: auto !important; float: none !important; text-align: start !important; }

        .wpwl-wrapper { width: 100% !important; float: none !important; }

        .wpwl-control, .wpwl-control-iframe {
            height: 2.6rem !important;
            border: 1px solid rgba(255, 255, 255, 0.14) !important;
            border-radius: var(--radius) !important;
            background: var(--surface) !important;
            color: var(--ink) !important;
            font-family: inherit !important;
            font-size: 0.95rem !important;
            padding: 0 0.75rem !important;
            box-shadow: none !important;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .wpwl-control::placeholder { color: var(--placeholder) !important; opacity: 1; font-family: Arial, sans-serif !important; font-size: 15px !important; }

        .wpwl-control-iframe { padding: 0 0.75rem !important; }

        .wpwl-control:focus, .wpwl-control-iframe.wpwl-control-focused {
            outline: none !important;
            border-color: var(--focus) !important;
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--focus) 35%, transparent) !important;
        }

        .wpwl-control-cardNumber, .wpwl-control-cvv, .wpwl-control-expiry { direction: ltr !important; text-align: end !important; }

        .wpwl-has-error > .wpwl-wrapper > .wpwl-control, .wpwl-control.wpwl-has-error, .wpwl-control-iframe.wpwl-has-error { border-color: var(--error) !important; }

        .wpwl-hint { color: var(--error-text) !important; font-size: 0.76rem !important; margin-top: 0.3rem !important; padding: 0 !important; border: 0 !important; background: none !important; }

        /* HyperPay's mada script: no card-type dropdown; the detected brand logo sits inside the card number field. */
        .wpwl-group-brand { display: none !important; }

        .wpwl-wrapper-cardNumber { position: relative; }

        .wpwl-wrapper-cardNumber .wpwl-brand-card { position: absolute !important; left: 0.55rem; top: 50%; transform: translateY(-50%) scale(1.15); transform-origin: left center; margin: 0 !important; z-index: 2; pointer-events: none; }


        
        .wpwl-group-submit { margin: 0.35rem 0 0 !important; }

        .wpwl-button-pay {
            width: 100% !important;
            height: 2.75rem !important;
            float: none !important;
            margin: 0 !important;
            background: var(--pay) !important;
            border: 1px solid var(--pay) !important;
            border-radius: var(--radius) !important;
            color: #fff !important;
            font-family: inherit !important;
            font-size: 1rem !important;
            font-weight: 600 !important;
            box-shadow: 0 8px 20px -8px color-mix(in srgb, var(--pay) 70%, transparent) !important;
        }

        .wpwl-button-pay:hover { background: var(--pay-hover) !important; border-color: var(--pay-hover) !important; }

        .wpwl-button-pay[disabled] { opacity: 0.6 !important; }

        @media (max-width: 420px) {
            body { padding: 0.75rem 0.5rem; }
            .card { padding: 1.25rem 1rem 1rem; }
            .wpwl-form-card { padding: 1rem 0.9rem 0.9rem !important; column-gap: 0.6rem; }
            .wpwl-form-card > .wpwl-group-expiry, .wpwl-form-card > .wpwl-group-cvv { width: calc(50% - 0.3rem) !important; }
            .wpwl-control-iframe { padding: 0 0.5rem !important; }
            .wpwl-control { padding: 0 0.6rem !important; }
        }

        .footer { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--line); font-size: 0.78rem; color: var(--muted); font-weight: 500; }

        .footer a { color: var(--muted); text-decoration: none; }

        .footer a:hover { color: var(--ink); }

        .lock { display: inline-flex; align-items: center; gap: 0.35rem; }

        .lock svg { width: 0.95rem; height: 0.95rem; stroke: currentColor; }
    </style>
</head>
<body>
    <main class="card">
        @if (filled($logoUrl ?? null))
            <img class="brand-logo" src="{{ $logoUrl }}" alt="{{ $logoAlt }}">
        @endif
        <h1>{{ __('filament-modular-subscriptions::fms.payments.hyperpay.title', ['id' => $checkout->invoice?->number ?? $checkout->invoice_id]) }}</h1>
        <p class="intro">{{ __('filament-modular-subscriptions::fms.payments.hyperpay.intro') }}</p>

        <div class="summary">
            <span class="label">{{ __('filament-modular-subscriptions::fms.payments.amount_due') }}</span>
            <span class="value">{{ number_format((float) $checkout->amount, 2) }}<span class="currency">{{ $currencySymbol }}</span></span>
        </div>

        <div class="accepted">
            <span>{{ __('filament-modular-subscriptions::fms.payments.hyperpay.accepted') }}</span>
            <span class="schemes">
                @include('filament-modular-subscriptions::partials.mada-logo', ['wordmark' => 'black'])
                <span class="wpwl-brand wpwl-brand-card wpwl-brand-VISA" role="img" aria-label="Visa"></span>
                <span class="wpwl-brand wpwl-brand-card wpwl-brand-MASTER" role="img" aria-label="Mastercard"></span>
            </span>
        </div>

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
            style: @js($theme['style']),
            paymentTarget: '_top',
            locale: @js(app()->getLocale()),
            labels: {
                submit: @js(__('filament-modular-subscriptions::fms.payments.hyperpay.pay_now')),
                expiryDate: @js(__('filament-modular-subscriptions::fms.payments.hyperpay.expiry_date')),
            },
            brandDetection: true,
            brandDetectionType: 'binlist',
            brandDetectionPriority: ['MADA', 'VISA', 'MASTER'],
            onReady: function () {
                var brand = document.querySelector('.wpwl-form-card .wpwl-brand-card');
                var cardNumber = document.querySelector('.wpwl-form-card .wpwl-wrapper-cardNumber');
                if (brand && cardNumber) { cardNumber.appendChild(brand); }
            },
            iframeStyles: {
                'card-number-placeholder': { 'color': @js($theme['placeholder']), 'font-size': '15px', 'font-family': 'Arial, sans-serif', 'text-align': @js($isRtl ? 'right' : 'left') },
                'cvv-placeholder': { 'color': @js($theme['placeholder']), 'font-size': '15px', 'font-family': 'Arial, sans-serif', 'text-align': @js($isRtl ? 'right' : 'left') },
            },
        };
    </script>
</body>
</html>
