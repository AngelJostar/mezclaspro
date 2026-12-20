<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\Nutricionales\Input;
use App\Models\Nutricionales\Solicitud;
use App\Models\Nutricionales\SolicitudDetail;
use App\Models\Nutricionales\SolicitudInput;
use App\Models\Nutricionales\SolicitudPatient;
use App\Models\User;
use Tests\TestCase;

class NutritionLabelSafetyTest extends TestCase
{
    public function test_label_uses_component_capture_units_even_when_infusion_settings_are_zero(): void
    {
        $detail = new SolicitudDetail([
            'volumen_total' => 500,
            'suma_volumen' => 500,
            'sobrellenado_ml' => 0,
            'velocidad_infusion' => 0,
            'tiempo_infusion_min' => 0,
            'nombre_medico' => 'Médico Prueba',
            'cedula' => 'TEST-1',
            'npt' => 'ADULT',
        ]);
        $patient = new SolicitudPatient([
            'nombre_paciente' => 'Paciente',
            'apellidos_paciente' => 'Prueba',
            'fecha_nacimiento' => '1990-01-01',
            'registro' => 'TEST',
            'cama' => '1',
            'peso' => 60,
            'servicio' => 'Nutrición',
        ]);
        $user = new User();
        $user->setRelation('hospital', new Hospital(['name' => 'Hospital de prueba']));

        $solicitud = new Solicitud(['lote' => 'LOTE-TEST']);
        $solicitud->setRelation('solicitud_detail', $detail);
        $solicitud->setRelation('solicitud_patient', $patient);
        $solicitud->setRelation('user', $user);

        $componentes = collect([
            'Aminoácidos' => ['valor' => 92, 'valor_ml' => 920, 'captured_quantity' => 910, 'captured_unit' => 'mL'],
            'Glucosa' => ['valor' => 187.5, 'valor_ml' => 375, 'captured_unit' => 'mL'],
            'Zinc' => ['valor' => 0.0002, 'valor_ml' => 0.0001, 'captured_unit' => 'mL'],
            'Componente sin volumen' => ['valor' => 8, 'valor_ml' => null, 'captured_quantity' => 5, 'captured_unit' => 'mL'],
            'Lípidos' => ['valor' => 96, 'valor_ml' => 480, 'captured_unit' => 'g/día'],
            'Componente histórico' => ['valor' => 12, 'valor_ml' => 120],
        ])->map(fn ($attributes, $nombre) => (new SolicitudInput($attributes))
            ->setRelation('input', new Input(['description' => $nombre, 'unidad' => 'g/Kg']))
            ->setRelation('presentation', null));

        $html = view('pdfs.nutricionales.etiqueta', [
            'solicitud_detalles' => $solicitud,
            'inputs_solicitud' => $componentes,
            'qrImage' => null,
            'copies' => 3,
        ])->render();

        $this->assertStringContainsString('No especificado', $html);
        $this->assertStringContainsString('No especificada', $html);
        $this->assertSame(3, substr_count($html, 'CENTRO DE MEZCLAS'));
        $contenido = preg_replace('/\s+/u', ' ', strip_tags($html));
        $this->assertStringContainsString(
            'Aminoácidos 920 mL Glucosa 375 mL Zinc 0.0001 mL Componente sin volumen — mL Lípidos 96 g/día Componente histórico 12 g/día',
            $contenido
        );
    }
}
