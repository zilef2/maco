<?php

namespace App\Models;

use App\Events\ProductosCambiados;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Producto extends Model
{
    /** @use HasFactory<ProductoFactory> */
    use HasFactory;

    protected $fillable = [
        'Codigo_interno',
        'ID_producto_Shopify',
        'Categoria_original',
        'Familia_normalizada',
        'Titulo_Shopify',
        'Control_de_variante',
        'Opciones',
        'Estado',
        'Observaciones',
        'descripcion',
        'instrucciones',
        'foto_frente',
        'foto_perfil',
        'foto_trasera',
        'foto_superior',
        'costo_anticipado',
        'precio_venta_producto',
        'precio_real',
    ];

    /** Fotos del producto por ángulo: la columna guarda el archivo de la carpeta produc_photos. */
    public const FOTOS = [
        'foto_frente' => 'Frontal',
        'foto_perfil' => 'Perfil',
        'foto_trasera' => 'Trasera',
        'foto_superior' => 'Superior',
    ];

    protected $appends = ['fotos'];

    /**
     * El Index de Productos vive en caché, y la caché se corta sola con el
     * listener de este evento (invalida la versión y programa la recarga en la
     * cola, una vez por tanda). Se dispara desde el modelo para que ninguna
     * ruta de escritura tenga que acordarse de avisar.
     */
    protected static function booted(): void
    {
        static::created(function (Producto $producto): void {
            event(new ProductosCambiados('creado', $producto->id));
        });
        static::updated(function (Producto $producto): void {
            event(new ProductosCambiados('actualizado', $producto->id));
        });
        static::deleted(function (Producto $producto): void {
            event(new ProductosCambiados('eliminado', $producto->id));
        });
    }

    public function getFotosAttribute(): array
    {
        return collect(self::FOTOS)
            ->map(function (string $etiqueta, string $campo) {
                $archivo = trim((string) ($this->attributes[$campo] ?? ''));

                return [
                    'campo' => $campo,
                    'etiqueta' => $etiqueta,
                    'archivo' => $archivo ?: null,
                    'url' => $archivo ? '/storage/produc_photos/'.rawurlencode($archivo) : null,
                ];
            })
            ->values()
            ->all();
    }

    //     05 ficha ensamble
    // OP
    // Producto / referencia
    // Cantidad total
    // Colección
    // Taller
    // Fecha entrega

    public function ordenesProduccion()
    {
        return $this->belongsToMany(OrdenProduccion::class, 'orden_produccion_producto')->withTimestamps();
    }

    public function distribucionesPorTallas()
    {
        return $this->belongsToMany(Distribucion_por_tallas::class, 'distribucion_producto', 'producto_id', 'distribucion_por_talla_id')->withTimestamps();
    }

    public function fichaTecnica()
    {
        return $this->belongsToMany(FichaTecnica::class, 'ficha_tecnica_producto', 'producto_id', 'ficha_tecnica_id')->withTimestamps();
    }

    public function recepcionesCalidad()
    {
        return $this->hasMany(RecepcionCalidad::class, 'producto_referencia_id');
    }

    /**
     * Procesos del producto con su coste. El coste vive en el pivote
     * (pivot.coste_proceso); la suma, multiplicada por la cantidad de cada
     * producto, define el costo de proceso de la OP.
     */
    public function procesos()
    {
        return $this->belongsToMany(Procesoop::class, 'procesoop_producto', 'producto_id', 'procesoop_id')
            ->withPivot('coste_proceso')
            ->withTimestamps();
    }

    public static function getFillableWithTypes(): array
    {
        $table = (new static)->getTable();
        $columns = DB::select("SHOW COLUMNS FROM {$table}");

        $fillable = (new static)->getFillable();
        $result = [];

        foreach ($columns as $column) {
            if (! in_array($column->Field, $fillable) || $column->Field === 'id') {
                continue;
            }

            $type = 'text';
            if (str_contains($column->Type, 'foreign') || str_ends_with($column->Field, '_id')) {
                $type = 'foreign';
            } elseif (str_contains($column->Type, 'int')) {
                $type = 'integer';
            } elseif (str_contains($column->Type, 'decimal') || str_contains($column->Type, 'float')) {
                $type = 'dinero';
            } elseif (str_contains($column->Type, 'date') || str_contains($column->Type, 'datetime')) {
                $type = 'date';
            }

            $result[] = [
                'order' => $column->Field,
                'label' => $column->Field,
                'type' => $type,
            ];
        }

        return $result;
    }
}
