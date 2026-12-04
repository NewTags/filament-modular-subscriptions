<?php

namespace NewTags\FilamentModularSubscriptions\Commands\Concerns;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use NewTags\FilamentModularSubscriptions\Enums\InvoiceStatus;
use NewTags\FilamentModularSubscriptions\FmsPlugin;
use NewTags\FilamentModularSubscriptions\Enums\PaymentStatus;
use NewTags\FilamentModularSubscriptions\Enums\SubscriptionStatus;
use NewTags\FilamentModularSubscriptions\Models\Invoice;
use NewTags\FilamentModularSubscriptions\Services\InvoiceService;
use NewTags\FilamentModularSubscriptions\Services\SubscriptionLogService;

trait CanGenerateInvoices
{
    protected function generateInvoice($subscription, InvoiceService $invoiceService, SubscriptionLogService $logService): void
    {
        $this->info("Generating invoice for subscription {$subscription->subscribable?->name}");

        if ($invoice = $invoiceService->generate($subscription)) {
            $this->info("Invoice generated successfully for subscription {$subscription->subscribable?->name}");
            $this->updateSubscriptionStatus($subscription, $invoice, $logService);
            if ($subscription->subscribable) {
                $subscription->subscribable->clearFmsCache();
            }
        }
    }

    protected function updateSubscriptionStatus($subscription, $invoice, SubscriptionLogService $logService): void
    {
        $oldStatus = $subscription->status;

        $subscription
            ->update([
                'status' => SubscriptionStatus::PENDING_PAYMENT,
            ]);

        $logService->log(
            $subscription,
            'invoice_generated',
            __('filament-modular-subscriptions::fms.logs.invoice_generated', [
                'invoice_id' => $invoice->id,
                'amount' => $invoice->total,
            ]),
            $oldStatus->value,
            SubscriptionStatus::PENDING_PAYMENT->value,
            [
                'invoice_id' => $invoice->id,
                'total' => $invoice->total,
                'items_count' => $invoice->items->count(),
            ]
        );
    }

    protected function handleError($subscription, SubscriptionLogService $logService, \Throwable $e): void
    {
        $logService->log(
            $subscription,
            'invoice_generation_failed',
            __('filament-modular-subscriptions::fms.logs.invoice_generation_failed', [
                'error' => $e->getMessage(),
            ]),
            null,
            null,
            ['error' => $e->getMessage()]
        );

        $this->notifyError($subscription, $e);
        $this->logError($subscription, $e);
    }

    protected function notifyError($subscription, \Throwable $e): void
    {
        if ($subscription->subscribable) {
            $subscription->subscribable->notifySuperAdmins('invoice_generation_failed', [
                'tenant' => $subscription->subscribable->name,
                'error' => $e->getMessage(),
                'subscription_id' => $subscription->id,
            ]);
        }

        $this->error("Error generating invoice for subscription {$subscription->id}: {$e->getMessage()}");
    }

    protected function logError($subscription, \Throwable $e): void
    {
        Log::error("Invoice generation error for subscription {$subscription->id}", [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);
    }

    protected function shouldGenerateInvoice($subscription): bool
    {
        $plan = $subscription->plan;
        $lastInvoice = $subscription->invoices()->latest()->first();
        if ($plan->isTrialPlan()) {
            return false;
        }

        if ($this->hasUnpaidInvoices($subscription)) {
            return false;
        }

        $today = now();
        if ($plan->is_pay_as_you_go) {
            return $this->shouldGeneratePayAsYouGoInvoice($subscription, $plan, $today);
        }

        if (! $lastInvoice) {
            return true;
        }

        if ($plan->fixed_invoice_day) {
            return $this->shouldGenerateFixedDayInvoice($subscription, $plan, $today);
        }

        return $this->shouldGenerateIntervalInvoice($subscription, $lastInvoice, $today);
    }

    protected function hasUnpaidInvoices($subscription): bool
    {
        return $subscription->invoices()
            ->where(function ($query) {
                $query->where('status', InvoiceStatus::PARTIALLY_PAID)
                    ->orWhere('status', InvoiceStatus::UNPAID);
            })
            ->get()
            ->contains(fn ($invoice): bool => ! FmsPlugin::isStandaloneInvoice($invoice));
    }

    protected function shouldGeneratePayAsYouGoInvoice($subscription, $plan, $today): bool
    {
        if ($today->gte($subscription->ends_at)) {
            return true;
        }

        if ($plan->fixed_invoice_day && $today->day == $plan->fixed_invoice_day) {
            return ! $subscription->invoices()
                ->whereMonth('created_at', $today->month)
                ->whereYear('created_at', $today->year)
                ->get()
                ->contains(fn ($invoice): bool => ! FmsPlugin::isStandaloneInvoice($invoice));
        }

        return false;
    }

    protected function shouldGenerateFixedDayInvoice($subscription, $plan, $today): bool
    {
        if ($today->day != $plan->fixed_invoice_day) {
            return false;
        }

        if ($subscription->ends_at && $today->gte($subscription->ends_at)) {
            return ! $subscription->invoices
                ->whereBetween('created_at', [
                    $subscription->ends_at->copy()->startOfMonth(),
                    $subscription->ends_at->copy()->endOfMonth(),
                ])
                ->contains(fn ($invoice): bool => ! FmsPlugin::isStandaloneInvoice($invoice));
        }

        if ($subscription->status === SubscriptionStatus::ACTIVE) {
            return ! $subscription->invoices()
                ->whereDate('created_at', $today->toDateString())
                ->get()
                ->contains(fn ($invoice): bool => ! FmsPlugin::isStandaloneInvoice($invoice));
        }

        return false;
    }

    protected function shouldGenerateIntervalInvoice($subscription, $lastInvoice, $today): bool
    {
        $nextInvoiceDate = $this->calculateNextInvoiceDate($subscription, $lastInvoice);

        return $today->gte($nextInvoiceDate);
    }

    protected function calculateNextInvoiceDate($subscription, $lastInvoice): Carbon
    {
        return $subscription->ends_at;
    }

    protected function isInvoiceOverdue(Invoice $invoice): bool
    {
        $totalPaid = $invoice->payments()
            ->where('status', PaymentStatus::PAID)
            ->sum('amount');

        return $totalPaid < $invoice->amount && now()->greaterThan($invoice->due_date);
    }

    protected function handlePastDueInvoice($subscription): void
    {
        $pastDueInvoices = $this->getPastDueInvoices($subscription);

        foreach ($pastDueInvoices as $invoice) {
            $this->notifyPastDueInvoice($subscription, $invoice);
        }
    }

    protected function getPastDueInvoices($subscription)
    {
        return $subscription->invoices()
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIALLY_PAID])
            ->whereDate('due_date', '<', now())
            ->get();
    }

    protected function notifyPastDueInvoice($subscription, $invoice): void
    {
        if (! $subscription->subscribable) {
            return;
        }

        $daysOverdue = number_format($invoice->due_date->diffInDays(now(), true));
        $notificationData = [
            'invoice_id' => $invoice->id,
            'days' => $daysOverdue,
            'amount' => $invoice->total,
            'currency' => config('filament-modular-subscriptions.main_currency'),
        ];

        $subscription->subscribable->notifySubscriptionChange('invoice_overdue', $notificationData);

        $adminNotificationData = array_merge($notificationData, [
            'tenant' => $subscription->subscribable->name,
        ]);

        $subscription->subscribable->notifySuperAdmins('invoice_overdue', $adminNotificationData);
    }
}
