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
        Schema::create('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->enum('objetivo_tipo', ['producto', 'material']);
            $table->unsignedBigInteger('objetivo_id')->comment('producto_id o material_id que produce la OP');
            $table->unsignedBigInteger('material_generico_id');
            $table->unsignedBigInteger('material_concreto_id');
            $table->timestamps();

            $table->unique(
                ['orden_produccion_id', 'objetivo_tipo', 'objetivo_id', 'material_generico_id'],
                'op_material_concreto_unico'
            );
            $table->index('material_generico_id', 'orden_produccion_material_concreto_material_generico_id_foreign');
            $table->index('material_concreto_id', 'orden_produccion_material_concreto_material_concreto_id_foreign');
            $table->index(['orden_produccion_id', 'objetivo_id'], 'op_mat_concreto_op_objetivo_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orden_produccion_material_concreto');
    }
};
