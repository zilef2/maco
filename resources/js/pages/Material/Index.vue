<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import PrimaryButton from '@/components/PrimaryButton.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { computed, onMounted, reactive, ref, watch } from 'vue';

import Create from '@/pages/Material/Create.vue';
import Edit from '@/pages/Material/Edit.vue';
import Delete from '@/pages/Material/Delete.vue';
import DeleteBulk from '@/pages/Material/DeleteBulk.vue';
import ImportarMaterialModal from '@/pages/Material/ImportarMaterialModal.vue';
import HistorialMovimientos from '@/pages/Material/HistorialMovimientos.vue';
import HistorialMultiples from '@/pages/Material/HistorialMultiples.vue';
import RegistrarCompra from '@/pages/Material/RegistrarCompra.vue';
import ProyeccionMaterialModal from '@/pages/Material/ProyeccionMaterialModal.vue';
import ObservacionesMaterialModal from '@/pages/Material/ObservacionesMaterialModal.vue';

import {
    ArrowPathIcon,
    ArrowUpTrayIcon,
    ChevronDoubleLeftIcon,
    ChevronDoubleRightIcon,
    ChevronDownIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
    ChevronUpDownIcon,
    ChevronUpIcon,
    ClockIcon,
    CubeIcon,
    DocumentTextIcon,
    EllipsisVerticalIcon,
    ExclamationTriangleIcon,
    FunnelIcon,
    MagnifyingGlassIcon,
    PencilIcon,
    PlusIcon,
    ShoppingCartIcon,
    TrashIcon,
    XMarkIcon,
} from '@heroicons/vue/24/solid';

import { formatDate, zilef_nuber_format } from '@/global.ts';

// Función para formatear precios
const formatPrice = (price: any): string => {
    if (price === null || price === undefined || price === '') {
        return '—';
    }
    return zilef_nuber_format(price, 0, false);
};

const fechaCorta = (valor: any): string => String(valor ?? '').slice(0, 10);

const props = defineProps({
    materiales: { type: Array as () => any[], default: () => [] },
    total: Number,
    breadcrumbs: Array as () => Array<{ label?: string; href?: string }>,
    perPage: Number,
    title: String,
    numberPermissions: Number,
    // Los props de abajo vienen diferidos (Inertia::defer): llegan un instante
    // después del primer render. Por eso NO tienen default: `undefined` es
    // justamente "todavía no llegó" y la vista pinta su esqueleto. Un default
    // (null, [], {}) lo confundiría con "llegó vacío".
    losSelect: Object,
    columnasExcel: Array as () => any[],
    prevision: Object as () => any,
    faltantesOp: { type: Array as () => any[], default: () => [] },
    /** Órdenes de producción que todavía no se cerraron. */
    ordenesAbiertas: Array as () => any[],
    /** Por material, las OP abiertas que lo exigen. */
    opPorMaterial: Object as () => Record<string, number[]>,
    /** Inventario proyectado por material: físico + producción pendiente − compromisos. */
    proyeccionMateriales: Object as () => Record<string, any>,
    /** Cuántos materiales vinieron en la carga inicial y de cuántos en cuántos llega el resto. */
    carga: { type: Object as () => any, default: () => ({}) },
});

/** Estado de cada prop diferido: listo = ya bajó (deja de estar en undefined). */
const selectoresListos = computed(() => props.losSelect !== undefined);
const previsionLista = computed(() => props.prevision !== undefined);
const proyeccionLista = computed(() => props.proyeccionMateriales !== undefined);
const opsListas = computed(() => props.opPorMaterial !== undefined);
/** Lo que todavía viene en camino: se avisa en la cabecera, no se esconde. */
const datosPendientes = computed(() => !(selectoresListos.value && previsionLista.value
    && proyeccionLista.value && opsListas.value));

/* --------------------------------------------------------------------------
 * Tabla en cliente: la vista llega con un puñado de materiales y el resto se
 * descarga en segundo plano, en bloques, hacia `filas`. Buscar, filtrar,
 * ordenar y paginar es todo local, y una vez descargados no vuelve a pedirse
 * nada. Solo las acciones de cada fila (editar, existencia, historial,
 * eliminar) hablan con el servidor.
 * ------------------------------------------------------------------------ */

/** El bloque lo decide el server (MATERIALES_BATCH_SIZE); el 30 es el mismo default del config. */
const TAMANO_BLOQUE = Math.max(1, Number(props.carga?.lote) || 30);

const filas = ref<any[]>([...(props.materiales as any[]) ?? []]);
const totalMaterial = ref(Number(props.total ?? filas.value.length));
const cargandoResto = ref(false);

/** Tanda en curso: si los props cambian a mitad, la descarga anterior se descarta. */
let tanda = 0;

const cargarResto = async () => {
    const mia = ++tanda;
    cargandoResto.value = filas.value.length < totalMaterial.value;

    try {
        while (mia === tanda && filas.value.length < totalMaterial.value) {
            const respuesta = await fetch(
                `${route('Material.lote')}?desde=${filas.value.length}&limite=${TAMANO_BLOQUE}`,
                {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );

            if (!respuesta.ok) break;

            const payload = await respuesta.json();
            if (mia !== tanda) return;

            const nuevos = (payload.materiales ?? []) as any[];
            totalMaterial.value = Number(payload.total ?? totalMaterial.value);
            if (!nuevos.length) break;

            // Si el listado se reconstruyó a mitad de la tanda, los cortes dejan
            // de coincidir: un id repetido nunca debe entrar en la tabla.
            const vistos = new Set(filas.value.map((m: any) => m.id));
            const antes = filas.value.length;
            filas.value.push(...nuevos.filter((m: any) => !vistos.has(m.id)));

            // Un bloque que no aportó filas no avanza el offset: seguir sería
            // pedir lo mismo para siempre.
            if (filas.value.length === antes || nuevos.length < TAMANO_BLOQUE) break;
        }
    } catch {
        // Sin el resto de la lista la tabla sigue sirviendo; recargando se intenta.
    } finally {
        if (mia === tanda) cargandoResto.value = false;
    }
};

// Cada vez que Inertia repone el prop (entrada, recarga o guardado) se reinicia
// el array y la descarga, porque el listado cambió.
watch(
    () => props.materiales,
    (nuevos) => {
        filas.value = [...((nuevos as any[]) ?? [])];
        totalMaterial.value = Number(props.total ?? filas.value.length);
        cargarResto();
    },
);

onMounted(cargarResto);

const obtenerFiltrosGuardados = () => {
    try {
        const raw = localStorage.getItem('filtros_material');
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const filtrosGuardados = typeof window !== 'undefined' ? obtenerFiltrosGuardados() : null;

/** Búsqueda global de la barra: código, material, categoría, proveedor… */
const busqueda = ref(filtrosGuardados?.busqueda ?? '');

/* --------------------------------------------------------------------------
 * Filtros por columna. Cada columna tiene el suyo en su propia cabecera; los
 * de texto y los numéricos se guardan por clave de columna para que la
 * cabecera se pinte en un solo bucle.
 * ------------------------------------------------------------------------ */

/** Filtros de texto, por clave de columna. */
const textoFiltros = reactive<Record<string, string>>({
    codigo_material: filtrosGuardados?.textoFiltros?.codigo_material ?? '',
    material: filtrosGuardados?.textoFiltros?.material ?? '',
    modelo_diseno_acabado: filtrosGuardados?.textoFiltros?.modelo_diseno_acabado ?? '',
});

/** Mínimos numéricos, por clave de columna. El vacío significa «sin filtro». */
const numeroFiltros = reactive<Record<string, string>>({
    existencia_actual: filtrosGuardados?.numeroFiltros?.existencia_actual ?? '',
    proyeccion: filtrosGuardados?.numeroFiltros?.proyeccion ?? '',
    gasto_diario: filtrosGuardados?.numeroFiltros?.gasto_diario ?? '',
});

/** Estado: A de ambos, 🟢 activos, 🔴 inactivos. */
const estadoFiltro = ref<string | 'todos'>(filtrosGuardados?.estadoFiltro ?? 'Activo');
/** Procesado: A de ambos, ⚙️ procesados, ⬜ sin procesar. */
const procesadoFiltro = ref<'todos' | 'si' | 'no'>(filtrosGuardados?.procesadoFiltro ?? 'todos');
/** Último precio: A de ambos, 💰 con precio, ∅ sin precio. */
const precioFiltro = ref<string | 'sin_precio' | 'con_precio'>(filtrosGuardados?.precioFiltro ?? 'todos');
/** Qué variante maneja: todos, color, talla u otra. */
const variantesFiltro = ref<string>(filtrosGuardados?.variantesFiltro ?? 'todos');
const proveedorFiltro = ref<number | 'todos'>(filtrosGuardados?.proveedorFiltro ?? 'todos');
const unidadFiltro = ref<string | 'todos'>(filtrosGuardados?.unidadFiltro ?? 'todos');
/** Solo materiales base (el genérico de la familia), en la cabecera de Material. */
const genericoFiltro = ref(Boolean(filtrosGuardados?.genericoFiltro ?? false));

/** El único filtro que sigue en la barra junto a la búsqueda. */
const opFiltro = ref(filtrosGuardados?.opFiltro ?? 'todos');
const sortKey = ref(filtrosGuardados?.sortKey ?? 'updated_at');
const sortDir = ref<'asc' | 'desc'>(filtrosGuardados?.sortDir ?? 'desc');
const porPagina = ref<number>(filtrosGuardados?.porPagina ?? (props.perPage ?? 10));
const pagina = ref(1);

const normalizar = (valor: any): string =>
    String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();

const ESTADOS_MATERIAL = ['Activo', 'Inactivo'] as const;
type EstadoMaterial = (typeof ESTADOS_MATERIAL)[number];

/** Unifica cualquier valor histórico a los dos estados permitidos. */
const estadoNormalizado = (valor: any): EstadoMaterial => {
    const texto = normalizar(valor);
    return texto === 'activo' || texto === '1' || texto === 'true' || texto === 'si'
        ? 'Activo'
        : 'Inactivo';
};

const estaProcesado = (valor: any): boolean =>
    valor === true || valor === 1 || valor === '1' || String(valor).toLowerCase() === 'true';

/** Un material es genérico cuando el flag `generico` está activo. */
const esGenerico = (valor: any): boolean =>
    valor === true || valor === 1 || valor === '1' || String(valor).toLowerCase() === 'true';

type GrupoVariantes = {
    etiqueta: string;
    chipsClass: string;
    nombres: string[];
    extras: string;
    restantes: number;
};

const MAX_CHIPS_POR_GRUPO = 3;

/**
 * Color y talla fusionados en una columna: una fila de chips por grupo. Los nombres
 * salen de las variantes del material (los hijos de una base); si no tiene, manda lo
 * digitado en su columna. La talla es variante de tipo «variante»; «color» es el otro.
 */
const gruposVariantes = (m: any): GrupoVariantes[] => {
    const variantes: any[] = Array.isArray(m?.variants) ? m.variants : [];

    return [
        {
            etiqueta: 'Color',
            tipo: 'color',
            campo: m?.color,
            chipsClass: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300',
        },
        {
            etiqueta: 'Talla',
            tipo: 'variante',
            campo: m?.talla_tamano,
            chipsClass: 'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-500/30 dark:bg-violet-500/10 dark:text-violet-300',
        },
    ]
        .map((grupo) => {
            const deVariante: string[] = variantes
                .filter((v: any) => String(v?.tipo) === grupo.tipo)
                .map((v: any) => String(v?.nombre ?? '').trim());
            const suelto = String(grupo.campo ?? '').trim();
            const nombres: string[] = (deVariante.length ? deVariante : suelto ? [suelto] : [])
                .filter((nombre: string) => nombre !== '');

            return {
                etiqueta: grupo.etiqueta,
                chipsClass: grupo.chipsClass,
                nombres: nombres.slice(0, MAX_CHIPS_POR_GRUPO),
                extras: nombres.slice(MAX_CHIPS_POR_GRUPO).join(', '),
                restantes: Math.max(0, nombres.length - MAX_CHIPS_POR_GRUPO),
            };
        })
        .filter((grupo) => grupo.nombres.length > 0);
};

/** En qué OPs abiertas trabaja este material. */
const opsDe = (m: any): number[] => ((props.opPorMaterial as any)?.[String(m?.id)] ?? []) as number[];
const enOpAbierta = (m: any): boolean => opsDe(m).length > 0;

const tieneFichaTecnica = (m: any): boolean => {
    if (Number(m?.ficha_id ?? 0) > 0) return true;
    if (Array.isArray(m?.ficha_tecnica) && m.ficha_tecnica.length > 0) return true;
    if (Array.isArray(m?.fichaTecnica) && m.fichaTecnica.length > 0) return true;
    if (Array.isArray(m?.ficha_materiales) && m.ficha_materiales.length > 0) return true;
    return false;
};

const procesadoSinFicha = (m: any): boolean => {
    return estaProcesado(m?.material_procesado) && !tieneFichaTecnica(m);
};

const proyeccionPorId = computed<Record<string, any>>(() => (props.proyeccionMateriales as Record<string, any>) ?? {});

const proyeccionDe = (m: any): any => proyeccionPorId.value[String(m?.id)] ?? null;

const preparadas = computed(() =>
    filas.value.map((m: any) => {
        const proyeccion = proyeccionDe(m);
        // El genérico es el referente de la familia: no almacena existencia,
        // no se proyecta y no consume, así que sus tres columnas quedan vacías.
        const gen = esGenerico(m.generico);

        return {
            ...m,
            _esGenerico: gen,
            _estado: estadoNormalizado(m.estado),
            existencia_actual: gen ? null : m.existencia_actual,
            gasto_diario: gen ? null : m.gasto_diario,
            _proyeccion: gen ? null : Number(proyeccion?.proyectado ?? m.existencia_actual ?? 0),
            _pendiente: gen ? null : Number(proyeccion?.pendiente ?? 0),
            _comprometido: gen ? null : Number(proyeccion?.comprometido ?? 0),
            _proyeccionDetalle: gen ? null : proyeccion,
            _busqueda: normalizar(
                [
                    m.codigo_material,
                    m.nombre_base,
                    m.nombre_material,
                    m.categoria,
                    m.unidad_inventario,
                    estadoNormalizado(m.estado),
                    m.modelo_diseno_acabado,
                    m.color,
                    m.talla_tamano,
                    m.variante_atributo_sugerido,
                    (m.variants ?? []).map((v: any) => v.nombre).join(' '),
                    m.proveedor_nombre,
                    m.observaciones,
                ].join(' '),
            ),
        };
    }),
);

/**
 * Solo la búsqueda global. Los filtros de columna se aplican después, para que
 * los conteos de cada cabecera se calculen sobre lo que dejó la búsqueda.
 */
const baseFiltrada = computed(() =>
    preparadas.value.filter((m: any) => {
        if (busqueda.value.trim() && !m._busqueda.includes(normalizar(busqueda.value))) {
            return false;
        }
        return true;
    }),
);

/** `true` cuando el texto digitado aparece en alguno de los campos de la columna. */
const coincideTexto = (filtro: string, ...campos: any[]): boolean => {
    const aguja = normalizar(filtro);
    if (aguja === '') return true;
    return campos.some((campo) => normalizar(campo).includes(aguja));
};

/** Compara un número contra el mínimo digitado; vacío = sin filtro. */
const cumpleMinimo = (minimo: string, valor: any): boolean => {
    if (String(minimo ?? '').trim() === '') return true;
    if (valor === null || valor === undefined || valor === '') return false;
    return Number(valor) >= Number(minimo);
};

/** Lo que maneja el material según sus flags de variante. */
const variantesDe = (m: any): string[] => {
    const manejadas: string[] = [];
    if (Number(!!m?.maneja_color)) manejadas.push('color');
    if (Number(!!m?.maneja_talla)) manejadas.push('talla');
    if (Number(!!m?.maneja_otra_variante)) manejadas.push('otra');
    return manejadas;
};

const opcionesDe = (campo: string): Array<{ value: string; count: number }> => {
    const grupos = new Map<string, { value: string; count: number }>();
    baseFiltrada.value.forEach((m: any) => {
        const raw = String(m[campo] ?? '').trim();
        if (!raw) return;
        const clave = normalizar(raw);
        const prev = grupos.get(clave);
        if (prev) {
            prev.count++;
        } else {
            grupos.set(clave, { value: raw, count: 1 });
        }
    });
    return Array.from(grupos.values()).sort((a, b) => a.value.localeCompare(b.value, 'es'));
};

const unidadesDisponibles = computed(() => opcionesDe('unidad_inventario'));

const estadosDisponibles = computed(() => {
    const conteos: Record<EstadoMaterial, number> = { Activo: 0, Inactivo: 0 };
    baseFiltrada.value.forEach((m: any) => {
        conteos[m._estado as EstadoMaterial]++;
    });

    return ESTADOS_MATERIAL.map((estado) => ({
        value: estado,
        count: conteos[estado],
    }));
});

/* --------------------------------------------------------------------------
 * Filtros compactos de columna.
 * Estado y procesado van como tres botones pegados (ambos · emoji sí · emoji
 * no) en vez de un select: ocupan ~90px en la cabecera y se aplican de un clic.
 * ------------------------------------------------------------------------ */

type OpcionCompacta = { value: string; label: string; count?: number; title?: string };

/** Conteo de activos/inactivos sobre lo que ya dejó la búsqueda. */
const opcionesEstado = computed<OpcionCompacta[]>(() => {
    const total = baseFiltrada.value.length;
    const activos = estadosDisponibles.value.find((e) => e.value === 'Activo')?.count ?? 0;

    return [
        { value: 'todos', label: 'A', count: total, title: `Ambos estados (${total})` },
        { value: 'Activo', label: '🟢', count: activos, title: `Solo activos (${activos})` },
        { value: 'Inactivo', label: '🔴', count: total - activos, title: `Solo inactivos (${total - activos})` },
    ];
});

/** Procesado: ambos · ⚙️ procesados · ⬜ sin procesar. */
const opcionesProcesado = computed<OpcionCompacta[]>(() => {
    const total = baseFiltrada.value.length;
    const procesados = baseFiltrada.value.filter((m: any) => estaProcesado(m.material_procesado)).length;

    return [
        { value: 'todos', label: 'A', count: total, title: `Ambos (${total})` },
        { value: 'si', label: '⚙️', count: procesados, title: `Solo procesados (${procesados})` },
        { value: 'no', label: '⬜', count: total - procesados, title: `Solo sin procesar (${total - procesados})` },
    ];
});

/** Precio: ambos · 💰 con precio · ∅ sin precio. */
const opcionesPrecio = computed<OpcionCompacta[]>(() => {
    const total = baseFiltrada.value.length;
    const conPrecio = baseFiltrada.value.filter(
        (m: any) => m.last_purchase_price !== null && m.last_purchase_price !== undefined,
    ).length;

    return [
        { value: 'todos', label: 'A', count: total, title: `Ambos (${total})` },
        { value: 'con_precio', label: '💰', count: conPrecio, title: `Con precio (${conPrecio})` },
        { value: 'sin_precio', label: '∅', count: total - conPrecio, title: `Sin precio (${total - conPrecio})` },
    ];
});

/** Cuántos materiales de lo ya filtrado exige cada OP abierta. */
const conteoOp = computed(() => {
    const porOp: Record<number, number> = {};
    let abiertas = 0;

    baseFiltrada.value.forEach((m: any) => {
        const ops = opsDe(m);
        if (!ops.length) return;

        abiertas++;
        ops.forEach((id) => {
            porOp[id] = (porOp[id] ?? 0) + 1;
        });
    });

    return { porOp, abiertas, total: baseFiltrada.value.length };
});

const ordenesAbiertas = computed<any[]>(() => (props.ordenesAbiertas as any[]) ?? []);

const datoOp = (id: number): any =>
    ordenesAbiertas.value.find((op: any) => Number(op.id) === id) ?? null;

const numeroDeOp = (id: number): string => String(datoOp(id)?.numero_op ?? `OP #${id}`);

/** Con el filtro de OP usado, cada fila aclara en cuáles trabaja. */
const mostrarOps = computed(() => opFiltro.value !== 'todos');

const proveedoresDisponibles = computed(() => {
    const mapa = new Map<number, string>();
    filas.value.forEach((m: any) => {
        if (m.proveedor_habitual) {
            mapa.set(Number(m.proveedor_habitual), m.proveedor_nombre || `Proveedor #${m.proveedor_habitual}`);
        }
    });
    return Array.from(mapa.entries())
        .map(([id, nombre]) => ({ id, nombre }))
        .sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));
});

const filtradas = computed(() =>
    baseFiltrada.value.filter((m: any) => {
        // Código
        if (!coincideTexto(textoFiltros.codigo_material, m.codigo_material)) return false;
        // Material (nombre + categoría, que se muestra como subtítulo)
        if (!coincideTexto(textoFiltros.material, m.nombre_material, m.nombre_base, m.categoria)) return false;
        // Modelo - diseño - acabado
        if (!coincideTexto(textoFiltros.modelo_diseno_acabado, m.modelo_diseno_acabado, m.variante_atributo_sugerido)) return false;
        // Estado
        if (estadoFiltro.value !== 'todos' && m._estado !== estadoFiltro.value) return false;
        // Último precio
        if (precioFiltro.value === 'sin_precio' && m.last_purchase_price !== null && m.last_purchase_price !== undefined) return false;
        if (precioFiltro.value === 'con_precio' && (m.last_purchase_price === null || m.last_purchase_price === undefined)) return false;
        // Existencia, proyectado y gasto diario: mínimos numéricos
        if (!cumpleMinimo(numeroFiltros.existencia_actual, m._esGenerico ? null : m.existencia_actual)) return false;
        if (!cumpleMinimo(numeroFiltros.proyeccion, m._esGenerico ? null : m._proyeccion)) return false;
        if (!cumpleMinimo(numeroFiltros.gasto_diario, m._esGenerico ? null : m.gasto_diario)) return false;
        // Procesado
        if (procesadoFiltro.value !== 'todos' && estaProcesado(m.material_procesado) !== (procesadoFiltro.value === 'si')) return false;
        // Proveedor
        if (proveedorFiltro.value !== 'todos' && Number(m.proveedor_habitual) !== Number(proveedorFiltro.value)) return false;
        // Variantes que maneja
        if (variantesFiltro.value !== 'todos' && !variantesDe(m).includes(variantesFiltro.value)) return false;
        // Solo bases
        if (genericoFiltro.value && !esGenerico(m.generico)) return false;
        // Unidad de inventario
        if (unidadFiltro.value !== 'todos' && normalizar(m.unidad_inventario) !== normalizar(unidadFiltro.value)) return false;
        // OP: el único criterio de la barra que no es una columna
        if (opFiltro.value === 'abierta' && !enOpAbierta(m)) return false;
        if (opFiltro.value === 'sin' && enOpAbierta(m)) return false;
        if (opFiltro.value.startsWith('op:') && !opsDe(m).includes(Number(opFiltro.value.slice(3)))) return false;
        return true;
    }),
);

const collator = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });

const valorOrden = (m: any, key: string): any => {
    switch (key) {
        case 'material':
            return m.nombre_material || m.nombre_base || '';
        case 'proveedor':
            return m.proveedor_nombre ?? '';
        case 'last_purchase_price':
            return m.last_purchase_price ?? -1; // Poner los sin precio al final
        case 'proyeccion':
            return m._proyeccion === null ? null : Number(m._proyeccion);
        default:
            return m[key];
    }
};

const ordenadas = computed(() => {
    const dir = sortDir.value === 'asc' ? 1 : -1;
    const key = sortKey.value;

    return [...filtradas.value].sort((a: any, b: any) => {
        const va = valorOrden(a, key);
        const vb = valorOrden(b, key);
        const nuloA = va === null || va === undefined || va === '';
        const nuloB = vb === null || vb === undefined || vb === '';

        if (nuloA && nuloB) return 0;
        if (nuloA) return 1;
        if (nuloB) return -1;
        if (typeof va === 'number' && typeof vb === 'number') return (va - vb) * dir;
        return collator.compare(String(va), String(vb)) * dir;
    });
});

const totalFiltrado = computed(() => ordenadas.value.length);
const paginas = computed(() => Math.max(1, Math.ceil(totalFiltrado.value / porPagina.value)));
const paginaActual = computed(() => Math.min(pagina.value, paginas.value));

const rango = computed(() => {
    if (!totalFiltrado.value) return { desde: 0, hasta: 0 };
    const desde = (paginaActual.value - 1) * porPagina.value + 1;
    const hasta = Math.min(paginaActual.value * porPagina.value, totalFiltrado.value);
    return { desde, hasta };
});

const visibles = computed(() => {
    const inicio = (paginaActual.value - 1) * porPagina.value;
    return ordenadas.value.slice(inicio, inicio + porPagina.value);
});

const paginasVisibles = computed<Array<number | '...'>>(() => {
    const total = paginas.value;
    const actual = paginaActual.value;
    const ventana = 5;
    let inicio = Math.max(1, actual - 2);
    const fin = Math.min(total, inicio + ventana - 1);
    inicio = Math.max(1, fin - ventana + 1);

    const salida: Array<number | '...'> = [];
    if (inicio > 1) {
        salida.push(1);
        if (inicio > 2) salida.push('...');
    }
    for (let i = inicio; i <= fin; i++) salida.push(i);
    if (fin < total) {
        if (fin < total - 1) salida.push('...');
        salida.push(total);
    }
    return salida;
});

const cambiarPagina = (p: number) => {
    pagina.value = Math.min(Math.max(1, p), paginas.value);
};

const ordenarPor = (key: string) => {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = key;
        sortDir.value = 'asc';
    }
    pagina.value = 1;
};

const indicador = (key: string) => (sortKey.value === key ? sortDir.value : null);
const ariaSort = (key: string): 'ascending' | 'descending' | 'none' =>
    sortKey.value !== key ? 'none' : sortDir.value === 'asc' ? 'ascending' : 'descending';

const filtrosActivos = computed(
    () =>
        (busqueda.value.trim() !== '' ? 1 : 0) +
        Object.values(textoFiltros).filter((v) => v.trim() !== '').length +
        Object.values(numeroFiltros).filter((v) => String(v).trim() !== '').length +
        (precioFiltro.value !== 'todos' ? 1 : 0) +
        (genericoFiltro.value ? 1 : 0) +
        (estadoFiltro.value !== 'Activo' ? 1 : 0) +
        (procesadoFiltro.value !== 'todos' ? 1 : 0) +
        (proveedorFiltro.value !== 'todos' ? 1 : 0) +
        (variantesFiltro.value !== 'todos' ? 1 : 0) +
        (unidadFiltro.value !== 'todos' ? 1 : 0) +
        (opFiltro.value !== 'todos' ? 1 : 0),
);

const hayFiltros = computed(() => filtrosActivos.value > 0);

// Previsión: materiales cuyo stock alcanza para menos de los días del parámetro.
const diasPrevision = computed(() => Number(props.prevision?.dias_prevision ?? 2));
const previsiónFaltantes = computed<any[]>(() =>
    ((props.prevision?.faltan ?? []) as any[]).filter((f) => f.dias_restantes <= diasPrevision.value)
);
// El banner arranca minimizado: solo se ve el material más urgente y el resto
// queda oculto hasta que se despliega.
const previsiónDesplegada = ref(false);
const previsiónVisible = computed<any[]>(() => (previsiónDesplegada.value
    ? previsiónFaltantes.value
    : previsiónFaltantes.value.slice(0, 1)
));

// Carencias de las OP abiertas: las que pueden comprarse en un solo paso.
const faltantesDeOp = computed<any[]>(() => (props.faltantesOp as any[]) ?? []);

const guardarFiltrosStorage = () => {
    try {
        localStorage.setItem(
            'filtros_material',
            JSON.stringify({
                busqueda: busqueda.value,
                textoFiltros: { ...textoFiltros },
                numeroFiltros: { ...numeroFiltros },
                estadoFiltro: estadoFiltro.value,
                procesadoFiltro: procesadoFiltro.value,
                precioFiltro: precioFiltro.value,
                genericoFiltro: genericoFiltro.value,
                unidadFiltro: unidadFiltro.value,
                proveedorFiltro: proveedorFiltro.value,
                variantesFiltro: variantesFiltro.value,
                opFiltro: opFiltro.value,
                sortKey: sortKey.value,
                sortDir: sortDir.value,
                porPagina: porPagina.value,
            }),
        );
    } catch {}
};

const limpiarFiltros = () => {
    busqueda.value = '';
    Object.keys(textoFiltros).forEach((campo) => (textoFiltros[campo] = ''));
    Object.keys(numeroFiltros).forEach((campo) => (numeroFiltros[campo] = ''));
    estadoFiltro.value = 'Activo';
    procesadoFiltro.value = 'todos';
    precioFiltro.value = 'todos';
    genericoFiltro.value = false;
    unidadFiltro.value = 'todos';
    proveedorFiltro.value = 'todos';
    variantesFiltro.value = 'todos';
    opFiltro.value = 'todos';
    guardarFiltrosStorage();
};

watch(
    [
        busqueda,
        textoFiltros,
        numeroFiltros,
        estadoFiltro,
        procesadoFiltro,
        precioFiltro,
        genericoFiltro,
        unidadFiltro,
        proveedorFiltro,
        variantesFiltro,
        opFiltro,
        porPagina,
        sortKey,
        sortDir,
    ],
    () => {
        pagina.value = 1;
        guardarFiltrosStorage();
    },
);

watch(paginas, (n) => {
    if (pagina.value > n) pagina.value = n;
});

/* ------------------------------- Estilos -------------------------------- */

/* --------------------------------------------------------------------------
 * Filtros dentro de la cabecera: alturas fijas y tipografía pequeña para que
 * cada columna conserve su ancho y la fila de títulos siga legible.
 * ------------------------------------------------------------------------ */

/** Caja de texto del filtro de columna. */
const filtroInputClass =
    'h-7 w-full min-w-0 rounded border border-input/70 bg-background px-1.5 text-[11px] font-normal normal-case tracking-normal text-foreground placeholder:text-muted-foreground/70 focus:border-ring focus:outline-none focus:ring-1 focus:ring-ring/40';

/** Un segmento (A · 🟢 · 🔴) de los filtros de dos valores. */
const segmentoClass = (activo: boolean) => [
    'inline-flex h-7 min-w-0 flex-1 items-center justify-center gap-0.5 px-1 text-[11px] leading-none transition first:rounded-l last:rounded-r border-l border-border/70 first:border-l-0 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-inset focus-visible:ring-ring',
    activo
        ? 'bg-foreground text-background'
        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
];

/** Contenedor de un grupo de segmentos. */
const segmentoGrupoClass =
    'inline-flex h-7 w-full items-stretch overflow-hidden rounded border border-input/70 bg-background shadow-xs';

/** Aplica un valor a un filtro de columna de texto, recortado. */
const aplicarTexto = (clave: string, valor: string) => {
    textoFiltros[clave] = valor;
};

/** Deja solo números y un único separador decimal en los filtros numéricos. */
const aplicarNumero = (clave: string, evento: Event) => {
    const input = evento.target as HTMLInputElement;
    const soloDigitos = input.value.replace(/[^\d.,]/g, '').replace(/,/g, '.');
    const punto = soloDigitos.indexOf('.');
    const limpio =
        punto === -1
            ? soloDigitos
            : soloDigitos.slice(0, punto + 1) + soloDigitos.slice(punto + 1).replace(/\./g, '');
    input.value = limpio;
    numeroFiltros[clave] = limpio;
};


/** Qué control lleva cada columna en su cabecera. */
type FiltroColumna =
    | { tipo: 'texto'; clave: string; placeholder: string }
    | { tipo: 'codigo' }
    | { tipo: 'material' }
    | { tipo: 'existencia' }
    | { tipo: 'numero'; clave: string; placeholder: string }
    | { tipo: 'procesado' }
    | { tipo: 'precio' }
    | { tipo: 'variante' }
    | { tipo: 'proveedor' };

const columnas: Array<{
    key: string;
    label: string;
    sortable: boolean;
    align: 'left' | 'right';
    headerClass: string;
    filtro: FiltroColumna;
}> = [
    { key: 'codigo_material', label: 'Código', sortable: true, align: 'left', headerClass: 'w-[118px]', filtro: { tipo: 'codigo' } },
    { key: 'material', label: 'Material', sortable: true, align: 'left', headerClass: 'min-w-[340px]', filtro: { tipo: 'material' } },
    { key: 'modelo_diseno_acabado', label: 'Modelo - diseño - acabado', sortable: true, align: 'left', headerClass: 'min-w-[150px]', filtro: { tipo: 'texto', clave: 'modelo_diseno_acabado', placeholder: 'Modelo…' } },
    { key: 'last_purchase_price', label: 'Último precio', sortable: true, align: 'right', headerClass: 'min-w-[132px]', filtro: { tipo: 'precio' } },
    { key: 'existencia_actual', label: 'Existencia', sortable: true, align: 'right', headerClass: 'min-w-[150px]', filtro: { tipo: 'existencia' } },
    { key: 'proyeccion', label: 'Proyectado', sortable: true, align: 'right', headerClass: 'w-[104px]', filtro: { tipo: 'numero', clave: 'proyeccion', placeholder: 'mín.' } },
    { key: 'gasto_diario', label: 'Gasto diario', sortable: true, align: 'right', headerClass: 'w-[104px]', filtro: { tipo: 'numero', clave: 'gasto_diario', placeholder: 'mín.' } },
    { key: 'material_procesado', label: 'Procesado', sortable: true, align: 'left', headerClass: 'w-[104px]', filtro: { tipo: 'procesado' } },
    { key: 'proveedor', label: 'Proveedor', sortable: true, align: 'left', headerClass: 'min-w-[160px]', filtro: { tipo: 'proveedor' } },
    { key: 'color_talla', label: 'Color / talla', sortable: false, align: 'left', headerClass: 'min-w-[200px]', filtro: { tipo: 'variante' } },
];

/** Marca la cabecera cuando su propio filtro está restringiendo la lista. */
const columnaFiltrada = (col: { key: string; filtro: FiltroColumna }): boolean => {
    switch (col.filtro.tipo) {
        case 'codigo':
            return textoFiltros.codigo_material.trim() !== '' || estadoFiltro.value !== 'Activo';
        case 'material':
            return textoFiltros.material.trim() !== '' || genericoFiltro.value;
        case 'texto':
            return (textoFiltros[col.filtro.clave] ?? '').trim() !== '';
        case 'numero':
            return String(numeroFiltros[col.filtro.clave] ?? '').trim() !== '';
        case 'existencia':
            return String(numeroFiltros.existencia_actual ?? '').trim() !== '' || unidadFiltro.value !== 'todos';
        case 'precio':
            return precioFiltro.value !== 'todos';
        case 'procesado':
            return procesadoFiltro.value !== 'todos';
        case 'proveedor':
            return proveedorFiltro.value !== 'todos';
        case 'variante':
            return variantesFiltro.value !== 'todos';
        default:
            return false;
    }
};

const selectClass = 'h-9 rounded-md border border-input bg-background px-2 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/30';

/** Select compacto para los filtros de cabecera. */
const selectFiltroClass =
    'h-7 w-full min-w-0 rounded border border-input/70 bg-background px-1 text-[11px] font-normal normal-case tracking-normal text-foreground focus:border-ring focus:outline-none focus:ring-1 focus:ring-ring/40';

const opcionesVariante = [
    { value: 'todos', label: 'Todas' },
    { value: 'color', label: 'Color' },
    { value: 'talla', label: 'Talla' },
    { value: 'otra', label: 'Otra' },
];

/* ------------------------------- Acciones ------------------------------- */

const data = reactive({
    Materialo: null as any,
    selectedId: [] as number[],
    multipleSelect: false,
    createOpen: false,
    editOpen: false,
    deleteOpen: false,
    deleteBulkOpen: false,
    bulkMateriales: [] as any[],
    importOpen: false,
    compraOpen: false,
    compraFaltantes: false,
    historialOpen: false,
    historialMultipleOpen: false,
    historialMateriales: [] as any[],
    proyeccionOpen: false,
    proyeccionMaterial: null as any,
    observacionesOpen: false,
    observacionesMaterial: null as any,
});

const abrirObservaciones = (material: any) => {
    data.observacionesMaterial = material;
    data.observacionesOpen = true;
};

const tieneObservaciones = (material: any): boolean =>
    String(material?.observaciones ?? '').trim() !== '';

const abrirProyeccion = (material: any) => {
    data.proyeccionMaterial = material;
    data.proyeccionOpen = true;
};

// Historial de varios materiales: activo solo con 1 a 3 seleccionados
const MAX_HISTORIAL_MULTIPLE = 3;
const puedeHistorialMultiple = computed(
    () => data.selectedId.length >= 1 && data.selectedId.length <= MAX_HISTORIAL_MULTIPLE,
);

const seleccionValidos = computed(() => filas.value.filter((m: any) => data.selectedId.includes(m.id)));

const abrirHistorialMultiple = () => {
    if (!puedeHistorialMultiple.value) return;
    data.historialMateriales = seleccionValidos.value;
    data.historialMultipleOpen = true;
};

const abrirEliminarBulk = () => {
    data.bulkMateriales = seleccionValidos.value;
    data.deleteBulkOpen = true;
};

const abrirCompra = (faltantes: boolean) => {
    data.compraFaltantes = faltantes;
    data.compraOpen = true;
};

/* El botón «Comprar faltantes» de la barra superior llega con este parámetro. */
const page = usePage();

const abrirCompraDesdeUrl = () => {
    const url = new URL(page.url, window.location.origin);
    if (!url.searchParams.has('comprar_faltantes')) return;

    abrirCompra(true);

    // Se quita el parámetro para que recargar la página no reabra el modal.
    url.searchParams.delete('comprar_faltantes');
    window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
};

onMounted(abrirCompraDesdeUrl);
watch(() => page.url, abrirCompraDesdeUrl);

const alEliminarBulk = (resultado: any) => {
    if (Number(resultado?.eliminados) > 0) {
        data.selectedId = [];
        recargar();
    }
};

const pageIds = computed(() => visibles.value.map((m: any) => m.id));
const todosEnPagina = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => data.selectedId.includes(id)));

const toggleFila = (id: number) => {
    data.selectedId = data.selectedId.includes(id)
        ? data.selectedId.filter((s) => s !== id)
        : [...data.selectedId, id];
};

const toggleTodos = () => {
    if (todosEnPagina.value) {
        data.selectedId = data.selectedId.filter((id) => !pageIds.value.includes(id));
    } else {
        data.selectedId = Array.from(new Set([...data.selectedId, ...pageIds.value]));
    }
};

const abrirCrear = () => (data.createOpen = true);

const accionFila = (id: string, material: any) => {
    data.Materialo = material;
    if (id === 'edit') data.editOpen = true;
    if (id === 'historial') data.historialOpen = true;
    if (id === 'delete') data.deleteOpen = true;
};

/* -------------------------- Carga / recarga ----------------------------- */

const cargando = ref(false);
const rutaIndex = new URL(String(route('Material.index')), window.location.origin).pathname;

router.on('start', (event) => {
    const url = event.detail.visit.url;
    const pathname = url instanceof URL ? url.pathname : new URL(String(url), window.location.origin).pathname;
    if (pathname === rutaIndex) cargando.value = true;
});
router.on('finish', () => {
    cargando.value = false;
});

const recargar = () => {
    router.reload({ only: ['materiales', 'total', 'losSelect', 'prevision', 'faltantesOp', 'ordenesAbiertas', 'opPorMaterial', 'proyeccionMateriales'], preserveScroll: true });
};

/* Títulos para los modales de crear/editar (mismo contrato de antes). */
const titulos = [
    { order: 'codigo_material', label: 'codigo_material', type: 'string' },
    { order: 'codigo_categoria', label: 'codigo_categoria', type: 'string' },
    { order: 'categoria', label: 'categoria', type: 'string' },
    { order: 'codigo_base', label: 'codigo_base', type: 'string' },
    { order: 'generico', label: 'generico', type: 'boolean' },
    { order: 'nombre_base', label: 'nombre_base', type: 'string' },
    { order: 'nombre_material', label: 'nombre_material', type: 'string' },
    { order: 'unidad_inventario', label: 'unidad_inventario', type: 'string' },
    { order: 'existencia_actual', label: 'existencia_actual', type: 'dinero' },
    { order: 'maneja_color', label: 'maneja_color', type: 'boolean' },
    { order: 'maneja_talla', label: 'maneja_talla', type: 'boolean' },
    { order: 'maneja_otra_variante', label: 'maneja_otra_variante', type: 'boolean' },
    { order: 'estado', label: 'estado', type: 'string' },
    { order: 'modelo_diseno_acabado', label: 'modelo_diseno_acabado', type: 'string' },
    { order: 'color', label: 'color', type: 'string' },
    { order: 'talla_tamano', label: 'talla_tamano', type: 'string' },
    { order: 'proveedor_habitual', label: 'proveedor_habitual', type: 'foreign', nameid: 'proveedor_nombre' },
    { order: 'material_procesado', label: 'material_procesado', type: 'boolean' },
    { order: 'observaciones', label: 'observaciones', type: 'string' },
];
const breadcrumbCollapsed = ref(false);

</script>

<template>

    <Head :title="props.title" />

    <AppLayout>
        <div class="flex flex-col gap-4 p-4 sm:p-6">
            <!-- Encabezado -->
        <!-- boton colapsar se mueve a la fila del titulo -->
        <div class="flex flex-col gap-2">
            <nav v-if="!breadcrumbCollapsed" class="flex items-center gap-1.5 text-xs text-muted-foreground" aria-label="Ruta de navegación">
                    <Link :href="route('dashboard')"
                        class="rounded-sm transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                        Dashboard
                    </Link>
                    <template v-for="(miga, i) in (props.breadcrumbs || [])" :key="i">
                        <ChevronRightIcon class="h-3 w-3 opacity-60" />
                        <Link v-if="miga.href" :href="miga.href"
                            class="rounded-sm transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            {{ miga.label }}
                        </Link>
                        <span v-else class="font-medium text-foreground">{{ miga.label }}</span>
                    </template>
                </nav>

                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div class="min-w-0" v-if="!breadcrumbCollapsed">
                        <h1 class="text-2xl font-semibold tracking-tight text-foreground">Materiales</h1>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
                            role="status" aria-live="polite">
                            <span class="tabular-nums">
                                <span class="font-medium text-foreground">{{ totalFiltrado }}</span>
                                de {{ totalMaterial }} materiales
                            </span>
                            <span v-if="cargandoResto"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground">
                                <ArrowPathIcon class="h-3 w-3 animate-spin" />
                                <span class="tabular-nums">cargando {{ filas.length }} de {{ totalMaterial }}</span>
                            </span>
                            <span v-else-if="datosPendientes"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground">
                                <ArrowPathIcon class="h-3 w-3 animate-spin" />
                                completando filtros y previsión
                            </span>
                            <span v-if="hayFiltros"
                                class="inline-flex items-center gap-1 rounded-full border border-border bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-foreground">
                                <FunnelIcon class="h-3 w-3" />
                                Filtros activos
                            </span>
                        </p>
                    </div>

                    <button
                        @click="breadcrumbCollapsed = !breadcrumbCollapsed"
                        class="p-1 rounded hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                        :aria-label="breadcrumbCollapsed ? 'Mostrar título y breadcrumb' : 'Ocultar título y breadcrumb'"
                    >
                        <ChevronDownIcon v-if="breadcrumbCollapsed" class="h-4 w-4" />
                        <ChevronUpIcon v-else class="h-4 w-4" />
                    </button>

                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="recargar" :disabled="cargando" title="Actualizar datos"
                            aria-label="Actualizar datos"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:pointer-events-none disabled:opacity-50">
                            <ArrowPathIcon class="h-4 w-4" :class="{ 'animate-spin': cargando }" />
                        </button>

                        <PrimaryButton v-if="can(['read Material'])" type="button"
                            class="h-9 bg-indigo-600 hover:bg-indigo-700 focus:ring-indigo-500 disabled:opacity-40"
                            :disabled="!puedeHistorialMultiple" v-tooltip="data.selectedId.length > MAX_HISTORIAL_MULTIPLE
                                ? `Máximo ${MAX_HISTORIAL_MULTIPLE} materiales`
                                : 'Ver historial de los materiales seleccionados'" @click="abrirHistorialMultiple">
                            <ClockIcon class="mr-1.5 h-4 w-4" />
                            Historial{{ data.selectedId.length ? ` (${data.selectedId.length})` : '' }}
                        </PrimaryButton>

                        <PrimaryButton v-if="can(['issuperadmin']) && data.selectedId.length" type="button"
                            class="h-9 bg-red-600 hover:bg-red-700 focus:ring-red-500"
                            v-tooltip="`Eliminar ${data.selectedId.length} material(es) seleccionado(s)`"
                            @click="abrirEliminarBulk">
                            <TrashIcon class="mr-1.5 h-4 w-4" />
                            Eliminar ({{ data.selectedId.length }})
                        </PrimaryButton>

                        <PrimaryButton v-if="can(['update Material']) && filas.length" type="button"
                            class="h-9 bg-sky-600 hover:bg-sky-700 focus:ring-sky-500" @click="abrirCompra(false)">
                            <ShoppingCartIcon class="mr-1.5 h-4 w-4" />
                            Registrar compra
                        </PrimaryButton>

                        <PrimaryButton v-if="can(['create Material'])" type="button"
                            class="h-9 bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-500"
                            @click="data.importOpen = true">
                            <ArrowUpTrayIcon class="mr-1.5 h-4 w-4" />
                            Cargar Excel
                        </PrimaryButton>

                        <PrimaryButton v-if="can(['create Material'])" type="button" class="h-9" @click="abrirCrear">
                            <PlusIcon class="mr-1.5 h-4 w-4" />
                            Nuevo material
                        </PrimaryButton>
                    </div>
                </div>
            </div>

            <!-- La previsión viaja diferida: mientras llega, la banda ocupa su hueco -->
            <div v-if="!previsionLista" role="status" aria-label="Calculando previsión de existencias"
                class="rounded-xl border border-border bg-card/70 p-4">
                <div class="animate-pulse space-y-2">
                    <div class="h-4 w-2/5 rounded bg-muted" />
                    <div class="h-3 w-3/5 rounded bg-muted/60" />
                </div>
            </div>

            <!-- Banner de previsión: materiales que no alcanzan los días configurados -->
            <div v-else-if="previsiónFaltantes.length > 0"
                class="rounded-xl border border-amber-400/50 bg-amber-50/80 p-4 dark:bg-amber-500/10" role="alert">
                <div class="flex items-center gap-2">
                    <ExclamationTriangleIcon class="h-5 w-5 text-amber-500 dark:text-amber-400" />
                    <h2 class="flex-1 text-sm font-bold text-black dark:text-amber-300">
                        Previsión: {{ previsiónFaltantes.length }} material{{ previsiónFaltantes.length === 1 ? '' :
                            'es' }} no
                        alcanza para {{ diasPrevision }} día{{ diasPrevision === 1 ? '' : 's' }}
                    </h2>
                    <button v-if="previsiónFaltantes.length > 1" type="button"
                        @click="previsiónDesplegada = !previsiónDesplegada"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border border-amber-400/60 bg-amber-100/70 px-2 py-1 text-xs font-semibold text-amber-900 transition hover:bg-amber-200/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 dark:bg-transparent dark:text-amber-300 dark:hover:bg-amber-500/10"
                        :aria-expanded="previsiónDesplegada"
                        :aria-label="previsiónDesplegada ? 'Ocultar el resto de los materiales' : 'Mostrar el resto de los materiales'">
                        <template v-if="previsiónDesplegada">
                            <ChevronUpIcon class="h-3.5 w-3.5" />
                            Ocultar
                        </template>
                        <template v-else>
                            <ChevronDownIcon class="h-3.5 w-3.5" />
                            Ver los {{ previsiónFaltantes.length - 1 }} restantes
                        </template>
                    </button>
                </div>
                <ul class="mt-2 space-y-1.5">
                    <li v-for="f in previsiónVisible" :key="f.material_id"
                        class="flex items-start gap-2 text-xs leading-relaxed text-red-800 dark:text-red-200">
                        <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-red-500" />
                        <span>
                            <b class="font-semibold">{{ f.codigo ? `${f.codigo} · ` : '' }}{{ f.nombre }}</b>
                            —
                            <template v-if="f.dias_restantes <= 0">
                                gasta {{ zilef_nuber_format(f.gasto_dia, f.gasto_dia % 1 ? 2 : 0) }}{{ f.unidad ? `
                                ${f.unidad}` : '' }} por día,
                                solo quedan {{ zilef_nuber_format(f.existencia, f.existencia % 1 ? 2 : 0) }}{{ f.unidad
                                    ? ` ${f.unidad}` : '' }}:
                                <b>no alcanza ni para un día</b>
                            </template>
                            <template v-else>
                                gasta {{ zilef_nuber_format(f.gasto_dia, f.gasto_dia % 1 ? 2 : 0) }}{{ f.unidad ? `
                                ${f.unidad}` : '' }} por día,
                                hay {{ zilef_nuber_format(f.existencia, f.existencia % 1 ? 2 : 0) }}{{ f.unidad ? `
                                ${f.unidad}` : '' }}:
                                <b>solo queda para {{ f.dias_restantes }} día{{ f.dias_restantes === 1 ? '' : 's' }}</b>
                            </template>
                            <template v-if="f.ordenes_resultado?.length">
                                <br />
                                Este material llegará con
                                {{
                                    f.ordenes_resultado.length === 1
                                        ? f.ordenes_resultado[0].numero_op
                                        : `las OPs ${f.ordenes_resultado.map((op: any) => op.numero_op).join(', ')}`
                                }}.
                            </template>
                        </span>
                    </li>
                </ul>
                <template v-if="previsiónDesplegada || previsiónFaltantes.length === 1">
                    <p class="mt-3 border-t border-red-600/20 pt-2 text-[14px] text-red-800/80 dark:text-red-300/70">
                        Gasto por día = Salidas a taller de las OPs en los últimos
                        {{ prevision?.ventana_dias ?? 30 }} días / {{ prevision?.ventana_dias ?? 30 }};
                    </p>
                    <p class="mt-3 border-t border-red-600/20 pt-2 text-[14px] text-red-800/80 dark:text-red-300/70">
                        Días que alcanzan = existencia / gasto por día.
                    </p>
                    <p class="mt-3 border-t border-red-600/20 pt-2 text-[14px] text-red-800/80 dark:text-red-300/70">
                        Se avisa cuando quedan {{ diasPrevision }} día{{ diasPrevision === 1 ? '' : 's' }}
                        o menos (Puedes cambiar esto en Parámetros)
                    </p>
                </template>
            </div>

            <!-- Superficie principal: barra de filtros + tabla + paginación -->
            <div class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                <!-- Barra: solo la búsqueda global y el filtro por OP. El resto vive
                     en la cabecera de su propia columna. -->
                <div class="flex flex-wrap items-center gap-2 border-b border-border p-3">
                    <div class="relative min-w-[220px] flex-1">
                        <MagnifyingGlassIcon
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <input v-model="busqueda" type="search" aria-label="Buscar materiales"
                            placeholder="Buscar código, material, categoría, proveedor…"
                            class="h-9 w-full rounded-md border border-input bg-background pl-9 pr-9 text-sm text-foreground shadow-sm placeholder:text-muted-foreground focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/30" />
                        <button v-if="busqueda" type="button" @click="busqueda = ''" aria-label="Limpiar búsqueda"
                            class="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <XMarkIcon class="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <!-- El filtro por OP necesita las OPs, que llegan diferidas -->
                    <div v-if="!opsListas" role="status" aria-label="Cargando órdenes de producción"
                        class="h-9 w-[260px] max-w-full animate-pulse rounded-md border border-border bg-muted" />
                    <select v-else v-model="opFiltro" aria-label="Filtrar materiales por orden de producción"
                        :class="[selectClass, 'max-w-[300px]']">
                        <option value="todos">Sin filtro por OP</option>
                        <option value="abierta">
                            En al menos 1 OP abierta ({{ conteoOp.abiertas }})
                        </option>
                        <option value="sin">
                            Sin OP abierta ({{ conteoOp.total - conteoOp.abiertas }})
                        </option>
                        <optgroup v-if="ordenesAbiertas.length" label="Una OP concreta">
                            <option v-for="op in ordenesAbiertas" :key="op.id" :value="`op:${op.id}`">
                                {{ op.numero_op }}{{ op.producto ? ` · ${op.producto}` : '' }}
                                · {{ op.estado }} ({{ conteoOp.porOp[op.id] ?? 0 }})
                            </option>
                        </optgroup>
                    </select>

                    <button v-if="hayFiltros" type="button" @click="limpiarFiltros"
                        class="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-card px-3 text-xs font-medium text-foreground shadow-sm transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                        <XMarkIcon class="h-3.5 w-3.5" />
                        Limpiar
                        <span class="tabular-nums opacity-60">{{ filtrosActivos }}</span>
                    </button>
                </div>

                <!-- Tabla -->
                <div class="mat-scroll max-h-[68vh] overflow-auto">
                    <table class="w-full min-w-[1680px] border-collapse text-sm">
                        <thead class="sticky top-0 z-20">
                            <!-- Una sola fila de cabecera: el título se ordena y debajo
                                 va el filtro de esa misma columna. -->
                            <tr>
                                <th scope="col" class="sticky left-0 z-30 w-10 border-r border-border bg-muted px-2 py-2 text-center align-middle">
                                    <input type="checkbox" :checked="todosEnPagina" @change="toggleTodos"
                                        aria-label="Seleccionar materiales de la página"
                                        class="rounded border-input bg-background text-primary focus:ring-2 focus:ring-ring" />
                                </th>

                                <th v-for="col in columnas" :key="col.key" scope="col"
                                    :aria-sort="col.sortable ? ariaSort(col.key) : undefined" :class="[
                                        'bg-muted px-1.5 pb-1.5 pt-2 align-top',
                                        col.align === 'right' ? 'text-right' : 'text-left',
                                        columnaFiltrada(col) ? 'shadow-[inset_0_-2px_0_0_var(--primary)]' : '',
                                        col.headerClass,
                                    ]">
                                    <div class="flex flex-col gap-1">
                                        <button v-if="col.sortable" type="button" @click="ordenarPor(col.key)" :class="[
                                            'group/sort inline-flex items-center gap-0.5 rounded-sm text-[10px] font-semibold uppercase tracking-[0.06em] text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                            col.align === 'right' ? 'w-full justify-end' : '',
                                        ]">
                                            <span class="truncate">{{ col.label }}</span>
                                            <span class="text-muted-foreground/60 transition-colors group-hover/sort:text-foreground">
                                                <ChevronUpIcon v-if="indicador(col.key) === 'asc'" class="h-3 w-3" />
                                                <ChevronDownIcon v-else-if="indicador(col.key) === 'desc'" class="h-3 w-3" />
                                                <ChevronUpDownIcon v-else class="h-3 w-3 opacity-0 transition-opacity group-hover/sort:opacity-100" />
                                            </span>
                                        </button>
                                        <span v-else
                                            class="text-[10px] font-semibold uppercase tracking-[0.06em] text-muted-foreground">
                                            {{ col.label }}
                                        </span>

                                        <!-- Filtro de la columna -->
                                        <template v-if="col.filtro.tipo === 'texto'">
                                            <input :value="textoFiltros[col.filtro.clave]" type="search"
                                                :placeholder="col.filtro.placeholder"
                                                :aria-label="`Filtrar por ${col.label}`"
                                                :class="filtroInputClass"
                                                @input="aplicarTexto(col.filtro.clave, ($event.target as HTMLInputElement).value)" />
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'material'">
                                            <input :value="textoFiltros.material" type="search"
                                                placeholder="Material o categoría" aria-label="Filtrar por material o categoría"
                                                :class="filtroInputClass"
                                                @input="aplicarTexto('material', ($event.target as HTMLInputElement).value)" />
                                            <!-- Único interruptor que no es un valor de la fila -->
                                            <button type="button" @click="genericoFiltro = !genericoFiltro"
                                                :aria-pressed="genericoFiltro"
                                                :title="genericoFiltro ? 'Mostrar todo el catálogo' : 'Mostrar solo bases'"
                                                class="inline-flex h-6 w-full items-center justify-center gap-1 rounded border border-input/70 bg-background px-1 text-[10px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                                :class="genericoFiltro ? '!border-foreground/20 !bg-foreground !text-background' : ''">
                                                <span
                                                    class="inline-block h-1.5 w-1.5 rounded-full"
                                                    :class="genericoFiltro ? 'bg-background' : 'bg-muted-foreground/50'" />
                                                Solo bases
                                            </button>
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'numero'">
                                            <!-- Solo dígitos: es un mínimo, no una búsqueda -->
                                            <input :value="numeroFiltros[col.filtro.clave]" type="text" inputmode="numeric"
                                                autocomplete="off" :placeholder="col.filtro.placeholder"
                                                :aria-label="`Mínimo de ${col.label}`"
                                                :class="[filtroInputClass, 'text-right tabular-nums']"
                                                @input="aplicarNumero(col.filtro.clave, $event)" />
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'codigo'">
                                            <input :value="textoFiltros.codigo_material" type="search"
                                                placeholder="Código" aria-label="Filtrar por código de material"
                                                :class="filtroInputClass"
                                                @input="aplicarTexto('codigo_material', ($event.target as HTMLInputElement).value)" />
                                            <!-- El estado es el punto de color de esta celda: su filtro cabe aquí -->
                                            <div :class="segmentoGrupoClass" role="group" aria-label="Filtrar por estado">
                                                <button v-for="opcion in opcionesEstado" :key="opcion.value" type="button"
                                                    @click="estadoFiltro = opcion.value"
                                                    :aria-pressed="estadoFiltro === opcion.value"
                                                    :title="opcion.title" :class="segmentoClass(estadoFiltro === opcion.value)">
                                                    <span aria-hidden="true">{{ opcion.label }}</span>
                                                    <span class="sr-only">{{ opcion.title }}</span>
                                                </button>
                                            </div>
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'existencia'">
                                            <input :value="numeroFiltros.existencia_actual" type="text" inputmode="numeric"
                                                autocomplete="off" placeholder="mín." aria-label="Existencia mínima"
                                                :class="[filtroInputClass, 'text-right tabular-nums']"
                                                @input="aplicarNumero('existencia_actual', $event)" />
                                            <!-- La unidad se lee junto a la existencia: su filtro va aquí -->
                                            <select v-model="unidadFiltro" aria-label="Filtrar por unidad de inventario"
                                                :class="selectFiltroClass">
                                                <option value="todos">Todas</option>
                                                <option v-for="u in unidadesDisponibles" :key="u.value" :value="u.value">
                                                    {{ u.value }}
                                                </option>
                                            </select>
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'procesado'">
                                            <div :class="segmentoGrupoClass" role="group" aria-label="Filtrar por procesado">
                                                <button v-for="opcion in opcionesProcesado" :key="opcion.value" type="button"
                                                    @click="procesadoFiltro = opcion.value as any"
                                                    :aria-pressed="procesadoFiltro === opcion.value"
                                                    :title="opcion.title" :class="segmentoClass(procesadoFiltro === opcion.value)">
                                                    <span aria-hidden="true">{{ opcion.label }}</span>
                                                    <span class="sr-only">{{ opcion.title }}</span>
                                                </button>
                                            </div>
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'precio'">
                                            <div :class="segmentoGrupoClass" role="group" aria-label="Filtrar por último precio">
                                                <button v-for="opcion in opcionesPrecio" :key="opcion.value" type="button"
                                                    @click="precioFiltro = opcion.value as any"
                                                    :aria-pressed="precioFiltro === opcion.value"
                                                    :title="opcion.title" :class="segmentoClass(precioFiltro === opcion.value)">
                                                    <span aria-hidden="true">{{ opcion.label }}</span>
                                                    <span class="sr-only">{{ opcion.title }}</span>
                                                </button>
                                            </div>
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'variante'">
                                            <select v-model="variantesFiltro" aria-label="Filtrar por variante que maneja"
                                                :class="selectFiltroClass">
                                                <option v-for="o in opcionesVariante" :key="o.value" :value="o.value">
                                                    {{ o.label }}
                                                </option>
                                            </select>
                                        </template>

                                        <template v-else-if="col.filtro.tipo === 'proveedor'">
                                            <select v-model="proveedorFiltro" aria-label="Filtrar por proveedor"
                                                :class="selectFiltroClass">
                                                <option value="todos">Todos</option>
                                                <option v-for="prov in proveedoresDisponibles" :key="prov.id" :value="prov.id">
                                                    {{ prov.nombre }}
                                                </option>
                                            </select>
                                        </template>
                                    </div>
                                </th>

                                <th scope="col"
                                    class="sticky right-0 z-30 w-[148px] border-l border-border bg-muted px-2 py-2 text-right align-middle text-[10px] font-semibold uppercase tracking-[0.06em] text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>

                        <!-- Cargando -->
                        <tbody v-if="cargando">
                            <tr v-for="n in 8" :key="'skeleton-' + n" class="border-b border-border/60">
                                <td :colspan="columnas.length + 2" class="px-4 py-3">
                                    <div class="flex items-center gap-4">
                                        <div class="h-3.5 w-16 animate-pulse rounded bg-muted"></div>
                                        <div class="h-3.5 w-44 animate-pulse rounded bg-muted"></div>
                                        <div class="h-3.5 flex-1 animate-pulse rounded bg-muted"></div>
                                        <div class="h-3.5 w-24 animate-pulse rounded bg-muted"></div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>

                        <!-- Filas -->
                        <tbody v-else-if="visibles.length" :key="paginaActual" class="mat-page">
                            <tr v-for="material in visibles" :key="material.id"
                                class="group border-b border-border/60 transition-colors last:border-0" :class="[
                                    procesadoSinFicha(material)
                                        ? (data.selectedId.includes(material.id)
                                            ? 'bg-orange-200 dark:bg-orange-900/70'
                                            : 'bg-orange-100 hover:bg-orange-200/70 dark:bg-orange-950/50 dark:hover:bg-orange-900/50')
                                        : (data.selectedId.includes(material.id)
                                            ? 'bg-primary/5'
                                            : 'hover:bg-muted/40'),
                                ]">
                                <td class="sticky left-0 z-10 border-r border-border/60 px-2 py-3 text-center align-top transition-colors"
                                    :class="[
                                        procesadoSinFicha(material)
                                            ? (data.selectedId.includes(material.id)
                                                ? 'bg-orange-200 dark:bg-orange-900/70'
                                                : 'bg-orange-100 group-hover:bg-orange-200/70 dark:bg-orange-950/50 dark:group-hover:bg-orange-900/50')
                                            : (data.selectedId.includes(material.id)
                                                ? 'bg-primary/5'
                                                : 'bg-card group-hover:bg-muted/40'),
                                    ]">
                                    <input type="checkbox" :checked="data.selectedId.includes(material.id)"
                                        @change="toggleFila(material.id)"
                                        :aria-label="`Seleccionar ${material.codigo_material || material.nombre_material || material.nombre_base}`"
                                        class="rounded border-input bg-background text-primary focus:ring-2 focus:ring-ring" />
                                </td>

                                <!-- Código: corto, con el estado como punto de color -->
                                <td class="px-3 py-3 align-top">
                                    <span class="flex items-center gap-1.5">
                                        <span role="img" class="h-2 w-2 shrink-0 rounded-full ring-1 ring-inset ring-black/5"
                                            :class="material._estado === 'Activo' ? 'bg-emerald-500' : 'bg-rose-500'"
                                            :aria-label="`Estado: ${material._estado}`"
                                            :title="material._estado"></span>
                                        <span class="whitespace-nowrap text-xs font-semibold tabular-nums tracking-tight text-foreground">
                                            {{ material.codigo_material || '—' }}
                                        </span>
                                    </span>
                                </td>

                                <!-- Material: el nombre va completo, se parte en varias líneas -->
                                <td class="px-3 py-3 align-top">
                                    <div class="flex max-w-[420px] flex-col gap-0.5">
                                        <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                            <span class="break-words font-medium leading-snug text-foreground"
                                                :title="material.nombre_material || material.nombre_base">
                                                {{ material.nombre_material || material.nombre_base || '—' }}
                                            </span>
                                            <span v-if="Number(material.generico) === 1 || material.generico === true"
                                                class="shrink-0 rounded-full border border-sky-300 bg-sky-50 px-1.5 py-px text-[10px] font-medium text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300"
                                                title="Material base: la ficha técnica se anota en él; la OP gasta uno de sus hijos. No maneja talla, color ni inventario propio">
                                                Base
                                            </span>
                                        </span>
                                        <span class="text-[11px] text-muted-foreground">
                                            {{ material.categoria || 'Sin categoría' }}
                                        </span>
                                        <span v-if="mostrarOps && opsDe(material).length"
                                            class="flex flex-wrap gap-1">
                                            <span v-for="id in opsDe(material)" :key="id"
                                                :title="`${numeroDeOp(id)} · ${datoOp(id)?.estado ?? ''}`"
                                                class="rounded-full border border-border bg-muted px-1.5 py-px text-[10px] font-medium tabular-nums text-muted-foreground">
                                                {{ numeroDeOp(id) }}
                                            </span>
                                        </span>
                                    </div>
                                </td>
                                <!-- Modelo - diseño - acabado: este sí se recorta, el title lo dice entero -->
                                <td class="px-3 py-3 align-top">
                                    <span class="block max-w-[150px] truncate text-sm text-foreground"
                                        :title="material.modelo_diseno_acabado || material.variante_atributo_sugerido || ''">
                                        {{ material.modelo_diseno_acabado || material.variante_atributo_sugerido || '—' }}
                                    </span>
                                </td>

                                <!-- Último precio -->
                                <td class="px-3 py-3 text-right align-top">
                                    <div class="flex flex-col items-end gap-0.5">
                                        <span class="font-semibold tabular-nums text-foreground">
                                            {{ formatPrice(material.last_purchase_price) }}
                                        </span>
                                        <!-- Los precios anteriores con su fecha; el histórico completo (tabla
                                             material_prices) está en «Editar material» -->
                                        <span v-if="material.recent_prices && material.recent_prices.length > 1"
                                            class="flex flex-col items-end gap-0.5 text-[10px] text-muted-foreground"
                                            title="Histórico completo en «Editar material»">
                                            <span>Anteriores:</span>
                                            <span v-for="(precio, indice) in material.recent_prices.slice(1)"
                                                :key="indice" class="tabular-nums">
                                                {{ fechaCorta(precio.fecha) }} · {{ formatPrice(precio.precio) }}
                                            </span>
                                        </span>
                                        <span v-else class="text-[10px] text-muted-foreground">
                                            {{ material.recent_prices && material.recent_prices.length === 1 ? 'Último registro' :'Sin histórico' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Existencia -->
                                <td class="px-3 py-3 text-right align-top">
                                    <div v-if="material._esGenerico" class="flex flex-col items-end gap-0.5"
                                        title="La base no almacena inventario: la existencia está en sus hijos.">
                                        <span class="text-foreground">—</span>
                                        <span class="text-[11px] text-muted-foreground">no aplica</span>
                                    </div>
                                    <div v-else class="flex flex-col items-end gap-0.5">
                                        <span class="font-semibold tabular-nums text-foreground">
                                            {{ zilef_nuber_format(material.existencia_actual, 0, false) }}
                                        </span>
                                        <span class="text-[11px] text-muted-foreground">
                                            {{ material.unidad_inventario || '—' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Proyectado: físico + producción pendiente − compromisos -->
                                <td class="px-3 py-3 text-right align-top">
                                    <!-- Sin la proyección no hay número que mostrar: mejor el hueco que un
                                         físico disfrazado de proyectado mientras llega el prop. -->
                                    <div v-if="!proyeccionLista" role="status"
                                        aria-label="Calculando inventario proyectado"
                                        class="flex flex-col items-end gap-1">
                                        <span class="h-3.5 w-12 animate-pulse rounded bg-muted" />
                                        <span class="h-2.5 w-16 animate-pulse rounded bg-muted/60" />
                                    </div>
                                    <div v-else-if="material._esGenerico" class="flex flex-col items-end gap-0.5"
                                        title="La base no se reserva ni se produce: las OPs consumen el hijo que se eligió al registrarlas.">
                                        <span class="text-foreground">—</span>
                                        <span class="text-[11px] text-muted-foreground">no aplica</span>
                                    </div>
                                    <button v-else type="button"
                                        class="group flex w-full flex-col items-end gap-0.5 rounded-sm text-right focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                        @click="abrirProyeccion(material)"
                                        :title="`Físico ${zilef_nuber_format(material.existencia_actual, 2, false)} + producción pendiente ${zilef_nuber_format(material._pendiente, 2, false)} − comprometido ${zilef_nuber_format(material._comprometido, 2, false)}`">
                                        <span
                                            class="inline-flex items-center gap-1 font-semibold tabular-nums underline decoration-dotted underline-offset-4 group-hover:decoration-solid"
                                            :class="material._comprometido > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-foreground'">
                                            {{ zilef_nuber_format(material._proyeccion, 0, false) }}
                                            <ChevronRightIcon class="h-3 w-3 text-muted-foreground opacity-60" />
                                        </span>
                                        <span class="text-[10px] text-muted-foreground tabular-nums">
                                            <template v-if="material._pendiente">+{{
                                                zilef_nuber_format(material._pendiente, 0, false) }} prod</template>
                                            <template v-if="material._comprometido"> −{{
                                                zilef_nuber_format(material._comprometido, 0, false) }} comp</template>
                                            <template v-if="!material._pendiente && !material._comprometido">sin
                                                OP</template>
                                        </span>
                                    </button>
                                </td>

                                <!-- Gasto diario -->
                                <td class="px-3 py-3 text-right align-top">
                                    <div v-if="material._esGenerico" class="flex flex-col items-end gap-0.5"
                                        title="El consumo se registra a nombre del hijo elegido, no de la base.">
                                        <span class="text-foreground">—</span>
                                        <span class="text-[11px] text-muted-foreground">no aplica</span>
                                    </div>
                                    <div v-else class="flex flex-col items-end gap-0.5">
                                        <span class="font-semibold tabular-nums text-foreground">
                                            {{ material.gasto_diario !== null && material.gasto_diario !== undefined
                                                ? zilef_nuber_format(material.gasto_diario, material.gasto_diario % 1 ? 2 :
                                                    0)
                                                : '—' }}
                                        </span>
                                        <span class="text-[11px] text-muted-foreground">
                                            {{ material.gasto_diario !== null && material.gasto_diario !== undefined
                                                ? (material.unidad_inventario || 'unidades') + ' / día'
                                                : 'Sin consumo' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Procesado -->
                                <td class="px-3 py-3 align-top">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium"
                                        :class="estaProcesado(material.material_procesado)
                                            ? 'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-500/30 dark:bg-violet-500/10 dark:text-violet-300'
                                            : 'border-border bg-muted text-muted-foreground'">
                                        <!-- SVG de máquina de manufactura -->
                                        <svg v-if="estaProcesado(material.material_procesado)" class="h-3 w-3"
                                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                            stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect>
                                            <rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect>
                                            <line x1="6" y1="6" x2="6.01" y2="6"></line>
                                            <line x1="6" y1="18" x2="6.01" y2="18"></line>
                                            <line x1="10" y1="2" x2="10" y2="4"></line>
                                            <line x1="10" y1="20" x2="10" y2="22"></line>
                                            <line x1="14" y1="2" x2="14" y2="4"></line>
                                            <line x1="14" y1="20" x2="14" y2="22"></line>
                                            <line x1="18" y1="6" x2="18" y2="8"></line>
                                            <line x1="18" y1="18" x2="18" y2="20"></line>
                                        </svg>
                                        <span class="h-1.5 w-1.5 rounded-full"
                                            :class="estaProcesado(material.material_procesado) ? 'bg-violet-500' : 'bg-muted-foreground/50'"></span>
                                        {{ estaProcesado(material.material_procesado) ? 'Sí' : 'No' }}
                                    </span>
                                </td>

                                <!-- Proveedor -->
                                <td class="px-3 py-3 align-top">
                                    <span class="text-sm text-foreground">{{ material.proveedor_nombre || '—' }}</span>
                                </td>



                                <!-- Color / talla fusionados -->
                                <td class="px-3 py-3 align-top">
                                    <div class="flex max-w-[250px] flex-col gap-1">
                                        <div v-for="grupo in gruposVariantes(material)" :key="grupo.etiqueta"
                                            class="flex items-start gap-1.5">
                                            <span
                                                class="mt-0.5 w-9 shrink-0 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                                {{ grupo.etiqueta }}
                                            </span>
                                            <span class="flex flex-wrap items-center gap-1">
                                                <span v-for="nombre in grupo.nombres" :key="nombre"
                                                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-medium"
                                                    :class="grupo.chipsClass">
                                                    {{ nombre }}
                                                </span>
                                                <span v-if="grupo.restantes"
                                                    class="text-[10px] font-medium text-muted-foreground"
                                                    :title="grupo.extras">
                                                    +{{ grupo.restantes }}
                                                </span>
                                            </span>
                                        </div>
                                        <span v-if="!gruposVariantes(material).length"
                                            class="text-xs text-muted-foreground">Sin color ni talla</span>
                                    </div>
                                </td>

                                <!-- Acciones -->
                                <td class="sticky right-0 z-10 w-[148px] border-l border-border/60 px-2 py-2 align-middle shadow-[-8px_0_16px_-16px_rgba(0,0,0,0.35)] transition-colors"
                                    :class="[
                                        procesadoSinFicha(material)
                                            ? (data.selectedId.includes(material.id)
                                                ? 'bg-orange-200 dark:bg-orange-900/70'
                                                : 'bg-orange-100 group-hover:bg-orange-200/70 dark:bg-orange-950/50 dark:group-hover:bg-orange-900/50')
                                            : (data.selectedId.includes(material.id)
                                                ? 'bg-primary/5'
                                                : 'bg-card group-hover:bg-muted/40'),
                                    ]">
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" @click="abrirObservaciones(material)"
                                            :title="tieneObservaciones(material) ? 'Ver observaciones' : 'Sin observaciones'"
                                            :aria-label="`Observaciones de ${material.codigo_material || material.nombre_material || material.nombre_base}`"
                                            :class="[
                                                'inline-flex h-7 w-7 items-center justify-center rounded-md border shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background',
                                                tieneObservaciones(material)
                                                    ? 'border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300'
                                                    : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground',
                                            ]">
                                            <DocumentTextIcon class="h-4 w-4" />
                                        </button>
                                        <button v-if="can(['update Material'])" type="button"
                                            @click="accionFila('edit', material)" title="Editar"
                                            :aria-label="`Editar ${material.codigo_material || material.nombre_material || material.nombre_base}`"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                            <PencilIcon class="h-4 w-4" />
                                        </button>
                                        <button v-if="can(['read Material'])" type="button"
                                            @click="accionFila('historial', material)" title="Ver historial"
                                            :aria-label="`Ver historial de ${material.codigo_material || material.nombre_material || material.nombre_base}`"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                            <ClockIcon class="h-4 w-4" />
                                        </button>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger type="button" title="Acciones"
                                                :aria-label="`Acciones de ${material.codigo_material || material.nombre_material || material.nombre_base}`"
                                                class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                                <EllipsisVerticalIcon class="h-4 w-4" />
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" class="w-60 p-1">
                                                <DropdownMenuItem v-if="can(['delete Material'])"
                                                    @click="accionFila('delete', material)" variant="destructive"
                                                    class="flex cursor-pointer items-center gap-2 px-2.5 py-1.5 text-xs font-medium">
                                                    <TrashIcon class="h-4 w-4" />
                                                    <span>Eliminar</span>
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                </td>
                            </tr>
                        </tbody>

                        <!-- Sin resultados -->
                        <tbody v-else>
                            <tr>
                                <td :colspan="columnas.length + 2" class="px-6 py-16">
                                    <!-- El filtro no casó con lo descargado hasta ahora: mientras baja el
                                         resto, filas falsas en vez de una tabla hueca. -->
                                    <div v-if="cargandoResto" aria-hidden="true"
                                        class="mx-auto mb-8 max-w-3xl space-y-2.5">
                                        <div v-for="n in 4" :key="n" class="flex items-center gap-3">
                                            <span class="h-3.5 w-8 shrink-0 animate-pulse rounded bg-muted" />
                                            <span class="h-3.5 w-40 animate-pulse rounded bg-muted" />
                                            <span class="ml-auto h-3.5 w-16 animate-pulse rounded bg-muted/70" />
                                            <span class="h-3.5 w-16 animate-pulse rounded bg-muted/70" />
                                        </div>
                                    </div>
                                    <div class="mx-auto flex max-w-sm flex-col items-center text-center">
                                        <div
                                            class="flex h-12 w-12 items-center justify-center rounded-full border border-border bg-muted/60">
                                            <FunnelIcon v-if="hayFiltros" class="h-5 w-5 text-muted-foreground" />
                                            <CubeIcon v-else class="h-5 w-5 text-muted-foreground" />
                                        </div>
                                        <h3 class="mt-4 text-sm font-semibold text-foreground">
                                            {{ cargandoResto ? 'Cargando materiales…'
                                                : hayFiltros ? 'No hay materiales que coincidan' : 'Aún no hay materiales'
                                            }}
                                        </h3>
                                        <p class="mt-1 text-sm text-muted-foreground">
                                            {{
                                                cargandoResto
                                                    ? 'La lista se completa en segundo plano; busca o filtra mientras tanto.'
                                                    : hayFiltros
                                                    ? 'Ajusta la búsqueda o limpia los filtros para ver más resultados.'
                                                    : 'Crea el primer material o carga un Excel para empezar.'
                                            }}
                                        </p>
                                        <button v-if="hayFiltros && !cargandoResto" type="button" @click="limpiarFiltros"
                                            class="mt-4 inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-3 py-1.5 text-xs font-medium text-foreground shadow-sm transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                            <XMarkIcon class="h-3.5 w-3.5" />
                                            Limpiar filtros
                                        </button>
                                        <PrimaryButton v-else-if="can(['create Material'])" type="button" class="mt-4"
                                            @click="abrirCrear">
                                            <PlusIcon class="mr-1.5 h-4 w-4" />
                                            Crear el primer material
                                        </PrimaryButton>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación -->
                <footer v-if="!cargando && totalFiltrado > 0"
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-3 py-2.5 sm:px-4">
                    <div class="flex flex-col gap-1">
                        <p class="text-xs text-muted-foreground" role="status" aria-live="polite">
                            Mostrando
                            <span class="font-medium tabular-nums text-foreground">{{ rango.desde }}–{{ rango.hasta
                                }}</span>
                            de
                            <span class="font-medium tabular-nums text-foreground">{{ totalFiltrado }}</span>
                            <span v-if="data.selectedId.length" class="ml-2 text-foreground">· {{ data.selectedId.length }}
                                seleccionados</span>
                        </p>

                        <!-- Leyenda del punto de color que acompaña al código -->
                        <p class="flex items-center gap-3 text-[11px] text-muted-foreground">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span> Activo
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2 w-2 rounded-full bg-rose-500"></span> Inactivo
                            </span>
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <!-- Las filas por página ya no ocupan sitio en la barra de filtros -->
                        <label class="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                            <span class="sr-only">Filas por página</span>
                            <select v-model.number="porPagina" aria-label="Filas por página"
                                class="h-8 rounded-md border border-input bg-background px-1.5 text-[11px] text-foreground focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/30">
                                <option v-for="n in [10, 25, 50, 100]" :key="n" :value="n">{{ n }} / pág.</option>
                            </select>
                        </label>

                    <nav class="flex items-center gap-1" aria-label="Paginación">
                        <button type="button" @click="cambiarPagina(1)" :disabled="paginaActual === 1"
                            aria-label="Primera página"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-40">
                            <ChevronDoubleLeftIcon class="h-3.5 w-3.5" />
                        </button>
                        <button type="button" @click="cambiarPagina(paginaActual - 1)" :disabled="paginaActual === 1"
                            aria-label="Página anterior"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-40">
                            <ChevronLeftIcon class="h-4 w-4" />
                        </button>

                        <template v-for="(p, i) in paginasVisibles" :key="i">
                            <span v-if="p === '...'" class="px-1 text-xs text-muted-foreground">…</span>
                            <button v-else type="button" @click="cambiarPagina(Number(p))"
                                :aria-current="p === paginaActual ? 'page' : undefined" :class="[
                                    'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-xs font-medium tabular-nums transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                    p === paginaActual
                                        ? 'bg-foreground text-background shadow-sm'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                ]">
                                {{ p }}
                            </button>
                        </template>

                        <button type="button" @click="cambiarPagina(paginaActual + 1)"
                            :disabled="paginaActual === paginas" aria-label="Página siguiente"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-40">
                            <ChevronRightIcon class="h-4 w-4" />
                        </button>
                        <button type="button" @click="cambiarPagina(paginas)" :disabled="paginaActual === paginas"
                            aria-label="Última página"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-40">
                            <ChevronDoubleRightIcon class="h-3.5 w-3.5" />
                        </button>
                    </nav>
                    </div>
                </footer>
            </div>
        </div>

        <!-- Modales (acciones que sí hablan con el backend) -->
        <HistorialMultiples :show="data.historialMultipleOpen" :materiales="data.historialMateriales"
            @close="data.historialMultipleOpen = false" />

        <ImportarMaterialModal :show="data.importOpen" :columnas="props.columnasExcel ?? []"
            @close="data.importOpen = false" />

        <RegistrarCompra v-if="can(['update Material'])" :show="data.compraOpen" :materiales="filas"
            :faltantes="data.compraFaltantes" :faltantesOp="faltantesDeOp" @close="data.compraOpen = false" />

        <!-- `losSelect` llega diferido: se entrega {} para que el modal arme vacío y
             se relleno solo cuando bajen las listas, sin romper el render. -->
        <Create v-if="can(['create Material'])" :numberPermissions="props.numberPermissions" :titulos="titulos"
            :show="data.createOpen" @close="data.createOpen = false" :title="props.title"
            :losSelect="props.losSelect ?? {}" :materiales="filas" />

        <Edit v-if="can(['update Material'])" :titulos="titulos" :numberPermissions="props.numberPermissions"
            :show="data.editOpen" @close="data.editOpen = false" :Materiala="data.Materialo" :title="props.title"
            :losSelect="props.losSelect ?? {}" />

        <Delete v-if="can(['delete Material'])" :numberPermissions="props.numberPermissions" :show="data.deleteOpen"
            @close="data.deleteOpen = false" :Materiala="data.Materialo" :title="props.title" />

        <DeleteBulk v-if="can(['issuperadmin'])" :show="data.deleteBulkOpen" :materiales="data.bulkMateriales"
            :title="props.title" @close="data.deleteBulkOpen = false" @eliminados="alEliminarBulk" />

        <HistorialMovimientos v-if="can(['read Material'])" :show="data.historialOpen" :material="data.Materialo"
            @close="data.historialOpen = false" />

        <ProyeccionMaterialModal :show="data.proyeccionOpen" :material="data.proyeccionMaterial"
            :proyeccion="data.proyeccionMaterial?._proyeccionDetalle ?? null" @close="data.proyeccionOpen = false" />

        <ObservacionesMaterialModal :show="data.observacionesOpen" :material="data.observacionesMaterial"
            @close="data.observacionesOpen = false" />
    </AppLayout>
</template>

<style scoped>
@keyframes mat-page-in {
    from {
        opacity: 0;
        transform: translateY(3px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.mat-page {
    animation: mat-page-in 180ms cubic-bezier(0.22, 1, 0.36, 1);
}

.mat-scroll {
    scrollbar-width: thin;
    scrollbar-color: var(--border) transparent;
}

.mat-scroll::-webkit-scrollbar {
    width: 10px;
    height: 10px;
}

.mat-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.mat-scroll::-webkit-scrollbar-thumb {
    background: var(--border);
    border: 3px solid transparent;
    border-radius: 9999px;
    background-clip: content-box;
}

@media (prefers-reduced-motion: reduce) {
    .mat-page {
        animation: none;
    }
}
</style>
