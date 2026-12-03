<?php

namespace App\Http\Controllers;

use App\Models\Distribucion_por_tallas;
use App\Models\CierreOrdenProduccion;
use App\Models\CompromisoReparacion;
use App\Models\GrupoTalla;
use App\Models\KitProceso;
use App\Models\Material;
use App\Models\OrdenProduccion;
use App\Models\OrdenProduccionMaterialConcreto;
use App\Models\Parametro;
use App\Models\User;
use App\Models\EstadoOperacion;
use App\Models\EstadoOpMaterial;
use App\Models\Producto;
use App\Models\ProductoMovimiento;
use App\Models\RecepcionCalidad;
use App\Models\Tercero;
use App\Http\Requests\StoreOrdenProduccionRequest;
use App\Services\Bitacora;
use App\Services\ColaMaterialesOpService;
use App\Services\CompromisoMaterialService;
use App\Services\CostoMaterialOpService;
use App\Services\CostoRecepcionOpService;
use App\Services\MaterialConcretoOpService;
use App\Services\MermaRecepcionService;
use App\Traits\MaterialMovimientoTrait;
use App\helpers\Myhelp;
use App\helpers\MyModels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrdenProduccionController extends Controller {
    use MaterialMovimientoTrait;

    public array $thisAtributos;
    public string $FromController = 'OrdenProduccion';

    public function __construct(
        protected CostoMaterialOpService $costosMateriales,
        protected CostoRecepcionOpService $costosRecepcion,
        protected MermaRecepcionService $mermasRecepcion,
        protected ColaMaterialesOpService $colaMateriales,
        protected CompromisoMaterialService $compromisos,
        protected MaterialConcretoOpService $concretos,
        protected \App\Services\ProductoIndexCacheService $productosCache
    ) {
        $this->thisAtributos = (new OrdenProduccion())->getFillable();
    }

    public function index(Request $request): \Inertia\Response {
        $numberPermissions = MyModels::getPermissionToNumber(Myhelp::EscribirEnLog($this, ' OrdenProduccions '));
        $losSelect = $this->obtenerSelects();

        $borradorId = OrdenProduccion::where('estado_op_id', EstadoOperacion::where('nombre', 'Borrador')->value('id'))
            ->latest('updated_at')->value('id');
        $borradorUltimo = $borradorId
            ? OrdenProduccion::with(['productos:id,Titulo_Shopify,Codigo_interno', 'materiales:id,codigo_material,nombre_base', 'distribucionesPorTallas'])->find($borradorId)
            : null;

        return Inertia::render($this->FromController . '/Index', [
            'ordenes' => Inertia::defer(fn () => $this->obtenerListadoOrdenes()),
            'total' => Inertia::defer(fn () => $this->obtenerListadoOrdenes()->count()),
            'breadcrumbs' => [['label' => __('app.label.' . $this->FromController), 'href' => route($this->FromController . '.index')]],
            'title' => __('app.label.' . $this->FromController),
            'perPage' => 10,
            'numberPermissions' => $numberPermissions,
            'losSelect'         => $losSelect,
            'titulos'           => OrdenProduccion::getFillableWithTypes(),
            'borradorUltimo'    => $borradorUltimo,
            'mostrarRestaMateriales' => Parametro::bool(Parametro::MOSTRAR_RESTA_MATERIALES_TALLER, true),
            'metodoCostos' => $this->costosMateriales->metodo(),
            'metodoCostosLabel' => $this->costosMateriales->labelMetodo(),
        ]);
    }

    private function obtenerListadoOrdenes(): Collection {
        $claveListado = 'op_index_v14_' . $this->versionCache();
        return Cache::remember($claveListado, now()->addMinutes(10), function () {
            $posiciones = $this->colaMateriales->posiciones();

            // Proyección de los materiales que consumen las OP: físico +
            // producción pendiente − compromisos de otras órdenes.
            $materialesKit = DB::table('kit_procesos')
                ->distinct()
                ->pluck('material_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $proyeccion = $this->compromisos->proyeccionPorMaterial($materialesKit);

            // La receta de un hijo vive en su base: se resuelve en lote para que el
            // detalle del kit de la lista no pregunte la ficha orden por orden.
            $fichasDeObjetivo = Material::fichasAplicables(
                Material::query()
                    ->whereIn('id', DB::table('orden_produccion_material')->distinct()->pluck('material_id'))
                    ->with('fichaTecnica.materiales')
                    ->get(['id', 'codigo_material', 'generico'])
            );

            return OrdenProduccion::query()
                ->with(['productoReferencia.fichaTecnica.materiales', 'taller', 'empresaExterna', 'estadoOp', 'responsable', 'distribucionesPorTallas.producto', 'distribucionesPorTallas.material', 'productos.fichaTecnica.materiales', 'productos.procesos', 'materiales.fichaTecnica.materiales', 'recepcionesCalidad.materialReferencia', 'compromisosReparacion.materialReferencia', 'kitProcesos.material', 'cierres', 'costosMateriales.material', 'costosCambios.material', 'costosCambios.usuario', 'concretosMateriales'])
                ->orderByDesc('updated_at')
                ->get()
                ->map(function ($op) use ($posiciones, $proyeccion, $fichasDeObjetivo) {
                    $producto = $op->productoReferencia;
                    $nombreProducto = fn ($p) => $p
                        ? ($p->Titulo_Shopify ?: ($p->Codigo_interno ?: 'Producto #' . $p->id))
                        : null;
                    $nombreMaterial = fn ($m) => $m
                        ? (trim(($m->codigo_material ? $m->codigo_material . ' — ' : '') . $m->nombre_base)
                            ?: ('Material #' . $m->id))
                        : null;

                    $op->productos_nombres = $op->productos
                        ->map(fn ($p) => $nombreProducto($p))
                        ->implode(', ');
                    $op->materiales_nombres = $op->materiales
                        ->map(fn ($m) => $nombreMaterial($m))
                        ->implode(', ');
                    $op->producto_nombre = $nombreProducto($producto)
                        ?? ($op->producto_referencia_id ? '#' . $op->producto_referencia_id : '')
                        ?: $op->materiales_nombres;
                    $op->es_op_material = $op->materiales->isNotEmpty();
                    $op->objetivo_nombre = $op->materiales_nombres ?: $op->productos_nombres ?: $op->producto_nombre;
                    $op->materiales_objetivo = $op->materiales->map(fn ($m) => [
                        'id' => (int) $m->id,
                        'nombre' => $nombreMaterial($m),
                        'cantidad' => (int) ($m->pivot->cantidad ?? 0),
                        'unidad' => $m->unidad_inventario ?: 'u',
                    ])->values()->all();

                    $cantidadesPorProducto = $op->distribucionesPorTallas
                        ->filter(fn ($d) => $d->producto_id)
                        ->groupBy('producto_id')
                        ->map(fn ($filas) => (float) $filas->sum('cantidad_planificada'));

                    $op->productos_objetivo = $op->productos->map(function ($p) use ($nombreProducto, $cantidadesPorProducto, $op) {
                        $cantidad = (float) ($cantidadesPorProducto[$p->id] ?? 0);
                        if ($cantidad <= 0 && $op->productos->count() === 1) {
                            $cantidad = (float) $op->cantidad_planificada;
                        }

                        return [
                            'id' => (int) $p->id,
                            'nombre' => $nombreProducto($p) ?: ('Producto #' . $p->id),
                            'cantidad' => round($cantidad, 2),
                            'unidad' => 'pares',
                        ];
                    })->values()->all();

                    $nombresProductos = $op->productos->mapWithKeys(
                        fn ($p) => [$p->id => $nombreProducto($p)]
                    );
                    $nombresMaterialesObjetivo = $op->materiales->mapWithKeys(
                        fn ($m) => [$m->id => $nombreMaterial($m)]
                    );

                    $productosPorMaterial = [];

                    // Material que la OP va a gastar por cada línea de la ficha:
                    // el hijo de cada talla pedida. El kit se arma con ellos, así
                    // que el detalle debe atribuirse a los mismos materiales.
                    $concretos = $this->concretos->mapaDeOrden($op);
                    $unidadesOp = $this->concretos->unidadesPorTalla($op);

                    foreach ($op->productos as $productoKit) {
                        $ficha = $productoKit->fichaTecnica->first();
                        if (!$ficha) {
                            continue;
                        }

                        $nombreKit = $nombreProducto($productoKit) ?: ('Producto #' . $productoKit->id);
                        $porTalla = $unidadesOp[OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO][(int) $productoKit->id]
                            ?? ['' => 1.0];

                        foreach ($ficha->materiales as $filaMaterial) {
                            foreach (array_keys($this->concretos->repartir(
                                $concretos,
                                OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO,
                                (int) $productoKit->id,
                                (int) $filaMaterial->material_componente_id,
                                $porTalla
                            )) as $materialId) {
                                $productosPorMaterial[$materialId][$productoKit->id] = $nombreKit;
                            }
                        }
                    }

                    foreach ($op->materiales as $materialKit) {
                        $ficha = $fichasDeObjetivo[(int) $materialKit->id] ?? null;
                        if (!$ficha) {
                            continue;
                        }

                        $nombreKit = $nombreMaterial($materialKit) ?: ('Material #' . $materialKit->id);
                        $porTalla = $unidadesOp[OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL][(int) $materialKit->id]
                            ?? ['' => 1.0];

                        foreach ($ficha->materiales as $filaMaterial) {
                            foreach (array_keys($this->concretos->repartir(
                                $concretos,
                                OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL,
                                (int) $materialKit->id,
                                (int) $filaMaterial->material_componente_id,
                                $porTalla
                            )) as $materialId) {
                                $productosPorMaterial[$materialId][$materialKit->id] = $nombreKit;
                            }
                        }
                    }

                    $op->distribuciones_detalle = $op->distribucionesPorTallas->map(function ($d) use ($nombreProducto, $nombresProductos, $nombreMaterial, $nombresMaterialesObjetivo) {
                        return [
                            'id'                   => $d->id,
                            'talla'                => $d->talla,
                            'cantidad_planificada' => $d->cantidad_planificada,
                            'producto_id'          => $d->producto_id,
                            'producto_nombre'      => $nombreProducto($d->producto)
                                ?? $nombresProductos[$d->producto_id]
                                ?? null,
                            'material_id'          => $d->material_id,
                            'material_nombre'      => $nombreMaterial($d->material)
                                ?? $nombresMaterialesObjetivo[$d->material_id]
                                ?? null,
                        ];
                    })->values()->all();

                    $esConsumidorVigente = in_array(
                        $op->estadoOp?->nombre,
                        CompromisoMaterialService::ESTADOS_CONSUMIDOR,
                        true
                    );

                    $op->materiales_detalle = $op->kitProcesos->map(function ($kit) use ($productosPorMaterial, $proyeccion, $op, $esConsumidorVigente) {
                        $requerida = (float) ($kit->cantidad_requerida ?? 0);
                        $disponible = (float) ($kit->material?->existencia_actual ?? 0);
                        $nombre = trim(
                            ($kit->material?->codigo_material ? $kit->material->codigo_material . ' — ' : '')
                            . ($kit->material?->nombre_base ?? '')
                        );

                        $materialProy = $proyeccion[(int) $kit->material_id] ?? null;
                        $consumidorProy = null;
                        foreach ($materialProy['consumidores'] ?? [] as $detalleConsumidor) {
                            if ((int) $detalleConsumidor['op_id'] === (int) $op->id) {
                                $consumidorProy = $detalleConsumidor;
                                break;
                            }
                        }

                        $faltante = round(max(0, $requerida - $disponible), 4);
                        $proyectado = $consumidorProy
                            ? (float) $consumidorProy['disponible_proyectado']
                            : max(
                                0,
                                (float) ($materialProy['fisico'] ?? $disponible)
                                    + (float) ($materialProy['pendiente'] ?? 0)
                                    - (float) ($materialProy['comprometido'] ?? 0)
                            );

                        return [
                            'material_id' => $kit->material_id,
                            'nombre'      => $nombre !== '' ? $nombre : ('Material #' . $kit->material_id),
                            'unidad'      => $kit->unidad ?: ($kit->material?->unidad_inventario ?: 'u'),
                            'requerida'   => round($requerida, 4),
                            'disponible'  => round($disponible, 4),
                            'faltante'    => $faltante,
                            'fisico'      => round((float) ($materialProy['fisico'] ?? $disponible), 4),
                            'pendiente'   => round((float) ($materialProy['pendiente'] ?? 0), 4),
                            'comprometido' => round((float) ($consumidorProy['comprometido'] ?? 0), 4),
                            'comprometido_otras' => round((float) ($consumidorProy['comprometido_otras'] ?? 0), 4),
                            'disponible_proyectado' => round($proyectado, 4),
                            'faltante_proyectado' => $esConsumidorVigente
                                ? round(max(0, $requerida - $proyectado), 4)
                                : 0.0,
                            'origenes'    => $consumidorProy['compromisos'] ?? [],
                            'proveedor_id' => $kit->proveedor_id,
                            'productos'   => array_values($productosPorMaterial[$kit->material_id] ?? []),
                        ];
                    })->values()->all();

                    $op->materiales_faltantes = collect($op->materiales_detalle)
                        ->filter(fn ($fila) => $fila['faltante'] > 0)
                        ->values()->all();

                    $op->materiales_faltantes_proyectados = collect($op->materiales_detalle)
                        ->filter(fn ($fila) => $fila['faltante_proyectado'] > 0)
                        ->values()->all();

                    $op->costo_fichas = $op->costoFichasTecnicas();
                    $op->costo_proceso = round((float) ($op->costo_proceso ?? 0), 2);
                    $op->costo_total = round($op->costo_fichas + $op->costo_proceso, 2);

                    $nombresMateriales = $op->materiales_detalle;
                    $nombrePorMaterial = collect($nombresMateriales)
                        ->mapWithKeys(fn ($fila) => [$fila['material_id'] => $fila['nombre']]);

                    $op->costos_detalle = $op->costosMateriales
                        ->sortBy('material_id')
                        ->map(function ($fila) use ($nombrePorMaterial) {
                            return [
                                'material_id' => $fila->material_id,
                                'nombre' => $nombrePorMaterial[$fila->material_id]
                                    ?? trim(($fila->material?->codigo_material ? $fila->material->codigo_material . ' — ' : '') . $fila->material?->nombre_base)
                                    ?: ('Material #' . $fila->material_id),
                                'metodo_costo' => (int) $fila->metodo_costo,
                                'precio_unitario' => (float) $fila->precio_unitario,
                                'cantidad' => (float) $fila->cantidad,
                                'costo_total' => (float) $fila->costo_total,
                            ];
                        })->values()->all();

                    $op->costos_cambios_detalle = $op->costosCambios
                        ->sortByDesc('id')
                        ->map(function ($cambio) use ($nombrePorMaterial) {
                            return [
                                'id' => $cambio->id,
                                'material_id' => $cambio->material_id,
                                'nombre' => $nombrePorMaterial[$cambio->material_id]
                                    ?? trim(($cambio->material?->codigo_material ? $cambio->material->codigo_material . ' — ' : '') . $cambio->material?->nombre_base)
                                    ?: ('Material #' . $cambio->material_id),
                                'metodo_costo' => (int) $cambio->metodo_costo,
                                'precio_anterior' => $cambio->precio_anterior !== null ? (float) $cambio->precio_anterior : null,
                                'precio_nuevo' => (float) $cambio->precio_nuevo,
                                'usuario' => $cambio->usuario?->name,
                                'fecha' => $cambio->created_at ? substr((string) $cambio->created_at, 0, 16) : null,
                            ];
                        })->values()->all();

                    $op->costo_unitario_productos = $this->costosRecepcion->unitarios($op);
                    $op->costo_unitario_materiales = $this->costosRecepcion->unitariosMateriales($op);

                    $op->recepciones_detalle = $op->recepcionesCalidad->map(fn ($r) => [
                        'id'                      => $r->id,
                        'producto_id'             => $r->producto_referencia_id,
                        'producto_nombre'         => $nombresProductos[$r->producto_referencia_id]
                            ?? ((int) $r->producto_referencia_id === (int) $producto?->id ? $nombreProducto($producto) : null),
                        'material_id'             => $r->material_referencia_id,
                        'material_nombre'         => $nombreMaterial($r->materialReferencia)
                            ?? $nombresMaterialesObjetivo[$r->material_referencia_id]
                            ?? null,
                        'talla'                   => $r->talla,
                        'cantidad_esperada'       => $r->cantidad_esperada,
                        'cantidad_recibida'       => $r->cantidad_recibida,
                        'cantidad_aprobada'       => $r->cantidad_aprobada,
                        'cantidad_en_reparacion'  => $r->cantidad_en_reparacion,
                        'cantidad_no_recuperable' => $r->cantidad_no_recuperable,
                        'fecha_recepcion'         => $r->fecha_recepcion
                            ? substr((string) $r->fecha_recepcion, 0, 10)
                            : null,
                    ])->values()->all();

                    $op->compromisos_detalle = $op->compromisosReparacion
                        ->reject(fn ($c) => $c->atendido)
                        ->map(fn ($c) => [
                            'id'                     => $c->id,
                            'producto_id'            => $c->producto_referencia_id,
                            'producto_nombre'        => $nombresProductos[$c->producto_referencia_id]
                                ?? ((int) $c->producto_referencia_id === (int) $producto?->id ? $nombreProducto($producto) : null),
                            'material_id'            => $c->material_referencia_id,
                            'material_nombre'        => $nombreMaterial($c->materialReferencia)
                                ?? $nombresMaterialesObjetivo[$c->material_referencia_id]
                                ?? null,
                            'talla'                  => $c->talla,
                            'cantidad_en_reparacion' => $c->cantidad_en_reparacion,
                            'fecha_compromiso'       => $c->fecha_compromiso?->toDateString(),
                        ])->values()->all();

                    $cierre = $op->cierres->sortByDesc('id')->first();
                    $op->cierre_detalle = $cierre ? [
                        'id'                  => $cierre->id,
                        'perdidas_mermas'     => $cierre->perdidas_mermas !== null ? (float) $cierre->perdidas_mermas : null,
                        'costo_real_final'    => $cierre->costo_real_final !== null ? (float) $cierre->costo_real_final : null,
                        'completado'          => (bool) $cierre->completado,
                    ] : null;

                    $op->taller_nombre = $op->taller?->nombre ?? ($op->taller_id ? '#' . $op->taller_id : '');
                    $op->empresa_externa_nombre = $op->empresaExterna?->nombre ?? ($op->empresa_externa_id ? '#' . $op->empresa_externa_id : '');
                    $op->estado_nombre = $op->estadoOp?->nombre ?? ($op->estado_op_id ? '#' . $op->estado_op_id : '');
                    $op->cola_posicion = $posiciones[(int) $op->id] ?? null;
                    $op->responsable_nombre = $op->responsable?->name ?? ($op->user_id ? '#' . $op->user_id : '');
                    return $op;
                })
                ->values();
        });
    }

    /**
     * Versión del cache del listado: al incrementarse, todas las claves
     * anteriores dejan de usarse y se reconstruyen con datos frescos.
     */
    private function versionCache(): int {
        Cache::add('op_index_version', 1, now()->addDays(7));
        return (int) Cache::get('op_index_version', 1);
    }

    /**
     * Invalida el listado y los selects tras una escritura (create/update/delete).
     * Los cambios de estado descuentan inventario, así que el listado de
     * materiales y el de productos también deben refrescarse: la tabla de
     * productos muestra la cantidad recibida por talla.
     */
    private function invalidarCache(): void {
        Cache::increment('op_index_version');
        Cache::increment('material_index_version');
        Cache::forget('op_selects');
        $this->productosCache->invalidar();
    }

    /**
     * El campo `externa` (boolean) se mantiene sincronizado con `tipo`:
     * 'externa' => true y taller_id libre; 'taller' => false y sin empresa.
     * Si el request no envía tipo, los datos se dejan intactos.
     */
    private function normalizarTipo(array $data): array {
        if (!array_key_exists('tipo', $data) || !in_array($data['tipo'], ['taller', 'externa'], true)) {
            return $data;
        }

        $data['externa'] = $data['tipo'] === 'externa';
        if ($data['tipo'] === 'externa') {
            $data['taller_id'] = null;
            $data['empresa_externa_id'] = is_numeric($data['empresa_externa_id'] ?? null) ? (int) $data['empresa_externa_id'] : null;
        } else {
            $data['empresa_externa_id'] = null;
        }

        return $data;
    }

    public function obtenerSelects(): array {
        $usuarios = User::where('name', '!=', 'Superadmin')
            ->where('name', '!=', 'superadmin')
            ->whereDoesntHave('roles', function ($query) {
                $query->where('name', 'superadmin');
            })
            ->get(['id', 'name'])
            ->map(function ($user) {
                return [
                    'id'    => $user->id,
                    'value' => $user->id,
                    'name'  => $user->name,
                    'label' => $user->name,
                    'title' => $user->name,
                ];
            });

        $estadoOperaciones = EstadoOperacion::all(['id', 'nombre', 'puede_pasar_a', 'regla_clave'])
            ->map(function ($estado) {
                return [
                    'id'    => $estado->id,
                    'value' => $estado->id,
                    'name'  => $estado->nombre,
                    'label' => $estado->nombre,
                    'title' => $estado->nombre,
                    'permitidos' => $estado->idsPuedePasarA(),
                    'regla_clave' => $estado->regla_clave,
                ];
            });

        // Precio que tendrá cada material en la OP según el parámetro
        // costos_promedio, para que la vista previa coincida con lo guardado.
        $metodoCostos = $this->costosMateriales->metodo();
        $preciosPorMaterial = Material::query()
            ->with('lastPrice')
            ->withAvg('prices', 'precio')
            ->get()
            ->mapWithKeys(fn ($material) => [
                $material->id => $this->costosMateriales->precioUnitario($material, $metodoCostos),
            ]);

        $productos = Producto::with(['fichaTecnica.materiales.material', 'distribucionesPorTallas', 'procesos'])->get(['id', 'Titulo_Shopify', 'Codigo_interno', 'Opciones'])
            ->map(function ($producto) use ($preciosPorMaterial, $metodoCostos) {
                $nombre = $producto->Titulo_Shopify ?: ($producto->Codigo_interno ?: 'Producto #' . $producto->id);
                $ficha = $producto->fichaTecnica->first();
                return [
                    'id'    => $producto->id,
                    'value' => $producto->id,
                    'name'  => $nombre,
                    'label' => $nombre,
                    'title' => $nombre,
                    'Opciones' => $producto->Opciones,
                    'distribuciones_por_tallas' => $producto->distribucionesPorTallas->map(fn ($d) => [
                        'id' => $d->id,
                        'grupo' => $d->grupo,
                        'talla' => $d->talla,
                        'cantidad_planificada' => $d->cantidad_planificada,
                    ])->values()->all(),
                    'ficha' => $ficha ? ['nombre' => $ficha->nombre] : null,
                    // Procesos del producto: el costo de proceso de la OP se
                    // deriva de su suma por cada unidad planificada.
                    'procesos' => $producto->procesos
                        ->sortBy('id')
                        ->map(fn ($p) => [
                            'nombre'        => $p->nombre,
                            'coste_proceso' => (float) $p->pivot->coste_proceso,
                        ])->values()->all(),
                    'costo_proceso_total' => round($producto->procesos->sum(fn ($p) => (float) $p->pivot->coste_proceso), 2),
                    'ficha_materiales' => $ficha?->materiales->map(fn ($fila) => [
                        'material_id'       => $fila->material_componente_id,
                        'nombre'            => trim(($fila->material?->codigo_material ? $fila->material->codigo_material . ' — ' : '') . $fila->material?->nombre_base),
                        'consumo_estandar'  => (float) $fila->consumo_estandar,
                        'unidad_medida'     => $fila->unidad_medida,
                        'costo_asociado_teorico' => (float) $fila->costo_asociado_teorico,
                        // Precio usado por el parámetro costos_promedio.
                        'precio_unitario'   => (float) ($preciosPorMaterial[$fila->material_componente_id] ?? 0),
                        'metodo_costos'     => $metodoCostos,
                        'existencia_actual' => (float) ($fila->material?->existencia_actual ?? 0),
                        // La línea genérica no se gasta tal cual: la OP consume el
                        // hijo de cada talla pedida en su distribución.
                        'generico'          => (bool) ($fila->material?->generico ?? false),
                        'familia'           => MaterialConcretoOpService::familiaDe($fila->material),
                    ])->values()->all() ?? [],
                ];
            });

        $materialesProcesados = Material::with(['fichaTecnica.materiales.material', 'lastPrice'])
            ->where('material_procesado', true)
            ->orderBy('nombre_base')
            ->get(['id', 'codigo_material', 'nombre_base', 'unidad_inventario', 'generico', 'talla_tamano']);

        // La receta de un hijo es la de su base: la OP la muestra heredada, porque
        // es lo que va a gastar al producir esa talla.
        $fichasProcesados = Material::fichasAplicables($materialesProcesados);

        $materialesProcesados = $materialesProcesados->map(function ($material) use ($preciosPorMaterial, $metodoCostos, $fichasProcesados) {
            $nombre = trim(($material->codigo_material ? $material->codigo_material . ' — ' : '') . $material->nombre_base)
                ?: ('Material #' . $material->id);
            $ficha = $fichasProcesados[(int) $material->id] ?? null;

            return [
                'id'    => $material->id,
                'value' => $material->id,
                'name'  => $nombre,
                'label' => $nombre,
                'title' => $nombre,
                'unidad_inventario' => $material->unidad_inventario,
                'es_material' => true,
                // Un hijo ya trae su talla en el material: la OP no necesita
                // distribución, y el gasto de la receta genérica cae en esa talla.
                'talla' => $this->concretos->tallaDelObjetivo($material),
                'ficha' => $ficha ? ['nombre' => $ficha->nombre] : null,
                'ficha_materiales' => $ficha?->materiales->map(fn ($fila) => [
                    'material_id'       => $fila->material_componente_id,
                    'nombre'            => trim(($fila->material?->codigo_material ? $fila->material->codigo_material . ' — ' : '') . $fila->material?->nombre_base),
                    'consumo_estandar'  => (float) $fila->consumo_estandar,
                    'unidad_medida'     => $fila->unidad_medida,
                    'costo_asociado_teorico' => (float) $fila->costo_asociado_teorico,
                    'precio_unitario'   => (float) ($preciosPorMaterial[$fila->material_componente_id] ?? 0),
                    'metodo_costos'     => $metodoCostos,
                    'existencia_actual' => (float) ($fila->material?->existencia_actual ?? 0),
                    // También en la receta del material procesado: la línea
                    // genérica se reparte entre los hijos de cada talla.
                    'generico'          => (bool) ($fila->material?->generico ?? false),
                    'familia'           => MaterialConcretoOpService::familiaDe($fila->material),
                ])->values()->all() ?? [],
            ];
        })->values()->all();

        // Hijos de las familias (el código del genérico) declaradas en las fichas:
        // la OP gasta el hijo de cada talla pedida (COM-CAP-055-34 para la talla
        // 34), así que el formulario necesita la talla de cada uno para derivarlo.
        $materialesComponente = $productos
            ->flatMap(fn ($producto) => collect($producto['ficha_materiales'])->pluck('material_id'))
            ->merge(collect($materialesProcesados)->flatMap(
                fn ($material) => collect($material['ficha_materiales'])->pluck('material_id')
            ))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $genericosComponente = Material::query()
            ->whereIn('id', $materialesComponente)
            ->where('generico', true)
            ->get(['id', 'codigo_material'])
            ->mapWithKeys(fn (Material $material) => [
                (int) $material->id => MaterialConcretoOpService::familiaDe($material),
            ]);

        $familiasNecesarias = $genericosComponente
            ->filter(fn (string $familia) => $familia !== '' && $familia !== '-')
            ->unique()
            ->values()
            ->all();

        $opcionesFamilias = $this->concretos
            ->concretosDeFamilias($familiasNecesarias)
            ->map(function ($grupo, string $familia) use ($preciosPorMaterial, $metodoCostos) {
                return $grupo->map(function (Material $material) use ($familia, $preciosPorMaterial, $metodoCostos) {
                    $nombre = $this->concretos->nombreConcreto($material);

                    return [
                        'id'                => (int) $material->id,
                        'value'             => (int) $material->id,
                        'name'              => $nombre,
                        'label'             => $nombre,
                        'title'             => $nombre,
                        'codigo_material'   => $material->codigo_material,
                        'nombre_base'       => $material->nombre_base,
                        'familia'           => $familia,
                        'talla'             => MaterialConcretoOpService::tallaDe($material),
                        'unidad_inventario' => $material->unidad_inventario ?: 'u',
                        'existencia_actual' => (float) ($material->existencia_actual ?? 0),
                        'precio_unitario'   => (float) ($preciosPorMaterial[$material->id] ?? 0),
                        'metodo_costos'     => $metodoCostos,
                    ];
                })->values()->all();
            })
            ->all();

        $idsFamilias = collect($opcionesFamilias)
            ->flatten(1)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Proyección de los componentes de las fichas: la vista previa de la
        // OP debe comparar contra físico + producción pendiente − compromisos.
        // Se incluyen los concretos de las familias porque la vista previa se
        // calcula con el material que al final se escoge.
        $materialesProyectados = array_values(array_unique(array_merge(
            $materialesComponente,
            $idsFamilias
        )));

        $proyeccionFichas = $this->compromisos->proyeccionPorMaterial($materialesProyectados);

        $enriquecerFicha = function (array $filas) use ($proyeccionFichas): array {
            return array_map(function (array $fila) use ($proyeccionFichas) {
                $proyeccion = $proyeccionFichas[(int) ($fila['material_id'] ?? 0)] ?? null;
                $fisico = (float) ($proyeccion['fisico'] ?? ($fila['existencia_actual'] ?? 0));

                return $fila + [
                    'fisico'       => round($fisico, 4),
                    'pendiente'    => round((float) ($proyeccion['pendiente'] ?? 0), 4),
                    'comprometido' => round((float) ($proyeccion['comprometido'] ?? 0), 4),
                    'proyectado'   => round((float) ($proyeccion['proyectado'] ?? $fisico), 4),
                    'productores'  => $proyeccion['productores'] ?? [],
                    'consumidores' => $proyeccion['consumidores'] ?? [],
                ];
            }, $filas);
        };

        $enriquecerConcreto = function (array $fila) use ($proyeccionFichas): array {
            $proyeccion = $proyeccionFichas[(int) $fila['id']] ?? null;

            return $fila + [
                'fisico'       => round((float) ($proyeccion['fisico'] ?? $fila['existencia_actual']), 4),
                'pendiente'    => round((float) ($proyeccion['pendiente'] ?? 0), 4),
                'comprometido' => round((float) ($proyeccion['comprometido'] ?? 0), 4),
                'proyectado'   => round((float) ($proyeccion['proyectado'] ?? $fila['existencia_actual']), 4),
                'productores'  => $proyeccion['productores'] ?? [],
                'consumidores' => $proyeccion['consumidores'] ?? [],
            ];
        };

        $productos = $productos->map(function ($producto) use ($enriquecerFicha) {
            $producto['ficha_materiales'] = $enriquecerFicha($producto['ficha_materiales']);

            return $producto;
        });

        $materialesProcesados = collect($materialesProcesados)
            ->map(function ($material) use ($enriquecerFicha) {
                $material['ficha_materiales'] = $enriquecerFicha($material['ficha_materiales']);

                return $material;
            })
            ->values()
            ->all();

        // Cada familia lleva sus hijos ya proyectados, para que la OP muestre la
        // existencia y el faltante del material que se gasta en cada talla.
        $opcionesFamilias = array_map(
            fn (array $opciones) => array_map($enriquecerConcreto, $opciones),
            $opcionesFamilias
        );

        $siguienteNumeroOp = (int) str_replace('OP-', '', OrdenProduccion::siguienteNumeroOp());

        $estadosMateriales = EstadoOpMaterial::all(['id', 'nombre'])
            ->map(function ($estado) {
                return [
                    'id'    => $estado->id,
                    'value' => $estado->id,
                    'name'  => $estado->nombre,
                    'label' => $estado->nombre,
                    'title' => $estado->nombre,
                ];
            });

        $talleres = Tercero::where('tipo', 'Taller')
            ->get(['id', 'nombre', 'nombre_comercial'])
            ->map(function ($taller) {
                // Los desplegables muestran el nombre comercial del taller.
                $nombre = $taller->nombre_comercial ?: $taller->nombre;
                return [
                    'id'    => $taller->id,
                    'value' => $taller->id,
                    'name'  => $nombre,
                    'label' => $nombre,
                    'title' => $nombre,
                ];
            });

        $empresasExternas = Tercero::where('tipo', 'Empresa externa')
            ->get(['id', 'nombre', 'nombre_comercial'])
            ->map(function ($empresa) {
                $nombre = $empresa->nombre_comercial ?: $empresa->nombre;
                return [
                    'id'    => $empresa->id,
                    'value' => $empresa->id,
                    'name'  => $nombre,
                    'label' => $nombre,
                    'title' => $nombre,
                ];
            });

        $gruposTallas = GrupoTalla::whereNotNull('valor')
            ->orderBy('valor')
            ->orderBy('id')
            ->get(['id', 'nombre', 'valor'])
            ->groupBy('valor')
            ->map(function ($filas, $valor) {
                $nombres = $filas->pluck('nombre')->filter()->implode(', ');
                $etiqueta = 'Grupo ' . $valor . ($nombres ? ' (' . $nombres . ')' : '');
                return [
                    'id'     => (int) $valor,
                    'value'  => (int) $valor,
                    'name'   => $etiqueta,
                    'label'  => $etiqueta,
                    'title'  => $etiqueta,
                    'tallas' => $filas->map(fn ($fila) => [
                        'id'                   => $fila->id,
                        'talla'                => $fila->nombre,
                        'cantidad_planificada' => null,
                    ])->values()->all(),
                ];
            })->values()->all();

        return [
            // 'responsable_id'         => $usuarios,
            // 'responsable'            => $usuarios,
            // 'estado_op_id'           => $estadoOperaciones,
            // 'estado_op'              => $estadoOperaciones,
            // 'producto_referencia_id' => $productos,
            // 'producto_referencia'    => $productos,
            // 'producto'               => $productos,
            // 'taller'                 => $talleres,
            // 'siguiente_numero_op'    => $siguienteNumeroOp,
            'responsable_id'         => $usuarios,
            'user_id'                => $usuarios,
            'estado_op_id'           => $estadoOperaciones,
            'producto_referencia_id' => $productos,
            'producto_id'            => $productos,
            'materiales_procesados'  => $materialesProcesados,
            // Hijos de cada familia genérica con su talla: la OP gasta el hijo de
            // la talla que pidió en su distribución.
            'materiales_familias'    => $opcionesFamilias,
            'taller_id'              => $talleres,
            'tipo'                   => [
                ['id' => 'taller', 'value' => 'taller', 'name' => 'Taller', 'label' => 'Taller', 'title' => 'Taller'],
                ['id' => 'externa', 'value' => 'externa', 'name' => 'Externa', 'label' => 'Externa', 'title' => 'Externa'],
            ],
            'empresa_externa_id'     => $empresasExternas,
            'grupos_tallas'          => $gruposTallas,
            'estado_op_material_id'  => $estadosMateriales,
            'siguiente_numero_op'    => $siguienteNumeroOp,
        ];
    }

	public function losSelect(string $modelClass, string $label, string $displayField = 'nombre'): array {
		if (!class_exists($modelClass)) {
			return [];
		}
		
		$modelCollection = call_user_func([$modelClass, 'all']);
		
		if (!$modelCollection instanceof Collection) {
			return [];
		}
		
		return [
			$label => Myhelp::NEW_turnInSelectID($modelCollection, $label.' ', $displayField),
		];
	}

    public function Filtros($request): Builder {
        $OrdenProduccions = OrdenProduccion::query()->with(['productoReferencia', 'taller', 'empresaExterna', 'estadoOp', 'responsable', 'distribucionesPorTallas', 'productos']);
        if ($request->has('search')) {
            $OrdenProduccions = $OrdenProduccions->where(function ($query) use ($request) {
                $query->where('numero_op', 'LIKE', "%" . $request->search . "%");
            });
        }

        if ($request->has(['field', 'order'])) {
            $OrdenProduccions = $OrdenProduccions->orderBy($request->field, $request->order);
        } else {
            $OrdenProduccions = $OrdenProduccions->orderBy('updated_at', 'DESC');
        }
        return $OrdenProduccions;
    }

//    public function Dependencias()
//    {
//        $no_nadasSelect = No_nada::all('id','nombre as name')->toArray();
//        array_unshift($no_nadasSelect,["name"=>"Seleccione un no_nada",'id'=>0]);

//        $ejemploSelec = CentroCosto::all('id', 'nombre as name')->toArray();
//        array_unshift($ejemploSelec, ["name" => "Seleccione un ejemploSelec", 'id' => 0]);
//        return [$no_nadasSelect];
//        return [$no_nadasSelect,$ejemploSelec];
//    }

    //</editor-fold>

    public function PerPageAndPaginate($request, $OrdenProduccions) {
        $perPage = $request->has('perPage') ? $request->perPage : 10;
        $page = request('page', 1); // Current page number
        $paginated = new LengthAwarePaginator(
            $OrdenProduccions->forPage($page, $perPage),
            $OrdenProduccions->count(),
            $perPage,
            $page,
            ['path' => request()->url()]
        );
        return $paginated;
    }

    /**
     * Materiales seleccionados y su cantidad (una unidad si el formulario no
     * la envía). El pivote es la fuente para costos, kit y recepción.
     *
     * @return array<int, array{cantidad: int}>
     */
    private function materialesPivotDesdeRequest(Request $request): array
    {
        return collect((array) $request->input('materiales', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->mapWithKeys(fn ($id) => [
                $id => ['cantidad' => max(1, (int) $request->input('materiales_cantidad.' . $id, 1))],
            ])
            ->all();
    }

    /**
     * Unidades por talla que pide el formulario, en la forma en que las lee
     * MaterialConcretoOpService: [tipo de objetivo][objetivo][talla] = unidades.
     *
     * La distribución por tallas es la fuente; un producto sin filas de talla
     * (plantillas viejas o peticiones que solo mandan su cantidad) queda bajo la
     * talla vacía. Un material procesado hijo de una base no necesita filas: trae
     * su talla en el propio material, y esa es la que reparte el consumo de las
     * líneas base de la ficha de su familia.
     *
     * @param  list<int>  $productoIds
     * @param  array<int, array{cantidad: int}>  $materialesPivot
     * @return array<string, array<int, array<string, float>>>
     */
    private function unidadesPorTallaDesdeRequest(Request $request, array $productoIds, array $materialesPivot): array
    {
        $tipoProducto = OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO;
        $tipoMaterial = OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL;

        $unidades = [];
        $sinObjetivo = [];
        $tallasObjetivo = $this->concretos->tallasDeObjetivos(array_map('intval', array_keys($materialesPivot)));

        foreach ((array) $request->input('distribucion_tallas', []) as $fila) {
            if (!is_array($fila)) {
                continue;
            }

            $cantidad = (float) ($fila['cantidad_planificada'] ?? 0);
            if ($cantidad <= 0) {
                continue;
            }

            $talla = MaterialConcretoOpService::normalizarTalla($fila['talla'] ?? '');
            $materialId = (int) ($fila['material_id'] ?? 0);

            if ($materialId > 0) {
                $unidades[$tipoMaterial][$materialId][$talla]
                    = ($unidades[$tipoMaterial][$materialId][$talla] ?? 0) + $cantidad;

                continue;
            }

            $productoId = (int) ($fila['producto_id'] ?? 0);

            if ($productoId > 0) {
                $unidades[$tipoProducto][$productoId][$talla]
                    = ($unidades[$tipoProducto][$productoId][$talla] ?? 0) + $cantidad;
            } else {
                $sinObjetivo[$talla] = ($sinObjetivo[$talla] ?? 0) + $cantidad;
            }
        }

        // Las tallas que el formulario no atribuye a ningún producto son de la OP:
        // van al producto de referencia o al único producto elegido.
        $destino = (int) $request->input('producto_referencia_id');
        if ($destino <= 0 && count($productoIds) === 1) {
            $destino = (int) $productoIds[0];
        }

        foreach ($sinObjetivo as $talla => $cantidad) {
            if ($destino > 0) {
                $unidades[$tipoProducto][$destino][$talla]
                    = ($unidades[$tipoProducto][$destino][$talla] ?? 0) + $cantidad;
            }
        }

        $cantidadesPlanas = array_map('floatval', (array) $request->input('productos_cantidad', []));

        foreach ($productoIds as $productoId) {
            if (isset($unidades[$tipoProducto][(int) $productoId])) {
                continue;
            }

            $cantidad = (float) ($cantidadesPlanas[$productoId] ?? 0);
            if ($cantidad > 0) {
                $unidades[$tipoProducto][(int) $productoId] = ['' => $cantidad];
            }
        }

        foreach ($materialesPivot as $materialId => $fila) {
            $cantidad = (float) ($fila['cantidad'] ?? 0);
            if ($cantidad <= 0) {
                continue;
            }

            $talla = $tallasObjetivo[(int) $materialId] ?? '';
            $unidades[$tipoMaterial][(int) $materialId] = [$talla => $cantidad];
        }

        return $unidades;
    }

    public function store(StoreOrdenProduccionRequest $request): RedirectResponse {
        $permissions = Myhelp::EscribirEnLog($this, ' Begin STORE:OrdenProduccions');

        $materialesPivot = $this->materialesPivotDesdeRequest($request);
        $esModoMaterial = !empty($materialesPivot);
        $productosOp = $esModoMaterial ? [] : array_map('intval', (array) $request->input('productos', []));
        $unidadesPorTalla = $this->unidadesPorTallaDesdeRequest($request, $productosOp, $materialesPivot);

        // Cada talla pedida necesita su propio material hijo, y ninguno de los
        // materiales que se van a gastar puede quedar sin precio: se comprueba
        // antes de crear la OP.
        $concretos = $this->concretos->validar(
            $productosOp,
            array_keys($materialesPivot),
            $unidadesPorTalla,
            true
        );

        DB::beginTransaction();

        // El costo de proceso no se digita: se deriva de los procesos de los
        // productos al recalcular los costos de la OP.
        $data = $request->only(['cantidad_planificada', 'fecha_prevista_envio_taller', 'taller_id', 'tipo', 'empresa_externa_id', 'id_shopify_producto', 'observaciones', 'estado_op_material_id', 'externa']);
        $data['user_id'] = $request->user()?->id;
        $data['producto_referencia_id'] = $request->filled('producto_referencia_id') ? $request->input('producto_referencia_id') : null;
        if ($esModoMaterial) {
            // La cantidad planificada de una OP de materiales es la suma de las
            // unidades de sus materiales procesados.
            $data['cantidad_planificada'] = array_sum(array_map(
                fn ($fila) => (int) $fila['cantidad'],
                $materialesPivot
            ));
            $data['producto_referencia_id'] = null;
        }
        $data['fecha_prevista_envio_taller'] = ($data['fecha_prevista_envio_taller'] ?? '') === '' ? null : $data['fecha_prevista_envio_taller'];
        $data['estado_op_material_id'] = ($data['estado_op_material_id'] ?? '') === '' ? null : $data['estado_op_material_id'];
        $data = $this->normalizarTipo($data);

        // «Guardar» registra la orden ya en la cola de «Esperando materiales», así
        // que su turno (esperando_materiales_desde) se fija en el mismo instante.
        $data['estado_op_id'] = EstadoOperacion::where('nombre', ColaMaterialesOpService::ESTADO_ESPERA)->value('id');
        $data['esperando_materiales_desde'] = now();

        // El número de OP se calcula siempre en el servidor a partir del mayor
        // registrado (+1) para impedir que dos OP compartan el mismo código.
        $data['numero_op'] = OrdenProduccion::siguienteNumeroOp();

        $OrdenProduccion = new OrdenProduccion();
        $OrdenProduccion->forceFill($data);
        $OrdenProduccion->save();

        $grupoTallas = $request->input('grupo_tallas');
        // Las tallas pueden venir de la plantilla del producto (con id) o ser
        // nuevas. En ambos casos se guarda la cantidad planificada que digitó
        // el usuario, para que la OP y su kit no queden en cero.
        if (!$esModoMaterial) {
            $this->sincronizarTallas(
                $OrdenProduccion,
                $request->input('distribucion_tallas', []),
                true,
                $grupoTallas
            );
        }

        $OrdenProduccion->productos()->sync($productosOp);
        $OrdenProduccion->materiales()->sync($materialesPivot);

        $this->concretos->guardar((int) $OrdenProduccion->id, $concretos);

        if ($esModoMaterial) {
            $this->sincronizarDistribucionMateriales($OrdenProduccion, $materialesPivot);
        }

        // Aviso de materiales insuficientes según la ficha técnica de cada
        // producto o material procesado.
        $faltantes = $this->faltantesDeMateriales(
            $productosOp,
            (int) ($data['cantidad_planificada'] ?? 0),
            $unidadesPorTalla,
            array_keys($materialesPivot),
            $concretos
        );
        $avisoFaltantes = null;
        if (!empty($faltantes)) {
            $detalle = collect($faltantes)
                ->map(fn ($f) => $f['nombre'] . ': faltan ' . round($f['faltante'], 2) . ' (necesita ' . round($f['necesita'], 2) . ', hay ' . round($f['hay'], 2) . ')')
                ->implode(' | ');
            $avisoFaltantes = ($data['numero_op'] ?? ('OP #' . $OrdenProduccion->id))
                . ': material insuficiente — ' . $detalle;

            // El creador debe enterarse de inmediato aunque haya asignado la OP
            // a otro responsable; el responsable también recibe el aviso.
            $notificaciones = app(\Alejo\Notificaciones\NotificacionesManager::class);
            $destinatarios = array_values(array_unique(array_filter([
                $request->user()?->id,
                $data['user_id'] ?? null,
            ])));

            if (empty($destinatarios)) {
                $notificaciones->crear($avisoFaltantes, 'alta');
            } else {
                foreach ($destinatarios as $destinatario) {
                    $notificaciones->crear($avisoFaltantes, 'alta', (int) $destinatario);
                }
            }
        }

        // El kit de procesos se genera automáticamente con la OP;
        // estado_requerido queda vacío hasta que el usuario lo digite.
        $this->sincronizarKitProceso(
            $OrdenProduccion,
            $productosOp,
            (int) ($data['cantidad_planificada'] ?? 0),
            $unidadesPorTalla,
            array_keys($materialesPivot),
            $concretos
        );

        $this->guardarCostosMateriales($OrdenProduccion);

        $this->compromisos->sincronizar($OrdenProduccion);

        // El botón verde de «Lista para taller» del formulario: rige la misma
        // regla que cambiarEstado, así que la orden solo sale de la cola si su
        // kit ya se cubre con la existencia actual de cada material concreto.
        $salto = $request->boolean('pasar_a_lista') ? $this->saltarALista($OrdenProduccion) : null;

        DB::commit();
        $this->invalidarCache();
        $identificador = $OrdenProduccion->numero_op ?? $OrdenProduccion->id;
        Myhelp::EscribirEnLog($this, 'STORE:OrdenProduccions EXITOSO', 'OrdenProduccion id:' . $OrdenProduccion->id . ' | ' . $identificador, false);
        $respuesta = back()->with('success', __('app.label.created_successfully', ['name' => $identificador])
            . ($salto && $salto['estado']
                ? ' y quedó en «Lista para taller».'
                : ' y quedó en la cola de «Esperando materiales».'));

        // Además de la campana, el aviso se muestra de inmediato al terminar
        // de crear la OP: si hay faltantes y solo se guarda la notificación,
        // el usuario no lo nota hasta que abre la campana.
        $advertencia = $avisoFaltantes
            ? 'Material insuficiente en ' . $identificador . ': ' . collect($faltantes)
                ->map(fn ($f) => $f['nombre'] . ' (faltan ' . round($f['faltante'], 2) . ')')
                ->implode(' · ') . '. Revisa el resumen de materiales faltantes.'
            : '';

        if ($salto && !$salto['estado']) {
            $advertencia .= ($advertencia !== '' ? ' — ' : '')
                . 'No se pasó a «Lista para taller»: la orden sigue en la cola de «Esperando materiales» hasta completar el kit — '
                . collect($salto['faltantes'])->map(fn ($f) => $f['nombre'] . ' (faltan ' . round($f['faltante'], 2) . ' ' . $f['unidad'] . ')')->implode(' · ')
                . '.';
        }

        if ($advertencia !== '') {
            $respuesta->with('warning', $advertencia);
        }

        return $respuesta;
    }

    /**
     * Salto a «Lista para taller» pedido desde el formulario: es la misma
     * comprobación que exige cambiarEstado, así que una OP recién registrada no
     * puede quedar en un estado al que luego no podría llegar a mano.
     *
     * @return array{estado: int|null, faltantes: list<array{nombre: string, faltante: float, unidad: string}>}
     */
    private function saltarALista(OrdenProduccion $op): array
    {
        $faltantes = $this->colaMateriales->faltantes($op);

        if (!empty($faltantes)) {
            return ['estado' => null, 'faltantes' => $faltantes];
        }

        $estadoId = EstadoOperacion::where('nombre', ColaMaterialesOpService::ESTADO_LISTA)->value('id');

        if ($estadoId) {
            // Salir de la cola limpia el turno: si la OP regresa a «Esperando
            // materiales» más adelante, empieza una espera nueva.
            $op->forceFill([
                'estado_op_id'              => $estadoId,
                'esperando_materiales_desde' => null,
            ])->save();
        }

        return ['estado' => $estadoId, 'faltantes' => []];
    }

    /**
     * Guarda la OP como Borrador ("Terminar después"): acepta datos parciales,
     * crea la orden si no existe id (con el número OP calculado en el servidor).
     */
    public function guardarBorrador(Request $request): RedirectResponse {
        $permissions = Myhelp::EscribirEnLog($this, ' Begin BORRADOR:OrdenProduccions');
        $request->validate([
            'id' => ['nullable', 'integer', 'exists:orden_produccions,id'],
            'numero_op' => ['nullable', 'string', 'regex:/^OP-\d+$/'],
            'cantidad_planificada' => ['nullable', 'numeric', 'min:0'],
            'costo_proceso' => ['nullable', 'numeric', 'min:0'],
            'fecha_prevista_envio_taller' => ['nullable', 'date'],
            'taller_id' => ['nullable', 'integer', Rule::exists('proveedores_maco', 'id')->where('tipo', 'Taller')],
            'tipo' => ['nullable', 'in:taller,externa'],
            'empresa_externa_id' => ['nullable', 'integer', Rule::exists('proveedores_maco', 'id')->where('tipo', 'Empresa externa')],
            'id_shopify_producto' => ['nullable', 'string'],
            'observaciones' => ['nullable', 'string'],
            'estado_op_material_id' => ['nullable', 'integer', 'exists:estado_op_materials,id'],
            'externa' => ['nullable', 'boolean'],
            'productos' => ['nullable', 'array'],
            'productos.*' => ['integer', 'exists:productos,id'],
            'materiales' => ['nullable', 'array'],
            'materiales.*' => ['integer', 'exists:materials,id'],
            'materiales_cantidad' => ['nullable', 'array'],
            'materiales_cantidad.*' => ['integer', 'min:1'],
            'distribucion_tallas' => ['nullable', 'array'],
            'distribucion_tallas.*.id' => ['nullable', 'integer'],
            'distribucion_tallas.*.talla' => ['nullable', 'string', 'max:255'],
            'distribucion_tallas.*.cantidad_planificada' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::beginTransaction();

        $materialesPivot = $this->materialesPivotDesdeRequest($request);
        $esModoMaterial = $request->has('materiales')
            ? !empty($materialesPivot)
            : ($request->filled('id') && OrdenProduccion::find((int) $request->input('id'))?->materiales()->exists());

        $data = $request->only(['numero_op', 'cantidad_planificada', 'fecha_prevista_envio_taller', 'taller_id', 'tipo', 'empresa_externa_id', 'id_shopify_producto', 'observaciones', 'estado_op_material_id', 'externa']);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $data = $this->normalizarTipo($data);
        $data['estado_op_id'] = EstadoOperacion::where('nombre', 'Borrador')->value('id');
        if ($esModoMaterial) {
            $data['cantidad_planificada'] = array_sum(array_map(
                fn ($fila) => (int) $fila['cantidad'],
                $materialesPivot
            ));
            $data['producto_referencia_id'] = null;
        } elseif (empty($data['cantidad_planificada'])) {
            $data['cantidad_planificada'] = 0;
        }
        $OrdenProduccion = $request->filled('id')
            ? OrdenProduccion::findOrFail((int) $request->input('id'))
            : new OrdenProduccion();

        if (!$OrdenProduccion->exists) {
            // El responsable de una OP nueva es siempre el usuario logeado.
            $data['user_id'] = $request->user()?->id;
            // OP nueva: el número se calcula en el servidor (mayor registrado + 1)
            // y no se confía en el valor del formulario, para no repetir códigos.
            $data['numero_op'] = OrdenProduccion::siguienteNumeroOp();
        } elseif (!empty($data['numero_op'])
            && $data['numero_op'] !== $OrdenProduccion->numero_op
            && OrdenProduccion::where('numero_op', $data['numero_op'])->whereKeyNot($OrdenProduccion->id)->exists()) {
            DB::rollBack();
            Bitacora::rechazo(
                'OrdenProduccion',
                'numeroDuplicado',
                'El número '.$data['numero_op'].' ya está asignado a otra OP.',
                'OrdenProduccion',
                $OrdenProduccion->id,
            );

            return back()->withErrors(['numero_op' => 'Ya existe una OP con el número ' . $data['numero_op'] . '.']);
        }

        $OrdenProduccion->forceFill($data);
        $OrdenProduccion->save();

        if (!$esModoMaterial && $request->has('distribucion_tallas')) {
            $this->sincronizarTallas($OrdenProduccion, $request->input('distribucion_tallas', []), true, $request->input('grupo_tallas'));
        }

        $productosOp = $esModoMaterial
            ? []
            : array_map('intval', (array) $request->input('productos', []));

        if ($request->has('productos')) {
            $OrdenProduccion->productos()->sync($productosOp);
        }

        if ($request->has('materiales')) {
            $OrdenProduccion->materiales()->sync($materialesPivot);
        }

        if ($esModoMaterial) {
            $this->sincronizarDistribucionMateriales($OrdenProduccion, $materialesPivot);
        }

        // Un borrador puede quedar incompleto a propósito: se resuelven los hijos
        // de las tallas que ya se pidieron sin exigir que estén todas.
        $unidadesPorTalla = $this->unidadesPorTallaDesdeRequest($request, $productosOp, $materialesPivot);
        $concretos = $this->concretos->validar(
            $productosOp,
            array_keys($materialesPivot),
            $unidadesPorTalla,
            false
        );

        if ($request->has('productos') || $request->has('materiales')) {
            $this->concretos->guardar((int) $OrdenProduccion->id, $concretos);
        } else {
            // El guardado parcial no trajo objetivos: se conservan los hijos ya
            // registrados para que el kit no los pierda.
            $concretos = $this->concretos->mapaDeOrden($OrdenProduccion);
        }

        $this->sincronizarKitProceso(
            $OrdenProduccion,
            $productosOp,
            (int) ($data['cantidad_planificada'] ?? 0),
            $unidadesPorTalla,
            array_keys($materialesPivot),
            $concretos
        );

        $this->guardarCostosMateriales($OrdenProduccion);

        $this->compromisos->sincronizar($OrdenProduccion);

        DB::commit();
        $this->invalidarCache();
        $identificador = $OrdenProduccion->numero_op ?? $OrdenProduccion->id;
        Myhelp::EscribirEnLog($this, 'BORRADOR:OrdenProduccions EXITOSO', 'OrdenProduccion id:' . $OrdenProduccion->id . ' | ' . $identificador, false);
        return back()->with('success', 'Borrador guardado: ' . $identificador . '. Puede continuarla desde el botón "Continuar última OP".');
    }

    //! STORE - UPDATE - DELETE
    //! STORE functions

    public function create() {
    }

    //fin store functions

    public function show($id) {
    }

    public function edit($id) {
    }

    public function update(Request $request, $id): RedirectResponse {
        $permissions = Myhelp::EscribirEnLog($this, ' Begin UPDATE:OrdenProduccions');
        DB::beginTransaction();

        $request->validate([
            'costo_proceso' => ['nullable', 'numeric', 'min:0'],
            'materiales' => ['nullable', 'array'],
            'materiales.*' => ['integer', 'exists:materials,id'],
            'materiales_cantidad' => ['nullable', 'array'],
            'materiales_cantidad.*' => ['integer', 'min:1'],
        ]);

        $OrdenProduccion = OrdenProduccion::findOrFail($id)->load('estadoOp');

        // No permitir editar una OP en estado Cerrada
        if ($OrdenProduccion->estadoOp && strtolower(trim($OrdenProduccion->estadoOp->nombre)) === 'cerrada') {
            DB::rollBack();
            return back()->withErrors([
                'general' => 'No se permite editar una Orden de Producción en estado Cerrada.',
            ]);
        }

        $materialesPivot = $this->materialesPivotDesdeRequest($request);
        $tieneMaterialesEnviados = $request->has('materiales');
        $esModoMaterial = $tieneMaterialesEnviados
            ? !empty($materialesPivot)
            : $OrdenProduccion->materiales()->exists();

        if (!$tieneMaterialesEnviados && $esModoMaterial) {
            $materialesPivot = $OrdenProduccion->materiales()
                ->get()
                ->mapWithKeys(fn ($material) => [
                    $material->id => ['cantidad' => max(1, (int) ($material->pivot->cantidad ?? 1))],
                ])
                ->all();
        }

        if ($esModoMaterial) {
            $elegibles = Material::idsProducibles(array_keys($materialesPivot));

            if (count($elegibles) !== count($materialesPivot)) {
                DB::rollBack();
                throw ValidationException::withMessages([
                    'materiales' => 'Solo se pueden producir materiales con proceso y ficha técnica. '
                        . 'Si es hijo de una base, la receta va en su base.',
                ]);
            }
        }

        $data = $request->only(['numero_op', 'cantidad_planificada', 'fecha_prevista_envio_taller', 'taller_id', 'tipo', 'empresa_externa_id', 'id_shopify_producto', 'observaciones', 'estado_op_material_id', 'externa']);
        $data['producto_referencia_id'] = $request->filled('producto_referencia_id') ? $request->input('producto_referencia_id') : null;
        if ($esModoMaterial) {
            $data['cantidad_planificada'] = array_sum(array_map(
                fn ($fila) => (int) $fila['cantidad'],
                $materialesPivot
            ));
            $data['producto_referencia_id'] = null;
        }
        $data['fecha_prevista_envio_taller'] = ($data['fecha_prevista_envio_taller'] ?? '') === '' ? null : $data['fecha_prevista_envio_taller'];
        $data['estado_op_material_id'] = ($data['estado_op_material_id'] ?? '') === '' ? null : $data['estado_op_material_id'];
        $data = $this->normalizarTipo($data);

        if (!empty($data['numero_op'])
            && $data['numero_op'] !== $OrdenProduccion->numero_op
            && OrdenProduccion::where('numero_op', $data['numero_op'])->whereKeyNot($OrdenProduccion->id)->exists()) {
            DB::rollBack();
            Bitacora::rechazo(
                'OrdenProduccion',
                'numeroDuplicado',
                'El número '.$data['numero_op'].' ya está asignado a otra OP.',
                'OrdenProduccion',
                $OrdenProduccion->id,
            );

            return back()->withErrors(['numero_op' => 'Ya existe una OP con el número ' . $data['numero_op'] . '.']);
        }

        $eraBorrador = $OrdenProduccion->estadoOp?->nombre === 'Borrador';

        $OrdenProduccion->forceFill($data);
        $OrdenProduccion->save();

        // Al continuar un borrador guardado con "Terminar después", la orden entra
        // directo a la cola de «Esperando materiales», igual que al registrarla.
        if ($eraBorrador) {
            $OrdenProduccion->forceFill([
                'estado_op_id'              => EstadoOperacion::where('nombre', ColaMaterialesOpService::ESTADO_ESPERA)->value('id'),
                'esperando_materiales_desde' => $OrdenProduccion->esperando_materiales_desde ?: now(),
            ])->save();
        }

        if (!$esModoMaterial && $request->has('distribucion_tallas')) {
            $this->sincronizarTallas($OrdenProduccion, $request->input('distribucion_tallas', []), true, $request->input('grupo_tallas'));
        }

        $productosOp = $esModoMaterial
            ? []
            : ($request->has('productos')
                ? array_map('intval', (array) $request->input('productos', []))
                : $OrdenProduccion->productos()->pluck('productos.id')->all());

        if ($request->has('productos')) {
            $OrdenProduccion->productos()->sync($productosOp);
        }

        // Al editar se vuelve a exigir el material hijo de cada talla pedida y su
        // precio: sin ellos, el kit, los compromisos y los costos no saben de qué
        // talla se va a gastar la OP ni a cuánto sale. Cuando el plan está
        // bloqueado el formulario no lo envía y se conserva lo ya resuelto.
        if ($request->has('productos') || $request->has('distribucion_tallas') || $tieneMaterialesEnviados) {
            $unidadesPorTalla = $this->unidadesPorTallaDesdeRequest($request, $productosOp, $materialesPivot);

            try {
                $concretos = $this->concretos->validar(
                    $productosOp,
                    array_keys($materialesPivot),
                    $unidadesPorTalla,
                    true
                );
            } catch (ValidationException $e) {
                DB::rollBack();

                throw $e;
            }

            $this->concretos->guardar((int) $OrdenProduccion->id, $concretos);
        } else {
            $concretos = $this->concretos->mapaDeOrden($OrdenProduccion);
            $unidadesPorTalla = $this->concretos->unidadesPorTalla($OrdenProduccion);
        }

        if ($tieneMaterialesEnviados || $esModoMaterial) {
            $OrdenProduccion->materiales()->sync($materialesPivot);
        }

        if ($esModoMaterial) {
            $this->sincronizarDistribucionMateriales($OrdenProduccion, $materialesPivot);
        }

        // Si la OP cambia de productos o cantidades, el kit se mantiene
        // sincronizado: crea las filas faltantes y actualiza las cantidades.
        $this->sincronizarKitProceso(
            $OrdenProduccion,
            $productosOp,
            (int) ($data['cantidad_planificada'] ?? $OrdenProduccion->cantidad_planificada ?? 0),
            $unidadesPorTalla,
            array_keys($materialesPivot),
            $concretos
        );

        $this->guardarCostosMateriales($OrdenProduccion);

        $this->compromisos->sincronizar($OrdenProduccion);

        // Al continuar un borrador desde el formulario de crear, el botón verde
        // de «Lista para taller» también aplica.
        $salto = $request->boolean('pasar_a_lista') ? $this->saltarALista($OrdenProduccion) : null;

        DB::commit();
        $this->invalidarCache();
        $identificador = $OrdenProduccion->numero_op ?? $OrdenProduccion->id;
        Myhelp::EscribirEnLog($this, 'UPDATE:OrdenProduccions EXITOSO', 'OrdenProduccion id:' . $OrdenProduccion->id . ' | ' . $identificador, false);
        $respuesta = back()->with('success', __('app.label.updated_successfully2', ['nombre' => $identificador])
            . ($salto && $salto['estado']
                ? ' y quedó en «Lista para taller».'
                : ($eraBorrador ? ' y quedó en la cola de «Esperando materiales».' : '')));

        if ($salto && !$salto['estado']) {
            $respuesta->with('warning', 'No se pasó a «Lista para taller»: la orden sigue en la cola de «Esperando materiales» hasta completar el kit — '
                . collect($salto['faltantes'])->map(fn ($f) => $f['nombre'] . ' (faltan ' . round($f['faltante'], 2) . ' ' . $f['unidad'] . ')')->implode(' · ')
                . '.');
        }

        return $respuesta;
    }

    /**
     * Renueva y guarda en la OP el precio de sus materiales, según el método
     * vigente del parámetro costos_promedio. Se vuelve a cargar la orden para
     * que las cantidades recién sincronizadas sean las que se costean.
     */
    private function guardarCostosMateriales(OrdenProduccion $op): void {
        $recargada = $op->fresh([
            'productos.fichaTecnica.materiales',
            'productoReferencia.fichaTecnica.materiales',
            'materiales.fichaTecnica.materiales',
            'productos.procesos',
            'productoReferencia.procesos',
            'distribucionesPorTallas',
            'costosMateriales',
            'concretosMateriales',
        ]);

        if ($recargada) {
            $this->costosMateriales->recalcular($recargada);
            // Cada OP que involucra el producto renueva su coste de producción
            // y su ganancia con los precios de material de esa OP.
            $this->costosMateriales->actualizarCosteProduccion($recargada);
        }
    }

    /**
     * Unidades de un objetivo dentro del mapa por tallas. Si el mapa no trae nada
     * de ese objetivo pero sí de otros, el objetivo no produce unidades; si viene
     * vacío (petición sin plan) se usa la cantidad planificada total de la OP bajo
     * la talla vacía.
     *
     * @param  array<string, array<int, array<string, float>>>  $unidadesPorTalla
     * @return array<string, float>
     */
    private function unidadesDeObjetivo(array $unidadesPorTalla, string $tipo, int $objetivoId, int $cantidadPlanificada, string $talla = ''): array
    {
        if (isset($unidadesPorTalla[$tipo][$objetivoId])) {
            return $unidadesPorTalla[$tipo][$objetivoId];
        }

        // Sin mapa de unidades se reparte todo en la cantidad planificada, y esa
        // cantidad es de la talla que trae el material objetivo.
        return empty($unidadesPorTalla) ? [$talla => (float) $cantidadPlanificada] : [];
    }

    /**
     * Necesidad agregada de materiales: consumo_estandar de la ficha × unidades del
     * producto o material procesado que la OP produce. Si no viene el mapa de
     * unidades se usa la cantidad planificada total de la OP.
     *
     * Cada línea genérica de la ficha se reparte entre los materiales hijos de las
     * tallas pedidas, que son los que realmente se consumen; un material sin
     * familia entra tal como lo declara la ficha.
     *
     * @param  list<int>  $productoIds
     * @param  array<string, array<int, array<string, float>>>  $unidadesPorTalla
     * @param  list<int>  $materialIds
     * @param  array<string, array<int, array<int, array<string, int>>>>  $concretos
     * @return array<int, array{nombre:string, unidad:string, necesita:float, hay:float}>
     */
    private function necesidadMateriales(
        array $productoIds,
        int $cantidadPlanificada,
        array $unidadesPorTalla = [],
        array $materialIds = [],
        array $concretos = []
    ): array {
        if (empty($productoIds) && empty($materialIds)) {
            return [];
        }

        $materialesConcretos = $this->concretos->materialesDelMapa($concretos);

        $necesidad = [];
        $productos = Producto::with('fichaTecnica.materiales.material')
            ->whereIn('id', $productoIds)
            ->get();

        $objetivos = collect();
        foreach ($productos as $producto) {
            $objetivos->push([
                'tipo' => OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO,
                'id' => (int) $producto->id,
                'por_talla' => $this->unidadesDeObjetivo(
                    $unidadesPorTalla,
                    OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO,
                    (int) $producto->id,
                    $cantidadPlanificada
                ),
                'ficha' => $producto->fichaTecnica->first(),
            ]);
        }

        if (!empty($materialIds)) {
            $materiales = Material::with('fichaTecnica.materiales.material')
                ->whereIn('id', $materialIds)
                ->get();

            // La receta de un hijo es la de su base, y la talla que gasta es la
            // que trae el propio material.
            $fichasDeMaterial = Material::fichasAplicables($materiales);

            foreach ($materiales as $material) {
                $objetivos->push([
                    'tipo' => OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL,
                    'id' => (int) $material->id,
                    'por_talla' => $this->unidadesDeObjetivo(
                        $unidadesPorTalla,
                        OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL,
                        (int) $material->id,
                        $cantidadPlanificada,
                        $this->concretos->tallaDelObjetivo($material)
                    ),
                    'ficha' => $fichasDeMaterial[(int) $material->id] ?? null,
                ]);
            }
        }

        foreach ($objetivos as $objetivo) {
            if (array_sum($objetivo['por_talla']) <= 0 || !$objetivo['ficha']) {
                continue;
            }

            foreach ($objetivo['ficha']->materiales as $fila) {
                $materialDeFicha = $fila->material;
                if (!$materialDeFicha) {
                    continue;
                }

                $reparto = $this->concretos->repartir(
                    $concretos,
                    $objetivo['tipo'],
                    (int) $objetivo['id'],
                    (int) $fila->material_componente_id,
                    $objetivo['por_talla']
                );

                foreach ($reparto as $materialId => $unidades) {
                    $material = $materialId === (int) $materialDeFicha->id
                        ? $materialDeFicha
                        : ($materialesConcretos->get($materialId) ?? $materialDeFicha);

                    if (!isset($necesidad[$materialId])) {
                        $necesidad[$materialId] = [
                            'nombre'   => trim(($material->codigo_material ? $material->codigo_material . ' — ' : '') . $material->nombre_base),
                            'unidad'   => $fila->unidad_medida ?: ($material->unidad_inventario ?: 'u'),
                            'necesita' => 0,
                            'hay'      => (float) ($material->existencia_actual ?? 0),
                        ];
                    }

                    $necesidad[$materialId]['necesita'] += (float) $fila->consumo_estandar * $unidades;
                }
            }
        }

        return $necesidad;
    }

    /**
     * Materiales cuya necesidad supera la existencia actual en inventario.
     *
     * @param  list<int>  $productoIds
     * @param  array<string, array<int, array<string, float>>>  $unidadesPorTalla
     * @param  list<int>  $materialIds
     * @param  array<string, array<int, array<int, array<string, int>>>>  $concretos
     */
    private function faltantesDeMateriales(
        array $productoIds,
        int $cantidadPlanificada,
        array $unidadesPorTalla = [],
        array $materialIds = [],
        array $concretos = []
    ): array {
        return collect($this->necesidadMateriales(
            $productoIds,
            $cantidadPlanificada,
            $unidadesPorTalla,
            $materialIds,
            $concretos
        ))
            ->map(fn ($fila) => $fila + ['faltante' => max(0, $fila['necesita'] - $fila['hay'])])
            ->filter(fn ($fila) => $fila['faltante'] > 0)
            ->values()->all();
    }

    /**
     * Sincroniza el KitProceso de la OP: una fila por material que la orden va a
     * gastar (el hijo de cada talla en las líneas genéricas), con estado_requerido
     * y proveedor vacíos hasta que el usuario los defina. Al editar una OP se
     * actualizan las cantidades y se crean las filas que falten, sin pisar el
     * trabajo ya registrado.
     *
     * @param  list<int>  $productoIds
     * @param  array<string, array<int, array<string, float>>>  $unidadesPorTalla
     * @param  list<int>  $materialIds
     * @param  array<string, array<int, array<int, array<string, int>>>>  $concretos
     */
    private function sincronizarKitProceso(
        OrdenProduccion $op,
        array $productoIds,
        int $cantidadPlanificada,
        array $unidadesPorTalla = [],
        array $materialIds = [],
        array $concretos = []
    ): void {
        if (empty($productoIds) && empty($materialIds)) {
            return;
        }

        $necesidad = $this->necesidadMateriales(
            $productoIds,
            $cantidadPlanificada,
            $unidadesPorTalla,
            $materialIds,
            $concretos
        );
        if (empty($necesidad)) {
            return;
        }

        foreach ($necesidad as $materialId => $fila) {
            $kit = KitProceso::firstOrNew([
                'orden_produccion_id' => $op->id,
                'material_id' => $materialId,
            ]);

            $kit->unidad = $fila['unidad'];
            $kit->cantidad_requerida = round($fila['necesita'], 4);

            // La disponibilidad siempre refleja la existencia actual del
            // material; el faltante lo calcula el modelo al guardar.
            $kit->cantidad_disponible = (float) ($fila['hay'] ?? 0);

            if (!$kit->exists) {
                $kit->estado_requerido = null;
                $kit->proveedor_id = null;
                $kit->listo = false;
            }

            $kit->save();
        }

        // Si la OP dejó de requerir un material, se elimina su fila solo
        // cuando todavía no tiene trabajo registrado.
        $sobrantes = KitProceso::where('orden_produccion_id', $op->id)
            ->whereNotIn('material_id', array_keys($necesidad))
            ->get();

        foreach ($sobrantes as $kit) {
            if (empty($kit->estado_requerido)
                && empty($kit->proveedor_id)
                && empty($kit->cantidad_preparada)
                && empty($kit->observaciones)) {
                $kit->delete();
            }
        }
    }

    /**
     * Cambia exclusivamente el estado de una OP, validando la transición
     * contra la columna puede_pasar_a del estado actual.
     *
     * «Esperando materiales» es una cola FIFO: al entrar se registra la fecha y
     * al salir se limpia. «Lista para taller» exige el kit completo: una OP con
     * faltantes espera en la cola a que una compra complete su kit.
     *
     * Al pasar a "Recibiendo" (o al actualizar una OP que ya está en ese estado)
     * se genera/actualiza un registro de recepción por cada talla: la talla, su
     * producto y lo esperado salen de la OP, y la suma de aprobada + en
     * reparación + no recuperable debe cuadrar con esa cantidad (esa suma es la
     * cantidad recibida).
     *
     * "Cerrada" no se elige a mano: cuando la recepción deja cada talla completa
     * y sin pares en reparación, el sistema cierra la OP en la misma operación.
     * Todos los pares que quedan en reparación comparten una única fecha de
     * compromiso pendiente y generan los avisos programados (dos días antes y
     * el día del compromiso).
     */
    public function cambiarEstado(Request $request, $id): RedirectResponse {
        $datos = $request->validate([
            'estado_op_id' => ['required', 'integer', 'exists:estado_operacions,id'],
            'fecha_recepcion' => ['nullable', 'date'],
            'fecha_compromiso' => ['nullable', 'date'],
            'recepciones' => ['nullable', 'array'],
            'recepciones.*.distribucion_id' => ['required', 'integer'],
            'recepciones.*.cantidad_aprobada' => ['nullable', 'integer', 'min:0'],
            'recepciones.*.cantidad_en_reparacion' => ['nullable', 'integer', 'min:0'],
            'recepciones.*.cantidad_no_recuperable' => ['nullable', 'integer', 'min:0'],
            'recepciones.*.fecha_compromiso' => ['nullable', 'date'],
        ]);

        // Si la petición no envía fecha, se registra la fecha del guardado.
        $fechaRecepcion = $datos['fecha_recepcion'] ?? now()->toDateString();

        $OrdenProduccion = OrdenProduccion::findOrFail($id);
        $estadoActual = $OrdenProduccion->estadoOp;

        // No permitir cambios de estado si ya está Cerrada
        if ($estadoActual && strtolower(trim($estadoActual->nombre)) === 'cerrada') {
            return back()->withErrors([
                'estado_op_id' => 'No se permite cambiar el estado de una Orden de Producción en estado Cerrada.',
            ]);
        }
        $permitidos = $estadoActual?->idsPuedePasarA() ?? [];
        $estadoSolicitadoId = (int) $datos['estado_op_id'];
        $nuevoEstado = EstadoOperacion::find($estadoSolicitadoId);

        // Reenviar el estado actual es válido en «Recibiendo»: actualiza la recepción.
        $esMismoEstado = $estadoSolicitadoId === (int) $OrdenProduccion->estado_op_id;

        if (! $esMismoEstado && ! in_array($estadoSolicitadoId, $permitidos, true)) {
            Bitacora::rechazo(
                'OrdenProduccion',
                'transicionNoPermitida',
                "'{$estadoActual?->nombre}' → '{$nuevoEstado?->nombre}' no es una transición permitida.",
                'OrdenProduccion',
                $OrdenProduccion->id,
            );

            return back()->withErrors([
                'estado_op_id' => "Transición no permitida desde el estado '{$estadoActual?->nombre}'.",
            ]);
        }

        // Nadie pasa a «Lista para taller» con faltantes: la OP espera en la cola
        // a que una compra complete el kit y la promueva automáticamente.
        if ($nuevoEstado?->nombre === ColaMaterialesOpService::ESTADO_LISTA) {
            $faltantesKit = $this->colaMateriales->faltantes($OrdenProduccion);

            if (!empty($faltantesKit)) {
                $detalle = implode(' | ', array_map(
                    fn ($fila) => $fila['nombre'] . ': faltan ' . $fila['faltante'] . ' ' . $fila['unidad'],
                    $faltantesKit
                ));

                Bitacora::rechazo(
                    'OrdenProduccion',
                    'kitIncompleto',
                    'No se puede pasar a «Lista para taller» — ' . $detalle,
                    'OrdenProduccion',
                    $OrdenProduccion->id,
                );

                return back()->withErrors([
                    'estado_op_id' => 'No se puede pasar a «Lista para taller»: el kit está incompleto — '
                        . $detalle . '. Registra la compra desde la vista de Materiales.',
                ]);
            }
        }

        // La recepción se muestra/actualiza cuando la OP ya está recibiendo o
        // cuando se selecciona "Recibiendo" desde cualquier estado permitido.
        $esRecepcion = $estadoActual?->nombre === 'Recibiendo'
            || $nuevoEstado?->nombre === 'Recibiendo';

        $recepciones = $esRecepcion
            ? $this->recepcionesDeCalidad(
                $OrdenProduccion,
                $datos['recepciones'] ?? [],
                $datos['fecha_compromiso'] ?? null
            )
            : [];

        $totalEnReparacion = collect($recepciones)
            ->sum(fn ($fila) => (int) ($fila['cantidad_en_reparacion'] ?? 0));

        // Si la OP no se está recibiendo en este momento, los pares en
        // reparación se consultan en las recepciones ya guardadas.
        $totalEnReparacionEfectivo = $esRecepcion && !empty($recepciones)
            ? (int) $totalEnReparacion
            : (int) $OrdenProduccion->recepcionesCalidad()
                ->where('cantidad_en_reparacion', '>', 0)
                ->sum('cantidad_en_reparacion');

        // Una OP no puede cerrarse mientras queden pares en reparación.
        if ($nuevoEstado?->nombre === 'Cerrada' && $totalEnReparacionEfectivo > 0) {
            Bitacora::rechazo(
                'OrdenProduccion',
                'cierreBloqueado',
                "Quedan {$totalEnReparacionEfectivo} par(es) en reparación.",
                'OrdenProduccion',
                $OrdenProduccion->id,
            );

            return back()->withErrors([
                'estado_op_id' => "No se puede cerrar la OP: aún hay {$totalEnReparacionEfectivo} par(es) en reparación.",
            ]);
        }

        // Con todas las tallas completas y sin pares en reparación la OP ya no
        // tiene nada pendiente: el sistema la cierra, sin que el usuario elija
        // "Cerrada".
        $estadoFinal = $nuevoEstado;
        $seCierraAutomatica = false;
        if ($esRecepcion && $nuevoEstado?->nombre === 'Recibiendo' && $this->recepcionCompleta($recepciones)) {
            $estadoCerrada = EstadoOperacion::where('nombre', 'Cerrada')->first();
            if ($estadoCerrada) {
                $estadoFinal = $estadoCerrada;
                $seCierraAutomatica = true;
            }
        }

        $estadoFinalId = (int) ($estadoFinal?->id ?? $estadoSolicitadoId);
        $estadoFinalNombre = $estadoFinal?->nombre ?? $nuevoEstado?->nombre;
        $recepcionesGeneradas = 0;
        $mermasRegistradas = 0;
        $materialesDescontados = 0;
        $productosIncrementados = 0;
        $compromisosAvisados = 0;

        // Entrar a "En taller" saca el kit de bodega. Aplica también a las OPs
        // externas: el material sale de inventario al entregarse al taller.
        $entraEnTaller = $estadoFinalNombre === 'En taller'
            && $estadoActual?->nombre !== 'En taller';

        // El cierre no se digita: las pérdidas y el costo real final se
        // calculan con los productos recibidos y el costo guardado en la OP.
        $esCierre = $estadoFinalNombre === 'Cerrada';
        $cierreDatos = [];

        if ($esCierre) {
            $filasCierre = $recepciones;

            if (empty($filasCierre)) {
                $filasCierre = $OrdenProduccion->recepcionesCalidad()
                    ->get()
                    ->map(fn ($recepcion) => [
                        'producto_id' => $recepcion->producto_referencia_id,
                        'material_id' => $recepcion->material_referencia_id,
                        'cantidad_esperada' => $recepcion->cantidad_esperada,
                        'cantidad_aprobada' => $recepcion->cantidad_aprobada,
                        'cantidad_no_recuperable' => $recepcion->cantidad_no_recuperable,
                    ])
                    ->all();
            }

            $cierreDatos = $this->costosRecepcion->resumenCierre($OrdenProduccion, $filasCierre);
        }

        // Lugar en la cola FIFO: se fija al entrar a «Esperando materiales», se
        // conserva mientras siga esperando y se limpia al salir.
        $esperandoDesde = $estadoFinalNombre === ColaMaterialesOpService::ESTADO_ESPERA
            ? ($OrdenProduccion->esperando_materiales_desde ?: now())
            : null;

        // "Desde cuándo está en recepción": se fija al entrar y se conserva
        // mientras la OP siga en ese estado; se limpia al salir.
        $recepcionDesde = $estadoFinal?->nombre === 'Recibiendo'
            ? ($OrdenProduccion->recepcion_desde ?: now())
            : null;

        DB::transaction(function () use (
            $OrdenProduccion,
            $estadoFinalId,
            $recepciones,
            $fechaRecepcion,
            $recepcionDesde,
            $esperandoDesde,
            $entraEnTaller,
            $esCierre,
            $cierreDatos,
            &$recepcionesGeneradas,
            &$mermasRegistradas,
            &$materialesDescontados,
            &$productosIncrementados,
            &$compromisosAvisados
        ) {
            if ($entraEnTaller) {
                $materialesDescontados = $this->descontarMaterialesTaller($OrdenProduccion);
            }

            $OrdenProduccion->forceFill([
                'estado_op_id' => $estadoFinalId,
                'esperando_materiales_desde' => $esperandoDesde,
                'recepcion_desde' => $recepcionDesde,
            ])->save();

            if ($esCierre) {
                CierreOrdenProduccion::updateOrCreate(
                    ['orden_produccion_id' => $OrdenProduccion->id],
                    [
                        'perdidas_mermas'      => round((float) $cierreDatos['perdidas_mermas'], 2),
                        'costo_real_final'     => round((float) $cierreDatos['costo_real_final'], 2),
                        'dato_esperado'        => $cierreDatos['dato_esperado'],
                        'dato_real'            => $cierreDatos['dato_real'],
                        'dato_no_recuperable'  => $cierreDatos['dato_no_recuperable'],
                        'diferencia'           => $cierreDatos['diferencia'],
                        'completado'           => true,
                        'estado_accion'        => 'cerrado',
                        'control_cierre'       => 'Cierre de OP',
                        'responsable_id'       => Auth::id() ?: $OrdenProduccion->user_id,
                        'fecha_cierre'         => now(),
                    ]
                );

                // El coste de producción del producto queda congelado con los
                // precios de material de esta OP cerrada.
                $this->costosMateriales->actualizarCosteProduccion($OrdenProduccion);
            }

            if (!empty($recepciones)) {
                $recepcionesGeneradas = RecepcionCalidad::generarDesdeOrden($OrdenProduccion, $recepciones, $fechaRecepcion);
                $mermasRegistradas = $this->mermasRecepcion->sincronizar($OrdenProduccion, Auth::id());
                $productosIncrementados = $this->incrementarProductos($OrdenProduccion, $recepciones);
                $compromisosAvisados = $this->registrarCompromisosReparacion($OrdenProduccion, $recepciones);
            }

            // El cambio de estado mueve la proyección: lo recibido pasa a
            // físico y lo que entra a taller deja de reservar materiales.
            $this->compromisos->sincronizar($OrdenProduccion);
        });

        $this->invalidarCache();

        $identificador = $OrdenProduccion->numero_op ?? $OrdenProduccion->id;
        Myhelp::EscribirEnLog($this, 'CAMBIAR-ESTADO:OrdenProduccions', 'OrdenProduccion id:' . $OrdenProduccion->id . ' | ' . $identificador . ' | ' . ($estadoActual?->nombre ?? '?') . ' -> ' . ($estadoFinalNombre ?? '?') . ($seCierraAutomatica ? ' (cierre automático)' : ''), false);

        $mensaje = __('app.label.updated_successfully2', ['nombre' => $identificador]);
        if ($recepcionesGeneradas > 0) {
            $mensaje .= ' Se generaron ' . $recepcionesGeneradas . ' registros de recepción de calidad.';
        }
        if ($mermasRegistradas > 0) {
            $mensaje .= ' ' . $mermasRegistradas . ' par(es) no recuperable(s) quedaron registrados como merma.';
        }
        if ($materialesDescontados > 0) {
            $mensaje .= ' Se descontaron ' . $materialesDescontados . ' materiales del inventario para el taller.';
        }
        if ($productosIncrementados > 0) {
            $mensaje .= ' Se incrementó el inventario de ' . $productosIncrementados
                . ' objetivo(s) recibidos por la OP.';
        }
        if ($esCierre) {
            $mensaje .= $seCierraAutomatica
                ? ' La recepción quedó completa: la OP se cerró automáticamente con su cierre registrado.'
                : ' La OP quedó cerrada con su cierre registrado.';
        }
        if ($compromisosAvisados > 0) {
            $mensaje .= ' Se crearon los avisos de ' . $compromisosAvisados
                . ' fecha(s) de compromiso pendiente.';
        }

        return back()->with('success', $mensaje);
    }

    /**
     * Guarda un borrador de la recepción de calidad (Aprobada / En reparación /
     * No recuperable) sin exigir que la suma cuadre exactamente con la cantidad
     * esperada. Permite al usuario guardar lo que lleva hasta el momento y
     * terminarlo después. Si queda al menos un producto recibido (en el estado
     * que sea), la OP pasa a «Recibiendo».
     *
     * El avance también mueve el inventario: solo los pares aprobados entran al
     * objetivo de la OP. Los pares en reparación y los no recuperables no
     * alteran existencias. Al ser por diferencia, volver a guardar el avance (o
     * cerrar la recepción después) no duplica lo ya ingresado.
     */
    public function guardarRecepcionBorrador(Request $request, $id): RedirectResponse {
        $datos = $request->validate([
            'fecha_recepcion'                        => ['nullable', 'date'],
            'fecha_compromiso'                       => ['nullable', 'date'],
            'recepciones'                            => ['nullable', 'array'],
            'recepciones.*.distribucion_id'          => ['required', 'integer'],
            'recepciones.*.cantidad_aprobada'        => ['nullable', 'integer', 'min:0'],
            'recepciones.*.cantidad_en_reparacion'   => ['nullable', 'integer', 'min:0'],
            'recepciones.*.cantidad_no_recuperable'  => ['nullable', 'integer', 'min:0'],
        ]);

        $orden = OrdenProduccion::findOrFail($id)->load('estadoOp');

        if ($orden->estadoOp && strtolower(trim($orden->estadoOp->nombre)) === 'cerrada') {
            return back()->withErrors([
                'recepciones' => 'No se permite modificar la recepción de una Orden de Producción en estado Cerrada.',
            ]);
        }

        $fechaRecepcion = $datos['fecha_recepcion'] ?? now()->toDateString();
        $fechaCompromiso = $datos['fecha_compromiso'] ?? null;

        $distribuciones = $orden->distribucionesPorTallas()->get()->keyBy('id');

        $productosOp = $orden->productos()->pluck('productos.id')->map(fn ($pid) => (int) $pid)->all();

        $guardadas = 0;
        $paresRecibidos = 0;
        $filasCompromiso = [];
        // Filas normalizadas para mover el inventario con lo aprobado, igual
        // que el cambio de estado definitivo.
        $filasRecepcion = [];
        foreach ($datos['recepciones'] ?? [] as $fila) {
            $distribucion = $distribuciones->get((int) ($fila['distribucion_id'] ?? 0));
            if (!$distribucion) {
                continue;
            }

            $aprobada      = isset($fila['cantidad_aprobada'])      ? (int) $fila['cantidad_aprobada']      : null;
            $reparacion    = isset($fila['cantidad_en_reparacion'])  ? (int) $fila['cantidad_en_reparacion'] : null;
            $noRecuperable = isset($fila['cantidad_no_recuperable']) ? (int) $fila['cantidad_no_recuperable']: null;

            $suma     = ($aprobada ?? 0) + ($reparacion ?? 0) + ($noRecuperable ?? 0);
            $esperada = (int) $distribucion->cantidad_planificada;

            if ($suma > $esperada) {
                Bitacora::rechazo(
                    'OrdenProduccion',
                    'recepcionFueraDePlan',
                    "Talla {$distribucion->talla}: {$suma} recibido(s) contra {$esperada} planificado(s).",
                    'OrdenProduccion',
                    $orden->id,
                );

                return back()->withErrors([
                    'recepciones' => "Talla {$distribucion->talla}: la suma ({$suma}) supera la cantidad esperada ({$esperada}).",
                ]);
            }

            $paresRecibidos += $suma;

            $materialId = (int) ($distribucion->material_id ?? 0) ?: null;
            $productoId = $materialId
                ? null
                : ((int) ($distribucion->producto_id ?? 0)
                    ?: (int) ($orden->producto_referencia_id ?? 0)
                    ?: (count($productosOp) === 1 ? (int) $productosOp[0] : 0));

            RecepcionCalidad::updateOrCreate(
                [
                    'orden_produccion_id'     => $orden->id,
                    'producto_referencia_id'  => $productoId ?: null,
                    'material_referencia_id'  => $materialId,
                    'talla'                   => $distribucion->talla,
                ],
                [
                    'cantidad_esperada'       => $esperada,
                    'cantidad_recibida'       => $suma,
                    'cantidad_aprobada'       => $aprobada,
                    'cantidad_en_reparacion'  => $reparacion,
                    'cantidad_no_recuperable' => $noRecuperable,
                    'fecha_recepcion'         => $fechaRecepcion,
                ]
            );

            $filasCompromiso[] = [
                'producto_id'            => $productoId ?: null,
                'material_id'            => $materialId,
                'talla'                  => $distribucion->talla,
                'cantidad_en_reparacion' => $reparacion ?? 0,
                'fecha_compromiso'       => $fechaCompromiso,
            ];

            $filasRecepcion[] = [
                'distribucion_id'         => (int) $distribucion->id,
                'cantidad_aprobada'       => $aprobada,
                'cantidad_en_reparacion'  => $reparacion,
                'cantidad_no_recuperable' => $noRecuperable,
            ];

            $guardadas++;
        }

        // El borrador también conserva la fecha de compromiso pendiente, para
        // que al reabrir el formulario no se pierda lo ya digitado.
        $compromisosAvisados = $this->registrarCompromisosReparacion($orden, $filasCompromiso);

        // Lo digitado como no recuperable ya es pérdida: se registra como merma
        // aunque la recepción todavía esté a medias.
        $mermasRegistradas = $guardadas > 0
            ? $this->mermasRecepcion->sincronizar($orden, Auth::id())
            : 0;

        // Una OP con al menos un producto recibido ya está «Recibiendo», sin
        // importar en qué quedó cada par (aprobado, en reparación o no
        // recuperable). No se toca una OP ya cerrada.
        $pasoARecibiendo = false;
        $estadoActualNombre = $orden->estadoOp?->nombre;
        if ($paresRecibidos > 0 && !in_array($estadoActualNombre, ['Recibiendo', 'Cerrada'], true)) {
            $estadoRecibiendo = EstadoOperacion::where('nombre', 'Recibiendo')->first();
            if ($estadoRecibiendo) {
                $orden->forceFill([
                    'estado_op_id'    => $estadoRecibiendo->id,
                    'recepcion_desde' => $orden->recepcion_desde ?: now(),
                ])->save();
                $pasoARecibiendo = true;
            }
        }

        // Lo aprobado en el avance ya es inventario: entra al objetivo de la OP
        // (producto o material procesado) en cuanto la recepción está activa.
        // Los pares en reparación y los no recuperables no tocan existencias.
        $productosIncrementados = 0;
        if (($estadoActualNombre === 'Recibiendo' || $pasoARecibiendo) && !empty($filasRecepcion)) {
            $productosIncrementados = DB::transaction(
                fn () => $this->incrementarProductos($orden, $filasRecepcion)
            );
        }

        $this->compromisos->sincronizar($orden);

        $this->invalidarCache();

        $identificador = $orden->numero_op ?? $orden->id;
        Myhelp::EscribirEnLog($this, 'RECEPCION-BORRADOR:OrdenProduccions', 'OrdenProduccion id:' . $orden->id . ' | ' . $identificador . ' | ' . $guardadas . ' fila(s)' . ($pasoARecibiendo ? ' | pasó a Recibiendo' : ''), false);

        $mensaje = 'Avance de recepción guardado. Los valores se conservarán al terminar.';
        if ($mermasRegistradas > 0) {
            $mensaje .= ' ' . $mermasRegistradas . ' par(es) no recuperable(s) quedaron registrados como merma.';
        }
        if ($productosIncrementados > 0) {
            $mensaje .= ' Se incrementó el inventario de ' . $productosIncrementados
                . ' objetivo(s) aprobados por la OP.';
        }
        if ($pasoARecibiendo) {
            $mensaje .= ' La OP pasó a «Recibiendo».';
        }
        if ($compromisosAvisados > 0) {
            $mensaje .= ' Se crearon los avisos de ' . $compromisosAvisados
                . ' fecha(s) de compromiso pendiente.';
        }

        return back()->with('success', $mensaje);
    }

    /**
     * Al pasar a «En taller» el kit sale de bodega: se exige que lo preparado
     * sea igual a lo requerido, se valida la existencia y se descuenta el
     * inventario dejando un MaterialMovimiento de salida por material.
     *
     * @throws ValidationException si alguna cantidad no cuadra o falta stock
     */
    private function descontarMaterialesTaller(OrdenProduccion $orden): int {
        $kits = $orden->kitProcesos()->with('material')->orderBy('id')->get();
        if ($kits->isEmpty()) {
            return 0;
        }

        $descuadres = [];
        foreach ($kits as $kit) {
            $requerida = round((float) ($kit->cantidad_requerida ?? 0), 2);
            // La cantidad preparada es opcional. Si no está registrada se
            // asume que se preparó la cantidad requerida.
            $preparada = $kit->cantidad_preparada === null
                ? $requerida
                : round((float) $kit->cantidad_preparada, 2);

            if (abs($preparada - $requerida) > 0.004) {
                $nombre = $kit->material?->nombre_base ?: ('Material #' . $kit->material_id);
                $descuadres[] = $nombre . ' (requerida ' . $requerida . ', preparada ' . $preparada . ')';
            }
        }

        if (!empty($descuadres)) {
            throw ValidationException::withMessages([
                'estado_op_id' => 'No se puede pasar a «En taller»: la cantidad preparada debe ser igual a la requerida — '
                    . implode(' | ', $descuadres),
            ]);
        }

        $motivo = 'Salida de materiales a taller — OP ' . ($orden->numero_op ?? $orden->id);
        $sinStock = [];
        $descontados = 0;

        foreach ($kits as $kit) {
            $cantidad = round((float) ($kit->cantidad_requerida ?? 0), 2);
            if ($cantidad <= 0) {
                continue;
            }

            $material = Material::whereKey($kit->material_id)->lockForUpdate()->first();
            if (!$material) {
                $sinStock[] = 'Material #' . $kit->material_id . ' no existe';
                continue;
            }

            $existencia = (float) ($material->existencia_actual ?? 0);
            if ($existencia < $cantidad) {
                $sinStock[] = ($material->nombre_base ?: 'Material #' . $material->id)
                    . ': se necesitan ' . $cantidad . ($material->unidad_inventario ? ' ' . $material->unidad_inventario : '')
                    . ', solo hay ' . $existencia;
                continue;
            }

            $nueva = round($existencia - $cantidad, 2);
            $material->update(['existencia_actual' => $nueva]);

            $this->registrarMovimientoExistencia($material, $existencia, $nueva, 'salida', $motivo);
            $descontados++;
        }

        if (!empty($sinStock)) {
            throw ValidationException::withMessages([
                'estado_op_id' => 'No se puede pasar a «En taller»: inventario insuficiente — '
                    . implode(' | ', $sinStock)
                    . '. Registra la compra desde la vista de Materiales.',
            ]);
        }

        return $descontados;
    }

    /**
     * Es la otra mitad del movimiento de inventario: lo que «En taller» sacó de
     * bodega vuelve a entrar como unidad producida cuando la OP se recibe.
     *
     * Al pasar a «Recibiendo» (o al cerrar) solo lo aprobado por el control de
     * calidad aumenta el inventario del objetivo de la OP: en un material
     * procesado sube `existencia_actual` y deja su MaterialMovimiento, y en un
     * producto sube la cantidad recibida de su talla y deja su ProductoMovimiento.
     *
     * Cada OP entra como diferencia contra lo que ella misma ya había metido,
     * así que reabrir la recepción y corregirla no duplica la cantidad.
     *
     * @param  array<int, array<string, mixed>>  $recepciones
     */
    private function incrementarProductos(OrdenProduccion $orden, array $recepciones): int {
        $identificador = $orden->numero_op ?? $orden->id;
        $entradas = 0;

        foreach ($recepciones as $fila) {
            $aprobada = max(0, (int) ($fila['cantidad_aprobada'] ?? 0));
            $distribucion = Distribucion_por_tallas::whereKey($fila['distribucion_id'] ?? null)
                ->lockForUpdate()
                ->first();
            if (!$distribucion) {
                continue;
            }

            // Material procesado: la fila de distribución es de la OP, así que
            // su cantidad recibida ya dice cuánto metió esta OP en bodega.
            if ($distribucion->material_id) {
                $diferencia = $aprobada - (int) ($distribucion->cantidad_recibida_buena ?? 0);
                if ($diferencia === 0) {
                    continue;
                }

                $material = Material::whereKey($distribucion->material_id)->lockForUpdate()->first();
                if ($material) {
                    $existencia = round((float) ($material->existencia_actual ?? 0), 2);
                    $nueva = round($existencia + $diferencia, 2);
                    $material->update(['existencia_actual' => $nueva]);

                    $this->registrarMovimientoExistencia(
                        $material,
                        $existencia,
                        $nueva,
                        $diferencia > 0 ? 'entrada' : 'salida',
                        ($diferencia > 0 ? 'Entrada de material producido' : 'Corrección de la recepción')
                            . ' — OP ' . $identificador
                    );
                }

                $distribucion->update([
                    'cantidad_recibida_buena' => $aprobada,
                    'cantidad_pendiente_reparacion' => max(0, (int) ($fila['cantidad_en_reparacion'] ?? 0)),
                ]);

                $entradas++;
                continue;
            }

            if (!$distribucion->producto_id) {
                continue;
            }

            // Producto: la fila de la talla la comparten todas las OPs que la
            // producen, así que lo que esta OP ya metió se mide contra su
            // propio histórico de movimientos, no contra la fila.
            $diferencia = $aprobada - ProductoMovimiento::unidadesDeOrden(
                (int) $distribucion->producto_id,
                (string) $distribucion->talla,
                (int) $orden->id
            );
            if ($diferencia === 0) {
                continue;
            }

            $anterior = (int) ($distribucion->cantidad_recibida_buena ?? 0);
            $nueva = max(0, $anterior + $diferencia);

            $distribucion->update(['cantidad_recibida_buena' => $nueva]);

            ProductoMovimiento::registrar(
                (int) $distribucion->producto_id,
                (string) $distribucion->talla,
                $anterior,
                $nueva,
                (int) $orden->id,
                ($diferencia > 0 ? 'Recepción de calidad' : 'Corrección de la recepción')
                    . ' — OP ' . $identificador
            );

            $entradas++;
        }

        return $entradas;
    }

    /**
     * Valida y normaliza las filas de recepción enviadas desde el modal.
     * Cada fila corresponde a una talla distribuida en la OP; la suma de las
     * tres cantidades de calidad debe ser igual a la cantidad esperada de esa
     * talla, y el producto debe pertenecer a la OP.
     *
     * Si se recibe una fecha de compromiso general, se aplica a todas las
     * tallas con pares en reparación para que compartan la misma fecha.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recepcionesDeCalidad(
        OrdenProduccion $orden,
        array $filas,
        ?string $fechaCompromisoGeneral = null
    ): array {
        $distribuciones = $orden->distribucionesPorTallas()->with('material')->get()->keyBy('id');
        if ($distribuciones->isEmpty()) {
            return [];
        }

        $productosOp = $orden->productos()->pluck('productos.id')->map(fn ($id) => (int) $id)->all();
        $normalizadas = [];
        $vistas = [];

        foreach ($filas as $fila) {
            $distribucion = $distribuciones->get((int) ($fila['distribucion_id'] ?? 0));
            if (!$distribucion) {
                throw ValidationException::withMessages([
                    'recepciones' => 'Una de las filas de recepción no pertenece a esta orden de producción.',
                ]);
            }

            // El objetivo sale de la distribución: producto en una OP normal,
            // material procesado en una OP de materiales.
            $materialId = (int) ($distribucion->material_id ?? 0) ?: null;
            $productoId = $materialId
                ? null
                : ((int) ($distribucion->producto_id ?? 0)
                    ?: (int) ($orden->producto_referencia_id ?? 0)
                    ?: (count($productosOp) === 1 ? (int) $productosOp[0] : 0));

            if (!$materialId && !empty($productosOp) && !in_array($productoId, $productosOp, true)) {
                throw ValidationException::withMessages([
                    'recepciones' => "La talla {$distribucion->talla} no tiene un producto asociado en la OP.",
                ]);
            }

            $etiqueta = $materialId
                ? ('Material ' . ($distribucion->material?->nombre_base ?? '#' . $materialId))
                : ('Talla ' . $distribucion->talla);

            $aprobada = (int) ($fila['cantidad_aprobada'] ?? 0);
            $reparacion = (int) ($fila['cantidad_en_reparacion'] ?? 0);
            $noRecuperable = (int) ($fila['cantidad_no_recuperable'] ?? 0);
            // Una sola fecha de compromiso para todo lo que queda en reparación.
            $fechaCompromiso = $fechaCompromisoGeneral ?: ($fila['fecha_compromiso'] ?? null);
            $suma = $aprobada + $reparacion + $noRecuperable;
            $esperada = (int) $distribucion->cantidad_planificada;

            if ($suma > $esperada) {
                throw ValidationException::withMessages([
                    'recepciones' => "{$etiqueta}: la suma ({$suma}) supera la cantidad esperada ({$esperada}).",
                ]);
            }

            // Lo que se va a reparación necesita una fecha de compromiso pendiente.
            if ($reparacion > 0 && empty($fechaCompromiso)) {
                throw ValidationException::withMessages([
                    'recepciones' => "{$etiqueta}: indique la fecha de compromiso pendiente para los {$reparacion} par(es) en reparación.",
                ]);
            }

            $clave = ($materialId ? 'material:' . $materialId : 'producto:' . $productoId) . '|' . $distribucion->talla;
            if (isset($vistas[$clave])) {
                throw ValidationException::withMessages([
                    'recepciones' => "{$etiqueta} está repetido en la recepción.",
                ]);
            }
            $vistas[$clave] = true;

            $normalizadas[$distribucion->id] = [
                'distribucion_id' => $distribucion->id,
                'producto_id' => $productoId ?: null,
                'material_id' => $materialId,
                'talla' => $distribucion->talla,
                'cantidad_esperada' => $esperada,
                'cantidad_recibida' => $suma,
                'cantidad_aprobada' => $aprobada,
                'cantidad_en_reparacion' => $reparacion,
                'cantidad_no_recuperable' => $noRecuperable,
                'fecha_compromiso' => $fechaCompromiso ?: null,
            ];
        }

        foreach ($distribuciones as $distribucion) {
            if (!isset($normalizadas[$distribucion->id])) {
                $etiqueta = $distribucion->material_id
                    ? ('el material ' . ($distribucion->material?->nombre_base ?? '#' . $distribucion->material_id))
                    : ('la talla ' . $distribucion->talla);
                throw ValidationException::withMessages([
                    'recepciones' => "Falta registrar la recepción de {$etiqueta}.",
                ]);
            }
        }

        return array_values($normalizadas);
    }

    /**
     * La recepción está completa cuando cada talla registró exactamente lo
     * esperado y no quedó ningún par en reparación: ya no hay nada pendiente
     * del taller, así que la OP se puede cerrar.
     */
    private function recepcionCompleta(array $recepciones): bool {
        if (empty($recepciones)) {
            return false;
        }

        foreach ($recepciones as $fila) {
            if ((int) ($fila['cantidad_en_reparacion'] ?? 0) > 0) {
                return false;
            }

            if ((int) ($fila['cantidad_recibida'] ?? 0) !== (int) ($fila['cantidad_esperada'] ?? 0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lleva los compromisos de reparación de la OP: cada talla que queda en
     * reparación abre un episodio con su fecha de compromiso pendiente y cada
     * episodio nuevo (o con fecha cambiada) deja dos avisos programados.
     * Cuando la talla se queda sin pares en reparación, su episodio abierto
     * se marca como atendido.
     *
     * @return int cantidad de compromisos avisados
     */
    private function registrarCompromisosReparacion(OrdenProduccion $orden, array $recepciones): int {
        $avisos = 0;

        foreach ($recepciones as $fila) {
            $enReparacion = (int) ($fila['cantidad_en_reparacion'] ?? 0);
            $productoId = $fila['producto_id'] ? (int) $fila['producto_id'] : null;
            $materialId = !empty($fila['material_id']) ? (int) $fila['material_id'] : null;
            $compromiso = CompromisoReparacion::abiertoPorTalla(
                (int) $orden->id,
                $fila['talla'],
                $productoId,
                $materialId
            );

            if ($enReparacion === 0) {
                $compromiso?->update(['atendido' => true]);
                continue;
            }

            // En un borrador puede no haberse indicado todavía la fecha. No se
            // crea un compromiso sin fecha; si ya existe, se conserva la suya y
            // solo se actualiza la cantidad pendiente.
            if (empty($fila['fecha_compromiso'])) {
                $compromiso?->update(['cantidad_en_reparacion' => $enReparacion]);
                continue;
            }

            $nuevo = $compromiso === null;
            $cambioFecha = ! $nuevo
                && $compromiso->fecha_compromiso?->toDateString() !== (string) $fila['fecha_compromiso'];

            $datos = [
                'orden_produccion_id'    => $orden->id,
                'producto_referencia_id' => $productoId,
                'material_referencia_id' => $materialId,
                'talla'                  => $fila['talla'],
                'cantidad_en_reparacion' => $enReparacion,
                'fecha_compromiso'       => $fila['fecha_compromiso'],
                'atendido'               => false,
            ];

            if ($nuevo) {
                $compromiso = CompromisoReparacion::create($datos);
            } else {
                $compromiso->update($datos);
            }

            if ($nuevo || $cambioFecha) {
                $this->avisarCompromisoReparacion($orden, $compromiso);
                $avisos++;
            }
        }

        return $avisos;
    }

    /**
     * Un aviso dos días antes del compromiso y otro el día del compromiso.
     */
    private function avisarCompromisoReparacion(OrdenProduccion $orden, CompromisoReparacion $compromiso): void {
        if (! $compromiso->fecha_compromiso) {
            return;
        }

        $identificador = $orden->numero_op ?? ('OP #' . $orden->id);
        $detalle = $compromiso->cantidad_en_reparacion . ' par(es) en reparación'
            . ($compromiso->talla ? ' (talla ' . $compromiso->talla . ')' : '');
        $vencimiento = $compromiso->fecha_compromiso->toDateString();
        $recordatorio = $compromiso->fecha_compromiso->copy()->subDays(2)->toDateString();

        $notificaciones = app(\Alejo\Notificaciones\NotificacionesManager::class);
        $notificaciones->crear(
            $identificador . ': faltan 2 días para el compromiso de reparación — ' . $detalle
                . '. Fecha comprometida: ' . $vencimiento . '.',
            'media',
            $orden->user_id,
            $recordatorio
        );
        $notificaciones->crear(
            $identificador . ': vence hoy el compromiso de reparación — ' . $detalle . '.',
            'alta',
            $orden->user_id,
            $vencimiento
        );
    }

    public function syncDistribucion(Request $request, $id): RedirectResponse {
        $permissions = Myhelp::EscribirEnLog($this, ' Begin SYNC-DISTRIBUCION:OrdenProduccions');
        DB::beginTransaction();

        $OrdenProduccion = OrdenProduccion::findOrFail($id)->load('estadoOp');

        if ($OrdenProduccion->estadoOp && strtolower(trim($OrdenProduccion->estadoOp->nombre)) === 'cerrada') {
            DB::rollBack();
            return back()->withErrors([
                'distribucion_tallas' => 'No se permite editar la distribución de tallas de una Orden de Producción en estado Cerrada.',
            ]);
        }

        $this->sincronizarTallas($OrdenProduccion, $request->input('distribucion_tallas', []), false);

        DB::commit();
        $this->invalidarCache();
        $identificador = $OrdenProduccion->numero_op ?? $OrdenProduccion->id;
        Myhelp::EscribirEnLog($this, 'SYNC-DISTRIBUCION:OrdenProduccions EXITOSO', 'OrdenProduccion id:' . $OrdenProduccion->id . ' | ' . $identificador, false);
        return back()->with('success', __('app.label.updated_successfully2', ['nombre' => $identificador]));
    }

    /**
     * Una OP de materiales no maneja tallas: crea una fila de distribución por
     * material procesado con su cantidad. Esa fila es la que usa la recepción
     * de calidad para registrar lo aprobado, en reparación o no recuperable.
     *
     * @param  array<int, array{cantidad: int}>  $materialesPivot
     */
    private function sincronizarDistribucionMateriales(OrdenProduccion $orden, array $materialesPivot): void
    {
        $existentes = $orden->distribucionesPorTallas()
            ->whereNotNull('material_id')
            ->get()
            ->groupBy('material_id');

        foreach ($materialesPivot as $materialId => $fila) {
            $distribucion = $existentes->get($materialId)?->shift()
                ?? new Distribucion_por_tallas(['material_id' => $materialId]);

            $distribucion->fill([
                'producto_id' => null,
                'material_id' => $materialId,
                'talla' => null,
                'cantidad_planificada' => (int) $fila['cantidad'],
            ]);
            $distribucion->save();

            $orden->distribucionesPorTallas()->syncWithoutDetaching([$distribucion->id]);
        }

        // Si un material dejó de formar parte de la OP, su fila se elimina solo
        // cuando todavía no tiene recepción ni compromiso asociado.
        foreach ($existentes as $materialId => $sobrantes) {
            if (array_key_exists($materialId, $materialesPivot)) {
                continue;
            }

            foreach ($sobrantes as $distribucion) {
                $tieneHistorial = $distribucion->cantidad_recibida_buena !== null
                    || $distribucion->cantidad_pendiente_reparacion !== null
                    || RecepcionCalidad::where('orden_produccion_id', $orden->id)
                        ->where('material_referencia_id', $materialId)
                        ->exists()
                    || CompromisoReparacion::where('orden_produccion_id', $orden->id)
                        ->where('material_referencia_id', $materialId)
                        ->exists();

                if ($tieneHistorial) {
                    continue;
                }

                $orden->distribucionesPorTallas()->detach($distribucion->id);
                $distribucion->delete();
            }
        }
    }

    /**
     * Sincroniza las tallas de una orden vía pivote: actualiza las que traen id,
     * crea+vincula las nuevas y desvincula (sin borrar) las que ya no vienen.
     * Con $conPlanificada en true también actualiza cantidad_planificada.
     */
    private function sincronizarTallas(OrdenProduccion $orden, array $tallas, bool $conPlanificada, $grupoNuevo = null): array {
        $conservados = [];
        $aEnteroONulo = function ($valor) {
            if ($valor === '' || $valor === null) {
                return null;
            }
            return (int) $valor;
        };
        foreach ($tallas as $talla) {
            if (!empty($talla['id'])) {
                $distribucion = Distribucion_por_tallas::find($talla['id']);
                if ($distribucion) {
                    $datos = [
                        'talla' => $talla['talla'] ?? $distribucion->talla,
                    ];
                    // Las cantidades de recepción solo se tocan cuando el
                    // formulario las envía: editar la OP no puede borrar lo ya
                    // recibido en una talla que comparte con otra OP.
                    if (array_key_exists('cantidad_recibida_buena', $talla)) {
                        $datos['cantidad_recibida_buena'] = $aEnteroONulo($talla['cantidad_recibida_buena']);
                    }
                    if (array_key_exists('cantidad_pendiente_reparacion', $talla)) {
                        $datos['cantidad_pendiente_reparacion'] = $aEnteroONulo($talla['cantidad_pendiente_reparacion']);
                    }
                    if ($conPlanificada && array_key_exists('cantidad_planificada', $talla)) {
                        $datos['cantidad_planificada'] = (int) ($talla['cantidad_planificada'] ?? 0);
                    }
                    if (empty($distribucion->producto_id) && !empty($talla['producto_id'])) {
                        $datos['producto_id'] = (int) $talla['producto_id'];
                    }
                    if (empty($distribucion->material_id) && !empty($talla['material_id'])) {
                        $datos['material_id'] = (int) $talla['material_id'];
                    }
                    $recibidaAnterior = (int) ($distribucion->cantidad_recibida_buena ?? 0);
                    $distribucion->update($datos);
                    $this->vincularTallaAlProducto($distribucion);
                    $this->registrarMovimientoDeTallaEditada(
                        $distribucion,
                        $recibidaAnterior,
                        (int) ($distribucion->cantidad_recibida_buena ?? 0),
                        $orden
                    );
                    $conservados[] = $distribucion->id;
                }
                continue;
            }
            if (empty($talla['talla']) && empty($talla['cantidad_planificada']) && empty($talla['cantidad_recibida_buena']) && empty($talla['cantidad_pendiente_reparacion'])) {
                continue;
            }
            $nueva = Distribucion_por_tallas::create([
                'grupo' => $grupoNuevo,
                'producto_id' => $talla['producto_id'] ?? null,
                'material_id' => $talla['material_id'] ?? null,
                'talla' => $talla['talla'] ?? null,
                'cantidad_planificada' => (int) ($talla['cantidad_planificada'] ?? 0),
                'cantidad_recibida_buena' => $aEnteroONulo($talla['cantidad_recibida_buena'] ?? null),
                'cantidad_pendiente_reparacion' => $aEnteroONulo($talla['cantidad_pendiente_reparacion'] ?? null),
            ]);
            $this->vincularTallaAlProducto($nueva);
            $this->registrarMovimientoDeTallaEditada(
                $nueva,
                0,
                (int) ($nueva->cantidad_recibida_buena ?? 0),
                $orden
            );
            $conservados[] = $nueva->id;
        }
        $orden->distribucionesPorTallas()->sync($conservados);
        return $conservados;
    }

    /**
     * La talla de una OP también es la talla de su producto: se enlaza en
     * distribucion_producto para que la página del producto y su modal de
     * tallas la muestren y las próximas OPs reutilicen la misma fila.
     */
    private function vincularTallaAlProducto(Distribucion_por_tallas $distribucion): void {
        if (empty($distribucion->producto_id) || !empty($distribucion->material_id)) {
            return;
        }

        $distribucion->productos()->syncWithoutDetaching([(int) $distribucion->producto_id]);
    }

    /**
     * El editor de distribución por tallas también puede digitar la cantidad
     * recibida de un producto: ese cambio queda en el histórico igual que el de
     * una recepción, atribuido a la OP que lo editó.
     */
    private function registrarMovimientoDeTallaEditada(
        Distribucion_por_tallas $distribucion,
        int $existenciaAnterior,
        int $existenciaNueva,
        OrdenProduccion $orden
    ): void {
        if (!$distribucion->producto_id || $existenciaAnterior === $existenciaNueva) {
            return;
        }

        ProductoMovimiento::registrar(
            (int) $distribucion->producto_id,
            (string) $distribucion->talla,
            $existenciaAnterior,
            $existenciaNueva,
            (int) $orden->id,
            'Ajuste de la distribución por tallas — OP ' . ($orden->numero_op ?? $orden->id)
        );
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */

    public function destroy($OrdenProduccionid) {
        Myhelp::EscribirEnLog($this, 'DELETE:OrdenProduccions');

        $OrdenProduccion = OrdenProduccion::findOrFail($OrdenProduccionid);
        $identificador = $OrdenProduccion->numero_op ?? $OrdenProduccion->id;

        if (RecepcionCalidad::where('orden_produccion_id', $OrdenProduccion->id)->exists()) {
            return back()->with('error', "No es posible borrar la OP {$identificador} porque tiene recepciones asociadas.");
        }

        // Las filas del kit tienen llave foránea a la OP: se eliminan primero
        // para que la OP pueda borrarse.
        $materialesAfectados = $this->compromisos->materialesDeOrden($OrdenProduccion);
        $this->compromisos->eliminarParaOrden((int) $OrdenProduccion->id);
        KitProceso::where('orden_produccion_id', $OrdenProduccion->id)->delete();
        $OrdenProduccion->delete();
        $this->compromisos->sincronizarMateriales($materialesAfectados);

        $this->invalidarCache();
        Myhelp::EscribirEnLog($this, 'DELETE:OrdenProduccions', 'OrdenProduccion id:' . $OrdenProduccionid . ' | ' . $identificador . ' borrado', false);
        return back()->with('success', __('app.label.deleted_successfully', ['name' => $identificador]));
    }

    public function destroyBulk(Request $request) {
        $ids = (array) $request->input('id', []);

        // Las OPs con recepciones asociadas tienen FK RESTRICT: se excluyen del
        // borrado masivo en lugar de tumbar la operación completa.
        $conRecepciones = RecepcionCalidad::whereIn('orden_produccion_id', $ids)
            ->distinct()
            ->pluck('orden_produccion_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $deletables = array_values(array_diff(array_map('intval', $ids), $conRecepciones));

        if (!$deletables) {
            return back()->with('error', 'No es posible borrar las OPs seleccionadas porque tienen recepciones asociadas.');
        }

        $materialesAfectados = [];
        foreach (OrdenProduccion::whereIn('id', $deletables)->get() as $orden) {
            $materialesAfectados = array_merge($materialesAfectados, $this->compromisos->materialesDeOrden($orden));
        }

        foreach ($deletables as $opId) {
            $this->compromisos->eliminarParaOrden((int) $opId);
        }

        KitProceso::whereIn('orden_produccion_id', $deletables)->delete();
        OrdenProduccion::whereIn('id', $deletables)->delete();
        $this->compromisos->sincronizarMateriales($materialesAfectados);

        $this->invalidarCache();

        $nombre = count($deletables) . ' ' . __('app.label.user');
        if ($conRecepciones) {
            return back()->with(
                'warning',
                'Se borraron ' . $nombre . ' orden(es). No es posible borrar ' . count($conRecepciones)
                    . ' OP(s) porque tienen recepciones asociadas.'
            );
        }

        return back()->with('success', __('app.label.deleted_successfully', ['name' => $nombre]));
    }
    //FIN : STORE - UPDATE - DELETE

}
