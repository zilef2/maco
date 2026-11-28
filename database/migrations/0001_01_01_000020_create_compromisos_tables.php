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
        Schema::create('compromisos_reparacion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('producto_referencia_id')->nullable();
            $table->unsignedBigInteger('material_referencia_id')->nullable();
            $table->string('talla')->nullable();
            $table->integer('cantidad_en_reparacion');
            $table->date('fecha_compromiso');
            $table->boolean('atendido')->default(false);
            $table->timestamps();

            $table->index('producto_referencia_id', 'compromisos_reparacion_producto_referencia_id_foreign');
            $table->index(['orden_produccion_id', 'talla', 'atendido'], 'compromisos_reparacion_abiertos_index');
            $table->index('material_referencia_id', 'compromisos_reparacion_material_referencia_id_foreign');
        });

        Schema::create('compromisomaterials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id');
            $table->unsignedBigInteger('op_origen_id');
            $table->unsignedBigInteger('op_destino_id');
            $table->decimal('cantidad', 12, 4)->default(0);
            $table->decimal('cantidad_cumplida', 12, 4)->default(0);
            $table->string('estado')->default('comprometido');
            $table->timestamps();

            $table->unique(['material_id', 'op_origen_id', 'op_destino_id'], 'compromiso_material_unico');
            $table->index(['material_id', 'estado']);
            $table->index(['op_origen_id', 'estado']);
            $table->index(['op_destino_id', 'estado']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('compromisomaterials');
        Schema::dropIfExists('compromisos_reparacion');
    }
};
