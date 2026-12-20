<?php

namespace App\Services\Integrations\PurchaseOrders;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SupplierSyncService
{
    private const FIELDS = [
        'name' => 255, 'commercial_name' => 255, 'rfc' => 20, 'contact_name' => 255,
        'phone' => 40, 'email' => 255, 'fax' => 40, 'category' => 80, 'subcategory' => 80,
        'location' => 255, 'municipality' => 150, 'postal_code' => 10, 'address' => 2000,
        'bank_name' => 120, 'bank_account' => 50, 'bank_clabe' => 18, 'bank_reference' => 255,
    ];

    public function __construct(private PurchaseOrderSyncService $purchaseOrders) {}

    public function buyerId(): int
    {
        return (int) config('services.purchase_orders.supplier_buyer_id');
    }

    public function pull(): array
    {
        $catalog = $this->catalog();
        if (isset($catalog['error'])) {
            return $catalog;
        }

        $imported = 0;
        $matched = 0;
        foreach ($catalog['suppliers'] as $row) {
            $remoteId = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $values = [];
            foreach (self::FIELDS as $field => $max) {
                $value = $row[$field] ?? null;
                $values[$field] = is_string($value) && filled($value) ? Str::limit(trim($value), $max, '') : null;
            }

            if (! $remoteId || ! $values['rfc'] || ! $values['name']) {
                continue;
            }

            $values['rfc'] = Str::upper($values['rfc']);
            $values['bank_details'] = is_string($row['bank_details'] ?? null) ? $row['bank_details'] : null;

            if (Supplier::where('farmasoma_provider_id', $remoteId)->exists()) {
                continue;
            }

            $link = [
                'assigned_buyer_id' => $this->buyerId(),
                'farmasoma_provider_id' => $remoteId,
                'farmasoma_link_id' => $catalog['link_id'],
            ];
            $supplier = Supplier::firstOrCreate(['rfc' => $values['rfc']], [
                ...$values, ...$link, 'status' => Supplier::STATUS_ACTIVE,
            ]);
            if ($supplier->wasRecentlyCreated) {
                $imported++;
                continue;
            }

            $matched += (int) DB::transaction(function () use ($supplier, $values, $link) {
                $supplier = Supplier::whereKey($supplier->id)->whereNull('farmasoma_provider_id')
                    ->where(fn ($query) => $query->whereNull('assigned_buyer_id')->orWhere('assigned_buyer_id', $this->buyerId()))
                    ->where(fn ($query) => $query->whereNull('farmasoma_link_id')->orWhere('farmasoma_link_id', $link['farmasoma_link_id']))
                    ->lockForUpdate()->first();
                if ($supplier === null) {
                    return false;
                }

                $missing = array_filter($values, fn ($value, $field) => filled($value) && blank($supplier->{$field}), ARRAY_FILTER_USE_BOTH);

                return $supplier->update([...$missing, ...$link]);
            });
        }

        return ['imported' => $imported, 'matched' => $matched];
    }

    public function push(Supplier $supplier): ?string
    {
        if ($supplier->farmasoma_provider_id) {
            return null;
        }

        if (! $this->buyerId() || (int) $supplier->assigned_buyer_id !== $this->buyerId()) {
            return 'Asigna el proveedor al comprador configurado para Prodifem antes de enviarlo a Farmasoma.';
        }

        if ($supplier->status !== Supplier::STATUS_ACTIVE) {
            return 'Activa el proveedor en MezclasPro para darlo de alta en Farmasoma.';
        }

        $catalog = $this->catalog();
        if (isset($catalog['error'])) {
            return $catalog['error'];
        }

        Supplier::whereKey($supplier->id)->whereNull('farmasoma_link_id')
            ->update(['farmasoma_link_id' => $catalog['link_id']]);
        $supplier->refresh();
        if ($supplier->farmasoma_link_id !== $catalog['link_id']) {
            return 'El vínculo del comprador cambió desde el primer envío de este proveedor.';
        }
        if ($supplier->farmasoma_provider_id) {
            return null;
        }

        try {
            $response = $this->request()->post($this->url(), [
                ...$supplier->only(array_keys(self::FIELDS)),
                'creator_id' => (string) $this->buyerId(),
                'link_id' => $catalog['link_id'],
            ]);
        } catch (ConnectionException) {
            return 'Farmasoma no confirmó el alta. Puedes reintentar el envío.';
        }

        if (! $response->successful()) {
            return $this->responseError($response);
        }

        $remoteId = filter_var($response->json('provider.id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $remoteId || $response->json('provider.rfc') !== $supplier->rfc) {
            return 'Farmasoma no devolvió una confirmación válida del proveedor.';
        }

        $supplier->forceFill(['farmasoma_provider_id' => $remoteId])->save();

        return null;
    }

    private function catalog(): array
    {
        if (! $this->purchaseOrders->isEligible(User::find($this->buyerId()))) {
            return ['error' => 'Configura una cuenta de Prodifem activa con rol Admin y puesto Responsable sanitario.'];
        }

        if (! $this->purchaseOrders->canConnectTo($this->url()) || blank(config('services.purchase_orders.token'))) {
            return ['error' => 'Falta configurar la conexión de proveedores con Farmasoma.'];
        }

        try {
            $response = $this->request()->get($this->url(), ['creator_id' => (string) $this->buyerId()]);
        } catch (ConnectionException) {
            return ['error' => 'No se pudo consultar el catálogo de Farmasoma.'];
        }

        if (! $response->successful()) {
            return ['error' => $this->responseError($response)];
        }

        $suppliers = $response->json('suppliers');
        $linkId = $response->json('link_id');
        if (! is_array($suppliers) || ! array_is_list($suppliers) || ! is_string($linkId) || ! Str::isUuid($linkId)
            || collect($suppliers)->contains(fn ($row) => ! is_array($row))) {
            return ['error' => 'Farmasoma devolvió un catálogo de proveedores inválido.'];
        }

        return ['suppliers' => $suppliers, 'link_id' => $linkId];
    }

    private function request(): PendingRequest
    {
        return $this->purchaseOrders->client(trim((string) config('services.purchase_orders.token')));
    }

    private function url(): string
    {
        $url = trim((string) config('services.purchase_orders.api_url'));

        return $url === '' ? '' : rtrim($url, '/').'/suppliers';
    }

    private function responseError(Response $response): string
    {
        return match ($response->status()) {
            401 => 'Farmasoma rechazó el token de integración.',
            403 => 'Revisa el vínculo del comprador de Prodifem y su permiso de Alta de Proveedor en Farmasoma.',
            409 => 'Farmasoma detectó un conflicto en el vínculo o en el RFC del proveedor.',
            422 => 'Farmasoma rechazó los datos del proveedor. Revisa su ficha antes de reintentar.',
            default => 'Farmasoma no pudo completar la sincronización. Intenta nuevamente.',
        };
    }
}
