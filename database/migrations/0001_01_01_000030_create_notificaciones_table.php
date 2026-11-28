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
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('mensaje');
            $table->enum('prioridad', ['baja', 'media', 'alta'])->default('baja');
            $table->date('fecha_programada')->nullable();
            $table->boolean('leida')->default(false);
            $table->timestamps();

            $table->index('user_id', 'notificaciones_user_id_foreign');
            $table->index('fecha_programada');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
