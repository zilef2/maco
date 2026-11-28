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
        Schema::create('orden_produccion_costos_materiales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('material_id');
            $table->unsignedTinyInteger('metodo_costo');
            $table->decimal('precio_unitario', 12, 2)->default(0);
            $table->decimal('cantidad', 14, 4)->default(0);
            $table->decimal('costo_total', 16, 2)->default(0);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->unique(['orden_produccion_id', 'material_id'], 'op_costos_materiales_unica');
            $table->index('material_id', 'orden_produccion_costos_materiales_material_id_foreign');
            $table->index('user_id', 'orden_produccion_costos_materiales_user_id_foreign');
        });

        Schema::create('orden_produccion_costos_cambios', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('material_id');
            $table->unsignedTinyInteger('metodo_costo');
            $table->decimal('precio_anterior', 12, 2)->nullable();
            $table->decimal('precio_nuevo', 12, 2);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index('material_id', 'orden_produccion_costos_cambios_material_id_foreign');
            $table->index('user_id', 'orden_produccion_costos_cambios_user_id_foreign');
            $table->index(['orden_produccion_id', 'created_at'], 'op_costos_cambios_por_op_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orden_produccion_costos_cambios');
        Schema::dropIfExists('orden_produccion_costos_materiales');
    }
};
