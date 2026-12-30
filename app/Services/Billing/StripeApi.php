<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\Http;

/**
 * Authenticated Stripe API calls. Checkout, webhooks, and plan changes share this.
 */
final class StripeApi
{
    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        if ($query !== []) {
            $path .= (str_contains($path, '?') ? '&' : '?').http_build_query($query);
        }

        return $this->request('get', $path, []);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function post(string $path, array $data = [], array $headers = []): array
    {
        return $this->request('post', $path, $data, $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function delete(string $path, array $data = [], array $headers = []): array
    {
        return $this->request('delete', $path, $data, $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $data = [], array $headers = []): array
    {
        $secret = config('services.stripe.secret_key');
        abort_unless(is_string($secret) && $secret !== '', 500, 'Stripe secret key is not configured.');

        $pending = Http::timeout(20)
            ->withToken($secret)
            ->acceptJson();

        // GET query strings must stay on the URL. asForm() moves them into the
        // body, and Stripe ignores GET bodies, so filters such as customer/email
        // would be dropped.
        if ($method !== 'get') {
            $pending = $pending->asForm();
        }

        if ($headers !== []) {
            $pending = $pending->withHeaders($headers);
        }

        $url = 'https://api.stripe.com/v1/'.ltrim($path, '/');
        // Http::get($url, []) replaces the query string with an empty query.
        $response = $method === 'get' && $data === []
            ? $pending->get($url)
            : $pending->{$method}($url, $data);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?? 'Stripe request failed.';
            abort($response->status() ?: 502, $message);
        }

        return $response->json() ?? [];
    }
}
