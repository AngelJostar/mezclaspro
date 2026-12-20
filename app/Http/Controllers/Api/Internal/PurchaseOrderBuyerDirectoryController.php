<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Integrations\PurchaseOrders\PurchaseOrderSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderBuyerDirectoryController extends Controller
{
    public function __invoke(Request $request, PurchaseOrderSyncService $syncService): JsonResponse
    {
        $token = trim((string) config('services.purchase_orders.token'));
        if ($token === '') {
            return response()->json(['message' => 'La integración de órdenes está desactivada.'], 503);
        }

        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'El token de integración no es válido.'], 401);
        }

        $buyers = User::query()
            ->with(['roles', 'personnelProfile'])
            ->where('is_active', true)
            ->whereNotNull('username')
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'Admin'))
            ->orderBy('name')->orderBy('lastname')
            ->get()
            ->filter(fn (User $user) => $syncService->isEligible($user))
            ->map(fn (User $user) => [
                'id' => (string) $user->getKey(),
                'name' => trim($user->name.' '.$user->lastname),
                'username' => $user->username,
            ])
            ->values();

        return response()->json(['buyers' => $buyers])->header('Cache-Control', 'private, no-store');
    }
}
