<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora de actividad: una fila por petición y una por acción.
     * Es un registro inmutable: solo lleva created_at.
     */
    public function up(): void
    {
        Schema::create('actividad_registros', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nombre_usuario')->nullable();
            $table->string('ruta_nombre', 191)->nullable();
            $table->string('ruta_uri', 191);
            $table->string('metodo', 10);
            $table->string('tipo', 12)->default('peticion');
            $table->string('peticion', 36)->nullable();
            $table->string('modulo', 60)->nullable();
            $table->string('accion', 60)->nullable();
            $table->string('controlador', 191)->nullable();
            $table->string('entidad', 60)->nullable();
            $table->string('entidad_id', 40)->nullable();
            $table->string('detalle')->nullable();
            $table->smallInteger('status')->nullable();
            $table->string('error', 191)->nullable();
            $table->integer('duracion_ms')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
            $table->index(['modulo', 'accion']);
            $table->index(['user_id', 'tipo', 'created_at'], 'actividad_usuario_tipo_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('actividad_registros');
    }
};
