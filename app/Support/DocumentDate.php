<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;

final class DocumentDate
{
    public static function format(DateTimeInterface|string|null $value, bool $withTime = false): string
    {
        if (blank($value)) {
            return '—';
        }

        try {
            $date = Carbon::parse($value)->locale('es_MX');
        } catch (InvalidFormatException) {
            return '—';
        }

        $month = rtrim($date->translatedFormat('M'), '.');

        return $date->format('d').'-'.$month.'-'.$date->format($withTime ? 'y H:i' : 'y');
    }
}
