<?php

namespace Tests\Fixtures;

use App\Support\HospitalAddress;

class HospitalGeneralForm
{
    public static function seed(): array
    {
        $fixture = InstitutionHospitalFields::seed();
        foreach ([
            '2026_08_19_000004_add_free_text_to_hospitals_table.php',
            '2026_08_19_000005_add_google_maps_url_to_hospitals_table.php',
            '2026_08_19_000006_add_country_to_hospitals_table.php',
            '2026_09_03_000001_add_fiscal_fields_to_hospitals_table.php',
            '2026_12_09_120000_add_structured_address_to_hospitals.php',
        ] as $migration) (require database_path('migrations/'.$migration))->up();
        $fixture['hospital']->update(self::profile() + self::address() + [
            'adress' => HospitalAddress::format(self::address()),
            'latitude' => 19.4, 'longitude' => -99.1,
        ]);
        $fixture['account'] = HospitalCredentialList::account($fixture['hospital'], 'hospital.actual', 'Actual-password9');
        return $fixture;
    }

    public static function address(): array
    {
        return ['street' => 'Avenida Salud', 'exterior_number' => '120-B', 'interior_number' => '0',
            'municipality' => 'Benito Juárez', 'state' => 'Ciudad de México', 'postal_code' => '01234',
            'neighborhood' => 'Del Valle', 'country' => 'México'];
    }

    public static function profile(): array
    {
        return ['short_name' => 'Hospital Prueba', 'internal_key' => 'H-001', 'unit_type' => 'Hospital general',
            'care_level' => 'Segundo nivel', 'fiscal_name' => 'Hospital Fiscal SA', 'rfc' => 'HFS010101AAA',
            'fiscal_regime' => '601', 'cfdi_use' => 'G03', 'billing_email' => 'facturas@example.test',
            'billing_phone' => '5550001000', 'clues' => 'CLUES-001', 'free_text' => 'Notas del hospital',
            'google_maps_url' => 'https://maps.google.com/?q=19.4,-99.1',
            'contact_name' => 'Contacto de prueba', 'contact_position' => 'Administración',
            'phone' => '5550002000', 'email' => 'hospital@example.test', 'reception_hours' => '08:00 - 18:00',
            'operation_days' => ['Lunes', 'Viernes'], 'service_oncology' => true,
            'service_antibiotics' => false, 'service_nutrition' => true, 'is_active' => true];
    }
}
