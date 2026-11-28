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
        Schema::create('orden_produccions', function (Blueprint $table) {
            $table->id();
            $table->string('numero_op')->unique();
            $table->unsignedBigInteger('producto_referencia_id')->nullable();
            $table->integer('cantidad_planificada');
            $table->decimal('costo_proceso', 14, 2)->default(0);
            $table->decimal('costo_total', 16, 2)->default(0);
            $table->date('fecha_prevista_envio_taller')->nullable();
            $table->unsignedBigInteger('taller_id')->nullable();
            $table->string('tipo', 20)->default('taller');
            $table->unsignedBigInteger('empresa_externa_id')->nullable();
            $table->unsignedBigInteger('estado_op_id');
            $table->timestamp('recepcion_desde')->nullable();
            $table->timestamp('esperando_materiales_desde')->nullable();
            $table->unsignedBigInteger('estado_op_material_id')->nullable();
            $table->boolean('externa')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('id_shopify_producto')->nullable();
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index('producto_referencia_id', 'orden_produccions_producto_referencia_id_foreign');
            $table->index('estado_op_id', 'orden_produccions_estado_op_id_foreign');
            $table->index('user_id', 'orden_produccions_user_id_foreign');
            $table->index('estado_op_material_id', 'orden_produccions_estado_op_material_id_foreign');
            $table->index('taller_id', 'orden_produccions_taller_id_foreign');
            $table->index('empresa_externa_id', 'orden_produccions_empresa_externa_id_foreign');
        });

        Schema::create('orden_produccion_producto', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('orden_produccion_id');
            $table->unsignedInteger('producto_id');
            $table->timestamps();
        });

        Schema::create('orden_produccion_material', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('material_id');
            $table->unsignedInteger('cantidad')->default(0);
            $table->timestamps();

            $table->unique(['orden_produccion_id', 'material_id'], 'opm_op_material_unico');
            $table->index('material_id', 'orden_produccion_material_material_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orden_produccion_material');
        Schema::dropIfExists('orden_produccion_producto');
        Schema::dropIfExists('orden_produccions');
    }
};
