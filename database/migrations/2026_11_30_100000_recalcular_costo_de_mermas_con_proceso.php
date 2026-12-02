<?php

use App\Models\Merma;
use App\Models\OrdenProduccion;
use App\Services\CostoRecepcionOpService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * La merma de un par no recuperable ya no vale solo sus materiales: ese par
     * pasó por el proceso, así que la pérdida suma también la fracción de
     * proceso. Se recalculan las mermas guardadas con la regla nueva.
     */
    public function up(): void
    {
        $this->recalcular(true);
    }

    public function down(): void
    {
        $this->recalcular(false);
    }

    private function recalcular(bool $conProceso): void
    {
        $costos = app(CostoRecepcionOpService::class);

        $opIds = Merma::query()->distinct()->pluck('orden_produccion_id');

        OrdenProduccion::query()
            ->whereIn('id', $opIds)
            ->chunkById(100, function ($ordenes) use ($costos, $conProceso) {
                foreach ($ordenes as $op) {
                    $unitariosProductos = $costos->unitarios($op);
                    $unitariosMateriales = $costos->unitariosMateriales($op);
                    $unitariosProcesos = $conProceso ? $costos->unitariosProceso($op) : [];

                    Merma::where('orden_produccion_id', $op->id)
                        ->get()
                        ->each(function (Merma $merma) use ($unitariosProductos, $unitariosMateriales, $unitariosProcesos) {
                            if ($merma->material_referencia_id) {
                                $unitario = $unitariosMateriales[(int) $merma->material_referencia_id] ?? 0.0;
                            } else {
                                $productoId = (int) $merma->producto_referencia_id;
                                $unitario = ($unitariosProductos[$productoId] ?? 0.0)
                                    + ($unitariosProcesos[$productoId] ?? 0.0);
                            }

                            $merma->forceFill([
                                'costo_unitario' => $unitario,
                                'costo_total_perdida' => round((int) $merma->cantidad * $unitario, 2),
                            ])->saveQuietly();
                        });
                }
            });
    }
};
