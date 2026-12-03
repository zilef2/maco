<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import { zilef_nuber_format } from '@/global.ts';
import { useForm } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { PlusIcon, ArrowUturnLeftIcon } from '@heroicons/vue/24/outline';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    materiales: {
        type: Array as () => any[],
        default: () => [],
    },
    /** Modo falta de OP: precarga los materiales que piden las órdenes abiertas. */
    faltantes: {
        type: Boolean,
        default: false,
    },
    faltantesOp: {
        type: Array as () => any[],
        default: () => [],
    },
});

const emit = defineEmits(['close']);

const filaVacia = (): any => ({ material_id: '', cantidad: '', cantidadOriginal: null, precio: '', precio_texto: '', faltante: null });

const state = reactive({
    errorLocal: '',
    intentoEnvio: false,
});

const form = useForm({
    materiales: [filaVacia()] as any[],
});

const opciones = computed<any[]>(() =>
    (props.materiales || []).map((material: any) => ({
        ...material,
        id: Number(material.id),
        familia: familiaDe(material.codigo_material),
        name: [
            material.codigo_material,
            material.nombre_base,
        ].filter(Boolean).join(' — ') || ('Material #' + material.id),
    }))
);

/** Índice id → material: la lista puede traer miles de materiales y se busca por fila. */
const materialesPorId = computed<Map<number, any>>(
    () => new Map(opciones.value.map((material: any): [number, any] => [material.id, material]))
);

const materialSeleccionado = (materialId: any) =>
    materialesPorId.value.get(Number(materialId));

const unidad = (materialId: any): string =>
    materialSeleccionado(materialId)?.unidad_inventario || '';

const existenciaActual = (materialId: any): number =>
    Number(materialSeleccionado(materialId)?.existencia_actual ?? 0);

/** Consumo diario del material, para escalar la cantidad a comprar. */
const gastoDiario = (materialId: any): number => {
    const mat = materialSeleccionado(materialId);
    if (!mat || mat.gasto_diario === null || mat.gasto_diario === undefined) return 0;

    return Number(mat.gasto_diario) || 0;
};

const existenciaResultante = (fila: any): number =>
    existenciaActual(fila.material_id) + Math.max(0, Number(fila.cantidad) || 0);

const obtenerUltimaCompra = (materialId: any) => {
    const mat = materialSeleccionado(materialId);
    if (!mat || mat.ultima_compra_cantidad === null || mat.ultima_compra_cantidad === undefined) {
        return null;
    }
    return {
        cantidad: Number(mat.ultima_compra_cantidad),
        fecha: mat.ultima_compra_fecha,
        fecha_humana: mat.ultima_compra_fecha_humana,
    };
};

/**
 * Partes numéricas del precio: dígitos enteros, dígitos decimales y si el
 * usuario dejó la coma escrita esperando los centavos.
 */
type PartesPrecio = {
    entero: string;
    decimal: string;
    decimalPendiente: boolean;
};

/**
 * Lee lo escrito en el campo de precio. El punto es separador de miles y la
 * coma es decimal; si no hay coma, un punto seguido de una o dos cifras se
 * toma como decimal (12.5) y seguido de tres o más como miles (1.234).
 */
const interpretarPrecio = (texto: any): PartesPrecio => {
    const limpio = String(texto ?? '').replace(/[^\d.,]/g, '');

    if (!limpio) {
        return { entero: '', decimal: '', decimalPendiente: false };
    }

    const coma = limpio.indexOf(',');

    if (coma !== -1) {
        const decimales = limpio.slice(coma + 1).replace(/\D/g, '');

        return {
            entero: limpio.slice(0, coma).replace(/\D/g, ''),
            decimal: decimales.slice(0, 2),
            decimalPendiente: decimales.length === 0,
        };
    }

    const puntos = limpio.split('.');

    if (puntos.length > 1) {
        const cola = puntos.pop() ?? '';
        const cabeza = puntos.join('.');
        const decimales = cola.replace(/\D/g, '');

        // Un punto con una o dos cifras detrás es decimal; con tres o más, miles.
        if (decimales.length > 0 && decimales.length < 3) {
            return {
                entero: cabeza.replace(/\D/g, ''),
                decimal: decimales,
                decimalPendiente: false,
            };
        }
    }

    return {
        entero: limpio.replace(/\D/g, ''),
        decimal: '',
        decimalPendiente: false,
    };
};

/**
 * Arma el texto del campo: signo peso, puntos de miles y coma decimal.
 * 12345 -> $12.345
 */
const enmascararPrecio = (partes: PartesPrecio): string => {
    if (!partes.entero && !partes.decimal) {
        return '';
    }

    const entero = (partes.entero || '0').replace(/^0+(?=\d)/, '');
    let texto = '$' + entero.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    if (partes.decimal || partes.decimalPendiente) {
        texto += ',' + partes.decimal;
    }

    return texto;
};

/**
 * Convierte las partes del precio en el número que se guarda.
 */
const partesANumero = (partes: PartesPrecio): number | '' => {
    if (!partes.entero && !partes.decimal) {
        return '';
    }

    const entero = Number(partes.entero || '0');
    const decimal = partes.decimal ? Number(partes.decimal.padEnd(2, '0')) / 100 : 0;

    return entero + decimal;
};

/**
 * Muestra un precio ya guardado con el mismo formato del campo.
 */
const formatearPrecio = (valor: any): string => {
    if (valor === '' || valor === null || valor === undefined) {
        return '';
    }

    const numero = Number(valor);
    if (!Number.isFinite(numero)) {
        return '';
    }

    const centavos = Math.round(Math.abs(numero) * 100);
    const resto = String(centavos % 100).padStart(2, '0');

    return enmascararPrecio({
        entero: String(Math.floor(centavos / 100)),
        decimal: resto === '00' ? '' : resto,
        decimalPendiente: false,
    });
};

/**
 * La familia de un código: SUE-CAJ-015-41 y SUE-CAJ-015-40 son el mismo material en
 * otra presentación, así que compran al mismo precio. Es el código sin su último
 * tramo cuando ese tramo es un número (el consecutivo del hijo).
 */
const familiaDe = (codigo: any): string => {
    const tramos = String(codigo ?? '')
        .trim()
        .toUpperCase()
        .split('-')
        .filter((tramo: string) => tramo !== '');

    if (tramos.length >= 4 && /^\d+$/.test(tramos[tramos.length - 1])) {
        return tramos.slice(0, -1).join('-');
    }

    return tramos.join('-');
};

const familiaDelMaterial = (materialId: any): string =>
    String(materialSeleccionado(materialId)?.familia ?? '');

/** Precio y fecha del último cambio registrado en un material de la lista. */
const ultimoPrecioDe = (material: any): { precio: number; fecha: string } | null => {
    const bruto = material?.last_purchase_price;
    if (bruto === null || bruto === undefined || bruto === '') {
        return null;
    }

    const numero = Number(bruto);
    if (!Number.isFinite(numero)) {
        return null;
    }

    return { precio: numero, fecha: String(material?.last_purchase_date ?? '') };
};

/**
 * Precio vigente de la familia: el cambio más reciente anotado en el grupo, aunque
 * ese concreto nunca se haya comprado. Comprar una talla ya escribe el precio en
 * toda la familia, pero el histórico viejo puede tenerlo en un solo concreto.
 */
const preciosPorFamilia = computed<Map<string, { precio: number; fecha: string }>>(() => {
    const mejor = new Map<string, { precio: number; fecha: string }>();

    for (const material of opciones.value) {
        const precio = ultimoPrecioDe(material);
        if (precio === null) {
            continue;
        }

        const actual = mejor.get(material.familia);
        if (!actual || precio.fecha > actual.fecha) {
            mejor.set(material.familia, precio);
        }
    }

    return mejor;
});

const ultimoPrecio = (materialId: any): number | null => {
    const familia = familiaDelMaterial(materialId);

    if (!familia) {
        return null;
    }

    return preciosPorFamilia.value.get(familia)?.precio ?? null;
};

/**
 * Las otras filas de la lista que compran con esta: mismo precio porque son de la
 * misma base. Se comparan por el objeto de la fila, no por el material, para que dos
 * filas del mismo material también queden sincronizadas.
 */
const hermanasDe = (fila: any): any[] => {
    const familia = familiaDelMaterial(fila.material_id);

    if (!familia) {
        return [];
    }

    return form.materiales.filter(
        (otra: any) => otra !== fila && otra.material_id && familiaDelMaterial(otra.material_id) === familia
    );
};

/**
 * Escribe el precio en la fila y en sus hermanas: la familia paga un solo precio,
 * así que no puede quedar distinto entre dos tallas de la misma base.
 */
const fijarPrecio = (fila: any, precio: number | '', texto: string) => {
    const filas = [fila, ...hermanasDe(fila)];

    for (const destino of filas) {
        destino.precio = precio;
        destino.precio_texto = texto;
    }
};

const alEscribirPrecio = (fila: any, texto: any) => {
    const partes = interpretarPrecio(texto);

    fijarPrecio(fila, partesANumero(partes), enmascararPrecio(partes));
};

/**
 * Al salir del campo los centavos quedan siempre con dos cifras.
 */
const alPerderFocoPrecio = (fila: any) => {
    if (!fila.precio_texto) {
        return;
    }

    const partes = interpretarPrecio(fila.precio_texto);

    fijarPrecio(
        fila,
        fila.precio,
        enmascararPrecio({
            entero: partes.entero,
            decimal: partes.decimal ? partes.decimal.padEnd(2, '0') : '',
            decimalPendiente: false,
        })
    );
};

const alCambiarMaterial = (fila: any, opcionSeleccionada?: any) => {
    const mat = opcionSeleccionada || materialSeleccionado(fila.material_id);
    if (!mat) return;

    fila.material_id = mat.id;

    if (mat.ultima_compra_cantidad !== null && mat.ultima_compra_cantidad !== undefined) {
        fila.cantidad = String(mat.ultima_compra_cantidad);
    }

    // El precio se sugiere con el último registrado en la familia. Si una hermana ya
    // lo lleva escrito en la lista, ese manda: es el precio de compra de hoy.
    const escrita = hermanasDe(fila).find(
        (hermana: any) => hermana.precio !== '' && hermana.precio !== null && hermana.precio !== undefined
    );
    const precioSugerido = escrita
        ? Number(escrita.precio)
        : ultimoPrecio(mat.id) ?? null;

    fijarPrecio(fila, precioSugerido ?? '', precioSugerido !== null ? formatearPrecio(precioSugerido) : '');
};

/**
 * Qué decir en el campo de precio de cada fila: la familia a la que pertenece y con
 * qué otras filas de la lista comparte el precio que se escriba.
 */
const avisosPrecio = computed(() =>
    form.materiales.map((fila: any) => ({
        familia: familiaDelMaterial(fila.material_id),
        hermanas: [
            ...new Set(
                hermanasDe(fila)
                    .map((hermana: any) => String(materialSeleccionado(hermana.material_id)?.codigo_material ?? '').trim())
                    .filter((codigo: string) => codigo !== '')
            ),
        ] as string[],
    }))
);

const aplicarSugerencia = (fila: any) => {
    const mat = materialSeleccionado(fila.material_id);
    if (mat && mat.ultima_compra_cantidad !== null && mat.ultima_compra_cantidad !== undefined) {
        fila.cantidad = String(mat.ultima_compra_cantidad);
    }
};

/**
 * Aumenta la cantidad a comprar en un día de gasto diario del material. Útil
 * para comprar un stock de seguridad sin calcularlo a mano.
 */
const aumentarCantidad = (fila: any) => {
    const actual = Number(fila.cantidad) || 0;
    const diario = gastoDiario(fila.material_id);

    if (diario > 0) {
        fila.cantidad = String(Math.round((actual + diario) * 100) / 100);
    } else if (fila.cantidad === '' || fila.cantidad === null) {
        fila.cantidad = '1';
    } else {
        fila.cantidad = String(actual + 1);
    }
};

/**
 * Vuelve la cantidad al valor original con el que llegó el modal (la carencia
 * de las OPs o la última compra sugerida). No afecta a materiales nuevos.
 */
const restaurarCantidadOriginal = (fila: any) => {
    if (fila.cantidadOriginal !== null && fila.cantidadOriginal !== undefined) {
        fila.cantidad = String(fila.cantidadOriginal);
    }
};

const filasValidas = computed(() =>
    form.materiales.filter(
        (fila: any) => fila.material_id && Number(fila.cantidad) > 0 && Number(fila.precio) > 0
    )
);

const compraIncompleta = computed(() =>
    form.materiales.some((fila: any) => {
        const tieneMaterial = fila.material_id !== '' && fila.material_id !== null && fila.material_id !== undefined;
        const tieneCantidad = fila.cantidad !== '' && fila.cantidad !== null && fila.cantidad !== undefined;
        const tienePrecio = fila.precio !== '' && fila.precio !== null && fila.precio !== undefined;

        if (!tieneMaterial && !tieneCantidad && !tienePrecio) return false;
        if (!tieneMaterial || !tieneCantidad || !tienePrecio) return true;

        const cantidad = Number(fila.cantidad);
        const precio = Number(fila.precio);

        return !Number.isFinite(cantidad) || cantidad <= 0
            || !Number.isFinite(precio) || precio <= 0;
    })
);

const errores = computed(() => {
    const mensajes = Object.entries(form.errors)
        .filter(([campo]) => campo.startsWith('materiales'))
        .map(([, mensaje]) => mensaje);

    return [...new Set(mensajes)];
});

const filaConMaterialYCantidad = (fila: any): boolean => {
    const tieneMaterial = fila.material_id !== '' && fila.material_id !== null && fila.material_id !== undefined;
    const tieneCantidad = fila.cantidad !== '' && fila.cantidad !== null && fila.cantidad !== undefined;

    return tieneMaterial && tieneCantidad;
};

/**
 * Error visible junto al precio de una fila. Solo se muestra después de
 * intentar guardar para no señalar campos que el usuario aún no ha tocado.
 */
const errorPrecio = (fila: any): string | null => {
    if (!state.intentoEnvio) return null;
    if (!filaConMaterialYCantidad(fila)) return null;

    const tienePrecio = fila.precio !== '' && fila.precio !== null && fila.precio !== undefined;
    if (!tienePrecio) return 'El precio es obligatorio.';

    const precio = Number(fila.precio);
    if (!Number.isFinite(precio) || precio <= 0) {
        return 'El precio debe ser mayor que cero.';
    }

    return null;
};

const importeFila = (fila: any): number => {
    const cantidad = Number(fila.cantidad) || 0;
    const precio = Number(fila.precio) || 0;

    return cantidad > 0 && precio > 0 ? cantidad * precio : 0;
};

const totalCompra = computed(() =>
    form.materiales.reduce((total: number, fila: any) => total + importeFila(fila), 0),
);

/**
 * En el modo faltantes la cantidad no se pregunta: es la carencia exacta que
 * piden las órdenes de producción abiertas. Se guarda la cantidad original
 * para poder restaurarla después de escalarla con el botón de gasto diario.
 */
const rellenarFaltantes = () => {
    const filas = (props.faltantesOp ?? []).map((faltante: any) => {
        const precio = ultimoPrecio(faltante.material_id);

        return {
            material_id: Number(faltante.material_id),
            cantidad: String(faltante.faltante),
            cantidadOriginal: Number(faltante.faltante),
            precio: precio ?? '',
            precio_texto: precio !== null ? formatearPrecio(precio) : '',
            faltante,
        };
    });

    form.materiales = filas.length ? filas : [filaVacia()];
};

const reiniciar = () => {
    form.reset();
    form.clearErrors();
    form.materiales = [filaVacia()];
    state.errorLocal = '';
    state.intentoEnvio = false;
};

watch(
    () => props.show,
    (visible) => {
        if (!visible) {
            return;
        }

        reiniciar();
        if (props.faltantes) {
            rellenarFaltantes();
        }
    }
);

const agregarFila = () => {
    form.materiales.push(filaVacia());
};

const quitarFila = (indice: number) => {
    form.materiales.splice(indice, 1);
    if (!form.materiales.length) {
        form.materiales.push(filaVacia());
    }
};

const opQuePiden = (fila: any): string =>
    (fila.faltante?.ordenes ?? []).map((op: any) => op.numero_op).join(', ');

const guardar = () => {
    state.errorLocal = '';
    state.intentoEnvio = true;

    if (compraIncompleta.value) {
        state.errorLocal = 'Completa el material, la cantidad y el precio. El precio es obligatorio y debe ser mayor que cero.';
        return;
    }

    const filas = filasValidas.value;
    if (!filas.length) {
        state.errorLocal = 'Agrega al menos un material con cantidad.';
        return;
    }

    form.materiales = filas.map((fila: any) => ({
        material_id: Number(fila.material_id),
        cantidad: Number(fila.cantidad),
        precio: Number(fila.precio),
    }));

    form.post(route('Material.compra'), {
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
            reiniciar();
        },
        onError: () => null,
    });
};
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="emit('close')" maxWidth="xl7">
            <form class="p-6 space-y-4" @submit.prevent="guardar">
                <div class="border-b border-gray-200 pb-3 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        {{ props.faltantes ? 'Registrar compra de materiales que faltan en las OP' : 'Registrar compra de materiales' }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        <template v-if="props.faltantes">
                            Materiales que no alcanzan para las órdenes de producción abiertas, con la cantidad justa para cubrirlas.
                        </template>
                        <template v-else>
                            Registra uno o varios materiales comprados. Al seleccionar cada material, se sugerirá automáticamente la cantidad y el precio de la última compra.
                        </template>
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Las cantidades se suman a la existencia actual y el precio queda como el último precio de la familia: los hijos de una misma base compran al mismo precio.
                    </p>
                    <SecondaryButton type="button" class="text-xs" @click="agregarFila">
                        + Agregar material
                    </SecondaryButton>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1040px] text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 bg-gray-50 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-400">
                                    <th scope="col" class="px-3 py-2 font-semibold">Material</th>
                                    <th scope="col" class="w-52 px-3 py-2 font-semibold">
                                        {{ props.faltantes ? 'Cantidad a comprar' : 'Cantidad entrante' }}
                                    </th>
                                    <th scope="col" class="w-40 px-3 py-2 text-right font-semibold">Precio</th>
                                    <th scope="col" class="w-36 px-3 py-2 text-right font-semibold">Total</th>
                                    <th scope="col" class="w-44 px-3 py-2 text-right font-semibold">Existencia actual</th>
                                    <th scope="col" class="w-16 px-3 py-2 font-semibold"><span class="sr-only">Quitar</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                                <tr v-for="(fila, indice) in form.materiales" :key="indice">
                                    <td class="px-3 py-2 align-top">
                                        <v-select
                                            :options="opciones"
                                            label="name"
                                            :reduce="(item: any) => item.id"
                                            v-model="fila.material_id"
                                            placeholder="Seleccione el material..."
                                            append-to-body
                                            :aria-label="`Material comprado ${indice + 1}`"
                                            @option:selected="(opt: any) => alCambiarMaterial(fila, opt)"
                                        />
                                    </td>
                                    <td class="px-3 py-2 align-top">
                                        <div class="flex items-center gap-1.5">
                                            <TextInput
                                                type="number"
                                                min="1"
                                                step="1"
                                                class="block h-9 w-full px-2 text-right tabular-nums"
                                                v-model="fila.cantidad"
                                                placeholder="0"
                                                :aria-label="`Cantidad comprada ${indice + 1}`"
                                            />
                                            <span class="w-10 shrink-0 text-xs text-gray-500 dark:text-gray-400">
                                                {{ unidad(fila.material_id) || '—' }}
                                            </span>
                                        </div>

                                        <!-- Botones para escalar la cantidad con el gasto diario -->
                                        <div v-if="fila.faltante" class="mt-1 flex items-center gap-1">
                                            <button
                                                type="button"
                                                title="Aumentar en un día de gasto diario"
                                                :aria-label="`Aumentar cantidad de ${fila.faltante?.codigo || fila.faltante?.nombre || ''}`"
                                                class="inline-flex h-6 items-center gap-1 rounded border border-border bg-card px-1.5 text-[11px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                @click="aumentarCantidad(fila)"
                                            >
                                                <PlusIcon class="h-3.5 w-3.5" />
                                                <span v-if="gastoDiario(fila.material_id)">{{ zilef_nuber_format(gastoDiario(fila.material_id), 0) }}/día</span>
                                                <span v-else>+1</span>
                                            </button>
                                            <button
                                                v-if="fila.cantidadOriginal !== null && fila.cantidadOriginal !== undefined && Number(fila.cantidad) !== Number(fila.cantidadOriginal)"
                                                type="button"
                                                title="Volver a la cantidad necesaria"
                                                :aria-label="`Restaurar cantidad original de ${fila.faltante?.codigo || fila.faltante?.nombre || ''}`"
                                                class="inline-flex h-6 items-center gap-1 rounded border border-border bg-card px-1.5 text-[11px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                @click="restaurarCantidadOriginal(fila)"
                                            >
                                                <ArrowUturnLeftIcon class="h-3.5 w-3.5" />
                                                <span>Volver</span>
                                            </button>
                                        </div>

                                        <div
                                            v-if="fila.faltante"
                                            class="mt-1 space-y-0.5 text-[11px] text-gray-500 dark:text-gray-400"
                                        >
                                            <div>
                                                Faltan para {{ opQuePiden(fila) }}:
                                                <b>{{ zilef_nuber_format(fila.faltante.faltante, 2) }} {{ fila.faltante.unidad }}</b>
                                            </div>
                                            <div>Piden {{ zilef_nuber_format(fila.faltante.requerido, 2) }}</div>
                                            <div>Hay {{ zilef_nuber_format(fila.faltante.existencia, 2) }}</div>
                                        </div>
                                        <div
                                            v-if="obtenerUltimaCompra(fila.material_id)"
                                            class="mt-1 flex items-center justify-between text-[11px] text-blue-600 dark:text-blue-400"
                                        >
                                            <span class="truncate" :title="obtenerUltimaCompra(fila.material_id)?.fecha ? `Última compra: ${obtenerUltimaCompra(fila.material_id)?.fecha}` : ''">
                                                Última compra: <b>{{ zilef_nuber_format(obtenerUltimaCompra(fila.material_id)?.cantidad, 2) }} {{ unidad(fila.material_id) }}</b>
                                            </span>
                                            <button
                                                v-if="Number(fila.cantidad) !== Number(obtenerUltimaCompra(fila.material_id)?.cantidad)"
                                                type="button"
                                                class="ml-1 shrink-0 font-medium text-blue-700 underline hover:text-blue-800 dark:text-blue-300 dark:hover:text-blue-200"
                                                @click="aplicarSugerencia(fila)"
                                            >
                                                Usar
                                            </button>
                                        </div>
                                        <div
                                            v-else-if="fila.material_id"
                                            class="mt-1 text-[11px] text-gray-400 dark:text-gray-500"
                                        >
                                            Sin compras previas
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 align-top">
                                        <TextInput
                                            type="text"
                                            inputmode="numeric"
                                            autocomplete="off"
                                            :required="filaConMaterialYCantidad(fila)"
                                            class="block h-9 w-full px-2 text-right tabular-nums"
                                            :model-value="fila.precio_texto"
                                            :error="errorPrecio(fila) ?? undefined"
                                            @update:model-value="alEscribirPrecio(fila, $event)"
                                            @blur="alPerderFocoPrecio(fila)"
                                            placeholder="$0"
                                            :aria-label="`Precio de compra ${indice + 1}`"
                                            :aria-required="filaConMaterialYCantidad(fila)"
                                        />

                                        <p v-if="errorPrecio(fila)" class="mt-1 text-[11px] text-red-600 dark:text-red-400">
                                            {{ errorPrecio(fila) }}
                                        </p>

                                        <div
                                            v-if="ultimoPrecio(fila.material_id) !== null"
                                            class="mt-1 text-[11px] text-gray-500 dark:text-gray-400"
                                        >
                                            Último precio{{ avisosPrecio[indice]?.familia ? ' de la familia' : '' }}:
                                            <b>{{ formatearPrecio(ultimoPrecio(fila.material_id)) }}</b>
                                        </div>

                                        <div
                                            v-if="avisosPrecio[indice]?.hermanas.length"
                                            class="mt-1 text-[11px] text-amber-700 dark:text-amber-400"
                                        >
                                            Se comparte con {{ avisosPrecio[indice].hermanas.join(', ') }}
                                        </div>
                                        <div
                                            v-else-if="avisosPrecio[indice]?.familia"
                                            class="mt-1 text-[11px] text-gray-400 dark:text-gray-500"
                                        >
                                            Es el precio de {{ avisosPrecio[indice].familia }} y sus hermanos
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right align-top">
                                        <div class="tabular-nums text-gray-700 dark:text-gray-300">
                                            {{ importeFila(fila) > 0 ? formatearPrecio(importeFila(fila)) : '—' }}
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right tabular-nums text-gray-700 dark:text-gray-300 align-top">
                                        <div>
                                            {{ zilef_nuber_format(existenciaActual(fila.material_id), 2) }}
                                            <span class="text-xs text-gray-500 dark:text-gray-400">
                                                {{ unidad(fila.material_id) }}
                                            </span>
                                        </div>
                                        <div
                                            v-if="fila.material_id && Number(fila.cantidad) > 0"
                                            class="text-[11px] text-emerald-600 dark:text-emerald-400"
                                        >
                                            Quedará en {{ zilef_nuber_format(existenciaResultante(fila), 2) }}
                                            {{ unidad(fila.material_id) }}
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right align-top">
                                        <button
                                            type="button"
                                            class="rounded-md px-2 py-1 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                            :aria-label="`Quitar material ${indice + 1}`"
                                            @click="quitarFila(indice)"
                                        >
                                            Quitar
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/40">
                                    <td
                                        colspan="3"
                                        class="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400"
                                    >
                                        Total de la compra
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm font-bold tabular-nums text-gray-900 dark:text-gray-100">
                                        {{ formatearPrecio(totalCompra) }}
                                    </td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <p v-if="state.errorLocal" class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-300">
                    {{ state.errorLocal }}
                </p>

                <InputError v-for="mensaje in errores" :key="mensaje" :message="mensaje" />

                <div class="flex justify-end border-t border-gray-200 pt-3 dark:border-gray-700">
                    <SecondaryButton type="button" :disabled="form.processing" @click="emit('close')">
                        Cancelar
                    </SecondaryButton>
                    <PrimaryButton
                        type="submit"
                        class="ml-3"
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? 'Registrando...' : 'Registrar compra' }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    </section>
</template>
