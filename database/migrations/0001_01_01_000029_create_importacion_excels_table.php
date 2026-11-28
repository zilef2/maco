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
        Schema::create('importacion_excels', function (Blueprint $table) {
            $table->id();
            $table->string('entidad', 40);
            $table->string('archivo')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedInteger('filas')->nullable();
            $table->unsignedInteger('creados')->nullable();
            $table->unsignedInteger('actualizados')->nullable();
            $table->unsignedInteger('subida_ms')->nullable();
            $table->unsignedInteger('duracion_ms')->nullable();
            $table->double('iniciado_en')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index('user_id', 'importacion_excels_user_id_foreign');
            $table->index(['entidad', 'estado', 'id']);
            $table->index(['entidad', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('importacion_excels');
    }
};
