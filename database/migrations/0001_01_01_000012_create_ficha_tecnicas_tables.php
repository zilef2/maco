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
        Schema::create('ficha_tecnicas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->timestamps();
        });

        Schema::create('ficha_tecnica_producto', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ficha_tecnica_id');
            $table->unsignedBigInteger('producto_id');
            $table->timestamps();

            $table->unique('producto_id', 'ftp_producto_unique');
            $table->index('ficha_tecnica_id', 'ficha_tecnica_producto_ficha_tecnica_id_foreign');
        });

        Schema::create('ficha_tecnica_materiales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ficha_tecnica_id');
            $table->unsignedBigInteger('material_componente_id');
            $table->string('aporta')->nullable();
            $table->string('estado_al_llegar_ensamble')->nullable();
            $table->string('unidad_medida')->nullable();
            $table->decimal('consumo_estandar', 62, 2)->default(1);
            $table->decimal('costo_asociado_teorico', 62, 2)->default(0);
            $table->decimal('costo_asociado_real', 62, 2)->nullable();
            $table->date('fecha_inicio_vigencia')->nullable();
            $table->string('proceso_previo')->nullable();
            $table->text('observaciones')->nullable();
            $table->date('fecha_fin_vigencia')->nullable();
            $table->timestamps();

            $table->index('ficha_tecnica_id', 'ficha_tecnica_materiales_ficha_tecnica_id_foreign');
            $table->index('material_componente_id', 'ficha_tecnica_materiales_material_componente_id_foreign');
        });

        Schema::create('ficha_tecnica_material', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ficha_tecnica_id');
            $table->unsignedBigInteger('material_id');
            $table->timestamps();

            $table->unique('material_id', 'ftm_material_unico');
            $table->index('ficha_tecnica_id', 'ficha_tecnica_material_ficha_tecnica_id_foreign');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ficha_tecnica_material');
        Schema::dropIfExists('ficha_tecnica_materiales');
        Schema::dropIfExists('ficha_tecnica_producto');
        Schema::dropIfExists('ficha_tecnicas');
    }
};
