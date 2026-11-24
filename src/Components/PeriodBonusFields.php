<?php

namespace NewTags\FilamentModularSubscriptions\Components;

use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use NewTags\FilamentModularSubscriptions\Models\Plan;

/**
 * Shared "bonus period" builder: gift quick picks, live coverage timeline and
 * gift-value summary. Reused by the subscription form and the manual invoice
 * modal. Dehydrates a single `bonus_days` integer; the paid period always
 * comes from the subscription's plan.
 */
class PeriodBonusFields
{
    /**
     * @param  Closure(Get): ?Plan  $resolvePlan
     * @param  Closure(Get): ?Carbon  $resolveStart
     * @param  Closure(Get, Set): void  $onBonusUpdated
     * @param  Closure(Get): float  $resolveAmount  What the customer actually pays; defaults to the plan price.
     * @return array<int, Component>
     */
    public static function make(
        Closure $resolvePlan,
        ?Closure $resolveStart = null,
        ?Closure $onBonusUpdated = null,
        ?Closure $resolveAmount = null,
    ): array {
        $resolveStart ??= fn (Get $get): Carbon => now();
        $resolveAmount ??= fn (Get $get): float => (float) ($resolvePlan($get)?->price ?? 0);
        $resolvePaidDays = fn (Get $get): int => max(1, (int) ($resolvePlan($get)?->period ?? 30));
        $applyBonus = function (Get $get, Set $set) use ($onBonusUpdated): void {
            $set('bonus_days', self::resolveBonusDays($get));
            if ($onBonusUpdated) {
                $onBonusUpdated($get, $set);
            }
        };

        return [
            Hidden::make('bonus_days')
                ->default(0)
                ->dehydrateStateUsing(fn ($state): int => max(0, (int) $state)),
            ToggleButtons::make('bonus_preset')
                ->label(__('filament-modular-subscriptions::fms.period_bonus.gift_period'))
                ->inline()
                ->live()
                ->dehydrated(false)
                ->default('0')
                ->options([
                    '0' => __('filament-modular-subscriptions::fms.period_bonus.no_gift'),
                    '10' => __('filament-modular-subscriptions::fms.period_bonus.plus_ten_days'),
                    '15' => __('filament-modular-subscriptions::fms.period_bonus.plus_fifteen_days'),
                    '20' => __('filament-modular-subscriptions::fms.period_bonus.plus_twenty_days'),
                    '30' => __('filament-modular-subscriptions::fms.period_bonus.plus_one_month'),
                    'custom' => __('filament-modular-subscriptions::fms.period_bonus.custom'),
                ])
                ->icons([
                    '10' => 'heroicon-o-gift',
                    '15' => 'heroicon-o-gift',
                    '20' => 'heroicon-o-gift',
                    '30' => 'heroicon-o-gift',
                    'custom' => 'heroicon-o-adjustments-horizontal',
                ])
                ->colors([
                    '0' => 'gray',
                    '10' => 'warning',
                    '15' => 'warning',
                    '20' => 'warning',
                    '30' => 'warning',
                    'custom' => 'info',
                ])
                ->afterStateHydrated(function (ToggleButtons $component, Set $set, ?string $state, $record): void {
                    $bonusDays = (int) ($record?->bonus_days ?? 0);
                    if ($bonusDays <= 0) {
                        return;
                    }

                    $preset = in_array($bonusDays, [10, 15, 20, 30], true) ? (string) $bonusDays : 'custom';
                    $component->state($preset);
                    $set('bonus_days', $bonusDays);
                    if ($preset === 'custom') {
                        $isWholeMonths = $bonusDays % 30 === 0;
                        $set('bonus_custom_value', $isWholeMonths ? intdiv($bonusDays, 30) : $bonusDays);
                        $set('bonus_custom_unit', $isWholeMonths ? 'month' : 'day');
                    }
                })
                ->afterStateUpdated($applyBonus),
            Grid::make(2)
                ->visible(fn (Get $get): bool => $get('bonus_preset') === 'custom')
                ->schema([
                    TextInput::make('bonus_custom_value')
                        ->label(__('filament-modular-subscriptions::fms.period_bonus.duration'))
                        ->numeric()
                        ->minValue(1)
                        ->default(1)
                        ->live(onBlur: true)
                        ->dehydrated(false)
                        ->afterStateUpdated($applyBonus),
                    Select::make('bonus_custom_unit')
                        ->label(__('filament-modular-subscriptions::fms.period_bonus.unit'))
                        ->options([
                            'day' => __('filament-modular-subscriptions::fms.interval.day'),
                            'month' => __('filament-modular-subscriptions::fms.interval.month'),
                        ])
                        ->default('month')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->dehydrated(false)
                        ->afterStateUpdated($applyBonus),
                ]),
            Placeholder::make('period_bonus_timeline')
                ->label(__('filament-modular-subscriptions::fms.period_bonus.coverage_title'))
                ->hiddenLabel()
                ->visible(fn (Get $get): bool => $resolvePlan($get) !== null)
                ->content(function (Get $get) use ($resolvePlan, $resolveStart, $resolvePaidDays, $resolveAmount): HtmlString {
                    $plan = $resolvePlan($get);
                    $start = $resolveStart($get) ?? now();
                    $start = $start instanceof Carbon ? $start : Carbon::parse($start);
                    $bonusDays = self::resolveBonusDays($get);
                    $paidDays = $resolvePaidDays($get);
                    $amount = round($resolveAmount($get), 2);

                    $paidEnd = $start->copy()->addDays($paidDays);
                    $finalEnd = $paidEnd->copy()->addDays($bonusDays);
                    $giftValue = round(($amount / $paidDays) * $bonusDays, 2);

                    return new HtmlString(view('filament-modular-subscriptions::components.period-bonus-timeline', [
                        'plan' => $plan,
                        'start' => $start,
                        'paidDays' => $paidDays,
                        'bonusDays' => $bonusDays,
                        'paidEnd' => $paidEnd,
                        'finalEnd' => $finalEnd,
                        'amount' => $amount,
                        'giftValue' => $giftValue,
                        'currency' => $plan->currency ?? config('filament-modular-subscriptions.main_currency'),
                    ])->render());
                }),
        ];
    }

    public static function resolveBonusDays(Get $get): int
    {
        $preset = $get('bonus_preset') ?? '0';

        if ($preset === 'custom') {
            $value = max(0, (int) $get('bonus_custom_value'));

            return $get('bonus_custom_unit') === 'day' ? $value : $value * 30;
        }

        return max(0, (int) $preset);
    }

    public static function formatDays(int $days): string
    {
        if ($days <= 0) {
            return trans_choice('filament-modular-subscriptions::fms.period_bonus.days_count', 0, ['count' => 0]);
        }

        $years = intdiv($days, 365);
        $remainder = $days % 365;
        $months = intdiv($remainder, 30);
        $remainderDays = $remainder % 30;

        $parts = [];
        if ($years > 0) {
            $parts[] = trans_choice('filament-modular-subscriptions::fms.period_bonus.years_count', $years, ['count' => $years]);
        }
        if ($months > 0) {
            $parts[] = trans_choice('filament-modular-subscriptions::fms.period_bonus.months_count', $months, ['count' => $months]);
        }
        if ($remainderDays > 0 || $parts === []) {
            $parts[] = trans_choice('filament-modular-subscriptions::fms.period_bonus.days_count', $remainderDays, ['count' => $remainderDays]);
        }

        return implode(__('filament-modular-subscriptions::fms.period_bonus.and'), $parts);
    }

    public static function giftLineDescription(int $days): string
    {
        return __('filament-modular-subscriptions::fms.period_bonus.gift_line', ['period' => self::formatDays($days)]);
    }
}
