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
        Schema::create('tallas', function (Blueprint $table) {
            $table->string('referencia');
            $table->string('nombre');
            $table->text('descripcion');
            $table->string('tipo');
            $table->integer('estado')->nullable();
            $table->id();
            $table->timestamps();
        });

        Schema::create('grupo_tallas', function (Blueprint $table) {
            $table->string('nombre');
            $table->string('valor')->nullable();
            $table->id();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grupo_tallas');
        Schema::dropIfExists('tallas');
    }
};
