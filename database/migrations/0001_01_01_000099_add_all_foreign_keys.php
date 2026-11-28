<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Todas las claves foráneas del esquema, en un solo archivo al final para que
 * la creación de tablas quede libre de dependencias de orden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actividad_registros', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('cierre_orden_produccions', function (Blueprint $table) {
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->restrictOnDelete();
            $table->foreign('responsable_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('compromisomaterials', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
            $table->foreign('op_destino_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
            $table->foreign('op_origen_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
        });

        Schema::table('compromisos_reparacion', function (Blueprint $table) {
            $table->foreign('material_referencia_id')->references('id')->on('materials')->nullOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
            $table->foreign('producto_referencia_id')->references('id')->on('productos')->nullOnDelete();
        });

        Schema::table('distribucion_por_tallas', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->nullOnDelete();
            $table->foreign('producto_id')->references('id')->on('productos')->nullOnDelete();
        });

        Schema::table('ficha_ensamble_materials', function (Blueprint $table) {
            $table->foreign('ficha_ensamble_id')->references('id')->on('ficha_ensambles')->cascadeOnDelete();
            $table->foreign('material_id')->references('id')->on('materials')->restrictOnDelete();
        });

        Schema::table('ficha_ensambles', function (Blueprint $table) {
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
            $table->foreign('producto_referencia_id')->references('id')->on('productos')->nullOnDelete();
            $table->foreign('taller_id')->references('id')->on('proveedores_maco')->nullOnDelete();
        });

        Schema::table('ficha_tecnica_material', function (Blueprint $table) {
            $table->foreign('ficha_tecnica_id')->references('id')->on('ficha_tecnicas')->cascadeOnDelete();
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
        });

        Schema::table('ficha_tecnica_materiales', function (Blueprint $table) {
            $table->foreign('ficha_tecnica_id')->references('id')->on('ficha_tecnicas')->cascadeOnDelete();
            $table->foreign('material_componente_id')->references('id')->on('materials')->cascadeOnDelete();
        });

        Schema::table('ficha_tecnica_producto', function (Blueprint $table) {
            $table->foreign('ficha_tecnica_id')->references('id')->on('ficha_tecnicas')->cascadeOnDelete();
            $table->foreign('producto_id')->references('id')->on('productos')->cascadeOnDelete();
        });

        Schema::table('importacion_excels', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('kit_procesos', function (Blueprint $table) {
            $table->foreign('proveedor_id')->references('id')->on('proveedores_maco')->nullOnDelete();
            $table->foreign('material_id')->references('id')->on('materials')->restrictOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->restrictOnDelete();
        });

        Schema::table('material_prices', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
        });

        Schema::table('material_variants', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->foreign('proveedor_habitual')->references('id')->on('proveedores_maco')->nullOnDelete();
        });

        Schema::table('mermas', function (Blueprint $table) {
            $table->foreign('material_referencia_id')->references('id')->on('materials')->nullOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
            $table->foreign('producto_referencia_id')->references('id')->on('productos')->nullOnDelete();
            $table->foreign('recepcion_calidad_id')->references('id')->on('recepcion_calidads')->cascadeOnDelete();
            $table->foreign('responsable_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('model_has_permissions', function (Blueprint $table) {
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::table('notificaciones', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('orden_produccion_costos_cambios', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('orden_produccion_costos_materiales', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('orden_produccion_material', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
        });

        Schema::table('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->foreign('material_concreto_id')->references('id')->on('materials')->cascadeOnDelete();
            $table->foreign('material_generico_id')->references('id')->on('materials')->cascadeOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->cascadeOnDelete();
        });

        Schema::table('orden_produccions', function (Blueprint $table) {
            $table->foreign('empresa_externa_id')->references('id')->on('proveedores_maco')->nullOnDelete();
            $table->foreign('estado_op_id')->references('id')->on('estado_operacions')->restrictOnDelete();
            $table->foreign('estado_op_material_id')->references('id')->on('estado_op_materials')->nullOnDelete();
            $table->foreign('producto_referencia_id')->references('id')->on('productos')->restrictOnDelete();
            $table->foreign('taller_id')->references('id')->on('proveedores_maco')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('pagodesarrollos', function (Blueprint $table) {
            $table->foreign('desarrollo_id')->references('id')->on('desarrollos')->cascadeOnDelete();
        });

        Schema::table('pendientes_produccions', function (Blueprint $table) {
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->restrictOnDelete();
        });

        Schema::table('proceso_externos', function (Blueprint $table) {
            $table->foreign('material_origen_id')->references('id')->on('materials')->restrictOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->restrictOnDelete();
            $table->foreign('proveedor_destino_id')->references('id')->on('proveedores_maco')->restrictOnDelete();
        });

        Schema::table('procesoop_producto', function (Blueprint $table) {
            $table->foreign('procesoop_id')->references('id')->on('procesoops')->cascadeOnDelete();
            $table->foreign('producto_id')->references('id')->on('productos')->cascadeOnDelete();
        });

        Schema::table('producto_movimientos', function (Blueprint $table) {
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->nullOnDelete();
            $table->foreign('producto_id')->references('id')->on('productos')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('producto_tallas_history', function (Blueprint $table) {
            $table->foreign('producto_id')->references('id')->on('productos')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('recepcion_calidads', function (Blueprint $table) {
            $table->foreign('material_referencia_id')->references('id')->on('materials')->nullOnDelete();
            $table->foreign('orden_produccion_id')->references('id')->on('orden_produccions')->restrictOnDelete();
            $table->foreign('producto_referencia_id')->references('id')->on('productos')->restrictOnDelete();
        });

        Schema::table('role_has_permissions', function (Blueprint $table) {
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::table('telescope_entries_tags', function (Blueprint $table) {
            $table->foreign('entry_uuid')->references('uuid')->on('telescope_entries')->cascadeOnDelete();
        });

        Schema::table('venta_detalles', function (Blueprint $table) {
            $table->foreign('producto_id')->references('id')->on('productos')->cascadeOnDelete();
            $table->foreign('venta_id')->references('id')->on('ventas')->cascadeOnDelete();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('venta_detalles', function (Blueprint $table) {
            $table->dropForeign(['venta_id']);
            $table->dropForeign(['producto_id']);
        });

        Schema::table('telescope_entries_tags', function (Blueprint $table) {
            $table->dropForeign(['entry_uuid']);
        });

        Schema::table('role_has_permissions', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropForeign(['permission_id']);
        });

        Schema::table('recepcion_calidads', function (Blueprint $table) {
            $table->dropForeign(['producto_referencia_id']);
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_referencia_id']);
        });

        Schema::table('producto_tallas_history', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['producto_id']);
        });

        Schema::table('producto_movimientos', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['producto_id']);
            $table->dropForeign(['orden_produccion_id']);
        });

        Schema::table('procesoop_producto', function (Blueprint $table) {
            $table->dropForeign(['producto_id']);
            $table->dropForeign(['procesoop_id']);
        });

        Schema::table('proceso_externos', function (Blueprint $table) {
            $table->dropForeign(['proveedor_destino_id']);
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_origen_id']);
        });

        Schema::table('pendientes_produccions', function (Blueprint $table) {
            $table->dropForeign(['orden_produccion_id']);
        });

        Schema::table('pagodesarrollos', function (Blueprint $table) {
            $table->dropForeign(['desarrollo_id']);
        });

        Schema::table('orden_produccions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['taller_id']);
            $table->dropForeign(['producto_referencia_id']);
            $table->dropForeign(['estado_op_material_id']);
            $table->dropForeign(['estado_op_id']);
            $table->dropForeign(['empresa_externa_id']);
        });

        Schema::table('orden_produccion_material_concreto', function (Blueprint $table) {
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_generico_id']);
            $table->dropForeign(['material_concreto_id']);
        });

        Schema::table('orden_produccion_material', function (Blueprint $table) {
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_id']);
        });

        Schema::table('orden_produccion_costos_materiales', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_id']);
        });

        Schema::table('orden_produccion_costos_cambios', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_id']);
        });

        Schema::table('notificaciones', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
        });

        Schema::table('model_has_permissions', function (Blueprint $table) {
            $table->dropForeign(['permission_id']);
        });

        Schema::table('mermas', function (Blueprint $table) {
            $table->dropForeign(['responsable_id']);
            $table->dropForeign(['recepcion_calidad_id']);
            $table->dropForeign(['producto_referencia_id']);
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_referencia_id']);
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->dropForeign(['proveedor_habitual']);
        });

        Schema::table('material_variants', function (Blueprint $table) {
            $table->dropForeign(['material_id']);
        });

        Schema::table('material_prices', function (Blueprint $table) {
            $table->dropForeign(['material_id']);
        });

        Schema::table('kit_procesos', function (Blueprint $table) {
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_id']);
            $table->dropForeign(['proveedor_id']);
        });

        Schema::table('importacion_excels', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('ficha_tecnica_producto', function (Blueprint $table) {
            $table->dropForeign(['producto_id']);
            $table->dropForeign(['ficha_tecnica_id']);
        });

        Schema::table('ficha_tecnica_materiales', function (Blueprint $table) {
            $table->dropForeign(['material_componente_id']);
            $table->dropForeign(['ficha_tecnica_id']);
        });

        Schema::table('ficha_tecnica_material', function (Blueprint $table) {
            $table->dropForeign(['material_id']);
            $table->dropForeign(['ficha_tecnica_id']);
        });

        Schema::table('ficha_ensambles', function (Blueprint $table) {
            $table->dropForeign(['taller_id']);
            $table->dropForeign(['producto_referencia_id']);
            $table->dropForeign(['orden_produccion_id']);
        });

        Schema::table('ficha_ensamble_materials', function (Blueprint $table) {
            $table->dropForeign(['material_id']);
            $table->dropForeign(['ficha_ensamble_id']);
        });

        Schema::table('distribucion_por_tallas', function (Blueprint $table) {
            $table->dropForeign(['producto_id']);
            $table->dropForeign(['material_id']);
        });

        Schema::table('compromisos_reparacion', function (Blueprint $table) {
            $table->dropForeign(['producto_referencia_id']);
            $table->dropForeign(['orden_produccion_id']);
            $table->dropForeign(['material_referencia_id']);
        });

        Schema::table('compromisomaterials', function (Blueprint $table) {
            $table->dropForeign(['op_origen_id']);
            $table->dropForeign(['op_destino_id']);
            $table->dropForeign(['material_id']);
        });

        Schema::table('cierre_orden_produccions', function (Blueprint $table) {
            $table->dropForeign(['responsable_id']);
            $table->dropForeign(['orden_produccion_id']);
        });

        Schema::table('actividad_registros', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
    }
};
