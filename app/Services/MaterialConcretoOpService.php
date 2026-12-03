<?php

namespace App\Services;

use App\Models\Material;
use App\Models\OrdenProduccion;
use App\Models\OrdenProduccionMaterialConcreto;
use App\Models\Producto;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Material concreto por línea base y talla, dentro de una OP.
 *
 * La ficha declara la base de la familia (COM-CAP-078) porque allí solo importa
 * el consumo por par; el material que se gasta es el hijo de la talla que la
 * orden pidió (COM-CAP-078-33 para la talla 33), así que no hay nada que elegir:
 * la distribución por tallas de la OP decide. Esta clase resuelve ese vínculo,
 * lo guarda y lo reparte para que el kit, los compromisos, los faltantes, el
 * descuento en taller y los costos trabajen siempre con el hijo de cada talla.
 *
 * Una ficha también puede declarar un material huérfano (sin base arriba). Ese
 * no tiene hijos: la OP lo consume tal como está y se le descuenta su propia
 * existencia.
 */
class MaterialConcretoOpService
{
    /** Familia de un material: el código sin su último tramo (COM-CAP-055-34 => COM-CAP-055). */
    public static function familiaDe(?Material $material): string
    {
        return $material === null ? '' : (string) Material::familiaDeCodigo($material->codigo_material);
    }

    /**
     * Forma de comparar tallas: en minúscula y sin espacios, para que la talla de
     * la distribución y la del material coincidan aunque se escribieran distinto.
     */
    public static function normalizarTalla(mixed $talla): string
    {
        return mb_strtolower(trim((string) $talla));
    }

    /**
     * Talla de un material concreto: la que declara en su variante de talla y, si
     * no tiene, el número final de su código (COM-CAP-078-33 es la talla 33).
     */
    public static function tallaDe(Material $material): string
    {
        $declarada = trim((string) $material->talla_tamano);

        if ($declarada !== '') {
            return self::normalizarTalla(explode(',', $declarada)[0]);
        }

        $tramos = explode('-', (string) Material::normalizarCodigo($material->codigo_material));
        $ultimo = (string) end($tramos);

        return count($tramos) >= 4 && ctype_digit($ultimo) ? self::normalizarTalla($ultimo) : '';
    }

    /**
     * La talla que un material objetivo trae por sí mismo: la que declara en su
     * variante o la del último tramo de su código. Una base no trae ninguna —se
     * produce en todas sus tallas y las pone la distribución—, así que sus unidades
     * quedan bajo la talla vacía, como siempre.
     */
    public function tallaDelObjetivo(Material $objetivo): string
    {
        return $objetivo->generico ? '' : self::tallaDe($objetivo);
    }

    /**
     * Las tallas que traen varios materiales objetivo, para el formulario, que aún
     * no los tiene cargados: material_id => talla ('' cuando no trae ninguna).
     *
     * @param  list<int>  $materialIds
     * @return array<int, string>
     */
    public function tallasDeObjetivos(array $materialIds): array
    {
        $ids = array_values(array_unique(array_filter($materialIds)));

        if (empty($ids)) {
            return [];
        }

        return Material::query()
            ->whereIn('id', $ids)
            ->get(['id', 'codigo_material', 'generico', 'talla_tamano'])
            ->mapWithKeys(fn (Material $objetivo) => [
                (int) $objetivo->id => $this->tallaDelObjetivo($objetivo),
            ])
            ->all();
    }

    /**
     * Hijo de la familia que corresponde a una talla. La talla 33 y la 033 son la
     * misma; una talla sin número ("Única") solo coincide con otra igual.
     *
     * @param  Collection<int, Material>  $hijos
     */
    public static function hijoDeTalla(Collection $hijos, string $talla): ?Material
    {
        if ($talla === '') {
            return null;
        }

        return $hijos->first(fn (Material $hijo): bool => self::mismaTalla(self::tallaDe($hijo), $talla));
    }

    private static function mismaTalla(string $una, string $otra): bool
    {
        return $una === $otra
            || (ctype_digit($una) && ctype_digit($otra) && (int) $una === (int) $otra);
    }

    /**
     * Hijos de las bases (no genéricos y activos) agrupados por familia.
     *
     * @return Collection<string, Collection<int, Material>>
     */
    public function concretosPorFamilia(): Collection
    {
        return Material::query()
            ->with('variants')
            ->where('generico', false)
            ->where('estado', 'Activo')
            ->orderBy('codigo_material')
            ->get(['id', 'codigo_material', 'nombre_base', 'nombre_material', 'codigo_categoria', 'codigo_base', 'unidad_inventario', 'existencia_actual', 'talla_tamano'])
            ->groupBy(fn (Material $material): string => self::familiaDe($material));
    }

    /**
     * Solo las familias pedidas, listas para armar los selectores de la OP.
     * El color o la talla de un material concreto vive en sus variantes.
     *
     * @param  list<string>  $familias
     * @return Collection<string, Collection<int, Material>>
     */
    public function concretosDeFamilias(array $familias): Collection
    {
        $todas = $this->concretosPorFamilia();

        return collect($familias)
            ->filter()
            ->unique()
            ->mapWithKeys(fn (string $familia) => [$familia => $todas->get($familia, collect())])
            ->reject(fn (Collection $grupo): bool => $grupo->isEmpty());
    }

    /**
     * Nombre con el que un material concreto aparece en los selectores: su
     * código y, si las tiene, sus variantes (COM-CAP-055-34 · Negro).
     *
     * La talla se omite cuando el código ya la muestra en su último tramo: el
     * hijo de una familia lleva la talla ahí (COM-CAP-078-35 es la 35), así que
     * "COM-CAP-078-35 · 35" repite lo mismo dos veces. Una talla que no está en
     * el código (SUE-EVA-001 · Grande) se conserva, porque ahí sí aporta.
     */
    public function nombreConcreto(Material $material): string
    {
        $codigo = (string) $material->codigo_material;
        $talla = self::normalizarTalla(self::tallaDe($material));
        $ultimo = self::ultimoTramo($codigo);

        // Solo se descarta la variante cuando la talla está en el código y en la
        // variante: así una talla declarada en talla_tamano que el código no
        // refleja sigue viéndose.
        $enElCodigo = $talla !== '' && $ultimo !== '' && self::mismaTalla($ultimo, $talla);

        $variantes = $material->variants
            ? $material->variants
                ->pluck('nombre')
                ->filter()
                ->reject(fn (string $nombre): bool => $enElCodigo && self::mismaTalla(self::normalizarTalla($nombre), $talla))
                ->implode(' / ')
            : '';

        return trim($codigo . ($variantes !== '' ? ' · ' . $variantes : ''));
    }

    /**
     * Último tramo del código normalizado: la talla de un hijo (COM-CAP-078-35
     * => 35). Vacío cuando el código no llega a tenerla.
     */
    private static function ultimoTramo(string $codigo): string
    {
        $tramos = explode('-', (string) Material::normalizarCodigo($codigo));

        return count($tramos) >= 4 ? self::normalizarTalla(end($tramos)) : '';
    }

    /**
     * Materiales declarados en la ficha del objetivo (producto o material
     * procesado), en el orden en que los lee el kit de la OP. Las líneas
     * genéricas se reparten entre los hijos de las tallas de la orden; un
     * huérfano se consume tal como está.
     *
     * @return array<int, Material>
     */
    public function lineasDeObjetivo(Producto|Material $objetivo): array
    {
        // La receta de un hijo procesado es la de su base: se escribe una vez en la
        // familia y cada talla gasta lo suyo.
        $ficha = $objetivo instanceof Material
            ? $objetivo->fichaAplicable()
            : $objetivo->fichaTecnica?->first();

        if (!$ficha) {
            return [];
        }

        $lineas = [];
        foreach ($ficha->materiales as $fila) {
            $material = $fila->material;
            if (!$material) {
                continue;
            }

            $lineas[(int) $fila->material_componente_id] = $material;
        }

        return $lineas;
    }

    /**
     * Resuelve los materiales que la OP va a gastar y devuelve el mapa
     * [tipo de objetivo][objetivo][genérico][talla] = concreto.
     *
     * No hay nada que elegir: cada talla pedida gasta el hijo de esa talla, así
     * que la orden necesita tantos hijos como tallas tenga. Con $exigir en true
     * cada talla necesita el suyo y ninguno de los materiales que se van a gastar
     * puede quedar sin precio, porque la OP se costearía en cero; con $exigir en
     * false (borradores) se resuelve lo que se pueda sin reclamar nada.
     *
     * @param  list<int>  $productoIds
     * @param  list<int>  $materialObjetivoIds
     * @param  array<string, array<int, array<string, float>>>  $unidadesPorTalla  [tipo][objetivo][talla] = unidades
     * @return array<string, array<int, array<int, array<string, int>>>>
     */
    public function validar(array $productoIds, array $materialObjetivoIds, array $unidadesPorTalla, bool $exigir): array
    {
        $concretosPorFamilia = $this->concretosPorFamilia();
        $mapa = [];
        $sinTallas = [];
        $sinFicha = [];
        $familiasVacias = [];
        $faltantes = [];
        // Materiales que la OP va a gastar de verdad: el hijo de cada talla en las
        // líneas genéricas y el material de la propia ficha en las demás.
        $gastados = [];

        foreach ($this->objetivos($productoIds, $materialObjetivoIds) as [$tipo, $objetivo]) {
            $lineas = $this->lineasDeObjetivo($objetivo);
            if (empty($lineas)) {
                // Un material procesado sin receta —ni propia ni de su base— no tiene
                // con qué costear y no gasta nada: la orden le subiría la existencia
                // de la nada. A un producto sin ficha se le perdona el vacío.
                if ($objetivo instanceof Material) {
                    $sinFicha[] = $this->nombreObjetivo($objetivo) . $this->dóndeVaLaFicha($objetivo);
                }

                continue;
            }

            $nombreObjetivo = $this->nombreObjetivo($objetivo);
            $tallas = $this->tallasPedidas($unidadesPorTalla[$tipo][$objetivo->id] ?? []);

            foreach ($lineas as $lineaId => $linea) {
                // Un huérfano y un hijo concreto no se derivan: se gastan tal cual en
                // todas las unidades, así que su propio precio es el que tiene que
                // existir.
                if (!$linea->generico) {
                    $gastados[] = (int) $lineaId;

                    continue;
                }

                if (empty($tallas)) {
                    $sinTallas[] = $nombreObjetivo;

                    continue;
                }

                $familia = self::familiaDe($linea);
                $hijos = $concretosPorFamilia->get($familia, collect());

                if ($hijos->isEmpty()) {
                    $familiasVacias[] = $familia . ' de ' . $nombreObjetivo;

                    continue;
                }

                foreach ($tallas as $talla) {
                    $hijo = self::hijoDeTalla($hijos, $talla);

                    if (!$hijo) {
                        $faltantes[] = $familia . ' talla ' . $talla . ' de ' . $nombreObjetivo;

                        continue;
                    }

                    $mapa[$tipo][$objetivo->id][$lineaId][$talla] = (int) $hijo->id;
                    $gastados[] = (int) $hijo->id;
                }
            }
        }

        $sinPrecio = $exigir ? $this->materialesSinPrecio($gastados) : [];

        if ($exigir && (!empty($sinTallas) || !empty($sinFicha) || !empty($familiasVacias) || !empty($faltantes) || !empty($sinPrecio))) {
            $mensajes = [];

            if ($sinFicha) {
                $mensajes[] = 'Estos materiales procesados no tienen ficha técnica, así que la orden no sabría qué '
                    . 'gastan ni cuánto cuestan: ' . implode(', ', array_unique($sinFicha))
                    . '. Anote la receta antes de registrar la OP.';
            }
            if ($sinTallas) {
                $mensajes[] = 'Sin tallas asignadas no se sabe qué material se gasta: '
                    . implode(', ', array_unique($sinTallas)) . '.';
            }
            if ($familiasVacias) {
                $mensajes[] = 'Estas familias no tienen ningún material hijo registrado: '
                    . implode(', ', array_unique($familiasVacias))
                    . '. Cree los hijos con sus tallas antes de registrar la OP.';
            }
            if ($faltantes) {
                $mensajes[] = 'Cada talla pedida necesita su propio material hijo y falta el de: '
                    . implode(', ', array_unique($faltantes)) . '.';
            }
            if ($sinPrecio) {
                $mensajes[] = 'Estos materiales no tienen un precio registrado que la orden pueda costear: '
                    . implode(', ', $sinPrecio)
                    . '. Quedarían en cero, así que registre el precio del material antes de registrar la OP.';
            }

            throw ValidationException::withMessages([
                'materiales_concretos' => implode(' ', $mensajes),
            ]);
        }

        return $mapa;
    }

    /**
     * Tallas de la orden que sí gastan material, con la forma en que se comparan
     * contra los hijos. Las unidades sin talla (la cantidad de un material
     * procesado, una distribución sin tallas) no sirven para derivar el hijo, así
     * que se descartan y el objetivo queda como «sin tallas».
     *
     * @param  array<string, float>  $unidades
     * @return list<string>
     */
    private function tallasPedidas(array $unidades): array
    {
        $tallas = [];

        foreach ($unidades as $talla => $cantidad) {
            if ((float) $cantidad <= 0) {
                continue;
            }

            $normalizada = self::normalizarTalla($talla);

            if ($normalizada === '') {
                continue;
            }

            foreach ($tallas as $yaAnotada) {
                if (self::mismaTalla($yaAnotada, $normalizada)) {
                    continue 2;
                }
            }

            $tallas[] = $normalizada;
        }

        return $tallas;
    }

    /**
     * Unidades de cada talla por objetivo de una OP guardada:
     * [tipo][objetivo][talla] = unidades.
     *
     * Las unidades sin talla (las de un material procesado, las de una
     * distribución sin producto o las de una OP anterior a la distribución)
     * quedan bajo la talla vacía.
     *
     * @return array<string, array<int, array<string, float>>>
     */
    public function unidadesPorTalla(OrdenProduccion $op): array
    {
        $producto = OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO;
        $material = OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL;
        $distribuciones = $op->relationLoaded('distribucionesPorTallas')
            ? $op->distribucionesPorTallas
            : $op->distribucionesPorTallas()->get();

        $unidades = [];
        $sinObjetivo = [];

        foreach ($distribuciones as $distribucion) {
            $talla = self::normalizarTalla($distribucion->talla);
            $cantidad = (float) ($distribucion->cantidad_planificada ?? 0);
            $materialId = (int) ($distribucion->material_id ?? 0);

            if ($materialId > 0) {
                $unidades[$material][$materialId][$talla] = ($unidades[$material][$materialId][$talla] ?? 0) + $cantidad;

                continue;
            }

            $productoId = (int) ($distribucion->producto_id ?? 0);

            if ($productoId > 0) {
                $unidades[$producto][$productoId][$talla] = ($unidades[$producto][$productoId][$talla] ?? 0) + $cantidad;
            } else {
                $sinObjetivo[$talla] = ($sinObjetivo[$talla] ?? 0) + $cantidad;
            }
        }

        $destino = (int) ($op->producto_referencia_id ?? $op->productos->first()?->id ?? 0);

        foreach ($sinObjetivo as $talla => $cantidad) {
            if ($destino > 0) {
                $unidades[$producto][$destino][$talla] = ($unidades[$producto][$destino][$talla] ?? 0) + $cantidad;
            }
        }

        // La cantidad del pivote manda sobre la distribución para los materiales
        // procesados, igual que en CostoMaterialOpService::cantidadesPorMaterial.
        foreach ($op->materiales as $materialProcesado) {
            $cantidad = (float) ($materialProcesado->pivot->cantidad ?? 0);

            if ($cantidad > 0) {
                $unidades[$material][(int) $materialProcesado->id]
                    = [$this->tallaDelObjetivo($materialProcesado) => $cantidad];
            }
        }

        if (empty($unidades[$producto]) && empty($unidades[$material]) && $destino > 0) {
            $unidades[$producto][$destino] = ['' => (float) $op->cantidad_planificada];
        }

        return $unidades;
    }

    /**
     * Nombres de los materiales que la OP va a gastar sin precio usable: el que
     * aporta el método vigente (parámetro costos_promedio) sale en cero, sea porque
     * nunca se digitó uno o porque los registrados son todos 0. Es el mismo número
     * con el que la pantalla muestra el costo, para que el bloqueo del botón y el
     * rechazo del registro coincidan.
     *
     * @param  list<int>  $materialIds
     * @return list<string>
     */
    private function materialesSinPrecio(array $materialIds): array
    {
        $ids = array_values(array_unique(array_filter($materialIds)));
        if (empty($ids)) {
            return [];
        }

        // CostoMaterialOpService depende de esta clase, así que se resuelve acá y
        // no por el constructor: en el constructor habría circularidad.
        $costos = app(CostoMaterialOpService::class);
        $metodo = $costos->metodo();

        return $costos->materialesConPrecios($ids)
            ->filter(fn (Material $material): bool => $costos->precioUnitario($material, $metodo) <= 0)
            ->map(fn (Material $material): string => $material->codigo_material
                ?: ($material->nombre_mostrar ?: ('material #' . $material->id)))
            ->values()
            ->all();
    }

    /**
     * Reemplaza los materiales concretos guardados de la OP.
     *
     * @param  array<string, array<int, array<int, array<string, int>>>>  $mapa
     */
    public function guardar(int $ordenProduccionId, array $mapa): void
    {
        OrdenProduccionMaterialConcreto::query()
            ->where('orden_produccion_id', $ordenProduccionId)
            ->delete();

        $ahora = now();
        $filas = [];

        foreach ($mapa as $tipo => $porObjetivo) {
            foreach ($porObjetivo as $objetivoId => $porGenerico) {
                foreach ($porGenerico as $genericoId => $porTalla) {
                    foreach ($porTalla as $talla => $concretoId) {
                        $filas[] = [
                            'orden_produccion_id' => $ordenProduccionId,
                            'objetivo_tipo' => $tipo,
                            'objetivo_id' => (int) $objetivoId,
                            'material_generico_id' => (int) $genericoId,
                            'talla' => (string) $talla,
                            'material_concreto_id' => (int) $concretoId,
                            'created_at' => $ahora,
                            'updated_at' => $ahora,
                        ];
                    }
                }
            }
        }

        if ($filas) {
            OrdenProduccionMaterialConcreto::query()->insert($filas);
        }
    }

    /**
     * Concretos guardados de la OP: [tipo][objetivo][genérico][talla] = concreto.
     *
     * @return array<string, array<int, array<int, array<string, int>>>>
     */
    public function mapaDeOrden(OrdenProduccion $op): array
    {
        $mapa = [];

        $filas = $op->relationLoaded('concretosMateriales')
            ? $op->getRelation('concretosMateriales')
            : $op->concretosMateriales()->get();

        foreach ($filas as $fila) {
            $mapa[$fila->objetivo_tipo][(int) $fila->objetivo_id][(int) $fila->material_generico_id]
                [self::normalizarTalla($fila->talla)] = (int) $fila->material_concreto_id;
        }

        return $mapa;
    }

    /**
     * Reparte las unidades de un objetivo entre los materiales que realmente se
     * gastan por una línea de su ficha: [material_id => unidades del objetivo].
     *
     * Una línea genérica gasta el hijo de cada talla, así que sus unidades se
     * reparten tal como las pidió la orden. Un huérfano —o una línea que la OP
     * aún no resolvió— se gasta tal cual en todas.
     *
     * @param  array<string, array<int, array<int, array<string, int>>>>  $mapa
     * @param  array<string, float>  $unidades  [talla] = unidades del objetivo
     * @return array<int, float>
     */
    public function repartir(array $mapa, string $tipo, int $objetivoId, int $materialDeFicha, array $unidades): array
    {
        $total = array_sum($unidades);

        if ($total <= 0) {
            return [];
        }

        $porTalla = $mapa[$tipo][$objetivoId][$materialDeFicha] ?? null;

        if ($porTalla === null) {
            return [$materialDeFicha => $total];
        }

        // Las OPs guardadas antes de la derivación por talla tienen un único
        // concreto bajo la talla vacía: sigue siendo el que se gasta en todas.
        $heredado = (int) ($porTalla[''] ?? 0);
        $reparto = [];

        foreach ($unidades as $talla => $cantidad) {
            $materialId = (int) ($porTalla[self::normalizarTalla($talla)] ?? 0)
                ?: ($heredado ?: $materialDeFicha);

            $reparto[$materialId] = ($reparto[$materialId] ?? 0) + (float) $cantidad;
        }

        return $reparto;
    }

    /**
     * Precio de una unidad del objetivo por una línea de ficha cuya talla gasta
     * un hijo distinto: el promedio de los hijos ponderado por las unidades de
     * cada talla. Es lo que necesitan el coste de producción del producto y la
     * recepción, que trabajan por unidad y no por talla.
     *
     * @param  array<int, float>  $reparto  material_id => unidades (sale de repartir)
     * @param  callable(int): float  $precioDe
     */
    public static function precioPonderado(array $reparto, callable $precioDe): float
    {
        $unidades = array_sum($reparto);

        if ($unidades <= 0) {
            return 0.0;
        }

        $suma = 0.0;

        foreach ($reparto as $materialId => $cantidad) {
            $suma += (float) $precioDe((int) $materialId) * (float) $cantidad;
        }

        return $suma / $unidades;
    }

    /**
     * Ids de los concretos mencionados por el mapa, sin cargar los materiales.
     *
     * @param  array<string, array<int, array<int, array<string, int>>>>  $mapa
     * @return list<int>
     */
    public function idsDelMapa(array $mapa): array
    {
        return collect($mapa)
            ->flatMap(fn (array $porObjetivo) => collect($porObjetivo)->flatMap(
                fn (array $porGenerico) => collect($porGenerico)->flatMap(
                    fn (array $porTalla) => array_values($porTalla)
                )
            ))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Materiales concretos mencionados por el mapa, cargados una sola vez para
     * poder leer su nombre, unidad y existencia al armar el kit de la OP.
     *
     * @param  array<string, array<int, array<int, array<string, int>>>>  $mapa
     * @return Collection<int, Material>
     */
    public function materialesDelMapa(array $mapa): Collection
    {
        $ids = $this->idsDelMapa($mapa);

        if (empty($ids)) {
            return collect();
        }

        return Material::query()
            ->with('variants')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  list<int>  $productoIds
     * @param  list<int>  $materialObjetivoIds
     * @return iterable<array{0: string, 1: Producto|Material}>
     */
    private function objetivos(array $productoIds, array $materialObjetivoIds): iterable
    {
        if (!empty($productoIds)) {
            foreach (Producto::with('fichaTecnica.materiales.material')->whereIn('id', $productoIds)->get() as $producto) {
                yield [OrdenProduccionMaterialConcreto::OBJETIVO_PRODUCTO, $producto];
            }
        }

        if (!empty($materialObjetivoIds)) {
            foreach (Material::with('fichaTecnica.materiales.material')->whereIn('id', $materialObjetivoIds)->get() as $material) {
                yield [OrdenProduccionMaterialConcreto::OBJETIVO_MATERIAL, $material];
            }
        }
    }

    /**
     * Dónde hay que escribir la ficha que le falta a un material procesado: un hijo
     * la recibe de su base, así que el aviso señala al padre; una base o un
     * huérfano la llevan encima.
     */
    private function dóndeVaLaFicha(Material $objetivo): string
    {
        if ($objetivo->generico) {
            return '';
        }

        $familia = self::familiaDe($objetivo);

        return $familia !== '' && $familia !== Material::normalizarCodigo($objetivo->codigo_material)
            ? ' (la receta de la familia va en su base ' . $familia . ')'
            : '';
    }

    private function nombreObjetivo(Producto|Material $objetivo): string    {
        if ($objetivo instanceof Material) {
            return trim(($objetivo->codigo_material ? $objetivo->codigo_material . ' — ' : '') . $objetivo->nombre_base)
                ?: ('Material #' . $objetivo->id);
        }

        return $objetivo->Titulo_Shopify ?: ($objetivo->Codigo_interno ?: ('Producto #' . $objetivo->id));
    }
}
