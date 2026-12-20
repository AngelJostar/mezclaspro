<?php

namespace App\Services\Integrations\DrSam;

use App\Models\Nutricionales\Input;
use App\Services\NutritionComponentQuantity;
use DomainException;
use Illuminate\Support\Str;

final class NptCapture
{
    public const MODES = ['INF', 'ADULT'];

    public static function options(Input $input, string $mode): array
    {
        $population = Str::lower(Str::ascii(trim((string) $input->tipo_input)));
        if (! in_array($mode, self::MODES, true) || ! in_array($population, $mode === 'INF'
            ? ['', 'ambos', 'nino', 'pediatrico'] : ['', 'ambos', 'adulto'], true)
            || blank($input->unidad) || in_array((int) $input->category_id, [6, 10, 11], true)
            || (int) $input->id === 40 || (float) $input->mult <= 0 || (float) $input->div <= 0) {
            return [];
        }

        if (strtolower(trim($input->unidad)) === 'ml') {
            return ['ml'];
        }

        $units = [NutritionComponentQuantity::catalogUnit($input, $mode)];
        if (NutritionComponentQuantity::offersMilliliters($input->id, $input->category_id, $input->unidad, (float) $input->mult, (float) $input->div)) {
            $units[] = 'ml';
        }

        return $units;
    }

    public static function resolve(Input $input, array $item, string $mode, float $weight): array
    {
        if (! in_array($item['unit'], self::options($input, $mode), true)) {
            throw new DomainException('La unidad o el componente no están disponibles para el tipo de NPT seleccionado.');
        }

        $quantity = (float) $item['quantity'];
        $capture = $item['unit'] === 'ml' && strtolower(trim($input->unidad)) !== 'ml' ? 'ml' : 'catalog';
        if ($item['unit'] === 'ml' && $capture === 'catalog') {
            // The integration's ml unit is absolute even for native mL inputs with catalog factors.
            $quantity /= NutritionComponentQuantity::convert($input, 1, 'catalog', $mode, $weight)['ml_per_unit'];
        }

        return NutritionComponentQuantity::convert($input, $quantity, $capture, $mode, $weight)
            + ['capture_quantity' => $quantity];
    }
}
