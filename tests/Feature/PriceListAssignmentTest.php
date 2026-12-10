<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CatalogoListasController;
use App\Models\Hospital;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\PriceListAssignments;
use Tests\TestCase;

class PriceListAssignmentTest extends TestCase
{
    private array $fixture;
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = PriceListAssignments::seed();
        $this->actingAs($this->fixture['manager']);
    }
    private function url(string $category = 'oncologicos', int $list = 1): string
    {
        return route('admin.catalogo-listas.lists.assignments.edit', compact('category', 'list'));
    }
    private function change(string $key, ?int $expected, bool $assigned): array
    {
        return ['hospital_id' => $this->fixture[$key]->id, 'expected_list_id' => $expected, 'assigned' => $assigned];
    }
    public function test_all_institutions_and_hospitals_are_included_even_assigned_inactive_or_unlinked(): void
    {
        $data = $this->getJson($this->url())->assertOk()->assertJsonCount(4, 'institutions')->assertJsonCount(4, 'hospitals')->json();
        $hospitals = collect($data['hospitals'])->keyBy('id');
        $this->assertSame('Oncológicos 2', $hospitals[$this->fixture['other']->id]['current_list_name']);
        $this->assertNull($hospitals[$this->fixture['unassigned']->id]['current_list_name']);
        $this->assertSame([], collect($data['institutions'])->firstWhere('id', $this->fixture['empty']->id)['hospital_ids']);
        $this->assertSame([$this->fixture['unlinked']->id], collect($data['institutions'])->firstWhere('id', 'unlinked')['hospital_ids']);
        $this->assertStringNotContainsString('password', json_encode($data));
    }
    public function test_assign_replace_and_unassign_are_category_specific_and_preserve_other_hospital_data(): void
    {
        foreach (['oncologicos' => [1, 2, 'onco_medicine_list_id'], 'nutricionales' => [1, 2, 'nutri_medicine_list_id'], 'antibioticos' => [3, 4, 'antibiotic_medicine_list_id']] as $category => [$target, $old, $column]) {
            $before = Hospital::find($this->fixture['other']->id)->getAttributes();
            $this->patchJson($this->url($category, $target), ['changes' => [
                $this->change('assigned', $target, false), $this->change('other', $old, true), $this->change('unassigned', null, true),
            ]])->assertOk();
            $this->assertNull($this->fixture['assigned']->fresh()->$column);
            $this->assertEquals($target, $this->fixture['other']->fresh()->$column);
            $this->assertEquals($target, $this->fixture['unassigned']->fresh()->$column);
            $after = $this->fixture['other']->fresh()->getAttributes();
            $this->assertEquals(array_diff_key($before, array_flip([$column, 'updated_at'])), array_diff_key($after, array_flip([$column, 'updated_at'])));
            $this->getJson($this->url($category, $target))->assertOk()->assertJsonFragment(['id' => $this->fixture['other']->id, 'name' => $this->fixture['other']->name, 'current_list_id' => $target, 'current_list_name' => $category === 'oncologicos' ? 'Oncológicos 1' : ($category === 'nutricionales' ? 'Nutricionales 1' : 'Antibióticos 3')]);
        }
    }
    public function test_stale_assignment_rolls_back_the_whole_batch(): void
    {
        $this->fixture['other']->update(['onco_medicine_list_id' => null]);
        $this->patchJson($this->url(), ['changes' => [$this->change('unassigned', null, true), $this->change('other', 2, true)]])->assertConflict();
        $this->assertNull($this->fixture['unassigned']->fresh()->onco_medicine_list_id);
        $this->assertNull($this->fixture['other']->fresh()->onco_medicine_list_id);
    }
    public function test_cannot_remove_another_list_or_submit_invalid_duplicate_or_missing_hospitals(): void
    {
        $this->patchJson($this->url(), ['changes' => [$this->change('other', 2, false)]])->assertUnprocessable();
        $this->patchJson($this->url(), ['changes' => []])->assertUnprocessable();
        $this->patchJson($this->url(), ['changes' => [$this->change('unassigned', null, true), $this->change('unassigned', null, true)]])->assertUnprocessable();
        $this->patchJson($this->url(), ['changes' => [['hospital_id' => 999, 'assigned' => true, 'expected_list_id' => null]]])->assertUnprocessable();
        $this->patchJson($this->url(), ['changes' => [['hospital_id' => 1, 'assigned' => 'invalid']]])->assertUnprocessable();
        foreach ([['oncologicos', 3], ['antibioticos', 1], ['nutricionales', 99], ['todos', 1]] as $args) {
            $this->getJson($this->url(...$args))->assertNotFound();
        }
        $this->assertEquals(2, $this->fixture['other']->fresh()->onco_medicine_list_id);
    }
    public function test_permissions_are_enforced_for_both_read_and_write(): void
    {
        foreach (['Cliente', 'Institucion', 'Admin'] as $role) {
            $user = User::create(['name' => 'Test '.$role, 'is_active' => true]); $user->assignRole($role); $this->actingAs($user);
            $this->getJson($this->url())->assertForbidden();
            $this->patchJson($this->url(), ['changes' => [$this->change('unassigned', null, true)]])->assertForbidden();
        }
        Permission::create(['name' => 'medicamentos_oncologicos', 'guard_name' => 'web']);
        $user->givePermissionTo('medicamentos_oncologicos'); $this->actingAs($user->fresh());
        $this->getJson($this->url())->assertOk();
        $this->patchJson($this->url(), ['changes' => [$this->change('unassigned', null, true)]])->assertOk();
        auth()->logout(); $this->getJson($this->url())->assertUnauthorized();
    }
    public function test_each_list_has_an_assignment_button_and_the_date_filter_keeps_its_column(): void
    {
        foreach (['todos', 'oncologicos', 'nutricionales', 'antibioticos'] as $category) {
            $html = app(CatalogoListasController::class)->lists($category)->render();
            $this->assertStringContainsString('class="price-assignment-open"', $html);
            $this->assertStringContainsString('Editar asignación', $html);
            $this->assertStringContainsString('data-price-assignment-dialog', $html);
        }
    }
}
