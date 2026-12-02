<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La OP ya no elige un material concreto por línea de la ficha: el hijo que se
     * gasta sale de la talla pedida (2 pares de la talla 33 gastan 2 COM-CAP-078-33),
     * así que una misma línea base reparte su consumo entre tantos hijos como tallas
     * tenga la orden. La talla entra en la clave única para poder guardarlos todos.
     *
     * Las filas anteriores a este cambio quedan con la talla vacía, que es como el
     * servicio las sigue leyendo: el concreto único que la OP había elegido.
     */
    public function up(): void
    {
        Schema::table('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->string('talla')->default('')->after('material_generico_id');
            $table->dropUnique('op_material_concreto_unico');
        });

        Schema::table('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->unique(
                ['orden_produccion_id', 'objetivo_tipo', 'objetivo_id', 'material_generico_id', 'talla'],
                'op_material_concreto_unico'
            );
        });
    }

    public function down(): void
    {
        Schema::table('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->dropUnique('op_material_concreto_unico');
            $table->dropColumn('talla');
        });

        Schema::table('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->unique(
                ['orden_produccion_id', 'objetivo_tipo', 'objetivo_id', 'material_generico_id'],
                'op_material_concreto_unico'
            );
        });
    }
};
