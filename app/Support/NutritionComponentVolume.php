<?php

namespace App\Support;

final class NutritionComponentVolume
{
    public static function isUsed(object $component): bool
    {
        $baseVolume = $component->valor_ml ?? null;
        $overfillVolume = $component->valor_sobrellenado ?? null;

        if ($baseVolume === null && $overfillVolume === null) {
            return (float) ($component->valor ?? 0) > 0;
        }

        return (float) $baseVolume > 0 || (float) $overfillVolume > 0;
    }
}
