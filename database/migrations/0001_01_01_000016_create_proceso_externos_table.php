<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('proceso_externos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('material_origen_id');
            $table->unsignedBigInteger('proveedor_destino_id');
            $table->string('etapa_componente')->nullable();
            $table->decimal('cantidad_salida', 12, 4)->nullable();
            $table->string('unidad_medida')->nullable();
            $table->string('bodega_origen')->nullable();
            $table->string('servicio_proceso')->nullable();
            $table->dateTime('fecha_salida');
            $table->date('fecha_prevista_regreso')->nullable();
            $table->text('resultado_observaciones')->nullable();
            $table->dateTime('fecha_regreso_real')->nullable();
            $table->timestamps();

            $table->index('orden_produccion_id', 'proceso_externos_orden_produccion_id_foreign');
            $table->index('material_origen_id', 'proceso_externos_material_origen_id_foreign');
            $table->index('proveedor_destino_id', 'proceso_externos_proveedor_destino_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proceso_externos');
    }
};
