<?php

namespace Tests\Feature;

use App\Models\HospitalQuotationRequest;
use App\Models\KliniNptLink;
use App\Models\RequestQuotation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\RequestQuotationCaptureData;
use Tests\TestCase;

class KliniNptQuoteCommercialTest extends TestCase
{
    public function test_linked_hospital_uses_native_prices_and_saves_only_a_hospital_quote(): void
    {
        $user = RequestQuotationCaptureData::seed();
        $ordersBefore = DB::table('solicituds')->count();
        foreach (['hospitals', 'nutrition_medicines_catalog', 'nutrition_medicine_presentations'] as $table) {
            Schema::table($table, fn (Blueprint $schema) => $schema->string('external_code')->nullable());
        }
        Schema::table('hospitals', fn (Blueprint $schema) => $schema->string('clues')->nullable());
        foreach ([
            '2026_12_18_190000_create_klini_npt_links_table.php',
            '2026_10_02_000004_create_hospital_quotation_requests_table.php',
            '2026_10_02_000006_add_capture_data_to_hospital_quotation_requests.php',
            '2026_12_19_210000_add_klini_fields_to_hospital_quotation_requests.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        if (! Schema::hasTable('personal_access_tokens')) {
            (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        }
        DB::table('hospitals')->where('id', 1)->update(['external_code' => 'HOSPITAL-QA', 'clues' => 'QA001']);
        DB::table('nutrition_medicines_catalog')->where('id', 1)->update(['external_code' => 'NUT-QA']);
        DB::table('nutrition_medicine_presentations')->where('id', 1)->update(['external_code' => 'PRESENT-QA']);
        DB::table('nutrition_medicine_presentations')->insert(['id' => 99, 'nutrition_medicine_catalog_id' => 1, 'presentacion' => 'Frasco QA 10 mL',
            'presentacion_ml' => 10, 'denominacion_comercial' => 'Marca QA', 'is_available' => 1, 'external_code' => 'PRESENT-99']);
        DB::table('nutri_medicine_list_items')->insert(['nutri_medicine_list_id' => 1, 'nutrition_medicine_presentation_id' => 99, 'precio_ml' => 3, 'charge_by' => 'frasco']);
        $link = KliniNptLink::create(['id' => (string) Str::uuid(), 'hospital_id' => 1, 'integration_user_id' => $user->id, 'clues' => 'QA001',
            'klini_unit_reference' => '54', 'klini_unit_name' => 'Hospital QA', 'expires_at' => now()->addHour(), 'status' => 'accepted']);
        $seller = \App\Models\User::findOrFail(2);
        $seller->forceFill(['is_active' => true])->save();
        $seller->syncRoles(\Spatie\Permission\Models\Role::findOrCreate('Vendedor', 'web'));
        \App\Models\Hospital::findOrFail(1)->salespeople()->syncWithoutDetaching([$seller->id]);
        $token = $user->createToken('qa', ['npt-links:manage'])->plainTextToken;
        Auth::guard('web')->logout();
        Auth::forgetGuards();
        $this->withToken($token)->withHeader('X-Klini-Npt-Link', $link->id);

        $url = '/api/internal/v1/npt-quotes/commercial';
        $catalogResponse = $this->getJson($url.'/catalog')->assertOk()->assertJsonPath('data.hospital_code', 'HOSPITAL-QA')
            ->assertJsonPath('data.billing_mode', 'mixed')->assertJsonCount(2, 'data.products');
        $medicine = $catalogResponse->json('data.products.0.name');
        // Como en MezclasPro, la receta es independiente de las presentaciones elegidas.
        $payload = ['hospital_code' => 'HOSPITAL-QA', 'mixtures' => [
            ['recipe' => [['medicine' => $medicine, 'volume_ml' => 2]], 'items' => [['product_id' => 1, 'presentation_id' => 1, 'quantity' => 2]]],
            ['recipe' => [['medicine' => $medicine, 'volume_ml' => 11]], 'items' => [['product_id' => 1, 'presentation_id' => 99, 'quantity' => 2]]],
        ]];
        // Otro medicamento del catálogo: existe y tiene precio, pero no es parte de la receta de la mezcla.
        DB::table('nutrition_medicines_catalog')->insert(['id' => 6, 'denominacion_generica' => 'Otro componente QA', 'is_active' => 1, 'category_id' => 1, 'external_code' => 'NUT-QA-2']);
        DB::table('nutrition_medicine_presentations')->insert(['id' => 100, 'nutrition_medicine_catalog_id' => 6, 'presentacion' => 'Frasco 100 ml',
            'presentacion_ml' => 100, 'denominacion_comercial' => 'Marca nutricional', 'is_available' => 1, 'external_code' => 'PRESENT-100']);
        DB::table('nutri_medicine_list_items')->insert(['nutri_medicine_list_id' => 1, 'nutrition_medicine_presentation_id' => 100, 'precio_ml' => 10, 'charge_by' => 'ml']);
        $unrelated = $payload;
        $unrelated['mixtures'][0]['items'][] = ['product_id' => 6, 'presentation_id' => 100, 'quantity' => 1];
        $this->postJson($url.'/preview', $unrelated)->assertUnprocessable()->assertJsonValidationErrors('mixtures');
        $this->postJson($url.'/preview', $payload)->assertOk();
        $split = $payload;
        $split['mixtures'][0]['items'][] = ['product_id' => 1, 'presentation_id' => 99, 'quantity' => 1];
        $this->postJson($url.'/preview', $split)->assertOk()->assertJsonPath('data.pricing.mixture_totals.1', 29 + 30);
        $unknown = $payload;
        $unknown['mixtures'][0]['recipe'][0]['medicine'] = 'MEDICAMENTO INEXISTENTE';
        $this->postJson($url.'/preview', $unknown)->assertUnprocessable()->assertJsonValidationErrors('mixtures');
        $duplicate = $payload;
        $duplicate['mixtures'][0]['recipe'][] = ['medicine' => strtoupper($medicine), 'volume_ml' => 1];
        $this->postJson($url.'/preview', $duplicate)->assertUnprocessable();
        $legacy = $payload;
        $legacy['mixtures'][0]['items'][0]['volume_ml'] = 2;
        $this->postJson($url.'/preview', $legacy)->assertUnprocessable();
        $this->postJson($url.'/preview', array_replace($payload, ['hospital_code' => 'OTRO']))->assertForbidden();
        $invalid = $payload;
        $invalid['mixtures'][1]['items'][0]['product_id'] = 2;
        $this->postJson($url.'/preview', $invalid)->assertUnprocessable();
        $invalid = $payload;
        $invalid['mixtures'][1]['items'][0]['quantity'] = 1.5;
        $this->postJson($url.'/preview', $invalid)->assertUnprocessable();
        $invalid = $payload;
        $invalid['mixtures'][0]['items'][0]['unit_price_override'] = 0.01;
        $this->postJson($url.'/preview', $invalid)->assertUnprocessable();
        $preview = $this->postJson($url.'/preview', $payload)->assertOk()
            ->assertJsonPath('data.pricing.lines.0.unit_price', 2)->assertJsonPath('data.pricing.lines.1.unit_price', 30)
            ->assertJsonPath('data.pricing.mixture_totals.1', 29)->assertJsonPath('data.pricing.mixture_totals.2', 85)
            ->assertJsonPath('data.pricing.total', 114)->json('data.pricing');
        $this->assertDatabaseCount('hospital_quotation_requests', 0);

        $this->postJson($url.'/preview', $payload + ['patient_name' => 'Ana'])->assertUnprocessable();
        $final = $payload + ['id' => (string) Str::uuid(), 'folio' => 'COT-QA-DESGLOSE', 'pricing_token' => $preview['pricing_token'],
            'patient_name' => 'Gabriela', 'patient_paternal_surname' => 'Salinas Vega', 'patient_platform_id' => 'UCI-QA-1',
            'observations' => 'Urgente para la guardia.'];
        DB::table('nutri_medicine_list_items')->where('nutrition_medicine_presentation_id', 1)->update(['precio_ml' => 4]);
        $this->postJson($url, $final)->assertUnprocessable()->assertJsonValidationErrors('pricing_token');
        $this->assertDatabaseCount('hospital_quotation_requests', 0);
        $final['pricing_token'] = $this->postJson($url.'/preview', $payload)->assertOk()->json('data.pricing.pricing_token');
        $this->postJson($url, $final)->assertOk()->assertJsonPath('data.folio', 'SC-000001')
            ->assertJsonPath('data.pricing.total', 118)->assertJsonPath('data.total_cents', 11800);
        $this->postJson($url, $final)->assertOk()->assertJsonPath('data.folio', 'SC-000001')->assertJsonPath('data.total_cents', 11800);
        $record = HospitalQuotationRequest::sole();
        // Igual que "Generar cotización": queda enviada en Cotizaciones, con el importe ya fijado y una sola vez aunque se reintente.
        $quotation = RequestQuotation::findOrFail($record->quotation_id);
        $this->assertSame('enviada', $quotation->status);
        $this->assertNotNull($quotation->sent_at);
        $this->assertSame('nutricionales', $quotation->category);
        $this->assertSame('118.00', $quotation->total);
        $this->assertSame(11800, (int) $record->klini_total_cents);
        $this->assertSame($quotation->folio, $this->postJson($url, $final)->json('data.quotation_folio'));
        $this->assertSame(1, RequestQuotation::where('submission_key', $final['id'])->count());
        $this->assertSame($record->id, $quotation->clinical_data['hospital_request_id']);
        $this->assertSame('Gabriela Salinas Vega', $quotation->patient_name);
        $this->assertSame('Urgente para la guardia.', $quotation->clinical_data['observations']);
        $this->assertSame($seller->id, (int) $record->seller_id);
        $this->assertSame($seller->id, (int) $quotation->seller_id);
        $this->assertSame(1, $seller->notifications()->where('data->quotation_id', $quotation->id)->count());
        // Se registra igual que en una captura local, y el listado lo muestra desde estos mismos campos.
        $this->assertSame('Gabriela Salinas Vega', $record->patient_name);
        $this->assertSame('Urgente para la guardia.', $record->observations);
        $this->assertSame('UCI-QA-1', $record->capture_data['clinical_data']['patient_platform_id']);
        $this->assertSame('frasco', $record->items[1]['unit']);
        // La autorización es solo de Prodifem: la API no ofrece decidir desde Klini y únicamente refleja el estado.
        $show = fn (string $id) => $this->getJson('/api/internal/v1/npt-quotes/'.$id);
        $show($final['id'])->assertOk()->assertJsonPath('data.authorization.status', 'pending')->assertJsonPath('data.authorization.at', null)
            ->assertJsonPath('data.quotation_folio', $quotation->folio);
        $this->postJson($url.'/'.$final['id'].'/decision', ['hospital_code' => 'HOSPITAL-QA', 'decision' => 'approved'])->assertNotFound();

        // La pantalla de Cotizaciones detecta la cotización llegada desde Klini sin recargar a mano.
        $this->flushHeaders();
        Auth::forgetGuards();
        $refresh = ['X-Quotation-Refresh' => '1'];
        $signature = $this->actingAs($seller)->getJson('/admin/solicitudes/cotizacion', $refresh)->assertOk()->json('signature');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $signature);
        $this->assertSame($signature, $this->getJson('/admin/solicitudes/cotizacion', $refresh)->json('signature'));
        $quotation->forceFill(['total' => 119])->save();
        $this->assertNotSame($signature, $this->getJson('/admin/solicitudes/cotizacion', $refresh)->json('signature'));
        $this->assertDatabaseCount('solicituds', $ordersBefore);
        $this->assertDatabaseCount('request_quotations', 6); // Fixtures más la cotización generada desde Klini.
        // Prodifem autoriza desde su listado y Klini la ve autorizada al consultar la cotización.
        Auth::forgetGuards();
        foreach (['nutricionales_solicitudes_index', 'nutricionales_solicitudes_update'] as $permission) {
            $user->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        $user = $user->fresh();
        $this->actingAs($user)->postJson(route('admin.solicitudes.cotizacion.authorize', $quotation))->assertOk();
        $this->assertSame('autorizada', $quotation->refresh()->status);
        $this->assertSame($user->id, (int) $quotation->authorized_by);
        $this->assertSame(2, $seller->notifications()->where('data->quotation_id', $quotation->id)->count());
        Auth::forgetGuards();
        $this->flushHeaders();
        $this->withToken($token)->withHeader('X-Klini-Npt-Link', $link->id);
        $show($final['id'])->assertJsonPath('data.authorization.status', 'authorized')
            ->assertJsonPath('data.authorization.at', $quotation->authorized_at->toIso8601String());
        $this->assertDatabaseCount('solicituds', $ordersBefore);
    }
}
