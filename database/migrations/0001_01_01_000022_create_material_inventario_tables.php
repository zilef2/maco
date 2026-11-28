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
        Schema::create('material_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id');
            $table->decimal('precio', 12, 2);
            $table->date('fecha');
            $table->timestamps();

            $table->index('material_id');
            $table->index('fecha');
            $table->index(['material_id', 'fecha', 'id'], 'material_prices_latest_lookup_index');
        });

        Schema::create('material_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id');
            $table->string('nombre');
            $table->string('tipo', 20)->default('variante')->comment('color | variante');
            $table->unsignedInteger('orden')->default(0)->comment('Orden de presentación dentro del material');
            $table->timestamps();

            $table->unique(['material_id', 'tipo', 'nombre']);
            $table->index(['material_id', 'tipo']);
        });

        Schema::create('material_movimientos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id');
            $table->string('tipo_movimiento')->default('ajuste');
            $table->decimal('cantidad', 12, 2)->default(0);
            $table->decimal('existencia_anterior', 12, 2)->default(0);
            $table->decimal('existencia_nueva', 12, 2)->default(0);
            $table->string('motivo')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('material_movimientos');
        Schema::dropIfExists('material_variants');
        Schema::dropIfExists('material_prices');
    }
};
