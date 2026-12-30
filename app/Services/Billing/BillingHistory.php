<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Receipts and invoices for the signed-in customer. Stripe remains the source.
 */
final class BillingHistory
{
    public function __construct(private readonly StripeApi $stripe) {}

    /**
     * @return list<array{id: string, date: string, amount: string, status: string, status_label: string, receipt_url: string|null, invoice_url: string|null, pay_url: string|null}>
     */
    public function invoices(User $user): array
    {
        if (! $user->hasBillableStripeCustomer() || ! config('services.stripe.secret_key')) {
            return [];
        }

        try {
            $payload = $this->stripe->get('invoices', [
                'customer' => $user->stripe_customer_id,
                'limit' => 12,
            ]);
        } catch (\Throwable $e) {
            Log::warning('billing.history.unavailable', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return [];
        }

        $rows = [];
        foreach ($payload['data'] ?? [] as $invoice) {
            if (! is_array($invoice)) {
                continue;
            }

            $status = (string) ($invoice['status'] ?? '');
            $hosted = $this->url($invoice['hosted_invoice_url'] ?? null);
            $rows[] = [
                'id' => (string) ($invoice['id'] ?? ''),
                'date' => $this->date($invoice['created'] ?? null),
                'amount' => $this->amount($invoice),
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'receipt_url' => $hosted,
                'invoice_url' => $this->url($invoice['invoice_pdf'] ?? null),
                'pay_url' => $status === 'open' ? $hosted : null,
            ];
        }

        return $rows;
    }

    private function date(mixed $created): string
    {
        if (! is_numeric($created)) {
            return '';
        }

        return Carbon::createFromTimestamp((int) $created)
            ->timezone(config('app.timezone'))
            ->format('j M Y');
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function amount(array $invoice): string
    {
        $minor = (int) ($invoice['amount_paid'] ?? 0);
        if ($minor === 0) {
            $minor = (int) ($invoice['total'] ?? 0);
        }

        $currency = strtolower((string) ($invoice['currency'] ?? config('billing.currency', 'gbp')));
        $symbol = $currency === 'gbp'
            ? (string) config('billing.currency_symbol', '£')
            : strtoupper($currency).' ';

        return $symbol.number_format($minor / 100, 2, '.', '');
    }

    private function statusLabel(string $status): string
    {
        $key = 'billing.invoice_'.$status;
        $label = __($key);

        return $label === $key ? ucfirst($status) : $label;
    }

    private function url(mixed $value): ?string
    {
        $url = trim((string) $value);
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            return null;
        }

        return $url;
    }
}
