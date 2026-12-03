<?php

use App\Models\Material;
use App\Models\MaterialPrice;
use App\Services\CostoMaterialOpService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    /**
     * El precio lo paga la familia, no el concreto: SUE-CAJ-015-40 y SUE-CAJ-015-41
     * son el mismo par en otra talla, así que compran al mismo precio. Antes de esta
     * regla cada compra anotaba el precio solo en el material comprado, dejando a sus
     * hermanos sin precio (o con uno distinto). Se alinea cada familia con su cambio
     * de precio más reciente, con la fecha en que ocurrió.
     */
    public function up(): void
    {
        $tocados = $this->alinear();

        if ($tocados === []) {
            return;
        }

        app(CostoMaterialOpService::class)->recalcularPorMateriales($tocados);

        Cache::increment('material_index_version');
        Cache::increment('op_index_version');
        Cache::forget('op_selects');
    }

    /**
     * Alinear es copiar el precio vigente de la familia sobre sus miembros: las filas
     * que se agregan se parecen a una compra real de ese día y no hay forma de
     * distinguirlas después, así que revertir sería borrar precio de la nada.
     */
    public function down(): void
    {
        // Sin reversa: ver up().
    }

    /**
     * @return list<int> Materiales que quedaron con un precio nuevo.
     */
    private function alinear(): array
    {
        $familias = $this->familiasConBase();

        $tocados = [];

        foreach ($familias as $miembros) {
            if (count($miembros) < 2) {
                continue;
            }

            $ultima = MaterialPrice::query()
                ->whereIn('material_id', array_column($miembros, 'id'))
                ->orderByDesc('fecha')
                ->orderByDesc('id')
                ->first();

            if ($ultima === null) {
                continue;
            }

            $base = $this->baseDe($miembros);

            $tocados = array_merge(
                $tocados,
                $base->registrarPrecioEnFamilia(
                    (float) $ultima->precio,
                    substr((string) $ultima->fecha, 0, 10),
                )
            );
        }

        return array_values(array_unique($tocados));
    }

    /**
     * Materiales agrupados por el prefijo de su código, solo cuando el prefijo tiene
     * una base marcada: sin base arriba son huérfanos y cada uno paga lo suyo.
     *
     * @return array<string, list<Material>>
     */
    private function familiasConBase(): array
    {
        $agrupadas = [];

        foreach (Material::query()->get(['id', 'codigo_material', 'generico']) as $material) {
            $familia = Material::familiaDeCodigo($material->codigo_material);

            if ($familia === null) {
                continue;
            }

            $agrupadas[$familia][] = $material;
        }

        return array_filter(
            $agrupadas,
            fn (array $miembros): bool => $this->tieneBase($miembros)
        );
    }

    /**
     * @param  list<Material>  $miembros
     */
    private function tieneBase(array $miembros): bool
    {
        return $this->baseDe($miembros) !== null;
    }

    /**
     * @param  list<Material>  $miembros
     */
    private function baseDe(array $miembros): ?Material
    {
        foreach ($miembros as $material) {
            if ($material->generico) {
                return $material;
            }
        }

        return null;
    }
};
