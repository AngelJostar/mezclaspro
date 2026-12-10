<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\RouteHospitalAssignments;
use Tests\TestCase;

class DistributionRouteHospitalTest extends TestCase
{
    private array $fixture;
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = RouteHospitalAssignments::seed();
        $this->actingAs($this->fixture['manager']);
    }
    private function url(): string
    {
        return route('admin.distribution.routes.hospitals.edit', $this->fixture['route']);
    }
    private function payload(array $keys): array
    {
        return ['version' => $this->getJson($this->url())->assertOk()->json('version'),
            'hospital_ids' => array_map(fn ($key) => $this->fixture[$key]->id, $keys)];
    }
    public function test_all_hospitals_and_institutions_are_visible_with_current_route_and_availability(): void
    {
        $data = $this->getJson($this->url())->assertOk()->assertJsonCount(5, 'hospitals')->assertJsonCount(4, 'institutions')->json();
        $hospitals = collect($data['hospitals'])->keyBy('id');
        $this->assertTrue($hospitals[$this->fixture['hospital']->id]['assigned']);
        $this->assertTrue($hospitals[$this->fixture['inactive']->id]['selectable']);
        $this->assertFalse($hospitals[$this->fixture['otherHospital']->id]['selectable']);
        $this->assertSame('Ruta nueva · R-002', $hospitals[$this->fixture['otherHospital']->id]['route_names']);
        $this->assertSame('', $hospitals[$this->fixture['free']->id]['route_names']);
        $this->assertStringNotContainsString('password', json_encode($data));
        $html = RouteHospitalAssignments::renderIndex();
        $this->assertStringContainsString('data-route-hospitals-open', $html);
        $this->assertLessThan(strpos($html, 'data-command-column>Editar hospitales en ruta'), strpos($html, '<span class="min-w-0 flex-1">Hospitales en ruta</span>'));
    }
    public function test_save_preserves_stop_order_completion_route_data_and_messengers(): void
    {
        $route = $this->fixture['route'];
        $route->messengers()->attach($this->fixture['nextSeller']);
        $before = $route->fresh()->getAttributes();
        $existing = DB::table('distribution_route_hospital')->where('distribution_route_id', $route->id)->first();
        $other = DB::table('distribution_route_hospital')->where('distribution_route_id', $this->fixture['nextRoute']->id)->first();
        $this->patchJson($this->url(), $this->payload(['free', 'hospital', 'orphan']) + ['name' => 'No cambiar', 'status' => 'completed'])->assertOk();
        $this->assertEquals($before, $route->fresh()->getAttributes());
        $this->assertEquals($existing, DB::table('distribution_route_hospital')->where('id', $existing->id)->first());
        $this->assertEquals($other, DB::table('distribution_route_hospital')->where('id', $other->id)->first());
        $this->assertCount(1, $route->fresh()->messengers);
        $this->assertSame(5, (int) $route->hospitals()->whereKey($this->fixture['free']->id)->first()->pivot->stop_order);
        $this->assertSame(6, (int) $route->hospitals()->whereKey($this->fixture['orphan']->id)->first()->pivot->stop_order);
        $this->patchJson($this->url(), $this->payload(['free', 'orphan']))->assertOk();
        $this->assertSame([$this->fixture['free']->id, $this->fixture['orphan']->id], $route->hospitals()->pluck('hospitals.id')->all());
    }
    public function test_stale_route_and_new_assignment_elsewhere_do_not_overwrite_data(): void
    {
        $payload = $this->payload(['hospital', 'free']);
        $this->fixture['route']->hospitals()->updateExistingPivot($this->fixture['hospital']->id, ['stop_order' => 8]);
        $this->patchJson($this->url(), $payload)->assertConflict();
        $this->assertCount(1, $this->fixture['route']->fresh()->hospitals);
        $payload = $this->payload(['hospital', 'free']);
        $this->fixture['nextRoute']->hospitals()->attach($this->fixture['free'], ['stop_order' => 9]);
        $this->patchJson($this->url(), $payload)->assertUnprocessable();
        $this->assertCount(1, $this->fixture['route']->fresh()->hospitals);
        $this->assertCount(2, $this->fixture['nextRoute']->fresh()->hospitals);
    }
    public function test_validation_rejects_empty_duplicate_missing_and_other_route_hospitals(): void
    {
        $payload = $this->payload(['hospital']);
        foreach ([[], [1, 1], [999], [$this->fixture['otherHospital']->id]] as $ids) {
            $this->patchJson($this->url(), array_replace($payload, ['hospital_ids' => $ids]))->assertUnprocessable();
        }
        $this->patchJson($this->url(), ['hospital_ids' => [$this->fixture['hospital']->id]])->assertUnprocessable();
        $this->assertCount(1, $this->fixture['route']->fresh()->hospitals);
    }
    public function test_drone_coordinates_and_closed_routes_cannot_be_bypassed(): void
    {
        DB::table('distribution_routes')->where('id', $this->fixture['route']->id)->update(['route_type' => 'dron']);
        $data = $this->getJson($this->url())->assertOk()->json();
        $this->assertFalse(collect($data['hospitals'])->firstWhere('id', $this->fixture['orphan']->id)['selectable']);
        $this->patchJson($this->url(), $this->payload(['orphan']))->assertUnprocessable();
        $this->patchJson($this->url(), $this->payload(['free']))->assertOk();
        $payload = $this->payload(['free']);
        $this->fixture['route']->update(['status' => 'completed']);
        $this->patchJson($this->url(), $payload)->assertConflict();
        $this->getJson($this->url())->assertConflict();
        $this->assertStringNotContainsString('data-url="'.$this->url().'"', RouteHospitalAssignments::renderIndex());
    }
    public function test_only_users_with_distribution_edit_access_can_open_and_save(): void
    {
        $payload = $this->payload(['hospital', 'free']);
        foreach (['Cliente', 'Institucion', 'Admin'] as $role) {
            $user = User::create(['name' => 'Usuario '.$role, 'is_active' => true]);
            $user->assignRole($role); $this->actingAs($user);
            $this->getJson($this->url())->assertForbidden();
            $this->patchJson($this->url(), $payload)->assertForbidden();
        }
        Permission::create(['name' => 'menu.distribucion', 'guard_name' => 'web']);
        $user->givePermissionTo('menu.distribucion'); $this->actingAs($user->fresh());
        $this->getJson($this->url())->assertOk();
        $this->patchJson($this->url(), $payload)->assertOk();
        auth()->logout(); $this->getJson($this->url())->assertUnauthorized();
    }
}
