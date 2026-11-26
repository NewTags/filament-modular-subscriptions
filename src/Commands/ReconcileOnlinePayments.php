<?php

namespace NewTags\FilamentModularSubscriptions\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use NewTags\FilamentModularSubscriptions\Enums\PaymentCheckoutStatus;
use NewTags\FilamentModularSubscriptions\Models\PaymentCheckout;
use NewTags\FilamentModularSubscriptions\Payments\SettlementService;
use Throwable;

/**
 * Payment reconciliation: settles online payments whose shopper never came back to the
 * site (closed tab, lost connection) by asking the gateway for the outcome, through the
 * same settlement path the browser return uses. Safe to run any number of times: a
 * checkout is settled at most once.
 */
class ReconcileOnlinePayments extends Command
{
    protected $signature = 'fms:reconcile-payments
        {--older-than=10 : Only check payments started at least this many minutes ago}
        {--days=3 : Stop checking payments started more than this many days ago}
        {--dry-run : List the payments that would be checked without asking the gateway}';

    protected $description = 'Ask the payment gateway about online payments that never returned to the site, and settle the ones that were paid';

    public function handle(SettlementService $settlement): int
    {
        $checkoutModel = config('filament-modular-subscriptions.models.payment_checkout', PaymentCheckout::class);
        $olderThan = max(1, (int) $this->option('older-than'));
        $days = max(1, (int) $this->option('days'));

        $query = $checkoutModel::query()
            ->whereNull('processed_at')
            ->whereNotNull('charge_id')
            ->whereIn('status', [PaymentCheckoutStatus::PENDING, PaymentCheckoutStatus::INITIATED])
            ->where('created_at', '<=', now()->subMinutes($olderThan))
            ->where('created_at', '>=', now()->subDays($days));

        if ($this->option('dry-run')) {
            $query->each(fn (PaymentCheckout $checkout) => $this->line("would check: {$checkout->uuid} (invoice {$checkout->invoice_id}, {$checkout->gateway}, {$checkout->created_at})"));

            return self::SUCCESS;
        }

        $counts = [];

        $query->chunkById(100, function ($checkouts) use ($settlement, &$counts): void {
            foreach ($checkouts as $checkout) {
                try {
                    $outcome = $settlement->settleFromGateway($checkout)->value;
                } catch (Throwable $exception) {
                    report($exception);
                    $outcome = 'error';
                }

                $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;

                if ($outcome !== 'pending') {
                    Log::info('fms.payments.reconciled', [
                        'checkout' => $checkout->uuid,
                        'invoice_id' => $checkout->invoice_id,
                        'gateway' => $checkout->gateway,
                        'outcome' => $outcome,
                    ]);
                }
            }
        });

        $this->info($counts === []
            ? 'No unfinished online payments to check.'
            : collect($counts)->map(fn (int $count, string $outcome): string => "{$outcome}: {$count}")->implode(', '));

        return self::SUCCESS;
    }
}
