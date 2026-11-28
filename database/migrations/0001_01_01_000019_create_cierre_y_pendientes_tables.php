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
        Schema::create('cierre_orden_produccions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->decimal('perdidas_mermas', 14, 2)->nullable();
            $table->decimal('costo_real_final', 14, 2)->nullable();
            $table->boolean('completado')->default(false);
            $table->unsignedBigInteger('responsable_id');
            $table->string('control_cierre')->nullable();
            $table->integer('dato_esperado')->nullable();
            $table->integer('dato_real')->nullable();
            $table->integer('dato_no_recuperable')->nullable();
            $table->integer('diferencia')->nullable();
            $table->string('estado_accion')->nullable();
            $table->dateTime('fecha_cierre')->nullable();
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index('orden_produccion_id', 'cierre_orden_produccions_orden_produccion_id_foreign');
            $table->index('responsable_id', 'cierre_orden_produccions_responsable_id_foreign');
        });

        Schema::create('pendientes_produccions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->string('prioridad');
            $table->text('pendiente');
            $table->string('donde_se_usa');
            $table->boolean('por_definir')->default(false);
            $table->dateTime('fecha_registro');
            $table->date('fecha_estimada_resolucion')->nullable();
            $table->dateTime('fecha_resolucion_real')->nullable();
            $table->timestamps();

            $table->index('orden_produccion_id', 'pendientes_produccions_orden_produccion_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pendientes_produccions');
        Schema::dropIfExists('cierre_orden_produccions');
    }
};
