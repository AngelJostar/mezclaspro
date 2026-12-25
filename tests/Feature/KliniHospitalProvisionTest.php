<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\Institucion;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\KliniNptLinkHospital;
use Tests\TestCase;

class KliniHospitalProvisionTest extends TestCase
{
    private const URL = '/api/internal/v1/klini-npt-links/provision';

    private function seedSystem(): User
    {
        [, $client] = KliniNptLinkHospital::seed();
        foreach ([
            'internal_key' => 'string', 'unit_type' => 'string', 'care_level' => 'string', 'state' => 'string',
            'municipality' => 'string', 'country' => 'string', 'latitude' => 'float', 'longitude' => 'float',
            'service_nutrition' => 'boolean', 'service_lines_configured' => 'boolean',
        ] as $column => $type) {
            if (! Schema::hasColumn('hospitals', $column)) {
                Schema::table('hospitals', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }
        Schema::table('users', fn (Blueprint $table) => $table->string('lastname')->nullable());
        (require database_path('migrations/2026_12_21_190000_add_klini_internal_key_to_clientes.php'))->up();
        Auth::guard('web')->logout();

        return $client;
    }

    private function body(string $unit = '7', array $extra = []): array
    {
        return array_replace([
            'id' => (string) Str::uuid(), 'klini_unit_reference' => $unit, 'klini_unit_name' => 'Hospital Klini '.$unit,
            'klini_actor_reference' => '1', 'unit' => ['municipality' => 'Temoaya', 'state' => 'Estado de Mexico'],
            'institution' => ['reference' => '3', 'name' => 'IMSS Bienestar'],
        ], $extra);
    }

    public function test_it_creates_institution_hospital_and_link_once_without_clues_or_approval(): void
    {
        $client = $this->seedSystem();
        $token = $client->createToken('admin', ['npt-links:activate'])->plainTextToken;
        $body = $this->body();

        $first = $this->withToken($token)->postJson(self::URL, $body)->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.npt_enabled', false)
            ->assertJsonPath('data.external_code', null)->assertJsonPath('data.internal_key', 'KLINI-H-7');
        // Un reintento, incluso con otro UUID, devuelve el mismo vínculo.
        $this->postJson(self::URL, $this->body())->assertOk()->assertJsonPath('data.id', $body['id']);
        $this->postJson(self::URL, $this->body('8'))->assertOk();

        $hospital = Hospital::findOrFail($first->json('data.hospital_id'));
        $this->assertNull($hospital->clues);
        $this->assertSame(2, Hospital::where('internal_key', 'like', 'KLINI-H-%')->count());
        $institution = Institucion::where('internal_key', 'KLINI-I-3')->sole();
        $this->assertSame(2, $institution->hospitals()->count());
        $this->assertSame(1, User::where('hospital_id', $hospital->id)->count());
        $this->assertDatabaseHas('klini_hospital_links', ['id' => $body['id'], 'hospital_id' => $hospital->id]);
    }

    public function test_an_unlinked_hospital_with_the_same_name_or_clues_is_not_duplicated(): void
    {
        $client = $this->seedSystem();
        $token = $client->createToken('admin', ['npt-links:activate'])->plainTextToken;
        $institution = Institucion::create(['nombre' => 'IMSS Bienestar', 'razon_social' => 'IMSS']);
        $byName = Hospital::create(['name' => 'HOSPITAL  KLINÍ 7', 'adress' => 'QA', 'is_active' => true]);
        $institution->hospitals()->attach($byName->id);
        $byClues = Hospital::create(['name' => 'Otro nombre', 'adress' => 'QA', 'is_active' => true]);
        $byClues->update(['clues' => 'MCIMB000123']);
        $total = Hospital::count();

        $response = $this->withToken($token)->postJson(self::URL, $this->body())->assertStatus(409);
        $this->assertStringContainsString('#'.$byName->id, $response->json('message'));
        $this->postJson(self::URL, $this->body('8', ['unit' => ['clues' => ' mcimb000123 ']]))->assertStatus(409);
        $this->assertSame($total, Hospital::count());
        $this->assertDatabaseCount('klini_hospital_links', 0);
        $this->assertNull($institution->fresh()->internal_key);

        // El mismo nombre en otra institución es un hospital distinto.
        $this->postJson(self::URL, $this->body('7', ['institution' => ['reference' => '9', 'name' => 'Otra institución']]))->assertOk();
    }

    public function test_npt_is_enabled_on_a_later_call_once_the_hospital_has_a_nutrition_list(): void
    {
        $client = $this->seedSystem();
        $token = $client->createToken('admin', ['npt-links:activate'])->plainTextToken;
        $body = $this->body();
        $id = $this->withToken($token)->postJson(self::URL, $body)->assertOk()->json('data.hospital_id');

        Hospital::findOrFail($id)->update(['nutri_medicine_list_id' => 1]);
        $this->postJson(self::URL, $body)->assertOk()->assertJsonPath('data.npt_enabled', true)
            ->assertJsonPath('data.external_code', 'KL-NPT-'.strtoupper($body['id']));
        $this->assertDatabaseHas('klini_npt_links', ['id' => $body['id'], 'status' => 'accepted']);
        $this->assertDatabaseCount('klini_npt_links', 1);
    }

    public function test_an_existing_institution_with_the_same_name_is_reused_and_order_tokens_cannot_provision(): void
    {
        $client = $this->seedSystem();
        $existing = Institucion::create(['nombre' => 'imss bienestar ', 'razon_social' => 'IMSS']);
        $orders = $client->createToken('orders', ['npt-links:manage', 'catalogs:read'])->plainTextToken;
        $admin = $client->createToken('admin', ['npt-links:activate'])->plainTextToken;

        $this->withToken($orders)->postJson(self::URL, $this->body())->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($admin)->postJson(self::URL, $this->body())->assertOk();

        $this->assertSame('KLINI-I-3', $existing->fresh()->internal_key);
        $this->assertSame(1, Institucion::whereRaw('UPPER(TRIM(nombre)) = ?', ['IMSS BIENESTAR'])->count());
    }
}
