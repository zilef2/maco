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
        Schema::create('kit_procesos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('material_id');
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->string('estado_requerido')->nullable();
            $table->string('unidad');
            $table->decimal('cantidad_requerida', 20, 4);
            $table->boolean('listo')->default(false);
            $table->decimal('cantidad_disponible', 20, 4)->nullable();
            $table->decimal('cantidad_preparada', 20, 4)->nullable();
            $table->decimal('falta', 20, 4)->nullable();
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index('orden_produccion_id', 'kit_tallers_orden_produccion_id_foreign');
            $table->index('material_id', 'kit_tallers_material_id_foreign');
            $table->index('proveedor_id', 'kit_procesos_proveedor_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kit_procesos');
    }
};
