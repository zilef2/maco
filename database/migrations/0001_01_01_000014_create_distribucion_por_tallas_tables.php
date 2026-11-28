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
        Schema::create('distribucion_por_tallas', function (Blueprint $table) {
            $table->string('talla')->nullable();
            $table->integer('grupo')->nullable();
            $table->unsignedBigInteger('producto_id')->nullable();
            $table->unsignedBigInteger('material_id')->nullable();
            $table->integer('cantidad_planificada');
            $table->integer('cantidad_recibida_buena')->nullable();
            $table->integer('cantidad_pendiente_reparacion')->nullable();
            $table->id();
            $table->integer('orden_produccion_id')->nullable();
            $table->timestamps();

            $table->index('producto_id', 'distribucion_por_tallas_producto_id_foreign');
            $table->index('material_id', 'distribucion_por_tallas_material_id_foreign');
        });

        Schema::create('distribucion_orden_produccion', function (Blueprint $table) {
            $table->id();
            $table->integer('distribucion_por_talla_id');
            $table->integer('orden_produccion_id');
            $table->timestamps();

            $table->unique(['distribucion_por_talla_id', 'orden_produccion_id'], 'dop_dist_op_unique');
        });

        Schema::create('distribucion_producto', function (Blueprint $table) {
            $table->id();
            $table->integer('distribucion_por_talla_id');
            $table->integer('producto_id');
            $table->timestamps();

            $table->unique(['distribucion_por_talla_id', 'producto_id'], 'dp_dist_prod_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('distribucion_producto');
        Schema::dropIfExists('distribucion_orden_produccion');
        Schema::dropIfExists('distribucion_por_tallas');
    }
};
