<?php

namespace App\Console\Commands;

use App\Services\Integrations\PurchaseOrders\SupplierSyncService;
use Illuminate\Console\Command;

class ImportFarmasomaSuppliers extends Command
{
    protected $signature = 'suppliers:import-farmasoma';

    protected $description = 'Importa a MezclasPro el catálogo del comprador de Prodifem vinculado en Farmasoma';

    public function handle(SupplierSyncService $suppliers): int
    {
        $result = $suppliers->pull();
        if (isset($result['error'])) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        $this->info("Proveedores nuevos: {$result['imported']}. Fichas vinculadas: {$result['matched']}.");

        return self::SUCCESS;
    }
}
