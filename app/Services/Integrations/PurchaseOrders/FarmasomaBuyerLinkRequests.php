<?php

namespace App\Services\Integrations\PurchaseOrders;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class FarmasomaBuyerLinkRequests
{
    public function inbox(User $user): ?array
    {
        $url = $this->url();
        if ($url === null) {
            return null;
        }

        try {
            $response = $this->client()->get($url, ['creator_id' => (string) $user->getKey()]);
        } catch (ConnectionException) {
            return null;
        }

        $requests = $response->json('requests');

        return $response->successful() && is_array($requests) ? $requests : null;
    }

    public function decide(User $user, string $id, string $decision): ?string
    {
        $url = $this->url();
        if ($url === null) {
            return null;
        }

        $keyFile = (string) config('services.purchase_orders.link_private_key');
        $pem = is_file($keyFile) ? @file_get_contents($keyFile) : false;
        $key = $pem ? @openssl_pkey_get_private($pem) : false;
        if (! $key) {
            return null;
        }

        $creatorId = (string) $user->getKey();
        $issuedAt = now()->timestamp;
        $payload = implode("\n", ['farmasoma-mezclas-buyer-link-v1', $id, $creatorId, $decision, (string) $issuedAt]);
        if (! openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        try {
            $response = $this->client()->post($url.'/'.$id.'/decision', [
                'creator_id' => $creatorId,
                'decision' => $decision,
                'issued_at' => $issuedAt,
                'signature' => base64_encode($signature),
            ]);
        } catch (ConnectionException) {
            return null;
        }

        if ($response->status() === 422) {
            return 'ineligible';
        }

        $status = $response->json('status');

        return ($response->successful() || $response->conflict()) && is_string($status) ? $status : null;
    }

    private function url(): ?string
    {
        $baseUrl = rtrim(trim((string) config('services.purchase_orders.api_url')), '/');
        $suffix = '/purchase-orders';
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        $host = parse_url($baseUrl, PHP_URL_HOST);
        $localHttp = $scheme === 'http' && app()->environment('local')
            && in_array($host, ['127.0.0.1', '[::1]', 'localhost'], true);

        if (! $host || ($scheme !== 'https' && ! $localHttp) || ! str_ends_with($baseUrl, $suffix)
            || trim((string) config('services.purchase_orders.token')) === '') {
            return null;
        }

        return substr($baseUrl, 0, -strlen($suffix)).'/buyer-link-requests';
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->withoutRedirecting()->withToken(trim((string) config('services.purchase_orders.token')))
            ->connectTimeout(1)->timeout(3);
    }
}
