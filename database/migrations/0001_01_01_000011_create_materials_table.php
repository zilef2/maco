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
        Schema::create('materials', function (Blueprint $table) {
            $table->string('codigo_material')->unique();
            $table->string('codigo_categoria', 3)->nullable();
            $table->string('categoria');
            $table->string('codigo_base', 3)->nullable();
            $table->boolean('generico')->default(false)
                ->comment('Material genérico: uno por cada par categoría-base; no maneja talla ni color y su precio es el promedio de sus similares');
            $table->string('nombre_base');
            $table->string('nombre_material')->nullable();
            $table->string('unidad_inventario');
            $table->decimal('existencia_actual', 12, 2)->nullable();
            $table->decimal('gasto_diario', 12, 4)->nullable()
                ->comment('Unidades gastadas por día (calculado a partir de salidas a taller)');
            $table->timestamp('gasto_diario_actualizado_en')->nullable()
                ->comment('Fecha en que se recalculó por última vez el gasto_diario');
            $table->boolean('maneja_color')->default(false);
            $table->boolean('maneja_talla')->default(false);
            $table->boolean('maneja_otra_variante')->default(false);
            $table->string('estado');
            $table->integer('material_procesado')->default(0);
            $table->string('modelo_diseno_acabado')->nullable();
            $table->string('color')->nullable();
            $table->string('talla_tamano')->nullable();
            $table->unsignedBigInteger('proveedor_habitual')->nullable();
            $table->string('observaciones')->nullable();
            $table->decimal('costo_material', 15, 2)->nullable();
            $table->id();
            $table->timestamps();

            $table->index('proveedor_habitual', 'materials_proveedor_habitual_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
