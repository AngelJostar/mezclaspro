<?php

namespace App\Services;

use App\Models\Nutricionales\Input;

class NutritionComponentQuantity
{
    public static function catalogUnit(Input $input, string $npt): string
    {
        return match (true) {
            $npt === 'ADULT' && in_array((int) $input->category_id, [1, 2, 3], true) => 'g/día',
            $npt === 'ADULT' && (int) $input->category_id === 4 => 'mEq/día',
            default => trim((string) $input->unidad),
        };
    }

    public static function offersMilliliters(int $id, int $category, string $unit, float $multiplier, float $divisor): bool
    {
        return $id !== 40 && !in_array($category, [6, 7, 10, 11], true)
            && strtolower(trim($unit)) !== 'ml' && $multiplier > 0 && $divisor > 0;
    }

    public static function convert(Input $input, float $quantity, mixed $captureMode, string $npt, float $weight): array
    {
        $category = (int) $input->category_id;
        $multiplier = (float) $input->mult;
        $divisor = (float) $input->div;
        if ($multiplier <= 0 || $divisor <= 0) {
            throw new \DomainException('Falta un factor de conversión válido en el catálogo.');
        }

        $unit = self::catalogUnit($input, $npt);
        $weighted = $npt === 'INF' && in_array($category, [1, 2, 3, 4, 8], true);
        $weightFactor = $weighted ? $weight : 1.0;
        if ($weightFactor <= 0) {
            throw new \DomainException('Captura un peso válido para convertir el componente.');
        }

        $mlPerUnit = $weightFactor * $multiplier / $divisor;
        if ($captureMode === 'ml') {
            if (!self::offersMilliliters((int) $input->id, $category, (string) $input->unidad, $multiplier, $divisor)) {
                throw new \DomainException('Este componente no admite captura directa en mL.');
            }
            $canonical = $quantity / $mlPerUnit;
            $volume = $quantity;
            $capturedUnit = 'mL';
        } elseif ($captureMode === 'catalog') {
            $canonical = $quantity;
            $volume = $canonical * $mlPerUnit;
            $capturedUnit = $unit;
        } else {
            throw new \DomainException('Selecciona una unidad de captura válida.');
        }

        if (!is_finite($volume) || !is_finite($canonical)) {
            throw new \DomainException('No fue posible calcular una cantidad válida para el componente.');
        }

        return [
            'quantity' => $canonical, 'unit' => $unit, 'weight_factor_applied' => $weighted,
            'total_amount' => $canonical * $weightFactor, 'volume_ml' => $volume,
            'captured_quantity' => $quantity, 'captured_unit' => $capturedUnit,
            'capture_mode' => $captureMode, 'ml_per_unit' => $mlPerUnit,
        ];
    }
}
