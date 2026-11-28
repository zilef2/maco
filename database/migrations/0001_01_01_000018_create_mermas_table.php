<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La merma no se digita: es el registro de los pares «No recuperable» que se
     * anotan en la recepción de calidad.
     */
    public function up(): void
    {
        Schema::create('mermas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('recepcion_calidad_id');
            $table->unsignedBigInteger('producto_referencia_id')->nullable();
            $table->unsignedBigInteger('material_referencia_id')->nullable();
            $table->unsignedBigInteger('responsable_id')->nullable();
            $table->string('talla')->nullable();
            $table->unsignedInteger('cantidad');
            $table->dateTime('fecha_registro');
            $table->decimal('costo_unitario', 12, 2)->nullable()->default(0);
            $table->decimal('costo_total_perdida', 12, 2)->nullable()->default(0);
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->unique('recepcion_calidad_id', 'mermas_recepcion_calidad_id_unique');
            $table->index('orden_produccion_id', 'mermas_orden_produccion_id_foreign');
            $table->index('producto_referencia_id', 'mermas_producto_referencia_id_foreign');
            $table->index('material_referencia_id', 'mermas_material_referencia_id_foreign');
            $table->index('responsable_id', 'mermas_responsable_id_foreign');
            $table->index('fecha_registro', 'mermas_fecha_registro_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mermas');
    }
};
