<?php

namespace Tests\Unit;

use App\Models\Material;
use App\Models\MaterialVariant;
use App\Services\MaterialConcretoOpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El nombre con el que un concreto aparece en los selectores de la OP no debe
 * repetir la talla: el último tramo del código ya lo es (COM-CAP-078-35 es la
 * 35), así que "COM-CAP-078-35 · 35" dice dos veces lo mismo.
 */
class MaterialConcretoOpNombreTest extends TestCase
{
    use RefreshDatabase;

    private function material(string $codigo, ?string $talla, array $variantes): Material
    {
        $material = new Material([
            'codigo_material' => $codigo,
            'codigo_categoria' => 'COM',
            'categoria' => 'Componentes',
            'codigo_base' => 'CAP',
            'nombre_base' => 'Capellada',
            'unidad_inventario' => 'u',
            'estado' => 'Activo',
            'talla_tamano' => $talla,
        ]);
        $material->save();

        foreach ($variantes as $indice => $nombre) {
            MaterialVariant::create([
                'material_id' => $material->id,
                'nombre' => $nombre,
                'tipo' => MaterialVariant::TIPO_VARIANTE,
                'orden' => $indice,
            ]);
        }

        return $material->fresh('variants');
    }

    private function nombre(Material $material): string
    {
        return (new MaterialConcretoOpService())->nombreConcreto($material);
    }

    public function test_omite_la_talla_que_ya_trae_el_codigo(): void
    {
        $material = $this->material('COM-CAP-078-35', '35', ['35']);

        $this->assertSame('COM-CAP-078-35', $this->nombre($material));
    }

    public function test_conserva_las_demas_variantes_del_mismo_material(): void
    {
        $material = $this->material('SUE-CAJ-015-35', '35', ['Gris', '35']);

        $this->assertSame('SUE-CAJ-015-35 · Gris', $this->nombre($material));
    }

    public function test_conserva_una_talla_que_el_codigo_no_muestra(): void
    {
        $material = $this->material('SUE-EVA-001', 'Grande', ['Roja', 'Grande']);

        $this->assertSame('SUE-EVA-001 · Roja / Grande', $this->nombre($material));
    }

    public function test_compara_las_tallas_como_la_app(): void
    {
        // El código escribe la talla con dos dígitos y la variante sin el cero.
        $material = $this->material('COM-CAP-078-05', '5', ['5']);

        $this->assertSame('COM-CAP-078-05', $this->nombre($material));
    }

    public function test_deja_el_codigo_solo_cuando_no_hay_variantes(): void
    {
        $material = $this->material('TEX-LFI-001', null, []);

        $this->assertSame('TEX-LFI-001', $this->nombre($material));
    }
}
