<?php

namespace App\Services\Integrations\PurchaseOrders;

use App\Models\Oncologicos\LaboratoryPurchaseOrder;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PurchaseOrderSyncService
{
    public function sync(LaboratoryPurchaseOrder $order): array
    {
        if ($order->oc_remote_id && $order->oc_remote_folio) {
            return $this->synced($order->oc_remote_folio);
        }

        $order->loadMissing('creator');
        $creator = $order->creator;
        $username = Str::lower(trim((string) $creator?->username));

        if (! $this->isEligible($creator)) {
            return $this->unsent($order, 'not_applicable', 'El envío a Farmasoma requiere una cuenta activa con rol Admin y puesto actual Responsable sanitario.');
        }

        $url = trim((string) config('services.purchase_orders.api_url'));
        $token = trim((string) config('services.purchase_orders.token'));
        if ($url === '' || $token === '') {
            return $this->unsent($order, 'pending', 'La integración con Farmasoma está pendiente de configurar.');
        }

        if ($order->status !== 'enviada'
            || ($order->is_automatic && ($order->reorder_snapshot['pricing_pending'] ?? false))) {
            return $this->unsent($order, 'rejected', 'La orden o su cuenta de origen no está habilitada para el envío.');
        }

        if (! $this->canConnectTo($url)) {
            return $this->unsent($order, 'pending', 'La URL de Farmasoma debe usar HTTPS fuera del entorno local.');
        }

        $order->newQuery()->whereKey($order->id)->increment('oc_sync_attempts', 1, [
            'oc_last_sync_attempt_at' => now(),
        ]);

        try {
            $response = $this->client($token)->post($url, $this->payload($order, $username));
        } catch (ConnectionException) {
            return $this->unsent($order, 'pending', 'No fue posible comunicarse con Farmasoma. Puedes reintentar el envío.');
        }

        if ($response->successful()) {
            $id = $response->json('purchase_order.id');
            $folio = $response->json('purchase_order.folio');
            if ((! is_int($id) && ! is_string($id)) || ! preg_match('/\A[1-9]\d{0,19}\z/', (string) $id)
                || $folio !== 'OC-MP-'.$order->id) {
                return $this->unsent($order, 'pending', 'Farmasoma no devolvió una confirmación válida para esta orden.');
            }

            $order->forceFill([
                'oc_sync_status' => 'synced',
                'oc_sync_error' => null,
                'oc_synced_at' => now(),
                'oc_remote_id' => $id,
                'oc_remote_folio' => $folio,
            ])->save();

            return $this->synced($folio);
        }

        $status = $response->status();
        $message = match ($status) {
            401 => 'Farmasoma rechazó el token de integración.',
            403 => $response->json('message') ?: 'La cuenta vinculada en Farmasoma debe tener permiso para crear órdenes.',
            409 => $response->json('message') ?: 'Farmasoma ya tiene este folio asociado a datos distintos.',
            422 => $response->json('message') ?: 'Farmasoma rechazó los datos de la orden.',
            429 => 'Farmasoma limitó los envíos. Reintenta en un minuto.',
            default => 'Farmasoma no pudo recibir la orden. Verifica la conexión y reintenta.',
        };

        return $this->unsent(
            $order,
            in_array($status, [403, 409, 422], true) ? 'rejected' : 'pending',
            is_string($message) ? Str::limit($message, 350) : 'Farmasoma devolvió un error al recibir la orden.',
        );
    }

    public function providers(?User $user): array
    {
        $url = trim((string) config('services.purchase_orders.api_url'));
        $token = trim((string) config('services.purchase_orders.token'));
        if (! $this->isEligible($user)) {
            return ['options' => [], 'error' => null];
        }

        if ($url === '' || $token === '') {
            return ['options' => [], 'error' => 'La integración con Farmasoma está pendiente de configurar.'];
        }

        $unavailable = ['options' => [], 'error' => 'No se pudo consultar el catálogo de Farmasoma.'];
        if (! $this->canConnectTo($url)) {
            return $unavailable;
        }

        try {
            $response = $this->client($token)->get(rtrim($url, '/').'/providers', [
                'creator_id' => (string) $user->getKey(),
            ]);
        } catch (ConnectionException) {
            return $unavailable;
        }

        if ($response->forbidden()) {
            return ['options' => [], 'error' => 'Revisa el vínculo de tu cuenta y el permiso Nueva OC en Farmasoma.'];
        }

        $providers = $response->json('providers');
        $linkId = $response->json('link_id');
        if (! $response->successful() || ! is_array($providers) || ! Str::isUuid($linkId)) {
            return $unavailable;
        }

        $detailFields = ['contact_name', 'phone', 'address', 'bank_details'];
        $providerRows = collect($providers)
            ->filter(fn ($provider) => is_array($provider) && is_string($provider['name'] ?? null)
                && is_string($provider['rfc'] ?? null) && filled($provider['name']) && filled($provider['rfc']));
        $detailKeys = array_flip($detailFields);
        $catalogIsIncomplete = $providerRows->contains(fn (array $provider) => array_diff_key($detailKeys, $provider) !== []);
        $options = $providerRows
            ->map(function (array $provider) use ($detailFields): array {
                $details = [];
                foreach ($detailFields as $field) {
                    $value = $provider[$field] ?? null;
                    $details[$field] = is_string($value) && filled($value) ? trim($value) : null;
                }

                return [
                    'name' => trim($provider['name']),
                    'rfc' => Str::upper(trim($provider['rfc'])),
                    ...$details,
                ];
            })
            ->values()->all();

        return [
            'options' => $options,
            'link_id' => $linkId,
            'error' => match (true) {
                $options === [] => 'La cuenta vinculada no tiene proveedores disponibles en Farmasoma.',
                $catalogIsIncomplete => 'Farmasoma está enviando datos incompletos. Actualiza su integración de proveedores.',
                default => null,
            },
        ];
    }

    public function isEligible(?User $user): bool
    {
        return $user?->is_active && ! $user->isInstitutionAccount()
            && filled($user->username)
            && $user->hasRole('Admin')
            && ($user->personnelProfile?->positions[0] ?? null) === 'Responsable sanitario';
    }

    public function canConnectTo(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        $localHttp = $scheme === 'http' && app()->environment('local')
            && in_array($host, ['127.0.0.1', '[::1]', 'localhost'], true);

        return $host && ($scheme === 'https' || $localHttp);
    }

    public function client(string $token): PendingRequest
    {
        return Http::acceptJson()->withToken($token)->withoutRedirecting()
            ->connectTimeout((int) config('services.purchase_orders.connect_timeout', 3))
            ->timeout((int) config('services.purchase_orders.timeout', 10));
    }

    private function payload(LaboratoryPurchaseOrder $order, string $username): array
    {
        return [
            'external_id' => (string) $order->id,
            'external_folio' => $order->folio,
            'creator_id' => (string) $order->created_by,
            'creator_username' => $username,
            'link_id' => $order->oc_link_id,
            'company_rfc' => $order->invoice_rfc,
            'provider_rfc' => $order->supplier_rfc,
            'warehouse' => $order->warehouse?->name,
            'created_on' => $order->requested_at?->toDateString(),
            'delivery_date' => ($order->proposed_delivery_at ?: $order->requested_at)?->toDateString(),
            'due_date' => $order->due_date?->toDateString(),
            'is_credit' => (bool) $order->is_credit,
            'credit_days' => $order->is_credit ? $order->credit_days : null,
            'reference' => $order->quotation_number ?: $order->folio,
            'payment_concept' => $order->order_type,
            'observations' => $order->notes,
            'subtotal' => $order->subtotal,
            'discount' => $order->discount,
            'tax_rate' => $order->tax_rate,
            'tax_amount' => $order->tax_amount,
            'total' => $order->total,
            'items' => collect($order->items)->map(fn (array $item) => [
                'article' => $item['description'],
                'quantity' => rtrim(rtrim(number_format($item['quantity'], 4, '.', ''), '0'), '.'),
                'unit_price' => number_format($item['unit_price'], 2, '.', ''),
            ])->values()->all(),
        ];
    }

    private function synced(string $folio): array
    {
        return ['status' => 'synced', 'message' => 'Orden registrada en Farmasoma.', 'folio' => $folio];
    }

    private function unsent(LaboratoryPurchaseOrder $order, string $status, string $message): array
    {
        $updated = $order->newQuery()->whereKey($order->id)->whereNull('oc_remote_id')
            ->update(['oc_sync_status' => $status, 'oc_sync_error' => $message]);

        if (! $updated && ($folio = $order->fresh()?->oc_remote_folio)) {
            return $this->synced($folio);
        }

        return ['status' => $status, 'message' => $message];
    }
}
