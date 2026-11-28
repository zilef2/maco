<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ficha única del tercero (proveedor, taller o empresa externa).
     */
    public function up(): void
    {
        Schema::create('proveedores_maco', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20)->default('Proveedor');
            $table->string('codigo')->nullable();
            $table->string('nit')->nullable();
            $table->string('nombre')->nullable();
            $table->string('nombre_comercial')->nullable();
            $table->string('razon_social')->nullable();
            $table->string('direccion')->nullable();
            $table->text('observaciones_direccion')->nullable();
            $table->string('correo_electronico')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('telefono_principal')->nullable();
            $table->string('tipo_proveedor')->nullable();
            $table->text('que_suministra')->nullable();
            $table->string('persona_contacto')->nullable();
            $table->string('celular_contacto')->nullable();
            $table->string('forma_pago')->nullable();
            $table->string('tiempo_entrega')->nullable();
            $table->string('estado')->default('Activo');
            $table->text('observaciones_generales')->nullable();
            $table->string('categoria')->nullable();
            $table->bigInteger('celular1')->nullable();
            $table->bigInteger('celular2')->nullable();
            $table->timestamps();

            $table->index('tipo');
            $table->index('codigo');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proveedores_maco');
    }
};
