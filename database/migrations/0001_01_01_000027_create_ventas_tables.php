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
        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->date('fecha');
            $table->string('forma_pago', 20)->default('contado');
            $table->string('forma_pago_detalle', 100)->nullable();
            $table->enum('descuento_tipo', ['monto', 'porcentaje'])->default('monto');
            $table->decimal('descuento_valor', 14, 2)->default(0);
            $table->decimal('descuento_monto', 14, 2)->default(0);
            $table->enum('impuesto_tipo', ['monto', 'porcentaje'])->default('monto');
            $table->decimal('impuesto_valor', 14, 2)->default(0);
            $table->decimal('impuesto_monto', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('observaciones', 500)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index('user_id', 'ventas_user_id_foreign');
            $table->index('fecha');
        });

        Schema::create('venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('venta_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('talla', 50);
            $table->integer('cantidad');
            $table->decimal('precio_unitario', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->timestamps();

            $table->index('venta_id', 'venta_detalles_venta_id_foreign');
            $table->index(['producto_id', 'talla']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('venta_detalles');
        Schema::dropIfExists('ventas');
    }
};
