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
        Schema::create('ficha_ensambles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('producto_referencia_id')->nullable();
            $table->unsignedBigInteger('taller_id')->nullable();
            $table->integer('cantidad_total');
            $table->date('fecha_entrega');
            $table->string('coleccion')->nullable();
            $table->string('imagen_referencia_url')->nullable();
            $table->text('instrucciones_especiales')->nullable();
            $table->timestamps();

            $table->index('orden_produccion_id', 'ficha_ensambles_orden_produccion_id_foreign');
            $table->index('producto_referencia_id', 'ficha_ensambles_producto_referencia_id_foreign');
            $table->index('taller_id', 'ficha_ensambles_taller_id_foreign');
        });

        Schema::create('ficha_ensamble_materials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ficha_ensamble_id');
            $table->unsignedBigInteger('material_id');
            $table->integer('cantidad');
            $table->string('unidad_medida');
            $table->string('aporta');
            $table->string('variante_especificacion')->nullable();
            $table->string('proceso_previo')->nullable();
            $table->boolean('verificado')->nullable()->default(false);
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index('ficha_ensamble_id', 'ficha_ensamble_materials_ficha_ensamble_id_foreign');
            $table->index('material_id', 'ficha_ensamble_materials_material_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ficha_ensamble_materials');
        Schema::dropIfExists('ficha_ensambles');
    }
};
