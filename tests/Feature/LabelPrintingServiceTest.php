<?php

namespace Tests\Feature;

use App\Models\LabelPrint;
use App\Models\User;
use App\Services\LabelPrintingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LabelPrintingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_approval_and_single_use_print_for_each_document_type(): void
    {
        $service = app(LabelPrintingService::class);
        $operator = User::factory()->create(['hospital_id' => null]);
        $other = User::factory()->create(['hospital_id' => null]);
        $authorizer = User::factory()->create(['hospital_id' => null]);
        $authorizer->assignRole(Role::findOrCreate('Admin', 'web'));
        $this->setPositions($authorizer, ['Responsable sanitario', 'Garantia de calidad']);

        foreach ([LabelPrintingService::NUTRITION, LabelPrintingService::ONCOLOGY] as $type) {
            $authorizer->givePermissionTo(Permission::findOrCreate($service->permissionFor($type), 'web'));
            $document = User::factory()->create(['hospital_id' => null]);
            $otherDocument = User::factory()->create(['hospital_id' => null]);
            $this->assertRejected('reprint', fn () => $service->requestReprint($document, $type, $operator));

            $initial = $service->recordPrint($document, $type, $operator, null, null);
            $service->recordPrint($otherDocument, $type, $operator, null, null);
            $this->assertSame(LabelPrint::TYPE_INITIAL, $initial->print_type);
            $this->assertSame(3, $initial->copies);
            $this->assertNull($initial->authorized_by);
            $this->assertRejected('reprint', fn () => $service->recordPrint($document, $type, $operator, null, null));
            $this->assertRejected('reprint', fn () => $service->recordPrint($document, $type, $authorizer, null, null));

            foreach ([4, 5] as $total) {
                $notificationCount = $authorizer->notifications()->count();
                $reprint = $service->requestReprint($document, $type, $operator);
                $this->assertSame($reprint->id, $service->requestReprint($document, $type, $operator)->id);
                $this->assertSame($notificationCount + 1, $authorizer->notifications()->count());
                $url = $service->labelPage($type, $document);
                $this->assertTrue($authorizer->notifications()->get()->contains(
                    fn ($notice) => $notice->data['url'] === $url && $notice->data['title'] === 'Solicitud de etiqueta adicional'
                ));
                $this->assertRejected('reprint', fn () => $service->recordPrint($document, $type, $operator, $reprint->id, null));
                $this->assertRejected('password', fn () => $service->approveReprint($document, $reprint, $authorizer, 'incorrecta'));
                $this->assertNull($reprint->fresh()->authorized_at);
                $service->approveReprint($document, $reprint, $authorizer, 'password');
                $this->assertSame($total - 1, $service->summary($type, $document->id)['copies']);
                $this->assertTrue($operator->notifications()->get()->contains(
                    fn ($notice) => $notice->data['url'] === $url && $notice->data['title'] === 'Etiqueta adicional autorizada'
                ));
                $this->assertRejected('reprint', fn () => $service->approveReprint($document, $reprint, $authorizer, 'password'));
                $this->assertRejected('reprint', fn () => $service->recordPrint($document, $type, $other, $reprint->id, null));
                $this->assertRejected('reprint', fn () => $service->recordPrint($otherDocument, $type, $operator, $reprint->id, null));

                $print = $service->recordPrint($document, $type, $operator, $reprint->id, null);
                $this->assertSame(LabelPrint::TYPE_REPRINT, $print->print_type);
                $this->assertSame(1, $print->copies);
                $this->assertSame($operator->id, (int) $print->requested_by);
                $this->assertSame($authorizer->id, (int) $print->authorized_by);
                $this->assertSame($print->id, (int) $reprint->fresh()->label_print_id);
                $this->assertRejected('reprint', fn () => $service->recordPrint($document, $type, $operator, $reprint->id, null));
                $this->assertSame($total, $service->summary($type, $document->id)['copies']);
            }
        }
    }

    public function test_approval_requires_admin_role_and_current_sanitary_position(): void
    {
        $service = app(LabelPrintingService::class);
        $document = User::factory()->create(['hospital_id' => null]);
        $operator = User::factory()->create(['hospital_id' => null]);
        $authorizer = User::factory()->create(['hospital_id' => null]);
        $authorizer->assignRole(Role::findOrCreate('Admin', 'web'));
        $this->setPositions($authorizer, ['Responsable sanitario']);
        $type = LabelPrintingService::NUTRITION;
        $authorizer->givePermissionTo(Permission::findOrCreate($service->permissionFor($type), 'web'));
        $service->recordPrint($document, $type, $operator, null, null);
        $reprint = $service->requestReprint($document, $type, $operator);

        foreach ([
            [null, ['Responsable sanitario']],
            ['Super Admin', ['Responsable sanitario']],
            ['Admin', []],
            ['Admin', ['Garantia de calidad', 'Responsable sanitario']],
            ['Admin', ['Auxiliar de responsable sanitario']],
            ['Responsable sanitario', ['Responsable sanitario']],
        ] as [$role, $positions]) {
            $operator->syncRoles($role === null ? [] : [Role::findOrCreate($role, 'web')]);
            $this->setPositions($operator, $positions);
            try {
                $service->approveReprint($document, $reprint, $operator, 'password');
                $this->fail('Se autorizó una reimpresión sin el rol y puesto requeridos.');
            } catch (AuthorizationException) {
                $this->assertNull($reprint->fresh()->authorized_at);
            }
        }
    }

    private function setPositions(User $user, array $positions): void
    {
        $user->personnelProfile()->updateOrCreate([], [
            'paternal_surname' => 'Prueba',
            'hire_date' => '2020-01-01',
            'positions' => $positions,
        ]);
        $user->unsetRelation('personnelProfile');
    }

    private function assertRejected(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail('Se esperaba un rechazo en '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
