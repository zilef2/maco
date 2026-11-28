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
        Schema::create('recepcion_calidads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('producto_referencia_id')->nullable();
            $table->unsignedBigInteger('material_referencia_id')->nullable();
            $table->string('talla')->nullable();
            $table->integer('cantidad_esperada');
            $table->integer('cantidad_recibida');
            $table->integer('cantidad_aprobada')->nullable();
            $table->integer('cantidad_en_reparacion')->nullable();
            $table->integer('cantidad_no_recuperable')->nullable();
            $table->dateTime('fecha_recepcion')->nullable();
            $table->text('observaciones')->nullable();
            $table->dateTime('fecha_inicio_revision')->nullable();
            $table->dateTime('fecha_fin_revision')->nullable();
            $table->timestamps();

            $table->index('orden_produccion_id', 'recepcion_calidads_orden_produccion_id_foreign');
            $table->index('producto_referencia_id', 'recepcion_calidads_producto_referencia_id_foreign');
            $table->index('material_referencia_id', 'recepcion_calidads_material_referencia_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recepcion_calidads');
    }
};
