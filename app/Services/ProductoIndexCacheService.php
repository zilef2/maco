<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Support\Facades\Cache;

/**
 * El listado de Productos por ventanas de caché.
 *
 * Igual que Materiales: no se hidrata la tabla entera en cada petición. Se
 * cachea la lista ordenada de ids y de ahí salen cortes pequeños (el primero y
 * cada bloque del resto), cada uno con su propia clave. La vista abre al
 * instante con el esqueleto y luego pide bloques de 10 en 10.
 *
 * La consistencia la da la versión del listado: toda escritura la sube, así que
 * las claves anteriores quedan huérfanas y jamás se sirve un bloque viejo. El
 * job horario vuelve a leer la base y recalentar la caché; el listener de las
 * escrituras hace lo mismo poco después de cada cambio.
 */
class ProductoIndexCacheService
{
    /** Clave de la versión del listado de productos. */
    private const VERSION_KEY = 'producto_index_version';

    /** Lo ya resuelto en esta petición (ids, primera carga, catálogo). */
    private array $calculado = [];

    public function __construct(
        private CostoMaterialOpService $costos,
        private FichaTecnicaService $fichaTecnica,
    ) {
    }

    /** De cuántos en cuántos baja el resto del listado en segundo plano. */
    public function lote(): int
    {
        return max(1, (int) config('productos.batch_size', 10));
    }

    /** Productos de la primera respuesta (nunca menos que un lote). */
    public function primeraCarga(): int
    {
        return max($this->lote(), (int) config('productos.primera_carga', 10));
    }

    /** Lo que consume la vista para saber de cuántos en cuántos pedir. */
    public function ajustesCarga(): array
    {
        return ['inicial' => $this->primeraCarga(), 'lote' => $this->lote()];
    }

    /**
     * Versión actual del listado. Al incrementarse, todas las claves
     * anteriores dejan de usarse y se reconstruyen con datos frescos.
     */
    public function version(): int
    {
        Cache::add(self::VERSION_KEY, 1, now()->addDays(7));

        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    /** Corta el listado en caché: la siguiente lectura se arma desde la BD. */
    public function invalidar(): void
    {
        Cache::add(self::VERSION_KEY, 1, now()->addDays(7));
        Cache::increment(self::VERSION_KEY);
    }

    /**
     * Los ids del Index, en el orden de la tabla.
     *
     * El desempate por id evita que dos productos tocados en el mismo segundo
     * cambien de lugar entre la primera pantalla y los bloques.
     *
     * @return array<int, int>
     */
    public function ids(): array
    {
        return $this->unaVez('ids', fn () => Cache::remember(
            'producto_index_ids_' . $this->version(),
            $this->duracion(),
            fn () => Producto::query()
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all()
        ));
    }

    public function total(): int
    {
        return count($this->ids());
    }

    /**
     * Primera pantalla, ya lista para el JSON.
     *
     * @return array<int, array<string, mixed>>
     */
    public function primera(): array
    {
        return $this->bloqueCacheado(
            'producto_index_primera',
            array_slice($this->ids(), 0, $this->primeraCarga())
        );
    }

    /**
     * Corte para la carga en segundo plano. El corte es sobre la misma lista
     * de ids de la primera pantalla, así que los bloques nunca se pisan entre
     * sí y al navegador solo le queda appendear.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ventana(int $desde, int $limite): array
    {
        $limite = min($this->lote(), max(1, $limite));

        return $this->bloqueCacheado(
            'producto_index_lote',
            array_slice($this->ids(), max(0, $desde), $limite)
        );
    }

    /**
     * Catálogo liviano para los modales de venta y de alta: no necesita las
     * columnas derivadas de la tabla, solo código, título, precio y stock por
     * talla. Va diferido y también se cachea por versión.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalogoVenta(): array
    {
        return $this->unaVez('catalogo', fn () => Cache::remember(
            'producto_index_catalogo_' . $this->version(),
            $this->duracion(),
            fn () => Producto::query()
                ->with(['distribucionesPorTallas:id,talla,cantidad_recibida_buena'])
                ->get(['id', 'Codigo_interno', 'Titulo_Shopify', 'Estado', 'precio_venta_producto'])
                ->map(fn (Producto $producto) => [
                    'id' => (int) $producto->id,
                    'Codigo_interno' => $producto->Codigo_interno,
                    'Titulo_Shopify' => $producto->Titulo_Shopify,
                    'Estado' => $producto->Estado,
                    'precio_venta_producto' => $producto->precio_venta_producto,
                    'distribuciones_por_tallas' => $producto->distribucionesPorTallas
                        ->map(fn ($fila) => [
                            'talla' => $fila->talla,
                            'cantidad_recibida_buena' => $fila->cantidad_recibida_buena,
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all()
        ));
    }

    /**
     * Recarga lo que abre la vista. Se llama desde el job después de que las
     * escrituras se acumularon; una ventana ya caliente sale de la caché sin
     * volver a consultar nada.
     *
     * @return array{ids: int, primera: int, catalogo: int}
     */
    public function recalentar(): array
    {
        $ids = $this->ids();

        return [
            'ids' => count($ids),
            'primera' => count($this->primera()),
            'catalogo' => count($this->catalogoVenta()),
        ];
    }

    /**
     * Un corte de ids resuelto en filas, en caché. La clave lleva el primer id
     * del bloque además de la versión: si el orden se movió, la ventana pide
     * otra clave y nunca devuelve filas desubicadas.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function bloqueCacheado(string $prefijo, array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $clave = $prefijo . '_' . $this->version()
            . '_' . $ids[array_key_first($ids)] . '_' . count($ids);

        return $this->unaVez($clave, fn () => Cache::remember(
            $clave,
            $this->duracion(),
            fn () => $this->filas($ids)
        ));
    }

    /**
     * Filas del listado para un puñado de ids, ya como arrays listos para el
     * JSON. Los campos derivados son los que lee la tabla; sin ellos la vista
     * tendría que hidratar relaciones por su cuenta.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function filas(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        // Bloqueos y precios se piden solo para este corte: recorrer todas las
        // OPs o todos los materiales por cada bloque salía carísimo.
        $bloqueos = $this->fichaTecnica->bloqueosPorProducto($ids);

        $productos = Producto::query()
            ->with([
                'distribucionesPorTallas.ordenesProduccion',
                'fichaTecnica.materiales',
                'procesos',
            ])
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Producto $producto) => array_search($producto->id, $ids, true));

        // Precios de materiales en un solo bloque: el método (promedio o
        // último precio) lo decide el parámetro costos_promedio.
        $metodo = $this->costos->metodo();
        $materialesCosteados = $this->costos->materialesConPrecios(
            $productos
                ->flatMap(fn (Producto $producto) => $producto->fichaTecnica
                    ->flatMap(fn ($ficha) => $ficha->materiales->pluck('material_componente_id')))
                ->filter()
                ->unique()
                ->values()
                ->all()
        );

        return $productos
            ->map(function (Producto $producto) use ($bloqueos, $materialesCosteados, $metodo) {
                $ficha = $producto->fichaTecnica->first();
                $bloqueo = $bloqueos[$producto->id] ?? [];

                $producto->ficha_id = $ficha?->id;
                $producto->ficha_materiales = $ficha
                    ? $ficha->materiales->map(fn ($material) => [
                        'material_componente_id' => $material->material_componente_id,
                        'consumo_estandar'       => (float) $material->consumo_estandar,
                        'unidad_medida'          => $material->unidad_medida,
                        'costo_asociado_teorico' => (float) $material->costo_asociado_teorico,
                    ])->values()->all()
                    : [];
                $producto->ficha_bloqueada = !empty($bloqueo);
                $producto->ficha_bloqueo_detalle = collect($bloqueo)
                    ->map(fn ($estado, $numeroOp) => $numeroOp . ' (' . $estado . ')')
                    ->implode(', ');

                // Procesos del producto: sus filas (desde el catálogo) y el
                // costo total que aporta a la OP.
                $producto->producto_procesos = $producto->procesos
                    ->sortBy('id')
                    ->map(fn ($proceso) => [
                        'id'            => $proceso->id,
                        'nombre'        => $proceso->nombre,
                        'coste_proceso' => (float) $proceso->pivot->coste_proceso,
                    ])->values()->all();
                $producto->costo_proceso_total = round($producto->procesos->sum(
                    fn ($proceso) => (float) $proceso->pivot->coste_proceso
                ), 2);

                // Coste de producción unitario en vivo: el canónico (el del
                // método vigente) y los dos por método.
                $costesVivos = $this->costos->costeProduccionPorMetodo($producto, $materialesCosteados);
                $producto->coste_produccion_promedio_vivo = $costesVivos['promedio'];
                $producto->coste_produccion_ultimo_vivo = $costesVivos['ultimo'];
                $producto->coste_produccion_vivo = $metodo === \App\Models\Parametro::COSTOS_PROMEDIO_ULTIMO
                    ? $costesVivos['ultimo']
                    : $costesVivos['promedio'];

                // Precio de venta automático en vivo: un 300% del coste.
                $producto->precio_venta_vivo = CostoMaterialOpService::precioVentaAutomatico(
                    $producto->coste_produccion_vivo
                );

                // Cantidad total: unidades en existencia, suma de lo recibido
                // por talla. Las ventas la descuentan.
                $producto->cantidad = (int) $producto->distribucionesPorTallas->sum('cantidad_recibida_buena');

                // OPs que ya usan estas tallas: el modal solo las muestra.
                $producto->ordenes_con_tallas = $producto->distribucionesPorTallas
                    ->flatMap->ordenesProduccion
                    ->unique('id')
                    ->sortBy('numero_op')
                    ->pluck('numero_op')
                    ->filter()
                    ->values()
                    ->all();

                // El JSON de la tabla no necesita las relaciones completas: la
                // vista lee los campos derivados de arriba. Las distribuciones
                // sí se quedan (tallas y existencia), sin sus OPs anidadas.
                $producto->distribucionesPorTallas->each(
                    fn ($fila) => $fila->makeHidden(['ordenesProduccion'])
                );
                $producto->makeHidden(['fichaTecnica', 'procesos']);

                return $producto->toArray();
            })
            ->values()
            ->all();
    }

    private function duracion(): \DateTimeInterface
    {
        return now()->addMinutes(max(1, (int) config('productos.cache_minutos', 65)));
    }

    private function unaVez(string $clave, callable $fabrica): mixed
    {
        return $this->calculado[$clave] ??= $fabrica();
    }
}
