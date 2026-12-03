<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import DataPagination from '@/components/DataPagination.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref, watch } from 'vue';

import {
    ArrowPathIcon,
    ArrowUpTrayIcon,
    BanknotesIcon,
    ChevronDownIcon,
    ChevronRightIcon,
    ChevronUpDownIcon,
    ChevronUpIcon,
    CubeIcon,
    EllipsisVerticalIcon,
    FunnelIcon,
    MagnifyingGlassIcon,
    PencilIcon,
    PlusIcon,
    SquaresPlusIcon,
    TrashIcon,
    XMarkIcon,
} from '@heroicons/vue/24/solid';

import Create from '@/pages/Producto/Create.vue';
import Edit from '@/pages/Producto/Edit.vue';
import Delete from '@/pages/Producto/Delete.vue';
import VentaProductos from '@/pages/Producto/VentaProductos.vue';
import ImportarProductoModal from '@/pages/Producto/ImportarProductoModal.vue';
import DistribucionTallas from '@/pages/Producto/DistribucionTallas.vue';
import ModalDependenciasProducto from '@/pages/Producto/ModalDependenciasProducto.vue';

import { zilef_nuber_format } from '@/global.ts';

const props = defineProps({
    // El listado ya no viaja en la respuesta inicial: se pide por bloques a
    // Producto.lote(). `productos` queda solo por compatibilidad con llamadas
    // antiguas a esta página.
    productos: { type: Array as () => any[], default: undefined },
    total: { type: Number, default: 0 },
    // `inicial` y `lote`: de cuántos en cuántos se baja el listado.
    carga: { type: Object as () => any, default: () => ({}) },
    // Versión del listado en el servidor. Si cambia, la copia del navegador
    // (localStorage) queda vieja y se descarta.
    cache_version: { type: Number, default: 0 },
    breadcrumbs: { type: Array as () => Array<{ label?: string; href?: string }>, default: () => [] },
    perPage: Number,
    title: String,
    numberPermissions: Number,
    losSelect: Object,
    fotos_disponibles: { type: Array as () => string[], default: () => [] },
    // Catálogo liviano para los modales de venta y alta (llega diferido).
    catalogoVenta: { type: Array as () => any[], default: () => [] },
    // 1 = promedio de los precios del material; 2 = su último precio. Decide
    // cuál de los dos costes del formulario es el vigente.
    metodo_costos: { type: Number, default: 1 },
    metodo_costos_label: { type: String, default: '' },
});

const breadcrumbCollapsed = ref(false);

/* --------------------------------------------------------------------------
 * Foto del producto en el listado.
 *
 * La miniatura de la columna «Foto» se dibuja a FOTO_MINIATURA_PX y, al pasar
 * el mouse, se abre una vista previa ampliada al FOTO_AMPLIACION_PORCENTAJE por
 * ciento de ese tamaño (600 = seis veces más grande, 384 px).
 * ------------------------------------------------------------------------ */

/** Lado de la miniatura de la columna «Foto», en px. */
const FOTO_MINIATURA_PX = 64;
/** Ampliación de la vista previa al pasar el mouse, en % de la miniatura. */
const FOTO_AMPLIACION_PORCENTAJE = 600;
/** Lado de la vista previa, derivado de las dos constantes anteriores (384 px). */
const FOTO_VISTA_PREVIA_PX = Math.round((FOTO_MINIATURA_PX * FOTO_AMPLIACION_PORCENTAJE) / 100);
/** Separación entre el cursor y la vista previa, para no taparlo. */
const FOTO_MARGEN_CURSOR_PX = 16;

/* --------------------------------------------------------------------------
 * Tabla 100% en cliente con carga por bloques.
 *
 * La vista abre al instante (esqueleto) y el listado se pide de 10 en 10 a
 * Producto.lote(). Buscar, filtrar, ordenar y paginar es todo local. La copia
 * de lo ya cargado se guarda en localStorage junto con la versión del listado:
 * al volver a esta vista se pinta al instante y, si la versión no cambió, no se
 * vuelve a pedir nada. Cuando un producto cambia, el servidor sube la versión y
 * la próxima entrada descarta la copia y refresca.
 * ------------------------------------------------------------------------ */

const TAMANO_BLOQUE = Math.max(1, Number(props.carga?.lote) || 10);
const CLAVE_CACHE = 'productos_index_cache_v1';
/** Tope de filas guardadas en localStorage para no agotar la cuota. */
const MAX_FILAS_CACHE = 400;

type CacheProductos = {
    version: number;
    total: number;
    filas: any[];
    guardadoEn: number;
};

const leerCache = (): CacheProductos | null => {
    if (typeof window === 'undefined') return null;
    try {
        const raw = localStorage.getItem(CLAVE_CACHE);
        if (!raw) return null;
        const cache = JSON.parse(raw) as CacheProductos;
        if (Number(cache?.version) !== Number(props.cache_version)) return null;
        if (!Array.isArray(cache?.filas)) return null;
        return cache;
    } catch {
        return null;
    }
};

// Se lee en el setup, no en onMounted: así la primera pintura ya trae las filas
// guardadas y no se alcanza a ver el esqueleto.
const cacheInicial = leerCache();

const filas = ref<any[]>([...(cacheInicial?.filas ?? [])]);
const totalServidor = ref(Number(cacheInicial?.total ?? props.total ?? filas.value.length));
const cargandoResto = ref(false);
const cargandoInicial = ref(!(cacheInicial?.filas?.length));

/** Tanda en curso: si los props cambian a mitad, la descarga anterior se descarta. */
let tanda = 0;

let guardadoPendiente: ReturnType<typeof setTimeout> | null = null;

const guardarCache = () => {
    if (typeof window === 'undefined') return;
    if (guardadoPendiente) clearTimeout(guardadoPendiente);

    // Se escribe con retraso: cada bloque no tiene que bloquear el hilo con un
    // JSON.stringify grande.
    guardadoPendiente = setTimeout(() => {
        try {
            const cache: CacheProductos = {
                version: Number(props.cache_version),
                total: totalServidor.value,
                filas: filas.value.slice(0, MAX_FILAS_CACHE),
                guardadoEn: Date.now(),
            };
            localStorage.setItem(CLAVE_CACHE, JSON.stringify(cache));
        } catch {
            // Cuota llena o modo privado: la vista sigue funcionando en memoria.
        }
    }, 250);
};

const limpiarCache = () => {
    if (typeof window === 'undefined') return;
    try {
        localStorage.removeItem(CLAVE_CACHE);
    } catch {}
};

const cargarResto = async (desde = filas.value.length) => {
    const mia = ++tanda;
    cargandoResto.value = filas.value.length < totalServidor.value;

    try {
        let cursor = Math.max(0, desde);

        while (mia === tanda && cursor < totalServidor.value) {
            const respuesta = await fetch(
                `${route('Producto.lote')}?desde=${cursor}&limite=${TAMANO_BLOQUE}`,
                {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );

            if (!respuesta.ok) break;

            const payload = await respuesta.json();
            if (mia !== tanda) return;

            const nuevos = (payload?.productos ?? []) as any[];
            totalServidor.value = Number(payload?.total ?? totalServidor.value);

            if (nuevos.length === 0) break;

            const vistos = new Set(filas.value.map((producto: any) => producto.id));
            const limpios = nuevos.filter((producto: any) => !vistos.has(producto.id));
            filas.value = [...filas.value, ...limpios];
            cursor += nuevos.length;

            // Ya hay datos en pantalla: se apaga el esqueleto inicial y se
            // guarda la copia del navegador.
            cargandoInicial.value = false;
            guardarCache();

            if (nuevos.length < TAMANO_BLOQUE) break;
        }
    } catch {
        // Sin el resto de la lista la tabla sigue sirviendo; recargando se intenta.
    } finally {
        if (mia === tanda) {
            cargandoResto.value = false;
            cargandoInicial.value = false;
        }
    }
};

const reiniciarListado = () => {
    tanda++;
    filas.value = [];
    totalServidor.value = Number(props.total ?? 0);
    cargandoInicial.value = true;
    cargarResto(0);
};

onMounted(() => {
    // Con una copia completa no se pide nada: la versión garantiza que no está
    // vieja. Si quedó a medias, se retoma desde donde iba.
    if (!cacheInicial?.filas?.length) {
        reiniciarListado();
    } else if (filas.value.length < totalServidor.value) {
        cargarResto(filas.value.length);
    }
});

// La versión cambia cuando alguien escribe un producto (esta pestaña u otra):
// la copia del navegador queda vieja y hay que volver a bajar los bloques.
watch(
    () => props.cache_version,
    (nueva, vieja) => {
        if (Number(nueva) === Number(vieja)) return;
        limpiarCache();
        reiniciarListado();
    },
);

const obtenerFiltrosGuardados = () => {
    try {
        const raw = localStorage.getItem('filtros_producto');
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const filtrosGuardados = typeof window !== 'undefined' ? obtenerFiltrosGuardados() : null;

const busqueda = ref(filtrosGuardados?.busqueda ?? '');
const estadoFiltro = ref(filtrosGuardados?.estadoFiltro ?? 'Activo');
const categoriaFiltro = ref(filtrosGuardados?.categoriaFiltro ?? '');
const familiaFiltro = ref(filtrosGuardados?.familiaFiltro ?? '');
const controlVarianteFiltro = ref(filtrosGuardados?.controlVarianteFiltro ?? '');
const opcionFiltro = ref(filtrosGuardados?.opcionFiltro ?? '');
const precioPreventaFiltro = ref(filtrosGuardados?.precioPreventaFiltro ?? '');
const costeProduccionFiltro = ref(filtrosGuardados?.costeProduccionFiltro ?? '');
const tallasFiltro = ref(filtrosGuardados?.tallasFiltro ?? '');
const cantidadFiltro = ref(filtrosGuardados?.cantidadFiltro ?? '');
const fichaFiltro = ref(filtrosGuardados?.fichaFiltro ?? '');

const sortKey = ref(filtrosGuardados?.sortKey ?? 'updated_at');
const sortDir = ref<'asc' | 'desc'>(filtrosGuardados?.sortDir ?? 'desc');
const porPagina = ref<number>(filtrosGuardados?.porPagina ?? (props.perPage ?? 10));
const pagina = ref(1);
const cargando = ref(false);

const columnas = [
    { key: 'Codigo_interno', label: 'Código', sortable: true, align: 'left', headerClass: 'min-w-[120px]', cellClass: 'min-w-[120px]' },
    { key: 'Titulo_Shopify', label: 'Producto', sortable: true, align: 'left', headerClass: 'min-w-[260px]', cellClass: 'min-w-[260px]' },
    { key: 'fotos', label: 'Foto', sortable: false, align: 'left', headerClass: 'w-[88px]', cellClass: 'w-[88px]' },
    { key: 'cantidad', label: 'Cantidad', sortable: false, align: 'right', headerClass: 'w-[100px]', cellClass: 'w-[100px]' },
    { key: 'Categoria_original', label: 'Categoría', sortable: true, align: 'left', headerClass: 'hidden min-w-[190px] lg:table-cell', cellClass: 'hidden min-w-[190px] lg:table-cell' },
    { key: 'Control_de_variante', label: 'Variante', sortable: true, align: 'left', headerClass: 'hidden min-w-[170px] xl:table-cell', cellClass: 'hidden min-w-[170px] xl:table-cell' },
    { key: 'Estado', label: 'Estado', sortable: true, align: 'left', headerClass: 'w-[110px]', cellClass: 'w-[110px]' },
    { key: 'coste_produccion', label: 'Coste producción · último precio', sortable: true, align: 'right', headerClass: 'w-[140px]', cellClass: 'w-[140px]' },
    { key: 'precio_venta_producto', label: 'Precio venta', sortable: true, align: 'right', headerClass: 'w-[140px]', cellClass: 'w-[140px]' },
    { key: 'tallas', label: 'Tallas', sortable: false, align: 'left', headerClass: 'hidden min-w-[150px] md:table-cell', cellClass: 'hidden min-w-[150px] md:table-cell' },
] as const;

const titulos = [
    { order: 'Codigo_interno', label: 'Codigo_interno', type: 'string', default: 'COD-001' },
    { order: 'ID_producto_Shopify', label: 'ID_producto_Shopify', type: 'string' },
    { order: 'Categoria_original', label: 'Categoria_original', type: 'string' },
    { order: 'Familia_normalizada', label: 'Familia_normalizada', type: 'string' },
    { order: 'Titulo_Shopify', label: 'Titulo_Shopify', type: 'string' },
    { order: 'Control_de_variante', label: 'Control_de_variante', type: 'string' },
    { order: 'Opciones', label: 'Opciones', type: 'string' },
    { order: 'Estado', label: 'Estado', type: 'string' },
    { order: 'Observaciones', label: 'Observaciones', type: 'string' },
    { order: 'descripcion', label: 'descripcion', type: 'text' },
    { order: 'costo_anticipado', label: 'costo_anticipado', type: 'number' },
    { order: 'precio_venta_producto', label: 'precio_venta_producto', type: 'number' },
];

const data = reactive({
    Productoo: null as any,
    createOpen: false,
    editOpen: false,
    deleteOpen: false,
    ventaOpen: false,
    importOpen: false,
    distribucionOpen: false,
    distribucionProducto: null as any,
    deleteBulkOpen: false,
    deletingBulk: false,
    modalBloqueadosOpen: false,
    productosBloqueados: [] as any[],
    productosEliminados: 0,
});

const seleccionados = reactive<Set<number>>(new Set());

const todosSeleccionados = computed(() =>
    visibles.value.length > 0 && visibles.value.every((p: any) => seleccionados.has(p.id)),
);

const algunoSeleccionado = computed(() =>
    visibles.value.some((p: any) => seleccionados.has(p.id)) && !todosSeleccionados.value,
);

const toggleProducto = (id: number) => {
    if (seleccionados.has(id)) {
        seleccionados.delete(id);
    } else {
        seleccionados.add(id);
    }
};

const toggleTodos = () => {
    if (todosSeleccionados.value) {
        visibles.value.forEach((p: any) => seleccionados.delete(p.id));
    } else {
        visibles.value.forEach((p: any) => seleccionados.add(p.id));
    }
};

const limpiarSeleccion = () => seleccionados.clear();

const eliminarSeleccionados = () => {
    data.deleteBulkOpen = true;
};

const confirmarEliminarBulk = async () => {
    data.deletingBulk = true;
    try {
        const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '';
        const respuesta = await fetch(route('Producto.destroy-bulk'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ ids: Array.from(seleccionados) }),
        });

        const resultado = await respuesta.json();
        data.deleteBulkOpen = false;

        if (resultado?.bloqueados?.length > 0) {
            data.productosBloqueados = resultado.bloqueados;
            data.productosEliminados = Number(resultado.eliminados || 0);
            data.modalBloqueadosOpen = true;

            const idsBloqueados = new Set(resultado.bloqueados.map((b: any) => Number(b.id)));
            Array.from(seleccionados).forEach((id: number) => {
                if (!idsBloqueados.has(id)) {
                    seleccionados.delete(id);
                }
            });

            if (resultado.eliminados > 0) {
                recargar();
            }
        } else {
            seleccionados.clear();
            recargar();
        }
    } catch {
        data.deleteBulkOpen = false;
    } finally {
        data.deletingBulk = false;
    }
};

const selectClass = 'h-9 rounded-md border border-input bg-background px-2 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/30';

const normalizar = (valor: any): string =>
    String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();

const estadoNormalizado = (valor: any): 'Activo' | 'Inactivo' => {
    const texto = normalizar(valor);
    return ['1', 'activo', 'activa', 'true', 'si', 'sí'].includes(texto) ? 'Activo' : 'Inactivo';
};

const ESTADO_ESTILOS = {
    activo: {
        dot: 'bg-emerald-500',
        badge: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300',
    },
    inactivo: {
        dot: 'bg-slate-400',
        badge: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-500/30 dark:bg-slate-500/10 dark:text-slate-300',
    },
};

const estadoEstilo = (valor: any) =>
    ESTADO_ESTILOS[estadoNormalizado(valor) === 'Activo' ? 'activo' : 'inactivo'];

const segmentoClass = (activo: boolean) => [
    'whitespace-nowrap border-l border-border px-2.5 text-xs font-medium transition first:border-l-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring',
    activo
        ? 'bg-foreground text-background shadow-sm'
        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
];

const formatearPrecio = (valor: any, decimales = 0): string =>
    valor === null || valor === undefined || valor === '' ? '—' : zilef_nuber_format(valor, decimales, true);

// El precio estimado es decimal: solo muestra centavos cuando realmente los trae.
const decimalesDe = (valor: any): number =>
    Number.isFinite(Number(valor)) && Math.round(Number(valor) * 100) % 100 !== 0 ? 2 : 0;

// Coste y precio de venta que se muestran. El coste vivo es el que calcula el
// listado con el parámetro de costos vigente; sin ficha ni procesos queda en lo
// guardado en la BD. El precio de venta es automático (300% del coste), salvo en
// los productos que aún no tienen coste: ahí se conserva el precio histórico.
const costeDe = (producto: any): number => {
    const vivo = Number(producto?.coste_produccion_vivo ?? 0) || 0;
    return vivo > 0 ? vivo : Number(producto?.coste_produccion ?? 0) || 0;
};

const precioVentaDe = (producto: any): number =>
    costeDe(producto) > 0
        ? Number(producto?.precio_venta_vivo ?? 0) || 0
        : Number(producto?.precio_venta_producto ?? 0) || 0;

const texto = (valor: any, fallback = '—'): string => {
    const resultado = String(valor ?? '').trim();
    return resultado !== '' ? resultado : fallback;
};

// Fotos por ángulo que llegan del modelo (url ya apunta a /storage/produc_photos).
const fotosDe = (producto: any): any[] =>
    (Array.isArray(producto?.fotos) ? producto.fotos : []).filter((foto: any) => foto?.url);

const fotoPrincipal = (producto: any): any | null => fotosDe(producto)[0] ?? null;

const fotoAmpliada = ref<any | null>(null);

const abrirFotos = (producto: any) => {
    if (fotosDe(producto).length) fotoAmpliada.value = producto;
};

// Vista previa ampliada de la miniatura: se ancla al cursor y se recoge para
// no salirse de la ventana por la derecha ni por abajo.
const vistaPrevia = ref<{ url: string; alt: string; x: number; y: number } | null>(null);

const mostrarVistaPrevia = (evento: MouseEvent, producto: any) => {
    const foto = fotoPrincipal(producto);
    if (!foto) return;
    vistaPrevia.value = {
        url: foto.url,
        alt: `${producto.Codigo_interno || producto.Titulo_Shopify} — ${foto.etiqueta ?? 'Foto'}`,
        x: evento.clientX,
        y: evento.clientY,
    };
};

const moverVistaPrevia = (evento: MouseEvent) => {
    if (!vistaPrevia.value) return;
    vistaPrevia.value = { ...vistaPrevia.value, x: evento.clientX, y: evento.clientY };
};

const ocultarVistaPrevia = () => {
    vistaPrevia.value = null;
};

const estiloVistaPrevia = computed(() => {
    if (!vistaPrevia.value) return {};
    const { x, y } = vistaPrevia.value;
    const ancho = FOTO_VISTA_PREVIA_PX;
    const alto = FOTO_VISTA_PREVIA_PX;

    // Si el cursor está cerca del borde, la vista previa pasa al otro lado.
    let izquierda = x + FOTO_MARGEN_CURSOR_PX;
    let arriba = y + FOTO_MARGEN_CURSOR_PX;
    if (typeof window !== 'undefined') {
        const margen = 8;
        if (izquierda + ancho + margen > window.innerWidth) {
            izquierda = Math.max(margen, x - ancho - FOTO_MARGEN_CURSOR_PX);
        }
        if (arriba + alto + margen > window.innerHeight) {
            arriba = Math.max(margen, window.innerHeight - alto - margen);
        }
    }

    return { left: `${izquierda}px`, top: `${arriba}px` };
});

const tallasDe = (producto: any): string[] => {
    const lista = producto?.distribuciones_por_tallas ?? producto?.distribucionesPorTallas ?? [];
    if (!Array.isArray(lista)) return [];
    return Array.from(
        new Set(
            lista
                .map((talla: any) => String(talla?.talla ?? '').trim())
                .filter((talla: string) => talla !== ''),
        ),
    );
};

// Desglose que valida la columna Cantidad: existencia recibida por talla.
const detalleTallasDe = (producto: any): string => {
    const lista = producto?.distribuciones_por_tallas ?? producto?.distribucionesPorTallas ?? [];
    if (!Array.isArray(lista)) return '';

    const porTalla = new Map<string, number>();
    lista.forEach((item: any) => {
        const talla = String(item?.talla ?? '').trim();
        const cantidad = Number(item?.cantidad_recibida_buena ?? 0);
        if (talla === '' || !Number.isFinite(cantidad) || cantidad <= 0) return;
        porTalla.set(talla, (porTalla.get(talla) ?? 0) + cantidad);
    });

    return Array.from(porTalla, ([talla, cantidad]) => `${talla} ${cantidad}`).join(' · ');
};

const distribucionesDe = (producto: any): any[] => {
    const lista = producto?.distribuciones_por_tallas ?? producto?.distribucionesPorTallas ?? [];
    return Array.isArray(lista) ? lista : [];
};

const tieneTallas = (producto: any): boolean => tallasDe(producto).length > 0;

const tieneCantidad = (producto: any): boolean =>
    distribucionesDe(producto).some((item: any) => Number(item?.cantidad_recibida_buena ?? 0) > 0);

// Cada fila trae lo que necesitan los filtros sin volver a recorrer la BD.
const preparadas = computed(() =>
    filas.value.map((producto: any) => ({
        ...producto,
        _estado: estadoNormalizado(producto.Estado),
        _tieneTallas: tieneTallas(producto),
        _tieneCantidad: tieneCantidad(producto),
        _tieneFicha: Number(producto.ficha_id ?? 0) > 0,
        _busqueda: normalizar(
            [producto.Codigo_interno, producto.ID_producto_Shopify, producto.Titulo_Shopify].join(' '),
        ),
    })),
);

// Búsqueda y categoría reducen el universo; las listas del desplegable
// «Más filtros» se calculan sobre este subconjunto, como en Materiales.
// El estado se aplica más adelante para que sus chips siempre muestren
// el total real y no se auto-excluyan al elegir uno.
const baseFiltrada = computed(() =>
    preparadas.value.filter((producto: any) => {
        if (busqueda.value.trim() && !producto._busqueda.includes(normalizar(busqueda.value))) {
            return false;
        }
        if (categoriaFiltro.value && normalizar(producto.Categoria_original) !== normalizar(categoriaFiltro.value)) {
            return false;
        }
        return true;
    }),
);

const opcionesDe = (campo: string): Array<{ value: string; label: string; count: number }> => {
    const grupos = new Map<string, { value: string; label: string; count: number }>();
    baseFiltrada.value.forEach((producto: any) => {
        const raw = String(producto[campo] ?? '').trim();
        if (!raw) return;
        const clave = normalizar(raw);
        const previo = grupos.get(clave);
        if (previo) {
            previo.count++;
        } else {
            grupos.set(clave, { value: raw, label: raw, count: 1 });
        }
    });
    return Array.from(grupos.values()).sort((a, b) => a.value.localeCompare(b.value, 'es'));
};

const categoriasDisponibles = computed(() => opcionesDe('Categoria_original'));
const familiasDisponibles = computed(() => opcionesDe('Familia_normalizada'));
const controlesVarianteDisponibles = computed(() => opcionesDe('Control_de_variante'));

const opcionesEstado = computed(() => [
    { value: '', label: 'Ambos', count: baseFiltrada.value.length },
    { value: 'Activo', label: 'Activos', count: baseFiltrada.value.filter((p: any) => p._estado === 'Activo').length },
    { value: 'Inactivo', label: 'Inactivos', count: baseFiltrada.value.filter((p: any) => p._estado === 'Inactivo').length },
]);

const opcionesBinarias = (campo: string, textos: { con: string; sin: string }) => [
    { value: '', label: 'Todas' },
    { value: 'con', label: `${textos.con} (${baseFiltrada.value.filter((p: any) => p[campo]).length})` },
    { value: 'sin', label: `${textos.sin} (${baseFiltrada.value.filter((p: any) => !p[campo]).length})` },
];

const opcionesTallas = computed(() => opcionesBinarias('_tieneTallas', { con: 'Con tallas', sin: 'Sin tallas' }));
const opcionesCantidad = computed(() => opcionesBinarias('_tieneCantidad', { con: 'Con cantidad', sin: 'Sin cantidad' }));
const opcionesFicha = computed(() => opcionesBinarias('_tieneFicha', { con: 'Con ficha', sin: 'Sin ficha' }));
// Los dos filtros de dinero cuentan sobre lo mismo que muestran las columnas.
const opcionesPrecioPreventa = computed(() => [
    { value: '', label: 'Todos' },
    { value: 'con_precio', label: `Con precio (${baseFiltrada.value.filter((p: any) => precioVentaDe(p) > 0).length})` },
    { value: 'sin_precio', label: `Sin precio (${baseFiltrada.value.filter((p: any) => precioVentaDe(p) <= 0).length})` },
]);

const opcionesCosteProduccion = computed(() => [
    { value: '', label: 'Todos' },
    { value: 'con_coste', label: `Con coste (${baseFiltrada.value.filter((p: any) => costeDe(p) > 0).length})` },
    { value: 'sin_coste', label: `Sin coste (${baseFiltrada.value.filter((p: any) => costeDe(p) <= 0).length})` },
]);

const filtradas = computed(() =>
    baseFiltrada.value.filter((producto: any) => {
        if (estadoFiltro.value && producto._estado !== estadoFiltro.value) {
            return false;
        }
        if (familiaFiltro.value && normalizar(producto.Familia_normalizada) !== normalizar(familiaFiltro.value)) {
            return false;
        }
        if (
            controlVarianteFiltro.value
            && normalizar(producto.Control_de_variante) !== normalizar(controlVarianteFiltro.value)
        ) {
            return false;
        }
        if (
            opcionFiltro.value.trim()
            && !normalizar(producto.Opciones).includes(normalizar(opcionFiltro.value))
        ) {
            return false;
        }
        if (precioPreventaFiltro.value === 'con_precio' && precioVentaDe(producto) <= 0) return false;
        if (precioPreventaFiltro.value === 'sin_precio' && precioVentaDe(producto) > 0) return false;
        if (costeProduccionFiltro.value === 'con_coste' && (producto.coste_produccion_ultimo ?? 0) <= 0) return false;
        if (costeProduccionFiltro.value === 'sin_coste' && (producto.coste_produccion_ultimo ?? 0) > 0) return false;
        if (tallasFiltro.value === 'con' && !tieneTallas(producto)) return false;
        if (tallasFiltro.value === 'sin' && tieneTallas(producto)) return false;
        if (cantidadFiltro.value === 'con' && !tieneCantidad(producto)) return false;
        if (cantidadFiltro.value === 'sin' && tieneCantidad(producto)) return false;
        if (fichaFiltro.value === 'con' && !Number(producto.ficha_id ?? 0)) return false;
        if (fichaFiltro.value === 'sin' && Number(producto.ficha_id ?? 0)) return false;
        return true;
    }),
);

const collator = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });

const valorOrden = (producto: any, key: string): any => {
    if (key === 'Estado') return producto._estado;
    // Se ordena por lo mismo que se muestra en la celda.
    if (key === 'coste_produccion') return Number(producto?.coste_produccion_ultimo ?? 0) || 0;
    if (key === 'precio_venta_producto') return precioVentaDe(producto);
    return producto[key];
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
const totalRegistros = computed(() => totalFiltrado.value);
const totalProductos = computed(() => Math.max(totalServidor.value, filas.value.length));
const paginas = computed(() => Math.max(1, Math.ceil(totalFiltrado.value / porPagina.value)));
const paginaActual = computed(() => Math.min(pagina.value, paginas.value));
const ultimaPagina = computed(() => paginas.value);
const desde = computed(() => (totalFiltrado.value === 0 ? 0 : (paginaActual.value - 1) * porPagina.value + 1));
const hasta = computed(() => Math.min(paginaActual.value * porPagina.value, totalFiltrado.value));

const visibles = computed(() => {
    const inicio = (paginaActual.value - 1) * porPagina.value;
    return ordenadas.value.slice(inicio, inicio + porPagina.value);
});
const filtrosAvanzados = computed(
    () =>
        [
            familiaFiltro.value,
            controlVarianteFiltro.value,
            opcionFiltro.value,
            precioPreventaFiltro.value,
            costeProduccionFiltro.value,
            tallasFiltro.value,
            cantidadFiltro.value,
            fichaFiltro.value,
        ].filter((valor) => String(valor ?? '').trim() !== '').length,
);

const filtrosActivos = computed(
    () =>
        filtrosAvanzados.value
        + (busqueda.value.trim() !== '' ? 1 : 0)
        // "Activo" es el valor con el que abre la lista, no un filtro aplicado.
        + (estadoFiltro.value !== 'Activo' ? 1 : 0)
        + (categoriaFiltro.value !== '' ? 1 : 0),
);

const hayFiltros = computed(() => filtrosActivos.value > 0);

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

const guardarFiltrosStorage = () => {
    try {
        localStorage.setItem(
            'filtros_producto',
            JSON.stringify({
                busqueda: busqueda.value,
                estadoFiltro: estadoFiltro.value,
                categoriaFiltro: categoriaFiltro.value,
                familiaFiltro: familiaFiltro.value,
                controlVarianteFiltro: controlVarianteFiltro.value,
                opcionFiltro: opcionFiltro.value,
                precioPreventaFiltro: precioPreventaFiltro.value,
                costeProduccionFiltro: costeProduccionFiltro.value,
                tallasFiltro: tallasFiltro.value,
                cantidadFiltro: cantidadFiltro.value,
                fichaFiltro: fichaFiltro.value,
                sortKey: sortKey.value,
                sortDir: sortDir.value,
                porPagina: porPagina.value,
            }),
        );
    } catch {}
};

watch(
    [
        busqueda,
        estadoFiltro,
        categoriaFiltro,
        familiaFiltro,
        controlVarianteFiltro,
        opcionFiltro,
        precioPreventaFiltro,
        costeProduccionFiltro,
        tallasFiltro,
        cantidadFiltro,
        fichaFiltro,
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

watch(
    [busqueda, estadoFiltro, categoriaFiltro, familiaFiltro, controlVarianteFiltro, opcionFiltro, precioPreventaFiltro, costeProduccionFiltro, tallasFiltro, cantidadFiltro, fichaFiltro, pagina],
    () => {
        seleccionados.clear();
    },
);

const accionFila = (accion: string, producto: any) => {
    data.Productoo = producto;

    if (accion === 'edit') data.editOpen = true;
    if (accion === 'tallas') {
        data.distribucionProducto = producto;
        data.distribucionOpen = true;
    }
    if (accion === 'delete') data.deleteOpen = true;
};

const limpiarFiltros = () => {
    busqueda.value = '';
    estadoFiltro.value = 'Activo';
    categoriaFiltro.value = '';
    familiaFiltro.value = '';
    controlVarianteFiltro.value = '';
    opcionFiltro.value = '';
    precioPreventaFiltro.value = '';
    costeProduccionFiltro.value = '';
    tallasFiltro.value = '';
    cantidadFiltro.value = '';
    fichaFiltro.value = '';
    guardarFiltrosStorage();
};

const rutaIndex = new URL(String(route('Producto.index')), window.location.origin).pathname;

router.on('start', (event) => {
    const url = event.detail.visit.url;
    const pathname = url instanceof URL ? url.pathname : new URL(String(url), window.location.origin).pathname;
    if (pathname === rutaIndex) cargando.value = true;
});
router.on('finish', () => {
    cargando.value = false;
});

const recargar = () => {
    // Se descarta la copia local y se piden de nuevo total y versión. Si la
    // versión cambió, el watcher reinicia; si no cambió, se reinicia aquí.
    limpiarCache();
    const versionAntes = Number(props.cache_version);

    router.reload({
        only: ['total', 'cache_version', 'carga'],
        preserveScroll: true,
        onSuccess: () => {
            if (Number(props.cache_version) === versionAntes) {
                reiniciarListado();
            }
        },
    });
};
</script>

<template>

    <Head :title="props.title" />

    <AppLayout>
        <div class="flex flex-col gap-4 p-4 sm:p-6">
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
                        <h1 class="text-2xl font-semibold tracking-tight text-foreground">Productos</h1>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
                            role="status" aria-live="polite">
                            <span class="tabular-nums">
                                <span class="font-medium text-foreground">{{ totalRegistros }}</span>
                                {{ totalRegistros === 1 ? 'producto' : 'productos' }}
                            </span>
                            <span v-if="hayFiltros" class="text-border">·</span>
                            <span v-if="hayFiltros" class="tabular-nums">
                                de <span class="font-medium text-foreground">{{ totalProductos }}</span>
                            </span>
                            <span v-if="totalRegistros !== visibles.length" class="text-border">·</span>
                            <span v-if="totalRegistros !== visibles.length" class="tabular-nums">
                                <span class="font-medium text-foreground">{{ visibles.length }}</span>
                                en esta página
                            </span>
                            <span v-if="cargandoResto"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground">
                                <ArrowPathIcon class="h-3 w-3 animate-spin" />
                                <span class="tabular-nums">cargando {{ filas.length }} de {{ totalProductos }}</span>
                            </span>
                            <span v-if="hayFiltros"
                                class="inline-flex items-center gap-1 rounded-full border border-border bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-foreground">
                                <FunnelIcon class="h-3 w-3" />
                                {{ filtrosActivos }}
                                {{ filtrosActivos === 1 ? 'filtro activo' : 'filtros activos' }}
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

                    <div class="flex flex-wrap items-center gap-2" v-if="!breadcrumbCollapsed">
                        <button type="button" @click="recargar" :disabled="cargando" title="Actualizar datos"
                            aria-label="Actualizar datos"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:pointer-events-none disabled:opacity-50">
                            <ArrowPathIcon class="h-4 w-4" :class="{ 'animate-spin': cargando }" />
                        </button>

                        <PrimaryButton v-if="can(['create Venta', 'create Producto'])" type="button"
                            class="h-9 bg-sky-600 hover:bg-sky-700 focus:ring-sky-500"
                            @click="data.ventaOpen = true">
                            <BanknotesIcon class="mr-1.5 h-4 w-4" />
                            Vender productos
                        </PrimaryButton>

                        <PrimaryButton v-if="can(['create Producto'])" type="button"
                            class="h-9 bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-500"
                            @click="data.importOpen = true">
                            <ArrowUpTrayIcon class="mr-1.5 h-4 w-4" />
                            Cargar Excel
                        </PrimaryButton>

                        <PrimaryButton v-if="can(['create Producto'])" type="button" class="h-9"
                            @click="data.createOpen = true">
                            <PlusIcon class="mr-1.5 h-4 w-4" />
                            Nuevo producto
                        </PrimaryButton>
                    </div>
                </div>
        </div>

            <div class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                <div class="flex flex-col gap-2.5 border-b border-border p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative min-w-[220px] flex-1">
                            <MagnifyingGlassIcon
                                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <input v-model="busqueda" type="search" aria-label="Buscar productos"
                                placeholder="Buscar por código o título…"
                                class="h-9 w-full rounded-md border border-input bg-background pl-9 pr-9 text-sm text-foreground shadow-sm placeholder:text-muted-foreground focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/30" />
                            <button v-if="busqueda" type="button" @click="busqueda = ''" aria-label="Limpiar búsqueda"
                                class="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                <XMarkIcon class="h-3.5 w-3.5" />
                            </button>
                        </div>

                        <select v-model="categoriaFiltro" aria-label="Filtrar por categoría"
                            :class="[selectClass, 'max-w-[220px]']">
                            <option value="">Todas las categorías</option>
                            <option v-for="opcion in categoriasDisponibles" :key="opcion.value" :value="opcion.value">
                                {{ opcion.label }}
                            </option>
                        </select>

                        <div class="flex items-center gap-1.5">
                            <span
                                class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Estado</span>
                            <div class="inline-flex h-9 items-stretch overflow-hidden rounded-md border border-border bg-card shadow-sm"
                                role="group" aria-label="Filtrar productos por estado">
                                <button v-for="opcion in opcionesEstado" :key="opcion.value || 'todos'" type="button"
                                    @click="estadoFiltro = opcion.value" :aria-pressed="estadoFiltro === opcion.value"
                                    :class="segmentoClass(estadoFiltro === opcion.value)">
                                    {{ opcion.label }}
                                    <span class="ml-1 tabular-nums opacity-70">{{ opcion.count }}</span>
                                </button>
                            </div>
                        </div>

                        <select v-model.number="porPagina" aria-label="Registros por página" :class="selectClass">
                            <option v-for="n in [10, 25, 50, 100]" :key="n" :value="n">{{ n }} / página</option>
                        </select>

                        <button v-if="hayFiltros" type="button" @click="limpiarFiltros"
                            class="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-card px-3 text-xs font-medium text-foreground shadow-sm transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                            <XMarkIcon class="h-3.5 w-3.5" />
                            Limpiar
                        </button>
                    </div>

                    <!-- Fila 2: filtros por columna -->
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-8">
                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Familia
                            <select v-model="familiaFiltro" :class="[selectClass, 'w-full']">
                                <option value="">Todas</option>
                                <option v-for="opcion in familiasDisponibles" :key="opcion.value" :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Control de variante
                            <select v-model="controlVarianteFiltro" :class="[selectClass, 'w-full']">
                                <option value="">Todos</option>
                                <option v-for="opcion in controlesVarianteDisponibles" :key="opcion.value"
                                    :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Opciones contiene
                            <input v-model="opcionFiltro" type="search" placeholder="Ej. S, M, L…"
                                :class="[selectClass, 'w-full']" />
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Precio venta
                            <select v-model="precioPreventaFiltro" :class="[selectClass, 'w-full']">
                                <option v-for="opcion in opcionesPrecioPreventa" :key="opcion.value" :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Coste producción
                            <select v-model="costeProduccionFiltro" :class="[selectClass, 'w-full']">
                                <option v-for="opcion in opcionesCosteProduccion" :key="opcion.value" :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Tallas
                            <select v-model="tallasFiltro" :class="[selectClass, 'w-full']">
                                <option v-for="opcion in opcionesTallas" :key="opcion.value" :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Cantidad planificada
                            <select v-model="cantidadFiltro" :class="[selectClass, 'w-full']">
                                <option v-for="opcion in opcionesCantidad" :key="opcion.value" :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-xs font-medium text-muted-foreground">
                            Ficha producto
                            <select v-model="fichaFiltro" :class="[selectClass, 'w-full']">
                                <option v-for="opcion in opcionesFicha" :key="opcion.value" :value="opcion.value">
                                    {{ opcion.label }}
                                </option>
                            </select>
                        </label>
                    </div>
                </div>

                <div class="mat-scroll max-h-[68vh] overflow-auto overscroll-contain">
                    <table class="w-full min-w-[1330px] border-collapse text-sm">
                        <thead>
                            <tr>
                                <th v-if="can(['issuperadmin'])" scope="col" class="w-10 bg-muted px-3 py-2.5">
                                    <input type="checkbox" :checked="todosSeleccionados"
                                        :indeterminate="algunoSeleccionado" @change="toggleTodos"
                                        class="h-4 w-4 rounded border-border accent-foreground"
                                        aria-label="Seleccionar todos" />
                                </th>
                                <th v-for="col in columnas" :key="col.key" scope="col"
                                    :aria-sort="col.sortable ? ariaSort(col.key) : undefined" :class="[
                                        'bg-muted px-3 py-2.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground',
                                        col.align === 'right' ? 'text-right' : 'text-left',
                                        col.headerClass,
                                    ]">
                                    <button v-if="col.sortable" type="button" @click="ordenarPor(col.key)" :class="[
                                        'group/sort inline-flex items-center gap-1 rounded-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background',
                                        col.align === 'right' ? 'w-full justify-end' : '',
                                    ]">
                                        <span>{{ col.label }}</span>
                                        <span
                                            class="text-muted-foreground/60 transition-colors group-hover/sort:text-foreground">
                                            <ChevronUpIcon v-if="indicador(col.key) === 'asc'" class="h-3 w-3" />
                                            <ChevronDownIcon v-else-if="indicador(col.key) === 'desc'"
                                                class="h-3 w-3" />
                                            <ChevronUpDownIcon v-else
                                                class="h-3 w-3 opacity-0 transition-opacity group-hover/sort:opacity-100" />
                                        </span>
                                    </button>
                                    <span v-else>{{ col.label }}</span>
                                </th>

                                <th scope="col"
                                    class="sticky right-0 z-30 w-[104px] border-l border-border bg-muted px-2 py-2.5 text-right text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">
                                    Acciones
                                </th>
                            </tr>
                        </thead>

                        <tbody v-if="cargando || cargandoInicial">
                            <tr v-for="n in 8" :key="'skeleton-' + n" class="border-b border-border/60">
                                <td :colspan="columnas.length + 1" class="px-4 py-3">
                                    <div class="flex items-center gap-4">
                                        <div class="h-3.5 w-20 animate-pulse rounded bg-muted"></div>
                                        <div class="h-3.5 w-56 animate-pulse rounded bg-muted"></div>
                                        <div class="h-3.5 flex-1 animate-pulse rounded bg-muted"></div>
                                        <div class="h-3.5 w-24 animate-pulse rounded bg-muted"></div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>

                        <tbody v-else-if="visibles.length" :key="paginaActual" class="mat-page">
                            <tr v-for="producto in visibles" :key="producto.id"
                                class="group border-b border-border/60 transition-colors last:border-0 hover:bg-muted/40"
                                :class="{ 'bg-primary/5': seleccionados.has(producto.id) }">
                                <td v-if="can(['issuperadmin'])" class="w-10 px-3 py-3 align-top">
                                    <input type="checkbox" :checked="seleccionados.has(producto.id)"
                                        @change="toggleProducto(producto.id)"
                                        class="h-4 w-4 rounded border-border accent-foreground"
                                        :aria-label="`Seleccionar ${producto.Codigo_interno || producto.Titulo_Shopify}`" />
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <div class="flex flex-col gap-0.5">
                                        <span class="font-semibold tabular-nums tracking-tight text-foreground">
                                            {{ texto(producto.Codigo_interno) }}
                                        </span>
                                        <span v-if="producto.ID_producto_Shopify"
                                            class="block max-w-[140px] truncate text-[10px] text-muted-foreground"
                                            :title="producto.ID_producto_Shopify">
                                            {{ producto.ID_producto_Shopify }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-3 py-3 align-top">
                                    <div class="flex max-w-[300px] flex-col gap-0.5">
                                        <span class="truncate font-medium text-foreground"
                                            :title="producto.Titulo_Shopify">
                                            {{ texto(producto.Titulo_Shopify) }}
                                        </span>
                                        <span class="truncate text-[11px] text-muted-foreground"
                                            :title="producto.descripcion">
                                            {{ texto(producto.descripcion, 'Sin descripción') }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-3 py-3 align-top">
                                    <button v-if="fotoPrincipal(producto)" type="button"
                                        @click="abrirFotos(producto)"
                                        @mouseenter="mostrarVistaPrevia($event, producto)"
                                        @mousemove="moverVistaPrevia"
                                        @mouseleave="ocultarVistaPrevia"
                                        :title="`Ver las fotos de ${producto.Codigo_interno || producto.Titulo_Shopify}`"
                                        :aria-label="`Ver las fotos de ${producto.Codigo_interno || producto.Titulo_Shopify}`"
                                        class="block overflow-hidden rounded-lg border border-border bg-muted/40 shadow-sm transition hover:border-ring focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                        :style="{ width: `${FOTO_MINIATURA_PX}px`, height: `${FOTO_MINIATURA_PX}px` }">
                                        <img :src="fotoPrincipal(producto)?.url"
                                            :alt="producto.Codigo_interno || producto.Titulo_Shopify"
                                            class="h-full w-full object-cover" loading="lazy" />
                                    </button>
                                    <span v-else class="text-xs text-muted-foreground">—</span>
                                </td>

                                <td class="px-3 py-3 text-right align-top">
                                    <div class="flex flex-col items-end gap-0.5">
                                        <span class="font-semibold tabular-nums text-foreground">
                                            {{ Number(producto.cantidad ?? 0) }}
                                        </span>
                                        <span v-if="detalleTallasDe(producto)"
                                            class="max-w-[130px] truncate text-[11px] tabular-nums text-muted-foreground"
                                            :title="detalleTallasDe(producto)">
                                            {{ detalleTallasDe(producto) }}
                                        </span>
                                    </div>
                                </td>

                                <td class="hidden px-3 py-3 align-top lg:table-cell">
                                    <div class="flex max-w-[210px] flex-col gap-0.5">
                                        <span class="truncate text-sm text-foreground"
                                            :title="producto.Categoria_original">
                                            {{ texto(producto.Categoria_original) }}
                                        </span>
                                        <span class="truncate text-[11px] text-muted-foreground"
                                            :title="producto.Familia_normalizada">
                                            {{ texto(producto.Familia_normalizada, 'Sin familia') }}
                                        </span>
                                    </div>
                                </td>

                                <td class="hidden px-3 py-3 align-top xl:table-cell">
                                    <div class="flex max-w-[190px] flex-col gap-0.5">
                                        <span class="truncate text-sm text-foreground"
                                            :title="producto.Control_de_variante">
                                            {{ texto(producto.Control_de_variante) }}
                                        </span>
                                        <span class="truncate text-[11px] text-muted-foreground"
                                            :title="producto.Opciones">
                                            {{ texto(producto.Opciones, 'Sin opciones') }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-3 py-3 align-top">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium"
                                        :class="estadoEstilo(producto.Estado).badge">
                                        <span class="h-1.5 w-1.5 rounded-full"
                                            :class="estadoEstilo(producto.Estado).dot"></span>
                                        {{ estadoNormalizado(producto.Estado) }}
                                    </span>
                                </td>

                                <td class="px-3 py-3 text-right align-top">
                                    <div class="flex flex-col items-end gap-0.5">
                                        <span class="font-semibold tabular-nums text-foreground">
                                            {{ formatearPrecio(producto.coste_produccion_ultimo ?? 0, decimalesDe(producto.coste_produccion_ultimo ?? 0)) }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-3 py-3 text-right align-top">
                                    <div class="flex flex-col items-end gap-0.5">
                                        <span class="font-semibold tabular-nums text-foreground">
                                            {{ formatearPrecio(precioVentaDe(producto), decimalesDe(precioVentaDe(producto))) }}
                                        </span>
                                        <span class="text-[11px] tabular-nums text-emerald-600 dark:text-emerald-400">
                                            Ganancia {{ formatearPrecio(precioVentaDe(producto) - costeDe(producto), decimalesDe(precioVentaDe(producto) - costeDe(producto))) }}
                                        </span>
                                    </div>
                                </td>

                                <td class="hidden px-3 py-3 align-top md:table-cell">
                                    <div class="flex max-w-[190px] flex-wrap items-center gap-1">
                                        <span v-for="talla in tallasDe(producto).slice(0, 3)" :key="talla"
                                            class="inline-flex min-w-6 items-center justify-center rounded border border-border bg-muted/60 px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                            {{ talla }}
                                        </span>
                                        <span v-if="tallasDe(producto).length > 3"
                                            class="inline-flex min-w-6 items-center justify-center rounded border border-border bg-muted/60 px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground"
                                            :title="tallasDe(producto).slice(3).join(', ')">
                                            +{{ tallasDe(producto).length - 3 }}
                                        </span>
                                        <span v-if="!tallasDe(producto).length"
                                            class="text-xs text-muted-foreground">—</span>
                                    </div>
                                </td>

                                <td
                                    class="sticky right-0 z-10 w-[104px] border-l border-border/60 bg-card px-2 py-2 align-middle shadow-[-8px_0_16px_-16px_rgba(0,0,0,0.35)] transition-colors group-hover:bg-muted/40">
                                    <div class="flex items-center justify-end gap-1">
                                        <button v-if="can(['update Producto'])" type="button"
                                            @click="accionFila('tallas', producto)" title="Tallas"
                                            :aria-label="`Editar tallas de ${producto.Codigo_interno || producto.Titulo_Shopify}`"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                            <SquaresPlusIcon class="h-4 w-4" />
                                        </button>
                                        <button v-if="can(['update Producto'])" type="button"
                                            @click="accionFila('edit', producto)" title="Editar"
                                            :aria-label="`Editar ${producto.Codigo_interno || producto.Titulo_Shopify}`"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                            <PencilIcon class="h-4 w-4" />
                                        </button>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger type="button" title="Acciones"
                                                :aria-label="`Acciones de ${producto.Codigo_interno || producto.Titulo_Shopify}`"
                                                class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                                <EllipsisVerticalIcon class="h-4 w-4" />
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" class="w-56 p-1">
                                                <DropdownMenuItem v-if="can(['delete Producto'])"
                                                    @click="accionFila('delete', producto)" variant="destructive"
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

                        <tbody v-else>
                            <tr>
                                <td :colspan="columnas.length + 1" class="px-6 py-16">
                                    <!-- El filtro no casó con lo descargado hasta ahora:
                                         mientras baja el resto, filas falsas en vez de una
                                         tabla hueca. -->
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
                                            {{
                                                cargandoResto
                                                    ? 'Cargando productos…'
                                                    : hayFiltros
                                                        ? 'No hay productos que coincidan'
                                                        : 'Aún no hay productos'
                                            }}
                                        </h3>
                                        <p class="mt-1 text-sm text-muted-foreground">
                                            {{
                                                cargandoResto
                                                    ? 'La lista se completa en segundo plano; busca o filtra mientras tanto.'
                                                    : hayFiltros
                                                        ? 'Ajusta los filtros o límpialos para ver más resultados.'
                                                        : 'Crea el primer producto o carga un Excel para empezar.'
                                            }}
                                        </p>
                                        <button v-if="hayFiltros && !cargandoResto" type="button" @click="limpiarFiltros"
                                            class="mt-4 inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-3 py-1.5 text-xs font-medium text-foreground shadow-sm transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                                            <XMarkIcon class="h-3.5 w-3.5" />
                                            Limpiar filtros
                                        </button>
                                        <PrimaryButton v-else-if="!cargandoResto && can(['create Producto'])" type="button" class="mt-4"
                                            @click="data.createOpen = true">
                                            <PlusIcon class="mr-1.5 h-4 w-4" />
                                            Crear el primer producto
                                        </PrimaryButton>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <DataPagination v-if="!cargando" :current-page="paginaActual" :last-page="ultimaPagina" :from="desde"
                    :to="hasta" :total="totalRegistros" :item-label="totalRegistros === 1 ? 'producto' : 'productos'"
                    @page="cambiarPagina" />
            </div>
        </div>

        <Teleport to="body">
            <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="translate-y-4 opacity-0"
                enter-to-class="translate-y-0 opacity-100" leave-active-class="transition duration-150 ease-in"
                leave-from-class="translate-y-0 opacity-100" leave-to-class="translate-y-4 opacity-0">
                <div v-if="can(['issuperadmin']) && seleccionados.size > 0"
                    class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2">
                    <div
                        class="flex items-center gap-3 rounded-xl border border-border bg-card px-4 py-2.5 shadow-xl ring-1 ring-black/5">
                        <span class="text-sm font-medium text-foreground">
                            {{ seleccionados.size }}
                            {{ seleccionados.size === 1 ? 'producto seleccionado' : 'productos seleccionados' }}
                        </span>
                        <div class="h-4 w-px bg-border" />
                        <button type="button" @click="eliminarSeleccionados"
                            class="inline-flex items-center gap-1.5 rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white shadow-sm transition hover:bg-red-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:ring-offset-background">
                            <TrashIcon class="h-3.5 w-3.5" />
                            Eliminar
                        </button>
                        <button type="button" @click="limpiarSeleccion"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <XMarkIcon class="h-3.5 w-3.5" />
                            Cancelar
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <Teleport to="body">
            <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0"
                enter-to-class="opacity-100" leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100" leave-to-class="opacity-0">
                <div v-if="data.deleteBulkOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="data.deleteBulkOpen = false" />
                    <div class="relative w-full max-w-md rounded-xl border border-border bg-card p-6 shadow-xl">
                        <h2 class="text-base font-semibold text-foreground">Eliminar productos</h2>
                        <p class="mt-2 text-sm text-muted-foreground">
                            ¿Estás seguro de que deseas eliminar
                            <span class="font-semibold text-foreground">{{ seleccionados.size }}</span>
                            {{ seleccionados.size === 1 ? 'producto' : 'productos' }}?
                            Esta acción no se puede deshacer.
                        </p>
                        <div class="mt-6 flex justify-end gap-2">
                            <button type="button" @click="data.deleteBulkOpen = false" :disabled="data.deletingBulk"
                                class="inline-flex items-center rounded-md border border-border bg-card px-4 py-2 text-sm font-medium text-foreground shadow-sm transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
                                Cancelar
                            </button>
                            <button type="button" @click="confirmarEliminarBulk" :disabled="data.deletingBulk"
                                class="inline-flex items-center gap-1.5 rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-red-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:pointer-events-none disabled:opacity-50">
                                <TrashIcon class="h-4 w-4" />
                                {{ data.deletingBulk ? 'Eliminando...' : 'Sí, eliminar' }}
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <ImportarProductoModal :show="data.importOpen" @close="data.importOpen = false" />

        <VentaProductos v-if="can(['create Venta', 'create Producto'])" :show="data.ventaOpen"
            :productos="props.catalogoVenta" @close="data.ventaOpen = false" @saved="recargar" />

        <Create v-if="can(['create Producto'])" :numberPermissions="props.numberPermissions" :titulos="titulos"
            :show="data.createOpen" @close="data.createOpen = false" :title="props.title"
            :losSelect="props.losSelect" :productos="props.catalogoVenta" :metodoCostos="props.metodo_costos"
            :metodoCostosLabel="props.metodo_costos_label" :fotosDisponibles="props.fotos_disponibles" />

        <Edit v-if="can(['update Producto'])" :titulos="titulos" :numberPermissions="props.numberPermissions"
            :show="data.editOpen" @close="data.editOpen = false" :Productoa="data.Productoo" :title="props.title"
            :losSelect="props.losSelect" :metodoCostos="props.metodo_costos"
            :metodoCostosLabel="props.metodo_costos_label" :fotosDisponibles="props.fotos_disponibles" />

        <Delete v-if="can(['delete Producto'])" :numberPermissions="props.numberPermissions" :show="data.deleteOpen"
            @close="data.deleteOpen = false" :Productoa="data.Productoo" :title="props.title" />

        <DistribucionTallas v-if="can(['update Producto'])" :show="data.distribucionOpen"
            @close="data.distribucionOpen = false" :title="props.title" :productoId="data.distribucionProducto?.id"
            :productoLabel="data.distribucionProducto?.Codigo_interno"
            :items="data.distribucionProducto?.distribuciones_por_tallas || []"
            :ordenesTallas="data.distribucionProducto?.ordenes_con_tallas || []" />

        <ModalDependenciasProducto :show="data.modalBloqueadosOpen" :bloqueados="data.productosBloqueados"
            :eliminados="data.productosEliminados" @close="data.modalBloqueadosOpen = false" />

        <!-- Vista amplia (100 px) de las fotos por ángulo, fuera del scroll de la tabla -->
        <Teleport to="body">
            <div v-if="fotoAmpliada" class="fixed inset-0 z-[120] flex items-center justify-center bg-black/60 p-4"
                role="dialog" aria-modal="true" @click.self="fotoAmpliada = null">
                <div class="w-full max-w-lg rounded-xl border border-border bg-card p-4 shadow-2xl">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-foreground">
                                {{ fotoAmpliada.Codigo_interno }} — {{ fotoAmpliada.Titulo_Shopify }}
                            </p>
                            <p class="text-xs text-muted-foreground">Fotos del producto</p>
                        </div>
                        <button type="button" @click="fotoAmpliada = null" aria-label="Cerrar"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground shadow-sm transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2">
                            <XMarkIcon class="h-4 w-4" />
                        </button>
                    </div>
                    <div class="mt-3 flex flex-wrap justify-center gap-3">
                        <figure v-for="foto in fotosDe(fotoAmpliada)" :key="foto.campo" class="w-[100px]">
                            <a :href="foto.url" target="_blank" rel="noopener"
                                class="block h-[100px] w-[100px] overflow-hidden rounded-lg border border-border bg-muted/40">
                                <img :src="foto.url"
                                    :alt="`${fotoAmpliada.Codigo_interno} — ${foto.etiqueta}`"
                                    class="h-full w-full object-cover" />
                            </a>
                            <figcaption class="mt-1 text-center text-[11px] font-medium text-muted-foreground">
                                {{ foto.etiqueta }}
                            </figcaption>
                        </figure>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Vista previa ampliada de la miniatura: sigue al cursor y no captura el mouse -->
        <Teleport to="body">
            <div v-if="vistaPrevia"
                class="pointer-events-none fixed z-[130] rounded-lg border border-border bg-card p-1 shadow-2xl"
                :style="estiloVistaPrevia" aria-hidden="true">
                <img :src="vistaPrevia.url" :alt="vistaPrevia.alt" class="block rounded object-contain"
                    :style="{ width: `${FOTO_VISTA_PREVIA_PX}px`, height: `${FOTO_VISTA_PREVIA_PX}px` }" />
            </div>
        </Teleport>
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
