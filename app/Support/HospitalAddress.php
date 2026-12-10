<?php

namespace App\Support;

use App\Models\Hospital;
use Illuminate\Http\Request;

class HospitalAddress
{
    public const FIELDS = ['street', 'exterior_number', 'interior_number', 'municipality', 'state', 'postal_code', 'neighborhood', 'country'];

    public static function values(Hospital $hospital): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = (string) ($hospital->getAttribute($field) ?? '');
        }
        return $values;
    }

    public static function format(array $values): string
    {
        $street = trim(implode(' ', array_filter([
            $values['street'] ?? '', $values['exterior_number'] ?? '',
            filled($values['interior_number'] ?? null) ? 'Int. '.$values['interior_number'] : '',
        ], fn ($value) => filled($value))));

        return implode(', ', array_filter([
            $street, $values['neighborhood'] ?? '', $values['municipality'] ?? '',
            $values['state'] ?? '', filled($values['postal_code'] ?? null) ? 'C.P. '.$values['postal_code'] : '',
            $values['country'] ?? '',
        ], fn ($value) => filled($value)));
    }

    public static function validated(Request $request): array
    {
        $rules = [];
        foreach (['street' => 255, 'exterior_number' => 50, 'interior_number' => 50,
            'municipality' => 150, 'state' => 100, 'postal_code' => 10, 'neighborhood' => 150, 'country' => 100] as $field => $length) {
            $rules[$field] = [in_array($field, ['interior_number', 'neighborhood'], true) ? 'nullable' : 'required', 'string', 'max:'.$length];
        }
        $values = $request->validate($rules, [], [
            'street' => 'calle', 'exterior_number' => 'número exterior', 'interior_number' => 'número interior',
            'municipality' => 'alcaldía o municipio', 'state' => 'estado', 'postal_code' => 'código postal',
            'neighborhood' => 'colonia', 'country' => 'país',
        ]);
        foreach (self::FIELDS as $field) {
            $values[$field] = trim((string) ($values[$field] ?? ''));
        }
        return $values + [
            'street_number' => trim($values['street'].' '.$values['exterior_number']
                .($values['interior_number'] !== '' ? ' Int. '.$values['interior_number'] : '')),
            'adress' => self::format($values),
        ];
    }

    public static function version(Hospital $hospital): string
    {
        return hash('sha256', json_encode([self::values($hospital), $hospital->adress, $hospital->street_number], JSON_THROW_ON_ERROR));
    }
}
