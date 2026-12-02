<?php

namespace App\Models;

use App\Traits\HasFichaDeTercero;
use App\Traits\HasFillableWithTypes;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabla unificada de terceros. `tipo` distingue proveedor, taller y empresa
 * externa; los modelos hijos agregan ese filtro de forma automática.
 */
class Tercero extends Model
{
    use HasFichaDeTercero;
    use HasFillableWithTypes;

    protected $table = 'proveedores_maco';

    protected $codigoColumna = 'codigo';

    protected $fillable = [
        'tipo',
        'codigo',
        'nit',
        'nombre_comercial',
        'nombre',
        'razon_social',
        'direccion',
        'observaciones_direccion',
        'correo_electronico',
        'ciudad',
        'telefono_principal',
        'tipo_proveedor',
        'que_suministra',
        'persona_contacto',
        'celular_contacto',
        'forma_pago',
        'tiempo_entrega',
        'estado',
        'observaciones_generales',
        'categoria',
        'celular1',
        'celular2',
    ];

    /**
     * Lista de categorías del tercero escrita como un solo texto: un proveedor
     * puede servir cuero y telas a la vez. El archivo las trae separadas por
     * coma (o punto y coma); se guardan sin espacios sobrantes, sin vacíos y sin
     * repetidas, en el orden en que llegaron.
     */
    public static function normalizarListaCategorias(?string $texto): ?string
    {
        $partes = preg_split('/[,;]+/', (string) $texto) ?: [];
        $limpias = [];
        $vistas = [];

        foreach ($partes as $parte) {
            $categoria = trim(strip_tags($parte));
            if ($categoria === '') {
                continue;
            }

            $clave = mb_strtolower($categoria);
            if (isset($vistas[$clave])) {
                continue;
            }

            $vistas[$clave] = true;
            $limpias[] = $categoria;
        }

        return empty($limpias) ? null : implode(', ', $limpias);
    }
}
