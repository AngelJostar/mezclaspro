<?php

namespace Tests\Fixtures;

use App\Models\AiAgent;
use App\Models\Oncologicos\LaboratoryPurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AgentPurchaseData
{
    public static function seed(int $count = 3): AiAgent
    {
        AgentCenter::seed(); // Requires a temporary SQLite database in memory.
        DB::table('laboratories')->insert([['id' => 1, 'nombre' => 'Central A'], ['id' => 2, 'nombre' => 'Central B']]);
        foreach (['2026_08_11_000004_create_laboratory_purchase_orders_table.php', '2026_08_11_000006_expand_laboratory_purchase_orders.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $agent = AiAgent::create(['name' => 'Compras y proveedores']);
        $buyer = User::forceCreate(['name' => 'María Compras']);
        $other = User::forceCreate(['name' => 'Carlos Almacén']);
        for ($index = 1; $index <= $count; $index++) {
            $items = match ($index) {
                1 => [
                    ['description' => 'Insumo de prueba A · Caja de 20 piezas', 'quantity' => 3, 'unit_price' => 125.50, 'subtotal' => 376.50],
                    ['description' => 'Insumo de prueba B', 'quantity' => 1.25, 'unit_price' => 10, 'subtotal' => 12.50],
                ],
                2 => [['description' => 'Insumo sin precio cotizado', 'quantity' => 8, 'unit_price' => null, 'subtotal' => null]],
                3 => null,
                default => [['description' => 'Producto adicional '.$index, 'quantity' => 2, 'unit_price' => 20, 'subtotal' => 40]],
            };
            LaboratoryPurchaseOrder::create([
                'laboratory_id' => $index === 1 ? 1 : 2, 'folio' => 'OC-PRUEBA-'.str_pad($index, 3, '0', STR_PAD_LEFT),
                'supplier' => $index === 1 ? 'Proveedor Alfa' : 'Proveedor Beta',
                'created_by' => $index === 1 ? $buyer->id : ($index === 3 ? null : $other->id),
                'prepared_by' => $index === 3 ? 'Solicitante histórico' : 'Nombre alternativo',
                'requested_at' => $index === 1 ? '2026-12-11' : ($index === 2 ? '2026-12-10' : '2026-12-01'),
                'details' => 'Descripción histórica de compra '.$index,
                'status' => $index === 2 ? 'pendiente_revision' : ($index === 3 ? 'cancelada' : 'enviada'),
                'items' => $items, 'discount' => 10, 'tax_rate' => 16, 'total' => 999,
            ]);
        }
        return $agent;
    }
}
