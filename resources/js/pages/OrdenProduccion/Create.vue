<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import AvisoMaterialesSinPrecio from '@/pages/OrdenProduccion/AvisoMaterialesSinPrecio.vue';
import DistribucionTallasEditor from '@/pages/OrdenProduccion/DistribucionTallasEditor.vue';
import {
    normalizarTalla,
    tallaDeMaterial,
    useMaterialesConcretos,
    type LineaFicha,
    type ObjetivoConcreto,
} from '@/composables/materialesConcretosOp';
import { PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/solid';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch, watchEffect } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { formatdinero } from '@/global.ts';

const props = defineProps({
    show: Boolean,
    title: String,
    roles: Object,
    titulos: Object, //parametros de la clase principal
    losSelect: Object,
    numberPermissions: Number,
    borrador: Object,
});
const emit = defineEmits(['close']);

const usuarioActual = computed<any>(() => (usePage().props as any)?.auth?.user ?? null);
const responsableNombre = computed(() => usuarioActual.value?.name || 'el usuario actual');

type ItemDistribucion = {
    id?: number;
    grupo?: number | null;
    talla: string;
    cantidad_planificada: number | string;
    producto_id?: number | null;
    material_id?: number | null;
    _origen?: 'producto' | 'grupo' | 'manual';
};

type MaterialSeleccionado = {
    id: number;
    nombre: string;
    unidad: string;
    cantidad: string;
};

const distribucion = reactive({
    items: [] as Array<ItemDistribucion>,
});

const grupoTallas = ref<number | null>(null);

// Una OP produce productos (como antes) o materiales procesados. El modo se
// elige al inicio y oculta la sección que no aplica.
const modoObjetivo = ref<'producto' | 'material'>('producto');

const modalProductoDistribucion = reactive({
    show: false,
    productoId: null as number | null,
});

const productoEnEdicion = computed(() => {
    if (!modalProductoDistribucion.productoId) return null;
    return productosSel.find((p) => p.id === modalProductoDistribucion.productoId) ?? null;
});

const distribucionProductoEnEdicion = computed<ItemDistribucion[]>({
    get: () => {
        if (!modalProductoDistribucion.productoId) return [];
        return distribucion.items.filter((i) => i.producto_id === modalProductoDistribucion.productoId);
    },
    set: (nuevasFilas) => {
        if (!modalProductoDistribucion.productoId) return;
        const pid = modalProductoDistribucion.productoId;
        const ajenas = distribucion.items.filter((i) => i.producto_id !== pid);
        const asignadas = nuevasFilas.map((f) => ({
            ...f,
            producto_id: pid,
        }));
        distribucion.items = [...ajenas, ...asignadas];
    },
});

const abrirModalDistribucionProducto = (productoId: number) => {
    modalProductoDistribucion.productoId = productoId;
    modalProductoDistribucion.show = true;
};

const cerrarModalDistribucionProducto = () => {
    modalProductoDistribucion.show = false;
    modalProductoDistribucion.productoId = null;
};

const productosSel = reactive([] as Array<{ id: number; nombre: string; opciones: string[]; cantidad: string }>);
const selIds = ref<number[]>([]);

const materialesSel = reactive([] as MaterialSeleccionado[]);
const materialesSelIds = ref<number[]>([]);

// Solo productos con ficha técnica y al menos un proceso: sin ficha no hay
// requerimiento de materiales y sin proceso no hay costo de producción.
const opcionesProducto = computed(() =>
    (props.losSelect?.producto_referencia_id || []).filter((p: any) => p.ficha && (p.procesos || []).length),
);

// Solo materiales procesados y con ficha: sin receta no se puede producir ni
// costear la OP.
const opcionesMaterial = computed(() =>
    (props.losSelect?.materiales_procesados || []).filter((m: any) => m.ficha),
);

const materialDe = (id: number) => opcionesMaterial.value.find((m: any) => Number(m.id) === Number(id));

const productoDe = (id: number) => opcionesProducto.value.find((p: any) => Number(p.id) === Number(id));

/** La talla que trae un material objetivo: '' en una base, que produce en todas. */
const tallaDelObjetivo = (id: number): string => tallaDeMaterial(materialDe(id));

// Material concreto de cada línea genérica de la ficha: el hijo de la talla que
// pide la orden. No se elige a mano, se deriva de la distribución por tallas, y
// con él se calculan el kit, el faltante y el costo de la OP.
const concretos = useMaterialesConcretos(() => props.losSelect?.materiales_familias || {});

const fichaDe = (objetivoId: number, esMaterial: boolean) =>
    (esMaterial ? materialDe(objetivoId) : productoDe(objetivoId))?.ficha_materiales || [];

/**
 * Objetivos de la orden con las unidades que piden por talla. Una fila de talla
 * sin producto (la del editor global) va al primer producto seleccionado, igual
 * que hace el backend al resolver los concretos; un material procesado se produce
 * por cantidad y sin talla.
 */
const objetivosDeLaOrden = computed<ObjetivoConcreto[]>(() => {
    const destino = productosSel[0]?.id ?? 0;
    const tallasPorProducto = new Map<number, Record<string, number>>();

    for (const item of distribucion.items) {
        const unidades = Number(item.cantidad_planificada) || 0;
        const productoId = Number(item.producto_id) || destino;
        if (unidades <= 0 || !productoId) continue;

        const talla = normalizarTalla(item.talla);
        const porTalla = tallasPorProducto.get(productoId) ?? {};
        porTalla[talla] = (porTalla[talla] || 0) + unidades;
        tallasPorProducto.set(productoId, porTalla);
    }

    return [
        ...productosSel.map((p) => ({
            id: p.id,
            nombre: p.nombre,
            esMaterial: false,
            lineas: fichaDe(p.id, false) as LineaFicha[],
            unidades: tallasPorProducto.get(p.id) ?? {},
        })),
        ...materialesSel.map((m) => ({
            id: m.id,
            nombre: m.nombre,
            esMaterial: true,
            lineas: fichaDe(m.id, true) as LineaFicha[],
            // Un hijo ya trae su talla en el material: con ella se deriva el hijo de
            // las líneas genéricas. Una base produce en todas, así que va sin talla.
            unidades: { [tallaDelObjetivo(m.id)]: Number(m.cantidad) || 0 },
        })),
    ];
});

const resolucion = computed(() => concretos.resolver(objetivosDeLaOrden.value));

// Solo los objetivos cuya ficha declara bases de familia: son los que necesitan
// el hijo de cada talla pedida.
const objetivosConcretos = computed(() => resolucion.value.objetivos);

// Cada talla pedida necesita su propio hijo de la familia; si falta el de alguna,
// o si la orden todavía no tiene tallas, no se sabe qué material se va a gastar.
const faltanConcretos = computed(
    () => resolucion.value.tallasSinHijo.length > 0 || resolucion.value.sinTallas.length > 0,
);

// Ningún material que la orden va a gastar puede quedarse sin precio: la OP se
// registraría costeada en cero.
const materialesSinPrecio = computed(() => resolucion.value.sinPrecio);

// En los textos de los botones la lista completa no cabe: se nombran los
// primeros y se cuenta el resto, que se ve entero en el aviso de la orden.
const materialesSinPrecioResumen = computed(() => {
    const nombres = materialesSinPrecio.value;
    if (nombres.length <= 4) return nombres.join(' · ');

    return `${nombres.slice(0, 3).join(' · ')} y ${nombres.length - 3} más`;
});

// El servidor reporta bajo esta clave lo que falta para resolver los concretos,
// aunque el formulario ya no la envíe: salen de las tallas de la orden.
const errorConcretos = computed(() => (form.errors as Record<string, string>).materiales_concretos ?? '');

const totalMateriales = computed(() =>
    materialesSel.reduce((total, m) => total + (Number(m.cantidad) || 0), 0),
);

const cantidadPlanificada = computed(() =>
    modoObjetivo.value === 'material' ? totalMateriales.value : totalTallas.value,
);

const objetivoSeleccionado = computed(() =>
    modoObjetivo.value === 'material' ? materialesSel : productosSel,
);

const sinObjetivos = computed(() => objetivoSeleccionado.value.length === 0);

const sincronizarMateriales = (ids: number[]) => {
    for (const id of ids) {
        if (!materialesSel.some((m) => m.id === id)) {
            const opcion = materialDe(id);
            if (!opcion) continue;
            materialesSel.push({
                id,
                nombre: opcion.name,
                unidad: opcion.unidad_inventario || 'u',
                cantidad: '1',
            });
        }
    }

    for (let i = materialesSel.length - 1; i >= 0; i--) {
        if (!ids.includes(materialesSel[i].id)) {
            materialesSel.splice(i, 1);
        }
    }
};

watch(materialesSelIds, (ids) => sincronizarMateriales([...ids]));

const cambiarModo = (modo: 'producto' | 'material') => {
    if (modoObjetivo.value === modo) return;

    modoObjetivo.value = modo;
    if (modo === 'material') {
        selIds.value = [];
        productosSel.splice(0, productosSel.length);
        distribucion.items = [];
    } else {
        materialesSelIds.value = [];
        materialesSel.splice(0, materialesSel.length);
    }
};

const distribucionPorProducto = (productoId: number) => {
    return distribucion.items.filter((i) => i.producto_id === productoId);
};

const totalCantidadDistribucionProducto = (productoId: number) => {
    return distribucionPorProducto(productoId).reduce((acc, item) => acc + (Number(item.cantidad_planificada) || 0), 0);
};

// Consumo, inventario y costo de los materiales que la orden va a gastar: los
// hijos de cada talla pedida en las líneas genéricas y el material de la ficha en
// las demás.
const resumenMateriales = computed(() =>
    [...resolucion.value.filas].sort((a, b) => b.necesita - b.proyectado - (a.necesita - a.proyectado)),
);

// El precio es el que usa el parámetro costos_promedio (promedio o último); sin
// él, se conserva el costo teórico digitado en la ficha.
const costoFichas = computed(() => resolucion.value.costo);

const costoProceso = computed(() => Number(form.costo_proceso) || 0);
const costoTotal = computed(() => costoFichas.value + costoProceso.value);

const productosSinFicha = computed(() =>
    productosSel.filter((p) => {
        const op: any = opcionesProducto.value.find((o: any) => o.id === p.id);
        return !op?.ficha;
    }),
);

const hayFaltantes = computed(() => resumenMateriales.value.some((m) => m.necesita > m.proyectado));

// El salto a «Lista para taller» se mide contra la existencia actual del
// material concreto, que es exactamente lo que comprueba el servidor al cambiar
// el estado de la orden; el proyectado no cuenta porque aún no es bodega.
const sinExistenciaParaLista = computed(() => resumenMateriales.value.filter((m) => m.necesita - m.fisico > 0.00005));

const puedePasarALista = computed(
    () =>
        !sinObjetivos.value &&
        !faltanConcretos.value &&
        !materialesSinPrecio.value.length &&
        sinExistenciaParaLista.value.length === 0,
);

// El botón «Guardar» se bloquea mientras falte algo obligatorio: objetivo de la
// orden, el material hijo de cada talla pedida, su precio, taller/empresa externa
// según el tipo o una cantidad planificada mayor que cero.
const tallerRequerido = computed(() => form.tipo !== 'externa' && !form.taller_id);
const empresaExternaRequerida = computed(() => form.tipo === 'externa' && !form.empresa_externa_id);
const cantidadInvalida = computed(() => {
    if (modoObjetivo.value === 'material') {
        return materialesSel.some((m) => !(Number(m.cantidad) > 0));
    }
    return totalTallas.value <= 0;
});

const puedeGuardar = computed(
    () =>
        !sinObjetivos.value &&
        !faltanConcretos.value &&
        !materialesSinPrecio.value.length &&
        !tallerRequerido.value &&
        !empresaExternaRequerida.value &&
        !cantidadInvalida.value,
);

// Qué falta para saber qué material se gasta: el hijo de una talla pedida o las
// tallas de la orden.
const motivoFaltanConcretos = computed(() => {
    const { tallasSinHijo, sinTallas } = resolucion.value;
    const partes: string[] = [];

    if (tallasSinHijo.length) {
        partes.push(
            'Falta el material hijo de ' +
                tallasSinHijo.map((falta) => `${falta.familia} talla ${falta.talla} (${falta.objetivo})`).join(' · ') +
                '.',
        );
    }
    if (sinTallas.length) {
        partes.push('Sin tallas asignadas no se sabe qué hijo se gasta en ' + sinTallas.join(' · ') + '.');
    }

    return partes.join(' ');
});

const motivoNoGuardar = computed(() => {
    if (sinObjetivos.value) return 'Selecciona el producto o el material procesado de la orden.';
    if (faltanConcretos.value) return motivoFaltanConcretos.value;
    if (materialesSinPrecio.value.length) {
        return 'Sin precio registrado: ' + materialesSinPrecioResumen.value + '.';
    }
    if (tallerRequerido.value) return 'Selecciona el taller de la orden.';
    if (empresaExternaRequerida.value) return 'Selecciona la empresa externa de la orden.';
    if (cantidadInvalida.value) return 'La cantidad planificada debe ser mayor que cero.';
    return '';
});

const motivoNoPasarALista = computed(() => {
    if (sinObjetivos.value) return 'Selecciona el producto o el material procesado de la orden.';
    if (faltanConcretos.value) return motivoFaltanConcretos.value;
    if (materialesSinPrecio.value.length) {
        return 'Sin precio registrado: ' + materialesSinPrecioResumen.value + '.';
    }
    if (!sinExistenciaParaLista.value.length) return '';

    return (
        'La existencia actual no alcanza para: ' +
        sinExistenciaParaLista.value
            .map((m) => `${m.nombre} (faltan ${Number((m.necesita - m.fisico).toFixed(2))}${m.unidad ? ' ' + m.unidad : ''})`)
            .join(' · ') +
        '.'
    );
});

const form = useForm({
    id: null as number | null,
    numero_op: '',
    cantidad_planificada: '',
    costo_proceso: 0,
    fecha_prevista_envio_taller: '',
    taller_id: '',
    tipo: 'taller',
    empresa_externa_id: '',
    id_shopify_producto: '',
    observaciones: '',
    distribucion_tallas: [] as Array<{ id?: number; producto_id?: number | null; talla: string; cantidad_planificada: number }>,
    grupo_tallas: null as number | null,
    productos: [] as number[],
    productos_cantidad: {} as Record<number, number>,
    materiales: [] as number[],
    materiales_cantidad: {} as Record<number, number>,
    pasar_a_lista: 0,
});

// Modo "continuar borrador": form.id guarda el id de la OP en Borrador a actualizar.
const prefillBorrador = ref(false);

// Al cambiar el tipo se limpia el campo que deja de aplicar
watch(
    () => form.tipo,
    (nuevoTipo) => {
        if (nuevoTipo === 'externa') {
            form.taller_id = '';
        } else {
            form.empresa_externa_id = '';
        }
    },
);

const totalTallas = computed(() => {
    return distribucion.items.reduce((acc: number, i) => acc + (Number(i.cantidad_planificada) || 0), 0);
});

// Costo de proceso de la OP: suma de los procesos de cada producto por las
// unidades de ese producto en la orden. No se digita; el backend guarda esta
// misma fórmula al recalcular los costos.
const costoProcesoDerivado = computed(() => {
    if (modoObjetivo.value === 'material') return 0;

    const cantidades: Record<number, number> = {};
    let sinProducto = 0;
    for (const item of distribucion.items) {
        const cantidad = Number(item.cantidad_planificada) || 0;
        if (item.producto_id) {
            cantidades[item.producto_id] = (cantidades[item.producto_id] || 0) + cantidad;
        } else {
            sinProducto += cantidad;
        }
    }

    const destino = productosSel[0]?.id;
    if (!Object.keys(cantidades).length) {
        if (destino) cantidades[destino] = totalTallas.value || (Number(form.cantidad_planificada) || 0);
    } else if (sinProducto > 0 && destino) {
        cantidades[destino] = (cantidades[destino] || 0) + sinProducto;
    }

    return productosSel.reduce((total: number, p) => {
        const op: any = opcionesProducto.value.find((o: any) => o.id === p.id);
        return total + (Number(op?.costo_proceso_total) || 0) * (cantidades[p.id] || 0);
    }, 0);
});

watch(
    costoProcesoDerivado,
    (valor) => {
        form.costo_proceso = Math.round(valor);
    },
    { immediate: true },
);


const parsearOpciones = (opciones: unknown): string[] => {
    const partes = String(opciones ?? '')
        .split(/[,-]/)
        .map((s) => s.trim())
        .filter(Boolean);
    return partes.length ? partes : ['Única'];
};

const agregarTallasDeProducto = (productoId: number, opciones: string[], distribucionPrevia: any[] = []) => {
    if (distribucionPrevia && distribucionPrevia.length > 0) {
        // La distribución guardada en el producto suele ser solo la plantilla
        // de tallas (creada con cantidad 0). Si todas vienen en cero, se usa 1
        // por talla para que la OP nazca con una cantidad planificada real y
        // los materiales de la ficha no se calculen sobre cero.
        const totalPrevio = distribucionPrevia.reduce((acc, dp) => acc + (Number(dp.cantidad_planificada) || 0), 0);

        for (const dp of distribucionPrevia) {
            const existe = distribucion.items.some(
                (i) =>
                    i.producto_id === productoId &&
                    i.talla.trim().toLowerCase() ===
                        String(dp.talla ?? '')
                            .trim()
                            .toLowerCase(),
            );
            if (!existe) {
                const cantidadPrevia = Number(dp.cantidad_planificada) || 0;
                distribucion.items.push({
                    id: dp.id,
                    grupo: dp.grupo ?? null,
                    talla: dp.talla ?? '',
                    cantidad_planificada: totalPrevio > 0 ? cantidadPrevia : 1,
                    producto_id: productoId,
                    _origen: 'producto',
                });
            }
        }
        return;
    }

    for (const talla of opciones) {
        const existe = distribucion.items.some((i) => i.producto_id === productoId && i.talla.trim().toLowerCase() === talla.trim().toLowerCase());
        if (!existe) {
            distribucion.items.push({
                talla,
                cantidad_planificada: '1',
                producto_id: productoId,
                _origen: 'producto',
            });
        }
    }
};

const quitarTallasDeProducto = (productoId: number) => {
    distribucion.items = distribucion.items.filter((i) => i.producto_id !== productoId);
};

const sincronizarProductos = (ids: number[]) => {
    for (const id of ids) {
        if (!productosSel.some((p) => p.id === id)) {
            const op = opcionesProducto.value.find((p: any) => p.id === id);
            if (!op) continue;
            const opciones = parsearOpciones(op.Opciones);
            const previo = op.distribuciones_por_tallas || [];
            productosSel.push({ id, nombre: op.name, opciones, cantidad: '1' });
            // Al continuar un borrador, las tallas se restauran del borrador, no de la plantilla del producto
            if (!prefillBorrador.value) {
                agregarTallasDeProducto(id, opciones, previo);
            }
        }
    }
    for (let i = productosSel.length - 1; i >= 0; i--) {
        if (!ids.includes(productosSel[i].id)) {
            quitarTallasDeProducto(productosSel[i].id);
            productosSel.splice(i, 1);
        }
    }
};

watch(selIds, (ids) => sincronizarProductos([...ids]));

const toggleProducto = (id: number) => {
    const i = selIds.value.indexOf(id);
    if (i >= 0) {
        selIds.value.splice(i, 1);
    } else {
        selIds.value.push(id);
    }
};

const quitarProducto = (id: number) => {
    toggleProducto(id);
};

const closeModal = () => {
    emit('close');
    form.reset();
    form.id = null;
    distribucion.items = [];
    grupoTallas.value = null;
    modalProductoDistribucion.show = false;
    modalProductoDistribucion.productoId = null;
    productosSel.length = 0;
    selIds.value = [];
    materialesSel.length = 0;
    materialesSelIds.value = [];
    modoObjetivo.value = 'producto';
};

const prepararPayload = () => {
    form.grupo_tallas = grupoTallas.value;

    if (modoObjetivo.value === 'material') {
        form.productos = [];
        form.productos_cantidad = {};
        form.materiales = [...materialesSelIds.value];
        form.materiales_cantidad = Object.fromEntries(
            materialesSel.map((m) => [m.id, Number(m.cantidad) || 1]),
        );
        form.cantidad_planificada = String(totalMateriales.value);
        form.distribucion_tallas = [];
        return;
    }

    form.materiales = [];
    form.materiales_cantidad = {};
    form.productos = [...selIds.value];
    // La cantidad de cada producto sale de su distribución de tallas; el
    // backend la usa para generar el kit de proceso material por material.
    form.productos_cantidad = Object.fromEntries(
        productosSel.map((p: any) => [p.id, totalCantidadDistribucionProducto(p.id)]),
    );
    form.cantidad_planificada = String(totalTallas.value);
    form.distribucion_tallas = distribucion.items
        .filter((item) => (item.talla && item.talla.trim() !== '') || Number(item.cantidad_planificada) > 0)
        .map((item) => ({
            ...(item.id ? { id: item.id } : {}),
            producto_id: item.producto_id ?? null,
            talla: (item.talla ?? '').trim(),
            cantidad_planificada: Number(item.cantidad_planificada) || 0,
        }));
};

const create = (evento?: Event) => {
    // Los dos botones de envío compiten por el mismo formulario: el salto a
    // «Lista para taller» solo se pide cuando el botón fue el que envió, así
    // que Enter o el botón normal no arrastran la bandera de un clic anterior.
    const submitter = (evento as SubmitEvent | null)?.submitter as HTMLElement | null;
    form.pasar_a_lista = submitter?.dataset?.lista === '1' ? 1 : 0;

    prepararPayload();
    const onSuccess = () => closeModal();
    const onError = () => null;
    // Si venimos de un borrador ("Terminar después"), se actualiza en vez de crear;
    // en ambos casos el registro queda en la cola de «Esperando materiales».
    if (form.id) {
        form.put(route('OrdenProduccion.update', form.id), { preserveScroll: true, onSuccess, onError });
    } else {
        form.post(route('OrdenProduccion.store'), { preserveScroll: true, onSuccess, onError });
    }
};

// Guarda la orden con los datos actuales como Borrador y la deja recuperable.
const terminarDespues = () => {
    form.pasar_a_lista = 0;
    prepararPayload();
    form.post(route('OrdenProduccion.borrador'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => null,
    });
};

watchEffect(() => {
    if (props.show) {
        form.errors = {};
        const b: any = props.borrador;
        if (b && b.id) {
            // Modo continuar: restaurar el borrador
            form.id = b.id;
            form.numero_op = b.numero_op ?? '';
            form.cantidad_planificada = b.cantidad_planificada != null ? String(b.cantidad_planificada) : '';
            form.fecha_prevista_envio_taller = String(b.fecha_prevista_envio_taller ?? '').substring(0, 10);
            form.taller_id = b.taller_id ?? '';
            form.tipo = b.tipo === 'externa' ? 'externa' : 'taller';
            form.empresa_externa_id = b.empresa_externa_id ?? '';
            form.id_shopify_producto = b.id_shopify_producto ?? '';
            form.observaciones = b.observaciones ?? '';

            prefillBorrador.value = true;
            const materialesBorrador = ((b.materiales || []) as any[]).map((m) => ({
                id: Number(m.id),
                nombre: m.codigo_material
                    ? `${m.codigo_material} — ${m.nombre_base}`
                    : (m.nombre_base || `Material #${m.id}`),
                unidad: m.unidad_inventario || 'u',
                cantidad: String(m.pivot?.cantidad ?? 1),
            }));

            if (materialesBorrador.length) {
                modoObjetivo.value = 'material';
                materialesSel.splice(0, materialesSel.length, ...materialesBorrador);
                materialesSelIds.value = materialesBorrador.map((m) => m.id);
                selIds.value = [];
                distribucion.items = [];
                grupoTallas.value = null;
            } else {
                modoObjetivo.value = 'producto';
                materialesSel.splice(0, materialesSel.length);
                materialesSelIds.value = [];
                const tallas = ((b.distribuciones_por_tallas || []) as any[]).filter((t) => !t.material_id);
                distribucion.items = tallas.map((t) => ({
                    id: t.id,
                    grupo: t.grupo ?? null,
                    talla: t.talla ?? '',
                    cantidad_planificada: t.cantidad_planificada ?? 0,
                    producto_id: t.producto_id ?? null,
                    _origen: 'manual',
                }));
                const conGrupo = tallas.find((t) => t.grupo != null);
                grupoTallas.value = conGrupo ? conGrupo.grupo : null;
                selIds.value = ((b.productos || []) as any[]).map((p) => p.id);
            }

            nextTick(() => {
                prefillBorrador.value = false;
            });
        } else {
            form.id = null;
            if (!form.numero_op) {
                form.numero_op = `OP-${props.losSelect?.siguiente_numero_op ?? 100}`;
            }
        }
    }
});

const aleatorioDe = (lista: any[]): any => {
    const opciones = (lista || []).filter((o: any) => o && o.id !== undefined && o.id !== null && o.id !== '');
    return opciones.length ? opciones[Math.floor(Math.random() * opciones.length)].id : '';
};

// Solo superadmin (numberPermissions > 99): el formulario llega con los
// selects resueltos al azar para poder probar sin diligenciarlo a mano.
const aplicarSeleccionAleatoria = () => {
    const seleccion: any = props.losSelect || {};
    const empresas = seleccion.empresa_externa_id || [];
    const usaExterna = empresas.length > 0 && Math.random() < 0.5;

    form.tipo = usaExterna ? 'externa' : 'taller';
    form.taller_id = usaExterna ? '' : aleatorioDe(seleccion.taller_id || []);
    form.empresa_externa_id = usaExterna ? aleatorioDe(empresas) : '';

    const productos = opcionesProducto.value || [];
    if (productos.length) {
        const producto = productos[Math.floor(Math.random() * productos.length)];
        selIds.value = [producto.id];
    }
};

watch(
    () => props.show,
    (visible) => {
        if (!visible) return;
        if ((props.borrador as any)?.id) return; // continuar un borrador no se altera
        if (Number(props.numberPermissions ?? 0) <= 99) return;
        aplicarSeleccionAleatoria();
    },
    { flush: 'post' },
);
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="closeModal" :maxWidth="'xl8'">
            <form class="p-6" @submit.prevent="create">
                <div class="mb-6 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                            {{ form.id ? 'Continuar' : lang().t('app.label.add') }} {{ props.title }}
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            El responsable de esta OP es
                            <b class="font-semibold text-gray-700 dark:text-gray-200">{{ responsableNombre }}</b>.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        class="-mr-2 rounded-md px-2 text-xl leading-none font-bold text-gray-400 transition hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                        title="Cerrar"
                        aria-label="Cerrar"
                    >
                        ✕
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-6 md:grid-cols-3 xl:grid-cols-5">
                    <div>
                        <InputLabel for="numero_op" :value="lang().t('app.label.numero_op') || 'Número OP'" />
                        <TextInput
                            id="numero_op"
                            type="text"
                            class="mt-1 block w-full cursor-not-allowed bg-gray-100 dark:bg-gray-800"
                            v-model="form.numero_op"
                            readonly
                            required
                            placeholder="OP-100"
                        />
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Formato: OP-XXX (XXX es un número).</p>
                        <InputError class="mt-2" :message="form.errors.numero_op" />
                    </div>

                    <div>
                        <InputLabel
                            for="fecha_prevista_envio_taller"
                            :value="lang().t('app.label.fecha_prevista_envio_taller') || 'Fecha Prevista Envío Taller'"
                        />
                        <TextInput
                            id="fecha_prevista_envio_taller"
                            type="date"
                            class="mt-1 block w-full"
                            v-model="form.fecha_prevista_envio_taller"
                        />
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Opcional.</p>
                        <InputError class="mt-2" :message="form.errors.fecha_prevista_envio_taller" />
                    </div>

                    <div>
                        <InputLabel for="tipo" value="Tipo" />
                        <div class="mt-1 grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="form.tipo = 'taller'"
                                :class="[
                                    'h-9 rounded-md border text-sm font-medium transition focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none',
                                    form.tipo === 'taller'
                                        ? 'border-indigo-600 bg-indigo-600 text-white shadow-sm'
                                        : 'border-gray-300 bg-white text-gray-700 hover:border-gray-400 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-600',
                                ]"
                                :aria-pressed="form.tipo === 'taller'"
                            >
                                Taller
                            </button>
                            <button
                                type="button"
                                @click="form.tipo = 'externa'"
                                :class="[
                                    'h-9 rounded-md border text-sm font-medium transition focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none',
                                    form.tipo === 'externa'
                                        ? 'border-indigo-600 bg-indigo-600 text-white shadow-sm'
                                        : 'border-gray-300 bg-white text-gray-700 hover:border-gray-400 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-600',
                                ]"
                                :aria-pressed="form.tipo === 'externa'"
                            >
                                Externa
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Si es externa, selecciona la empresa; si es de taller, selecciona el taller.
                        </p>
                        <InputError class="mt-2" :message="form.errors.tipo" />
                    </div>

                    <div v-if="form.tipo !== 'externa'">
                        <InputLabel for="taller_id" :value="lang().t('app.label.taller') || 'Taller'" />
                        <v-select
                            id="taller_id"
                            class="mt-1 block w-full"
                            :options="props.losSelect?.taller_id || []"
                            label="name"
                            :reduce="(item: any) => item.id"
                            v-model="form.taller_id"
                            placeholder="Seleccione un taller..."
                            required
                        />
                        <InputError class="mt-2" :message="form.errors.taller_id" />
                    </div>

                    <div v-else>
                        <InputLabel for="empresa_externa_id" value="Empresa externa" />
                        <v-select
                            id="empresa_externa_id"
                            class="mt-1 block w-full"
                            :options="props.losSelect?.empresa_externa_id || []"
                            label="name"
                            :reduce="(item: any) => item.id"
                            v-model="form.empresa_externa_id"
                            placeholder="Seleccione una empresa externa..."
                        />
                        <InputError class="mt-2" :message="form.errors.empresa_externa_id" />
                    </div>


                    <div class="md:col-span-2">
                        <InputLabel for="observaciones" :value="lang().t('app.label.observaciones') || 'Observaciones'" />
                        <textarea
                            id="observaciones"
                            v-model="form.observaciones"
                            rows="3"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-indigo-600 dark:focus:ring-indigo-600"
                            placeholder="Observaciones de la orden..."
                        ></textarea>
                        <InputError class="mt-2" :message="form.errors.observaciones" />
                    </div>
                </div>

                <!-- Tipo de objetivo de la OP -->
                <div class="mt-6 rounded-lg border border-gray-200 bg-gray-50/50 p-4 dark:border-gray-700 dark:bg-gray-800/40">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">¿Qué produce esta OP?</h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Puede fabricar productos terminados o materiales procesados (semielaborados), no ambos en la misma orden.
                    </p>
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <button
                            type="button"
                            @click="cambiarModo('producto')"
                            class="rounded-xl border px-4 py-3 text-left transition"
                            :class="modoObjetivo === 'producto'
                                ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-200 dark:border-indigo-500 dark:bg-indigo-950/40 dark:ring-indigo-800'
                                : 'border-gray-200 bg-white hover:border-gray-300 dark:border-gray-700 dark:bg-gray-900/40'"
                        >
                            <span class="block text-sm font-semibold text-gray-800 dark:text-gray-200">Productos terminados</span>
                            <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">Selecciona productos, sus tallas y variantes.</span>
                        </button>
                        <button
                            type="button"
                            @click="cambiarModo('material')"
                            class="rounded-xl border px-4 py-3 text-left transition"
                            :class="modoObjetivo === 'material'
                                ? 'border-amber-400 bg-amber-50 ring-2 ring-amber-200 dark:border-amber-500 dark:bg-amber-950/40 dark:ring-amber-800'
                                : 'border-gray-200 bg-white hover:border-gray-300 dark:border-gray-700 dark:bg-gray-900/40'"
                        >
                            <span class="block text-sm font-semibold text-gray-800 dark:text-gray-200">Materiales procesados</span>
                            <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">Produce materiales con ficha técnica, por cantidad.</span>
                        </button>
                    </div>
                </div>

                <!-- Material concreto de la orden (mitad izquierda) y productos o materiales (mitad derecha) -->
                <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-start">
                    <!-- El hijo de cada talla pedida: no se elige, se deriva -->
                    <div
                        v-if="objetivosConcretos.length"
                        class="rounded-lg border border-sky-200 bg-sky-50/40 p-4 dark:border-sky-900/60 dark:bg-sky-950/20"
                    >
                        <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">Material concreto de la orden</h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            La ficha declara las bases de familia (COM-CAP-078) y lo que se gasta es el hijo de cada talla que
                            pide la orden: si se piden 2 pares de la talla 33, se necesitan 2 de COM-CAP-078-33. Por eso cada
                            talla necesita su propio material hijo y, si falta alguno, la orden no se puede registrar. Los
                            materiales sin base arriba se consumen tal como están.
                        </p>

                        <div class="mt-3 space-y-3">
                            <div
                                v-for="objetivo in objetivosConcretos"
                                :key="`${objetivo.esMaterial ? 'm' : 'p'}-${objetivo.id}`"
                                class="rounded-md border border-sky-200 bg-white p-3 dark:border-sky-900/50 dark:bg-gray-900/40"
                            >
                                <p class="text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-300">
                                    {{ objetivo.nombre }}
                                </p>
                                <p v-if="objetivo.sinTallas" class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400">
                                    Sin tallas asignadas: define la distribución por tallas para saber qué material se gasta.
                                </p>

                                <div
                                    v-for="linea in objetivo.lineas"
                                    :key="linea.material_id"
                                    class="mt-2 border-t border-sky-100 pt-2 first:mt-0 first:border-0 first:pt-0 dark:border-sky-900/40"
                                >
                                    <p class="text-xs font-medium text-gray-700 dark:text-gray-300">
                                        {{ linea.nombre }}
                                        <span class="text-gray-400 dark:text-gray-500">
                                            · {{ linea.consumo_estandar }} {{ linea.unidad || 'u' }} por unidad
                                        </span>
                                    </p>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span
                                            v-for="entrada in linea.porTalla"
                                            :key="entrada.talla"
                                            class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium"
                                            :class="
                                                entrada.hijo
                                                    ? 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800/60 dark:bg-sky-950/40 dark:text-sky-300'
                                                    : 'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-700 dark:bg-rose-900/30 dark:text-rose-400'
                                            "
                                            :title="
                                                entrada.hijo
                                                    ? `${entrada.unidades} unidad(es) de la talla ${entrada.talla} gastan ${entrada.hijo.codigo_material}`
                                                    : `No existe el material hijo de ${linea.familia} para la talla ${entrada.talla}`
                                            "
                                        >
                                            <span class="mr-1 font-semibold">{{ entrada.talla }}:</span>
                                            <span v-if="entrada.hijo">{{ entrada.hijo.codigo_material }}</span>
                                            <span v-else>sin material hijo</span>
                                            <span v-if="entrada.hijo" class="ml-1 opacity-70">×{{ entrada.unidades }}</span>
                                        </span>
                                    </div>
                                    <p
                                        v-if="!concretos.hijosDe(linea.familia).length"
                                        class="mt-1 rounded-md border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200"
                                    >
                                        La familia {{ linea.familia }} no tiene ningún material hijo registrado. Créalo con su
                                        talla antes de registrar la OP.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <p v-if="faltanConcretos" class="mt-2 text-xs font-medium text-amber-700 dark:text-amber-400">
                            {{ motivoFaltanConcretos }} Sin resolverlo, la orden no se puede registrar.
                        </p>
                        <AvisoMaterialesSinPrecio v-if="materialesSinPrecio.length" :filas="resumenMateriales" class="mt-2" />
                        <InputError class="mt-2" :message="errorConcretos" />
                    </div>

                    <!-- Productos de la orden -->
                    <div
                        v-if="modoObjetivo === 'producto'"
                        class="rounded-lg border border-gray-200 bg-gray-50/50 p-4 dark:border-gray-700 dark:bg-gray-800/40"
                        :class="{ 'lg:col-span-2': !objetivosConcretos.length }"
                    >
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="flex flex-wrap items-center gap-2 text-sm font-semibold text-gray-800 dark:text-gray-200">
                                    Productos de la orden
                                    <span v-if="productosSel.length" class="font-normal text-gray-500 dark:text-gray-400">
                                        ({{ productosSel.length }})
                                    </span>
                                    <span
                                        class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 ring-1 ring-indigo-200 ring-inset dark:bg-indigo-950/40 dark:text-indigo-300 dark:ring-indigo-800/60"
                                        title="Solo aparecen los productos que tienen ficha de producto y al menos un proceso."
                                    >
                                        Solo con ficha y proceso
                                    </span>
                                </h3>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Solo aparecen los productos que tienen ficha de producto y un proceso asociado. Las tallas
                                    que pidas aquí deciden el material que se gasta.
                                </p>
                            </div>
                            <div class="text-right">
                                <span class="block text-xs text-gray-500 dark:text-gray-400">Cantidad planificada (suma de tallas):</span>
                                <span class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ totalTallas }}</span>
                            </div>
                        </div>

                        <v-select
                            multiple
                            class="block w-full"
                            :options="opcionesProducto"
                            label="name"
                            :reduce="(item: any) => item.id"
                            v-model="selIds"
                            placeholder="Buscar y seleccionar productos..."
                        />

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Solo se muestran los productos con ficha de producto (ficha técnica) y al menos un proceso asociado;
                            los demás no generan requerimiento de materiales ni costo de proceso.
                        </p>
                        <p
                            v-if="!opcionesProducto.length"
                            class="mt-2 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-xs font-medium text-red-700 dark:border-red-700 dark:bg-red-900/30 dark:text-red-400"
                        >
                            No hay productos con ficha de producto y proceso asociado, por eso no aparece ninguno en la lista.
                            Crea la ficha de producto y asigna el proceso desde el producto antes de registrar una OP.
                        </p>

                        <div v-if="productosSel.length" class="mt-3 overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr
                                        class="border-b border-gray-200 text-left text-xs tracking-wide text-gray-500 uppercase dark:border-gray-700 dark:text-gray-400"
                                    >
                                        <th class="w-10 py-2 pr-2"></th>
                                        <th class="py-2 pr-2">Producto</th>
                                        <th class="w-20 py-2 pr-2">Cantidad</th>
                                        <th class="py-2 pr-2">Distribución por Tallas</th>
                                        <th class="w-10 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="p in productosSel"
                                        :key="p.id"
                                        class="border-b border-gray-100 align-top dark:border-gray-700/60"
                                    >
                                        <td class="py-3 pr-2">
                                            <input
                                                type="checkbox"
                                                class="text-primary dark:text-primary focus:ring-primary/80 dark:focus:ring-primary dark:checked:bg-primary dark:checked:border-primary rounded border-gray-300 shadow-sm dark:border-gray-700 dark:bg-gray-900 dark:focus:ring-offset-gray-800"
                                                :checked="selIds.includes(p.id)"
                                                @change="toggleProducto(p.id)"
                                            />
                                        </td>
                                        <td class="py-3 pr-2 font-medium text-gray-800 dark:text-gray-200">
                                            {{ p.nombre }}
                                        </td>
                                        <td class="py-3 pr-2">
                                            <span
                                                class="font-semibold text-gray-900 dark:text-gray-100"
                                                title="Suma de las cantidades de sus tallas"
                                            >
                                                {{ totalCantidadDistribucionProducto(p.id) }}
                                            </span>
                                        </td>
                                        <td class="py-3 pr-2">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <template v-if="distribucionPorProducto(p.id).length">
                                                    <span
                                                        v-for="(item, idx) in distribucionPorProducto(p.id)"
                                                        :key="item.id ?? `dp-${p.id}-${idx}`"
                                                        class="inline-flex items-center rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 dark:border-indigo-800/60 dark:bg-indigo-950/40 dark:text-indigo-300"
                                                        :title="`Talla ${item.talla}: ${item.cantidad_planificada} unidades`"
                                                    >
                                                        <span class="mr-1 font-semibold">{{ item.talla }}:</span>
                                                        <span>{{ item.cantidad_planificada }}</span>
                                                    </span>
                                                    <span class="ml-1 text-xs font-medium text-gray-400 dark:text-gray-500">
                                                        (Total: {{ totalCantidadDistribucionProducto(p.id) }})
                                                    </span>
                                                </template>
                                                <span v-else class="text-xs text-gray-400 italic dark:text-gray-500">
                                                    Sin tallas asignadas
                                                </span>

                                                <button
                                                    type="button"
                                                    @click="abrirModalDistribucionProducto(p.id)"
                                                    class="ml-2 inline-flex items-center gap-1 rounded border border-indigo-300 bg-white px-2 py-0.5 text-xs font-medium text-indigo-600 shadow-xs transition hover:bg-indigo-50 dark:border-indigo-700 dark:bg-gray-800 dark:text-indigo-400 dark:hover:bg-indigo-950/60"
                                                    title="Editar distribución específica de este producto"
                                                >
                                                    <PencilSquareIcon class="h-3.5 w-3.5" />
                                                    <span>Editar tallas</span>
                                                </button>
                                            </div>
                                        </td>
                                        <td class="py-3">
                                            <button
                                                type="button"
                                                @click="quitarProducto(p.id)"
                                                class="rounded-md p-1.5 text-red-500 transition hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-900/20"
                                                title="Quitar producto"
                                            >
                                                <TrashIcon class="h-4 w-4" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="mt-3 text-sm text-amber-600 dark:text-amber-400">No hay productos seleccionados.</p>

                        <InputError class="mt-2" :message="form.errors.productos" />
                        <InputError class="mt-1" :message="form.errors.cantidad_planificada" />
                    </div>

                    <!-- Materiales procesados de la orden -->
                    <div
                        v-else
                        class="rounded-lg border border-amber-200 bg-amber-50/40 p-4 dark:border-amber-900/60 dark:bg-amber-950/20 lg:col-span-2"
                    >
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                                Materiales procesados de la orden
                                <span v-if="materialesSel.length" class="font-normal text-gray-500 dark:text-gray-400">
                                    ({{ materialesSel.length }})
                                </span>
                            </h3>
                            <div class="text-right">
                                <span class="block text-xs text-gray-500 dark:text-gray-400">Cantidad planificada:</span>
                                <span class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ totalMateriales }}</span>
                            </div>
                        </div>

                        <v-select
                            multiple
                            class="block w-full"
                            :options="opcionesMaterial"
                            label="name"
                            :reduce="(item: any) => item.id"
                            v-model="materialesSelIds"
                            placeholder="Buscar y seleccionar materiales procesados..."
                        />

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Solo se muestran materiales marcados como procesados y con ficha técnica.
                        </p>
                        <p
                            v-if="!opcionesMaterial.length"
                            class="mt-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200"
                        >
                            No hay materiales procesados con ficha técnica. Crea la ficha desde el material antes de registrar una OP.
                        </p>

                        <div v-if="materialesSel.length" class="mt-3 overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr
                                        class="border-b border-amber-200 text-left text-xs tracking-wide text-gray-500 uppercase dark:border-amber-900/60 dark:text-gray-400"
                                    >
                                        <th class="w-10 py-2 pr-2"></th>
                                        <th class="py-2 pr-2">Material</th>
                                        <th class="w-28 py-2 pr-2">Cantidad</th>
                                        <th class="py-2 pr-2">Ficha técnica</th>
                                        <th class="w-10 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="m in materialesSel"
                                        :key="m.id"
                                        class="border-b border-amber-100 align-top dark:border-amber-900/40"
                                    >
                                        <td class="py-3 pr-2">
                                            <input
                                                type="checkbox"
                                                class="text-primary focus:ring-primary/80 rounded border-gray-300 shadow-sm dark:border-gray-700 dark:bg-gray-900"
                                                :checked="materialesSelIds.includes(m.id)"
                                                @change="
                                                    materialesSelIds = materialesSelIds.includes(m.id)
                                                        ? materialesSelIds.filter((id) => id !== m.id)
                                                        : [...materialesSelIds, m.id]
                                                "
                                            />
                                        </td>
                                        <td class="py-3 pr-2 font-medium text-gray-800 dark:text-gray-200">{{ m.nombre }}</td>
                                        <td class="py-3 pr-2">
                                            <div class="flex items-center gap-1.5">
                                                <input
                                                    v-model="m.cantidad"
                                                    type="number"
                                                    min="1"
                                                    step="1"
                                                    class="w-20 rounded-md border-gray-300 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200"
                                                />
                                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ m.unidad }}</span>
                                            </div>
                                        </td>
                                        <td class="py-3 pr-2 text-xs text-gray-600 dark:text-gray-300">
                                            {{ materialDe(m.id)?.ficha?.nombre || '—' }}
                                            <span class="block text-gray-400 dark:text-gray-500">
                                                {{ (materialDe(m.id)?.ficha_materiales || []).length }} componente(s)
                                            </span>
                                        </td>
                                        <td class="py-3">
                                            <button
                                                type="button"
                                                @click="materialesSelIds = materialesSelIds.filter((id) => id !== m.id)"
                                                class="rounded-md p-1.5 text-red-500 transition hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-900/20"
                                                title="Quitar material"
                                            >
                                                <TrashIcon class="h-4 w-4" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="mt-3 text-sm text-amber-600 dark:text-amber-400">
                            Selecciona al menos un material procesado para registrar la orden.
                        </p>

                        <InputError class="mt-2" :message="form.errors.materiales" />
                        <InputError class="mt-1" :message="form.errors.materiales_cantidad" />
                        <InputError class="mt-1" :message="form.errors.cantidad_planificada" />
                    </div>
                </div>

                <!-- Materiales requeridos según la ficha técnica -->
                <div
                    v-if="resumenMateriales.length"
                    class="mt-6 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900/40"
                >
                    <h4 class="text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-300">
                        Materiales requeridos (consumo ficha × cantidad)
                    </h4>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Proyectado = físico + producción pendiente − compromisos con otras OP.
                    </p>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full min-w-[860px] text-sm">
                            <thead>
                                <tr class="text-left text-xs text-gray-500 uppercase dark:text-gray-400">
                                    <th class="py-1 pr-2">Material</th>
                                    <th class="py-1 pr-2 text-right">Necesita</th>
                                    <th class="py-1 pr-2 text-right">Físico</th>
                                    <th class="py-1 pr-2 text-right">En producción</th>
                                    <th class="py-1 pr-2 text-right">Comprometido</th>
                                    <th class="py-1 pr-2 text-right">Proyectado</th>
                                    <th class="py-1 pr-2 text-right">Faltante</th>
                                    <th class="py-1">De dónde</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="m in resumenMateriales"
                                    :key="m.material_id"
                                    :class="
                                        m.necesita > m.proyectado
                                            ? 'bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-400'
                                            : 'text-gray-700 dark:text-gray-300'
                                    "
                                >
                                    <td class="px-1 py-1 pr-2">{{ m.nombre }}</td>
                                    <td class="px-1 py-1 pr-2 text-right">
                                        {{ m.necesita.toLocaleString() }} {{ m.unidad }}
                                    </td>
                                    <td class="px-1 py-1 pr-2 text-right">{{ m.fisico.toLocaleString() }}</td>
                                    <td class="px-1 py-1 pr-2 text-right">{{ m.pendiente.toLocaleString() }}</td>
                                    <td class="px-1 py-1 pr-2 text-right">{{ m.comprometido.toLocaleString() }}</td>
                                    <td class="px-1 py-1 pr-2 text-right font-medium">{{ m.proyectado.toLocaleString() }}</td>
                                    <td class="px-1 py-1 pr-2 text-right font-semibold">
                                        {{
                                            m.necesita > m.proyectado
                                                ? 'Falta: ' + (m.necesita - m.proyectado).toLocaleString()
                                                : '—'
                                        }}
                                    </td>
                                    <td class="px-1 py-1 text-xs">
                                        <span v-if="m.productores.length">
                                            {{
                                                m.productores
                                                    .map((p: any) => `${p.numero_op} (${Number(p.libre).toLocaleString()})`)
                                                    .join(', ')
                                            }}
                                        </span>
                                        <span v-else class="text-gray-400 dark:text-gray-500">Sin producción pendiente</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="hayFaltantes" class="mt-2 text-xs font-medium text-red-600 dark:text-red-400">
                        Inventario proyectado insuficiente: al registrar la orden se generará una notificación de faltantes.
                    </p>
                    <p v-if="productosSinFicha.length" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                        Sin ficha técnica (no generan requerimiento):
                        {{ productosSinFicha.map((p) => p.nombre).join(', ') }}
                    </p>
                </div>

                <!-- Distribución por tallas integrada -->
                <div v-if="modoObjetivo === 'producto'" class="mt-6 rounded-lg border border-gray-200 bg-gray-50/50 p-4 dark:border-gray-700 dark:bg-gray-800/40">
                    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">Distribución por tallas de la orden</h3>
                        <span v-if="productosSel.length > 1" class="text-xs font-medium text-indigo-600 dark:text-indigo-400">
                            {{ productosSel.length }} productos seleccionados
                        </span>
                    </div>
                    <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
                        Tallas cargadas automáticamente de los productos seleccionados (o de su plantilla previa). Se diferencian por producto
                        mediante etiquetas y puede editar cada producto individualmente en su modal.
                    </p>

                    <!-- Lista diferenciada por producto si hay más de 1 producto -->
                    <div v-if="productosSel.length > 1" class="mb-4 space-y-4">
                        <div
                            v-for="p in productosSel"
                            :key="`card-prod-${p.id}`"
                            class="rounded-md border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900/60"
                        >
                            <div class="flex items-center justify-between border-b border-gray-100 pb-2 dark:border-gray-800">
                                <div class="flex items-center gap-2">
                                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-indigo-500"></span>
                                    <span class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ p.nombre }}</span>
                                    <span class="text-xs text-gray-400 dark:text-gray-500"
                                        >(Cant. producto: {{ totalCantidadDistribucionProducto(p.id) }})</span
                                    >
                                </div>
                                <button
                                    type="button"
                                    @click="abrirModalDistribucionProducto(p.id)"
                                    class="inline-flex items-center gap-1 rounded-md border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-600 transition hover:bg-indigo-100 dark:border-indigo-800/60 dark:bg-indigo-950/50 dark:text-indigo-400 dark:hover:bg-indigo-900/40"
                                >
                                    <PencilSquareIcon class="h-3.5 w-3.5" />
                                    <span>Editar distribución</span>
                                </button>
                            </div>

                            <div v-if="distribucionPorProducto(p.id).length" class="mt-2.5 flex flex-wrap items-center gap-2">
                                <span
                                    v-for="(item, idx) in distribucionPorProducto(p.id)"
                                    :key="item.id ?? `tag-${p.id}-${idx}`"
                                    class="inline-flex items-center rounded-md border border-gray-200 bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                >
                                    <span class="mr-1 font-bold text-indigo-600 dark:text-indigo-400">{{ item.talla }}:</span>
                                    <span>{{ item.cantidad_planificada }}</span>
                                </span>
                                <span class="ml-auto text-xs font-semibold text-gray-600 dark:text-gray-400">
                                    Total: {{ totalCantidadDistribucionProducto(p.id) }}
                                </span>
                            </div>
                            <p v-else class="mt-2 text-xs text-gray-400 italic">Sin distribución definida para este producto.</p>
                        </div>
                    </div>

                    <!-- Editor global si es 1 solo producto o si no hay ninguno -->
                    <div v-else>
                        <DistribucionTallasEditor
                            v-model:items="distribucion.items"
                            v-model:grupo-id="grupoTallas"
                            :grupos-tallas="props.losSelect?.grupos_tallas || []"
                            :mostrar-recepcion="false"
                        />
                    </div>
                    <InputError class="mt-2" :message="form.errors.distribucion_tallas" />
                </div>

                <div class="my-8 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-gray-600 dark:text-gray-400">
                        <span>
                            {{ modoObjetivo === 'material' ? 'Materiales procesados:' : 'Total de productos:' }}
                            <b class="text-gray-900 dark:text-gray-100">{{ objetivoSeleccionado.length }}</b>
                        </span>
                        <span>
                            Cantidad planificada:
                            <b class="text-gray-900 dark:text-gray-100">{{ cantidadPlanificada }}</b>
                        </span>
                        <span>
                            Costo Materiales:
                            <b class="text-gray-900 dark:text-gray-100">{{ formatdinero(costoFichas) }}</b>
                        </span>
                        <span>
                            Costo del proceso:
                            <b class="text-gray-900 dark:text-gray-100">{{ formatdinero(costoProceso) }}</b>
                        </span>
                        <span>
                            Costo total:
                            <b class="text-gray-900 dark:text-gray-100">{{ formatdinero(costoTotal) }}</b>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <SecondaryButton :disabled="form.processing" @click="closeModal">
                            {{ lang().t('app.button.close') }}
                        </SecondaryButton>
                        <button
                            type="button"
                            @click="terminarDespues"
                            :disabled="form.processing"
                            class="ml-3 inline-flex items-center rounded-md border border-amber-400 bg-amber-50 px-4 py-2 text-xs font-semibold tracking-widest text-amber-700 uppercase transition hover:bg-amber-100 focus:ring-2 focus:ring-amber-400 focus:ring-offset-2 focus:outline-none disabled:opacity-50 dark:border-amber-500/60 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                        >
                            Terminar después
                        </button>
                        <PrimaryButton
                            class="ml-3 order-last"
                            :class="{ 'opacity-25': form.processing || !puedeGuardar }"
                            :disabled="form.processing || !puedeGuardar"
                            type="submit"
                            :title="motivoNoGuardar || 'Registra la orden y la deja en la cola de «Esperando materiales»'"
                        >
                            {{ form.id ? 'Guardar' : lang().t('app.button.add') }} {{ form.processing ? '...' : '' }}
                        </PrimaryButton>
                        <button
                            type="submit"
                            data-lista="1"
                            :disabled="form.processing || !puedePasarALista"
                            :title="motivoNoPasarALista || 'Registra la orden y la deja en «Lista para taller»'"
                            class="ml-3 inline-flex items-center rounded-md border border-emerald-400 bg-emerald-50 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-emerald-700 transition hover:bg-emerald-100 focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 dark:border-emerald-500/60 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/20"
                        >
                            Lista para taller {{ form.processing ? '...' : '' }}
                        </button>
                    </div>
                    <p class="mt-2 text-xs font-medium text-gray-500 dark:text-gray-400">
                        <template v-if="motivoNoGuardar"> «Guardar» se habilita cuando completes lo que falta: {{ motivoNoGuardar }}</template>
                        <template v-else> «Guardar» deja la orden en la cola de «Esperando materiales».</template>
                        <template v-if="motivoNoPasarALista"> «Lista para taller» se habilita cuando la existencia actual
                            cubre el kit de la orden: {{ motivoNoPasarALista }}</template>
                    </p>
                </div>
            </form>
        </Modal>

        <!-- Modal para editar la distribución específica de un producto -->
        <Modal :show="modalProductoDistribucion.show" @close="cerrarModalDistribucionProducto" :maxWidth="'lg'">
            <div class="p-6">
                <div class="flex items-center justify-between border-b pb-3 dark:border-gray-700">
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">Distribución por Tallas</h3>
                        <p v-if="productoEnEdicion" class="text-sm font-normal text-indigo-600 dark:text-indigo-400">
                            {{ productoEnEdicion.nombre }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="cerrarModalDistribucionProducto"
                        class="text-lg font-bold text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                    >
                        ✕
                    </button>
                </div>

                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Ajuste las cantidades de tallas exclusivamente para este producto.</p>

                <div class="mt-4">
                    <DistribucionTallasEditor
                        v-model:items="distribucionProductoEnEdicion"
                        :grupos-tallas="props.losSelect?.grupos_tallas || []"
                        :mostrar-recepcion="false"
                    />
                </div>

                <div class="mt-6 flex justify-end space-x-3 border-t pt-4 dark:border-gray-700">
                    <PrimaryButton type="button" @click="cerrarModalDistribucionProducto"> Aceptar </PrimaryButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
