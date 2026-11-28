<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo de nombres de proceso y su coste por producto (muchos a muchos).
     */
    public function up(): void
    {
        Schema::create('procesoops', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->timestamps();
        });

        Schema::create('procesoop_producto', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('procesoop_id');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('coste_proceso', 62, 2)->default(0);
            $table->timestamps();

            $table->unique(['procesoop_id', 'producto_id']);
            $table->index('producto_id', 'procesoop_producto_producto_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procesoop_producto');
        Schema::dropIfExists('procesoops');
    }
};
