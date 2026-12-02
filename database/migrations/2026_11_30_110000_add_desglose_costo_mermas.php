<?php

use App\Models\Merma;
use App\Models\OrdenProduccion;
use App\Services\CostoRecepcionOpService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La merma guarda cuánto de la pérdida es material y cuánto proceso, para
     * poder desglosarlo. Las mermas ya registradas se calculan con la misma
     * regla que usa MermaRecepcionService al sincronizar una recepción.
     */
    public function up(): void
    {
        Schema::table('mermas', function (Blueprint $table) {
            $table->decimal('costo_material_perdida', 12, 2)->nullable()->default(0)->after('costo_unitario');
            $table->decimal('costo_proceso_perdida', 12, 2)->nullable()->default(0)->after('costo_material_perdida');
        });

        $this->recalcular();
    }

    public function down(): void
    {
        Schema::table('mermas', function (Blueprint $table) {
            $table->dropColumn(['costo_material_perdida', 'costo_proceso_perdida']);
        });
    }

    private function recalcular(): void
    {
        $costos = app(CostoRecepcionOpService::class);

        $opIds = Merma::query()->distinct()->pluck('orden_produccion_id');

        OrdenProduccion::query()
            ->whereIn('id', $opIds)
            ->chunkById(100, function ($ordenes) use ($costos) {
                foreach ($ordenes as $op) {
                    $unitariosProductos = $costos->unitarios($op);
                    $unitariosMateriales = $costos->unitariosMateriales($op);
                    $unitariosProcesos = $costos->unitariosProceso($op);

                    Merma::where('orden_produccion_id', $op->id)
                        ->get()
                        ->each(function (Merma $merma) use ($unitariosProductos, $unitariosMateriales, $unitariosProcesos) {
                            if ($merma->material_referencia_id) {
                                $unitarioMaterial = $unitariosMateriales[(int) $merma->material_referencia_id] ?? 0.0;
                                $unitarioProceso = 0.0;
                            } else {
                                $productoId = (int) $merma->producto_referencia_id;
                                $unitarioMaterial = $unitariosProductos[$productoId] ?? 0.0;
                                $unitarioProceso = $unitariosProcesos[$productoId] ?? 0.0;
                            }

                            $perdidaMaterial = round((int) $merma->cantidad * $unitarioMaterial, 2);
                            $perdidaProceso = round((int) $merma->cantidad * $unitarioProceso, 2);

                            $merma->forceFill([
                                'costo_unitario' => $unitarioMaterial + $unitarioProceso,
                                'costo_material_perdida' => $perdidaMaterial,
                                'costo_proceso_perdida' => $perdidaProceso,
                                'costo_total_perdida' => round($perdidaMaterial + $perdidaProceso, 2),
                            ])->saveQuietly();
                        });
                }
            });
    }
};
