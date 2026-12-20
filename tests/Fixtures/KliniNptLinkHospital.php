<?php

namespace Tests\Fixtures;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class KliniNptLinkHospital
{
    public static function seed(): array
    {
        config(['database.default' => 'npt_links_test', 'database.connections.npt_links_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        $admin = HospitalCredentialList::seed()->refresh();
        Schema::table('hospitals', function (Blueprint $table) {
            $table->string('external_code')->nullable();
            $table->string('clues')->nullable();
            $table->unsignedBigInteger('nutri_medicine_list_id')->nullable();
            $table->unsignedBigInteger('onco_medicine_list_id')->nullable();
            $table->boolean('access_is_active')->default(true);
        });
        Schema::table('clientes', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        Schema::create('nutri_medicine_lists', function (Blueprint $table) {
            $table->id(); $table->boolean('is_active'); $table->timestamps();
        });
        Schema::create('nutri_medicine_list_items', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('nutri_medicine_list_id'); $table->boolean('is_active');
            $table->unsignedBigInteger('nutrition_medicine_presentation_id')->nullable();
        });
        Schema::create('nutrition_medicines_catalog', function (Blueprint $table) {
            $table->id(); $table->string('external_code'); $table->boolean('is_active');
        });
        Schema::create('nutrition_medicine_presentations', function (Blueprint $table) {
            $table->id(); $table->string('external_code'); $table->unsignedBigInteger('nutrition_medicine_catalog_id'); $table->boolean('is_available');
        });
        DB::table('nutri_medicine_lists')->insert(['id' => 1, 'is_active' => true, 'updated_at' => now()]);
        (require database_path('migrations/2026_12_18_190000_create_klini_npt_links_table.php'))->up();
        (require database_path('migrations/2026_12_18_200000_add_direct_activation_to_klini_npt_links.php'))->up();
        (require database_path('migrations/2026_12_19_190000_create_klini_hospital_link_revocations.php'))->up();
        // Esquema real: la solicitud de Klini ahora genera una cotización enviada y su historial de eventos.
        foreach (['2026_09_22_000001_create_request_quotations_table.php', '2026_09_22_000002_add_capture_to_request_quotations.php',
            '2026_09_22_000004_add_seller_to_request_quotations.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        foreach (['2026_10_02_000004_create_hospital_quotation_requests_table.php', '2026_10_02_000006_add_capture_data_to_hospital_quotation_requests.php', '2026_12_19_210000_add_klini_fields_to_hospital_quotation_requests.php', '2026_10_02_000005_create_quotation_workflow_events_table.php', '2024_05_21_124030_create_notifications_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('tokenable'); $table->string('name');
            $table->string('token', 64)->unique(); $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable(); $table->timestamp('expires_at')->nullable(); $table->timestamps();
        });
        $hospital = HospitalCredentialList::hospital('Hospital central QA');
        $hospital->update(['external_code' => 'QA-EXT', 'clues' => 'QA001', 'nutri_medicine_list_id' => 1]);
        $client = HospitalCredentialList::account($hospital, 'npt.qa')->refresh();

        return [$admin, $client];
    }
}
