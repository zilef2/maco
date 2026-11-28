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
        Schema::create('producto_movimientos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('producto_id');
            $table->string('talla', 50)->nullable();
            $table->unsignedBigInteger('orden_produccion_id')->nullable();
            $table->string('tipo_movimiento')->default('entrada');
            $table->integer('cantidad')->default(0);
            $table->integer('existencia_anterior')->default(0);
            $table->integer('existencia_nueva')->default(0);
            $table->string('motivo')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index('user_id', 'producto_movimientos_user_id_foreign');
            $table->index(['producto_id', 'talla']);
            $table->index('orden_produccion_id', 'producto_movimientos_orden_produccion_id_index');
        });

        Schema::create('producto_tallas_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('talla', 50);
            $table->integer('cantidad_planificada')->default(0);
            $table->string('accion', 20)->comment('create, update, delete');
            $table->json('datos_anteriores')->nullable()->comment('Snapshot del estado anterior');
            $table->json('datos_nuevos')->nullable()->comment('Snapshot del nuevo estado');
            $table->timestamps();

            $table->index('user_id', 'producto_tallas_history_user_id_foreign');
            $table->index(['producto_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('producto_tallas_history');
        Schema::dropIfExists('producto_movimientos');
    }
};
