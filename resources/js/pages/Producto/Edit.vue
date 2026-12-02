<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import { MAX_TALLAS_POR_RANGO, TALLAS_ALFABETICAS, useTallasVariante } from '@/composables/useTallasVariante';
import { dineroANumero, formatdinero } from '@/global.ts';
import EditorMateriales from '@/pages/FichaTecnicaMateriales/EditorMateriales.vue';
import EditorProcesos from '@/pages/Producto/EditorProcesos.vue';
import FotosProducto from '@/pages/Producto/FotosProducto.vue';
import {
    CalculatorIcon,
    CheckCircleIcon,
    ClipboardDocumentListIcon,
    Cog6ToothIcon,
    CubeIcon,
    CurrencyDollarIcon,
    DocumentTextIcon,
    PencilSquareIcon,
    PhotoIcon,
} from '@heroicons/vue/24/solid';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch, watchEffect } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';

const props = withDefaults(
    defineProps<{
        show: boolean;
        title?: string;
        Productoa?: any;
        titulos?: any[];
        losSelect?: any;
        numberPermissions?: number;
        metodoCostos?: number;
        metodoCostosLabel?: string;
        fotosDisponibles?: string[];
    }>(),
    {
        show: false,
        title: '',
        Productoa: null,
        titulos: () => [],
        losSelect: () => ({}),
        numberPermissions: 0,
        metodoCostos: 1,
        metodoCostosLabel: '',
        fotosDisponibles: () => [],
    },
);

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const camposSelect = [
    { campo: 'Categoria_original', subcategoria: 'categoria_original' },
    { campo: 'Familia_normalizada', subcategoria: 'familia_normalizada' },
    { campo: 'Control_de_variante', subcategoria: 'control_de_variante' },
] as const;

// Controles de variante retirados: se ocultan aunque la base todavía los tenga.
const CONTROLES_RETIRADOS = ['Sin talla', 'Sin talla / sin color', 'Sin color'];

const optionsPara = (campo: string) =>
    (props.losSelect?.[campo] ?? []).filter((opcion: any) => !(campo === 'Control_de_variante' && CONTROLES_RETIRADOS.includes(opcion.nombre)));
const faltanOpciones = computed(() => camposSelect.filter(({ campo }) => !optionsPara(campo).length));

const form = useForm({
    Codigo_interno: '',
    ID_producto_Shopify: '',
    Categoria_original: '',
    Familia_normalizada: '',
    Titulo_Shopify: '',
    Control_de_variante: '',
    Opciones: '',
    tallas: [] as string[],
    Estado: 1,
    Observaciones: '',
    descripcion: '',
    instrucciones: '',
    costo_anticipado: '' as string | number,
    foto_frente: '',
    foto_perfil: '',
    foto_trasera: '',
    foto_superior: '',
    materiales: [] as any[],
    procesos: [] as any[],
    precio_venta_producto: '' as string | number,
    precio_real: '' as string | number,
});

const { modo, rango, tallasEscogidas, opcionesEscogidas, tallas, alternarTalla, rangoDemasiadoGrande, opcionesTexto, sembrar } = useTallasVariante(
    () => form.Control_de_variante,
);

// Igual que en el alta: las tallas y su resumen derivan del control de variante.
watch(
    [modo, tallas, opcionesEscogidas],
    () => {
        form.tallas = tallas.value;
        form.Opciones = opcionesTexto.value;
    },
    { immediate: true },
);

// La ficha solo se puede editar si el producto no está en una OP activa.
const fichaBloqueada = computed(() => Boolean(props.Productoa?.ficha_bloqueada));
const fichaBloqueoDetalle = computed(() => String(props.Productoa?.ficha_bloqueo_detalle ?? ''));

// Ángulos de la galería; los archivos salen de la carpeta produc_photos.
const ANGULOS = [
    { campo: 'foto_frente', etiqueta: 'Frontal' },
    { campo: 'foto_perfil', etiqueta: 'Perfil' },
    { campo: 'foto_trasera', etiqueta: 'Trasera' },
    { campo: 'foto_superior', etiqueta: 'Superior' },
] as const;

const fotosSeleccionadas = computed(() =>
    ANGULOS.map(({ campo, etiqueta }) => {
        const archivo = String((form as any)[campo] ?? '').trim();
        return {
            campo,
            etiqueta,
            archivo,
            url: archivo ? `/storage/produc_photos/${encodeURIComponent(archivo)}` : null,
        };
    }).filter((foto) => foto.url !== null),
);

// Coste de producción: los materiales de la ficha más los procesos, calculado
// con los dos métodos de precio del material (su último precio registrado y el
// promedio de todos). Los dos se guardan en la BD; el que manda es el que esté
// vigente en el parámetro costos_promedio.
const materialesOpciones = computed<any[]>(() => props.losSelect?.materiales ?? []);

// Una fila antigua cuyo material ya no está en la lista conserva su costo teórico.
const precioMaterial = (fila: any, campo: 'costo_unitario' | 'costo_unitario_promedio'): number => {
    const material = materialesOpciones.value.find((opcion: any) => String(opcion.id) === String(fila.material_componente_id));
    return material ? Number(material[campo]) || 0 : dineroANumero(fila.costo_asociado_teorico);
};

const costeCon = (campo: 'costo_unitario' | 'costo_unitario_promedio'): number => {
    const materiales = (form.materiales ?? []).reduce(
        (suma, fila: any) => suma + dineroANumero(fila.consumo_estandar) * precioMaterial(fila, campo),
        0,
    );
    const procesos = (form.procesos ?? []).reduce((suma, fila: any) => suma + dineroANumero(fila.coste_proceso), 0);
    return Math.round((materiales + procesos) * 100) / 100;
};

const costeUltimo = computed(() => costeCon('costo_unitario'));
const costePromedio = computed(() => costeCon('costo_unitario_promedio'));

// Desglose del coste: cada material (consumo × precio con los dos métodos) y
// cada proceso, para poder explicar por qué el promedio y el último precio
// difieren. Se arma con las mismas filas y precios que costeCon().
const desgloseCostos = computed(() => {
    const filas = (form.materiales ?? []).map((fila: any) => {
        const opcion = materialesOpciones.value.find(
            (o: any) => String(o.id) === String(fila.material_componente_id),
        );
        const consumo = dineroANumero(fila.consumo_estandar);
        const precioPromedio = precioMaterial(fila, 'costo_unitario_promedio');
        const precioUltimo = precioMaterial(fila, 'costo_unitario');

        return {
            nombre: opcion?.name ?? `Material #${fila.material_componente_id}`,
            sinLista: !opcion,
            consumo,
            precioPromedio,
            subtotalPromedio: consumo * precioPromedio,
            precioUltimo,
            subtotalUltimo: consumo * precioUltimo,
            preciosRegistrados: opcion?.precios_registrados ?? null,
        };
    });

    const procesos = (form.procesos ?? []).map((fila: any) => ({
        nombre: fila.nombre || 'Proceso',
        coste: dineroANumero(fila.coste_proceso),
    }));

    const totalMaterialesPromedio = filas.reduce((suma, f) => suma + f.subtotalPromedio, 0);
    const totalMaterialesUltimo = filas.reduce((suma, f) => suma + f.subtotalUltimo, 0);
    const totalProcesos = procesos.reduce((suma, p) => suma + p.coste, 0);
    const totalPromedio = totalMaterialesPromedio + totalProcesos;
    const totalUltimo = totalMaterialesUltimo + totalProcesos;

    return {
        filas,
        procesos,
        totalMaterialesPromedio,
        totalMaterialesUltimo,
        totalProcesos,
        totalPromedio,
        totalUltimo,
        diferencia: Math.abs(totalPromedio - totalUltimo),
    };
});

const desgloseAbierto = ref(false);

// 2 = último precio digitado del material; 1 = promedio de sus cambios de precio.
const usaUltimoPrecio = computed(() => Number(props.metodoCostos) === 2);
const costeProduccion = computed(() => (usaUltimoPrecio.value ? costeUltimo.value : costePromedio.value));

// El precio de venta ya no se digita: es un 300% del coste de producción, redondeado al millar superior.
const precioVentaAutomatico = computed(() => Math.ceil((costeProduccion.value * 3) / 1000) * 1000);

// Ganancia: diferencia entre el precio venta automático y el coste de
// producción, en dinero y como porcentaje del coste.
const ganancia = computed(() => {
    const precioBase = form.precio_venta_producto ? Number(form.precio_venta_producto) : precioVentaAutomatico.value;
    const diferencia = precioBase - costeProduccion.value;
    return {
        valor: diferencia,
        porcentaje: costeProduccion.value > 0 ? (diferencia / costeProduccion.value) * 100 : null,
    };
});

const precioVentaDisplay = computed(() => (form.precio_venta_producto ? Number(form.precio_venta_producto) : precioVentaAutomatico.value));
const esPrecioManual = computed(() => !!form.precio_venta_producto);

// Comparación del precio real digitado contra el precio de venta vigente.
// El porcentaje usa el precio de venta como base: (venta - real) / venta * 100.
const comparacionPrecioReal = computed(() => {
    const precioReal = Number(form.precio_real) || 0;
    const diferencia = precioVentaDisplay.value - precioReal;

    return {
        configurado: form.precio_real !== '' && form.precio_real !== null && form.precio_real !== undefined,
        diferencia,
        porcentaje: precioVentaDisplay.value > 0 ? (diferencia / precioVentaDisplay.value) * 100 : null,
    };
});

// Convertir precio a formato X.990 (ej: 50000 → 49990, 121000 → 120990)
const aproximarPrecio990 = () => {
    const base = precioVentaAutomatico.value;
    const miles = Math.floor(base / 1000);
    if (miles > 0) {
        form.precio_venta_producto = (miles - 1) * 1000 + 990;
    }
};

const tallasProducto = computed<string[]>(() =>
    ((props.Productoa?.distribuciones_por_tallas ?? []) as any[])
        .map((distribucion) => String(distribucion.talla ?? '').trim())
        .filter((talla) => talla !== ''),
);

const toggleEstado = () => {
    form.Estado = form.Estado == 1 ? 0 : 1;
};

const update = () => {
    if (faltanOpciones.value.length) {
        faltanOpciones.value.forEach(({ campo, subcategoria }) => {
            form.setError(campo, `Falta configurar ${subcategoria} en la lista desplegable (categoría: Producto).`);
        });
        return;
    }
    if (modo.value === 'numerica' && !tallas.value.length) {
        form.setError(
            'Opciones',
            rangoDemasiadoGrande.value
                ? `El rango debe generar como máximo ${MAX_TALLAS_POR_RANGO} tallas.`
                : 'Indique un rango válido (desde ≤ hasta).',
        );
        return;
    }
    if (modo.value === 'alfabetica' && !tallas.value.length) {
        form.setError('Opciones', 'Seleccione al menos una talla.');
        return;
    }

    form.transform((datos) => ({
        ...datos,
        precio_venta_producto: datos.precio_venta_producto ? Number(datos.precio_venta_producto) : precioVentaAutomatico.value,
        precio_real: datos.precio_real === '' || datos.precio_real === null ? null : Number(datos.precio_real),
        // Con la ficha bloqueada no se envía nada que la modifique.
        materiales: fichaBloqueada.value
            ? []
            : datos.materiales
                  .filter((fila: any) => fila.material_componente_id)
                  .map((fila: any) => ({
                      ...fila,
                      consumo_estandar: dineroANumero(fila.consumo_estandar),
                      costo_asociado_teorico: dineroANumero(fila.costo_asociado_teorico),
                  })),
        // Los procesos tampoco se tocan con la OP activa: alimentan el
        // costo de proceso de las órdenes.
        procesos: fichaBloqueada.value
            ? []
            : datos.procesos
                  .filter((fila: any) => String(fila.nombre ?? '').trim() !== '')
                  .map((fila: any) => ({
                      nombre: String(fila.nombre).trim(),
                      coste_proceso: dineroANumero(fila.coste_proceso),
                  })),
    })).put(route('Producto.update', props.Productoa?.id), {
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
        },
        onError: () => null,
        onFinish: () => null,
    });
};

watchEffect(() => {
    if (!props.show) return;

    form.errors = {};
    const producto: any = props.Productoa ?? {};

    form.Codigo_interno = producto.Codigo_interno ?? '';
    form.ID_producto_Shopify = producto.ID_producto_Shopify ?? '';
    form.Categoria_original = producto.Categoria_original ?? '';
    form.Familia_normalizada = producto.Familia_normalizada ?? '';
    form.Titulo_Shopify = producto.Titulo_Shopify ?? '';
    form.Control_de_variante = producto.Control_de_variante ?? '';
    form.Opciones = producto.Opciones ?? '';
    sembrar(tallasProducto.value, producto.Opciones ?? '');
    form.Estado = Number(producto.Estado) === 0 ? 0 : 1;
    form.Observaciones = producto.Observaciones ?? '';
    form.descripcion = producto.descripcion ?? '';
    form.instrucciones = producto.instrucciones ?? '';
    form.costo_anticipado = producto.costo_anticipado ?? '';
    form.foto_frente = producto.foto_frente ?? '';
    form.foto_perfil = producto.foto_perfil ?? '';
    form.foto_trasera = producto.foto_trasera ?? '';
    form.foto_superior = producto.foto_superior ?? '';
    form.materiales = (producto.ficha_materiales ?? []).map((material: any) => ({
        material_componente_id: material.material_componente_id,
        consumo_estandar: material.consumo_estandar ?? 1,
        unidad_medida: material.unidad_medida ?? '',
        costo_asociado_teorico: material.costo_asociado_teorico ?? '',
    }));
    form.procesos = (producto.producto_procesos ?? []).map((proceso: any) => ({
        nombre: proceso.nombre ?? '',
        coste_proceso: proceso.coste_proceso ?? '',
    }));
    form.precio_venta_producto = '';
    form.precio_real = producto.precio_real ?? '';
});
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="emit('close')" :maxWidth="'xl7'">
            <form class="p-0" @submit.prevent="update">
                <!-- Encabezado -->
                <div
                    class="rounded-t-lg border-b border-gray-200 bg-gradient-to-r from-indigo-50 via-white to-violet-50 px-6 pt-6 pb-4 dark:border-gray-700 dark:from-gray-800 dark:via-gray-800 dark:to-gray-800"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 class="flex items-center gap-2 text-lg font-semibold text-gray-900 dark:text-gray-100">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white">
                                <PencilSquareIcon class="h-5 w-5" />
                            </span>
                            {{ lang().t('app.label.edit') }} {{ props.title }}
                        </h2>
                        <span
                            v-if="props.Productoa?.Codigo_interno"
                            class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700 tabular-nums dark:bg-indigo-900/40 dark:text-indigo-300"
                        >
                            {{ props.Productoa.Codigo_interno }}
                        </span>
                    </div>
                    <p class="mt-1.5 pl-10 text-sm text-gray-500 dark:text-gray-400">
                        {{ props.Productoa?.Titulo_Shopify ?? props.title }}
                    </p>
                </div>

                <div class="scrollbar-table max-h-[70vh] space-y-7 overflow-y-auto px-6 py-5">
                    <!-- Información principal -->
                    <div>
                        <h3 class="mb-4 flex items-center gap-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                            <ClipboardDocumentListIcon class="h-4 w-4 text-gray-400 dark:text-gray-500" />
                            Información principal
                        </h3>
                        <div class="grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2 xl:grid-cols-3">
                            <div>
                                <InputLabel for="Codigo_interno" :value="lang().t('app.label.Codigo_interno') || 'Código interno'" />
                                <TextInput
                                    id="Codigo_interno"
                                    type="text"
                                    class="mt-1 block w-full bg-gray-400"
                                    v-model="form.Codigo_interno"
                                    required
                                    placeholder="Código interno"
                                    disabled
                                    :error="form.errors.Codigo_interno"
                                />
                                <InputError class="mt-2" :message="form.errors.Codigo_interno" />
                            </div>
                            <div>
                                <InputLabel for="ID_producto_Shopify" :value="lang().t('app.label.ID_producto_Shopify') || 'ID Shopify'" />
                                <TextInput
                                    id="ID_producto_Shopify"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.ID_producto_Shopify"
                                    placeholder="ID Producto Shopify (opcional)"
                                    :error="form.errors.ID_producto_Shopify"
                                />
                                <InputError class="mt-2" :message="form.errors.ID_producto_Shopify" />
                            </div>
                            <div class="md:col-span-2">
                                <InputLabel for="Titulo_Shopify" :value="lang().t('app.label.Titulo_Shopify') || 'Título Shopify / Nombre'" />
                                <TextInput
                                    id="Titulo_Shopify"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.Titulo_Shopify"
                                    required
                                    placeholder="Título Shopify"
                                    :error="form.errors.Titulo_Shopify"
                                />
                                <InputError class="mt-2" :message="form.errors.Titulo_Shopify" />
                            </div>

                            <div>
                                <InputLabel for="Familia_normalizada" :value="lang().t('app.label.Familia_normalizada') || 'Familia normalizada'" />
                                <v-select
                                    v-if="optionsPara('Familia_normalizada').length"
                                    id="Familia_normalizada"
                                    :options="optionsPara('Familia_normalizada')"
                                    :reduce="(item: any) => item.nombre"
                                    label="nombre"
                                    v-model="form.Familia_normalizada"
                                    placeholder="Seleccione familia"
                                    append-to-body
                                    class="mt-1 block w-full"
                                />
                                <p
                                    v-else
                                    class="mt-1 rounded-md border border-amber-300 bg-amber-50 p-2 text-xs font-medium text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200"
                                >
                                    Falta configurar familia_normalizada en la lista desplegable (categoría: Producto).
                                </p>
                                <InputError class="mt-2" :message="form.errors.Familia_normalizada" />
                            </div>

                            <div class="md:col-span-2">
                                <InputLabel for="descripcion" :value="lang().t('app.label.descripcion') || 'Descripción'" />
                                <textarea
                                    id="descripcion"
                                    rows="2"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-indigo-600 dark:focus:ring-indigo-600"
                                    v-model="form.descripcion"
                                    placeholder="Descripción del producto (opcional)"
                                ></textarea>
                                <InputError class="mt-2" :message="form.errors.descripcion" />
                            </div>

                            <div class="md:col-span-2 xl:col-span-3">
                                <InputLabel for="instrucciones" value="Instrucciones de ensamble" />
                                <textarea
                                    id="instrucciones"
                                    rows="2"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-indigo-600 dark:focus:ring-indigo-600"
                                    v-model="form.instrucciones"
                                    placeholder="Instrucciones de ensamble (opcional)"
                                ></textarea>
                                <InputError class="mt-2" :message="form.errors.instrucciones" />
                            </div>

                            <div>
                                <InputLabel for="Categoria_original" :value="lang().t('app.label.Categoria_original') || 'Categoría original'" />
                                <v-select
                                    v-if="optionsPara('Categoria_original').length"
                                    id="Categoria_original"
                                    :options="optionsPara('Categoria_original')"
                                    :reduce="(item: any) => item.nombre"
                                    label="nombre"
                                    v-model="form.Categoria_original"
                                    placeholder="Seleccione categoría"
                                    class="mt-1 block w-full"
                                />
                                <p
                                    v-else
                                    class="mt-1 rounded-md border border-amber-300 bg-amber-50 p-2 text-xs font-medium text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200"
                                >
                                    Falta configurar categoria_original en la lista desplegable (categoría: Producto).
                                </p>
                                <InputError class="mt-2" :message="form.errors.Categoria_original" />
                            </div>

                            <div>
                                <InputLabel for="Control_de_variante" :value="lang().t('app.label.Control_de_variante') || 'Control de variante'" />
                                <v-select
                                    v-if="optionsPara('Control_de_variante').length"
                                    id="Control_de_variante"
                                    :options="optionsPara('Control_de_variante')"
                                    :reduce="(item: any) => item.nombre"
                                    label="nombre"
                                    v-model="form.Control_de_variante"
                                    placeholder="Seleccione control de variante"
                                    class="mt-1 block w-full"
                                />
                                <p
                                    v-else
                                    class="mt-1 rounded-md border border-amber-300 bg-amber-50 p-2 text-xs font-medium text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200"
                                >
                                    Falta configurar control_de_variante en la lista desplegable (categoría: Producto).
                                </p>
                                <InputError class="mt-2" :message="form.errors.Control_de_variante" />
                            </div>

                            <div class="">
                                <InputLabel for="Opciones" :value="lang().t('app.label.Opciones') || 'Opciones'" />

                                <!-- Sin talla: las opciones no aplican -->
                                <p
                                    v-if="modo === 'sin-talla'"
                                    class="mt-1 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-400"
                                >
                                    «{{ form.Control_de_variante }}» no usa opciones: se guardará sin tallas.
                                </p>

                                <!-- Talla numérica: rango desde/hasta -->
                                <div v-else-if="modo === 'numerica'">
                                    <div class="mt-1 flex items-end gap-3">
                                        <div class="flex-1">
                                            <InputLabel for="talla_desde" value="Desde" class="!text-xs" />
                                            <TextInput
                                                id="talla_desde"
                                                type="number"
                                                min="0"
                                                step="1"
                                                class="mt-1 block w-full"
                                                v-model="rango.desde"
                                                placeholder="21"
                                            />
                                        </div>
                                        <span class="pb-2.5 text-gray-400 dark:text-gray-500">—</span>
                                        <div class="flex-1">
                                            <InputLabel for="talla_hasta" value="Hasta" class="!text-xs" />
                                            <TextInput
                                                id="talla_hasta"
                                                type="number"
                                                min="0"
                                                step="1"
                                                class="mt-1 block w-full"
                                                v-model="rango.hasta"
                                                placeholder="40"
                                            />
                                        </div>
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        <span v-if="tallas.length">
                                            Se guardarán {{ tallas.length }} distribuciones: {{ tallas.slice(0, 6).join(', ')
                                            }}{{ tallas.length > 6 ? ', …' : '' }}
                                        </span>
                                        <span v-else-if="rangoDemasiadoGrande" class="text-amber-600 dark:text-amber-400">
                                            El rango debe generar como máximo {{ MAX_TALLAS_POR_RANGO }} tallas.
                                        </span>
                                        <span v-else> Ingrese el rango de tallas, por ejemplo 21 a 40. </span>
                                    </p>
                                </div>

                                <!-- Talla alfabética: elección individual -->
                                <div v-else-if="modo === 'alfabetica'" class="mt-1 flex flex-wrap gap-2">
                                    <button
                                        v-for="talla in TALLAS_ALFABETICAS"
                                        :key="talla"
                                        type="button"
                                        @click="alternarTalla(talla)"
                                        :aria-pressed="tallasEscogidas.includes(talla)"
                                        class="h-9 min-w-[3rem] rounded-lg border px-3 text-sm font-medium transition-colors"
                                        :class="
                                            tallasEscogidas.includes(talla)
                                                ? 'border-indigo-600 bg-indigo-600 text-white'
                                                : 'border-gray-300 bg-white text-gray-700 hover:border-indigo-400 dark:border-gray-600 dark:bg-gray-900/40 dark:text-gray-300'
                                        "
                                    >
                                        {{ talla }}
                                    </button>
                                    <p class="w-full text-xs text-gray-500 dark:text-gray-400">
                                        {{ tallas.length ? `Seleccionadas: ${tallas.join(', ')}` : 'Elija una o más tallas.' }}
                                    </p>
                                </div>

                                <!-- Color: valores de la lista de colores -->
                                <div v-else-if="modo === 'color'" class="mt-1">
                                    <v-select
                                        :options="props.losSelect?.colores ?? []"
                                        :reduce="(item: any) => item.nombre"
                                        label="nombre"
                                        multiple
                                        v-model="opcionesEscogidas"
                                        placeholder="Seleccione colores"
                                        :clearable="true"
                                        append-to-body
                                        class="block w-full"
                                    />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ opcionesEscogidas.length ? `Colores: ${opcionesEscogidas.join(', ')}` : 'Elija uno o más colores.' }}
                                    </p>
                                </div>

                                <!-- Diseño: valores de la lista de diseños -->
                                <div v-else-if="modo === 'diseno'" class="mt-1">
                                    <v-select
                                        :options="props.losSelect?.disenos ?? []"
                                        :reduce="(item: any) => item.nombre"
                                        label="nombre"
                                        multiple
                                        v-model="opcionesEscogidas"
                                        placeholder="Seleccione diseños"
                                        :clearable="true"
                                        append-to-body
                                        class="block w-full"
                                    />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ opcionesEscogidas.length ? `Diseños: ${opcionesEscogidas.join(', ')}` : 'Elija uno o más diseños.' }}
                                    </p>
                                </div>

                                <p
                                    v-else
                                    class="mt-1 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-400"
                                >
                                    Seleccione primero el control de variante.
                                </p>

                                <p v-if="modo === 'numerica' || modo === 'alfabetica'" class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Las cantidades planificadas de cada talla se ajustan desde el botón «Tallas» del listado.
                                </p>

                                <InputError class="mt-2" :message="form.errors.Opciones" />
                            </div>
                        </div>
                    </div>

                    <!-- Fotos del producto por ángulo -->
                    <div>
                        <h3 class="flex items-center gap-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                            <PhotoIcon class="h-4 w-4 text-gray-400 dark:text-gray-500" />
                            Fotos del producto
                        </h3>
                        <p class="mt-1 mb-3 pl-6 text-xs text-gray-400 dark:text-gray-500">
                            Elija el archivo de cada ángulo desde la carpeta produc_photos.
                        </p>
                        <FotosProducto v-if="fotosSeleccionadas.length" :fotos="fotosSeleccionadas" />
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4" :class="fotosSeleccionadas.length ? 'mt-3' : ''">
                            <div>
                                <InputLabel for="foto_frente" value="Foto frontal" />
                                <v-select
                                    id="foto_frente"
                                    :options="props.fotosDisponibles"
                                    v-model="form.foto_frente"
                                    :clearable="true"
                                    placeholder="Sin foto"
                                    append-to-body
                                    class="mt-1 block w-full"
                                />
                            </div>
                            <div>
                                <InputLabel for="foto_perfil" value="Foto perfil" />
                                <v-select
                                    id="foto_perfil"
                                    :options="props.fotosDisponibles"
                                    v-model="form.foto_perfil"
                                    :clearable="true"
                                    placeholder="Sin foto"
                                    append-to-body
                                    class="mt-1 block w-full"
                                />
                            </div>
                            <div>
                                <InputLabel for="foto_trasera" value="Foto trasera" />
                                <v-select
                                    id="foto_trasera"
                                    :options="props.fotosDisponibles"
                                    v-model="form.foto_trasera"
                                    :clearable="true"
                                    placeholder="Sin foto"
                                    append-to-body
                                    class="mt-1 block w-full"
                                />
                            </div>
                            <div>
                                <InputLabel for="foto_superior" value="Foto superior" />
                                <v-select
                                    id="foto_superior"
                                    :options="props.fotosDisponibles"
                                    v-model="form.foto_superior"
                                    :clearable="true"
                                    placeholder="Sin foto"
                                    append-to-body
                                    class="mt-1 block w-full"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Ficha técnica de materiales -->
                    <div>
                        <h3 class="flex items-center gap-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                            <CubeIcon class="h-4 w-4 text-gray-400 dark:text-gray-500" />
                            Ficha técnica de materiales
                        </h3>

                        <div
                            v-if="fichaBloqueada"
                            class="mt-2 mb-3 rounded-lg border border-amber-200 bg-amber-50/70 px-4 py-3 dark:border-amber-800 dark:bg-amber-900/20"
                            role="status"
                        >
                            <p class="text-sm font-medium text-amber-900 dark:text-amber-100">Ficha técnica bloqueada</p>
                            <p class="mt-1 text-xs text-amber-800/80 dark:text-amber-200/80">
                                El producto está en la OP {{ fichaBloqueoDetalle }}. Solo se puede modificar cuando la OP esté en Borrador,
                                Preparación o Cerrada.
                            </p>
                        </div>
                        <p v-else class="mt-1 mb-3 pl-6 text-xs text-gray-400 dark:text-gray-500">
                            Opcional. Van las bases y los materiales que no tienen base arriba, no los hijos; se guardan en la ficha técnica de este
                            producto.
                        </p>

                        <EditorMateriales v-model="form.materiales" :opciones="props.losSelect" :errors="form.errors" :disabled="fichaBloqueada" />
                        <InputError class="mt-2" :message="form.errors.materiales" />
                        <InputError class="mt-1" :message="form.errors.productos" />
                    </div>

                    <!-- Procesos -->
                    <div>
                        <h3 class="flex items-center gap-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                            <Cog6ToothIcon class="h-4 w-4 text-gray-400 dark:text-gray-500" />
                            Procesos
                        </h3>
                        <p class="mt-1 mb-3 pl-6 text-xs text-gray-400 dark:text-gray-500">
                            El total de estos costes por unidad forma el costo de proceso de la OP.
                            <span v-if="fichaBloqueada" class="font-medium text-amber-700 dark:text-amber-300">
                                Bloqueado: el producto está en una OP activa.
                            </span>
                        </p>
                        <EditorProcesos
                            v-model="form.procesos"
                            :opciones="props.losSelect?.procesos ?? []"
                            :errors="form.errors"
                            :disabled="fichaBloqueada"
                        />
                        <InputError class="mt-2" :message="form.errors.procesos" />
                    </div>

                    <!-- Estado -->
                    <div>
                        <h3 class="mb-3 flex items-center gap-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                            <CheckCircleIcon class="h-4 w-4 text-gray-400 dark:text-gray-500" />
                            Estado
                        </h3>
                        <div
                            role="switch"
                            tabindex="0"
                            :aria-checked="form.Estado == 1"
                            @click="toggleEstado"
                            @keydown.space.prevent="toggleEstado"
                            class="flex cursor-pointer items-center justify-between gap-4 rounded-xl border px-4 py-3 transition-colors"
                            :class="
                                form.Estado == 1
                                    ? 'border-emerald-300 bg-emerald-50/70 dark:border-emerald-700 dark:bg-emerald-900/20'
                                    : 'border-gray-200 bg-white hover:border-gray-300 dark:border-gray-700 dark:bg-gray-900/40 dark:hover:border-gray-600'
                            "
                        >
                            <div>
                                <span class="block text-sm font-medium text-gray-800 dark:text-gray-200">Estado</span>
                                <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">
                                    {{ form.Estado == 1 ? 'Sí — activo (se guarda como 1)' : 'No — inactivo (se guarda como 0)' }}
                                </span>
                            </div>
                            <span
                                class="relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors duration-200"
                                :class="form.Estado == 1 ? 'bg-emerald-600' : 'bg-gray-300 dark:bg-gray-600'"
                            >
                                <span
                                    class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform duration-200"
                                    :class="form.Estado == 1 ? 'translate-x-6' : 'translate-x-1'"
                                />
                            </span>
                        </div>
                    </div>

                    <!-- Campos opcionales -->
                    <div>
                        <h3 class="mb-1 flex items-center gap-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                            <DocumentTextIcon class="h-4 w-4 text-gray-400 dark:text-gray-500" />
                            Campos opcionales
                        </h3>
                        <p class="mb-3 pl-6 text-xs text-gray-400 dark:text-gray-500">Los siguientes campos son opcionales: puede dejarlos vacíos.</p>
                        <div
                            class="grid grid-cols-1 gap-x-6 gap-y-4 rounded-xl border border-dashed border-gray-300 p-4 md:grid-cols-3 dark:border-gray-600"
                        >
                            <!-- <div>
                                <InputLabel for="costo_anticipado"
                                    :value="lang().t('app.label.costo_anticipado') || 'Costo anticipado'" />
                                <MoneyInput id="costo_anticipado" class="mt-1 block w-full"
                                    v-model="form.costo_anticipado" placeholder="$0"
                                    :error="form.errors.costo_anticipado" />
                                <InputError class="mt-2" :message="form.errors.costo_anticipado" />
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Este valor lo calcula manualmente el usuario; sirve para especular.
                                </p>
                            </div> -->

                            <div>
                                <InputLabel for="coste_produccion_promedio" value="Coste producción · promedio" />
                                <div
                                    id="coste_produccion_promedio"
                                    class="mt-1 flex h-10 w-full items-center justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 text-sm font-semibold text-gray-700 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-200"
                                >
                                    <span>{{ formatdinero(costePromedio) }}</span>
                                    <span
                                        :title="props.metodoCostosLabel"
                                        :class="
                                            usaUltimoPrecio
                                                ? 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
                                                : 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200'
                                        "
                                        class="rounded-full px-2 py-0.5 text-[10px] font-medium"
                                    >
                                        {{ usaUltimoPrecio ? 'Referencia' : 'Vigente' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Materiales de la ficha al promedio de sus precios + procesos, por unidad.
                                </p>
                            </div>

                            <div>
                                <InputLabel for="coste_produccion_ultimo" value="Coste producción · último precio" />
                                <div
                                    id="coste_produccion_ultimo"
                                    class="mt-1 flex h-10 w-full items-center justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 text-sm font-semibold text-gray-700 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-200"
                                >
                                    <span>{{ formatdinero(costeUltimo) }}</span>
                                    <span
                                        :title="props.metodoCostosLabel"
                                        :class="
                                            usaUltimoPrecio
                                                ? 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200'
                                                : 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
                                        "
                                        class="rounded-full px-2 py-0.5 text-[10px] font-medium"
                                    >
                                        {{ usaUltimoPrecio ? 'Vigente' : 'Referencia' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Los mismos materiales al precio de su compra más reciente. Se recalculan con cada OP que use el producto.
                                </p>
                            </div>

                            <div class="md:col-span-full">
                                <button
                                    type="button"
                                    @click="desgloseAbierto = true"
                                    class="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-indigo-300 bg-indigo-50/60 px-4 py-2.5 text-sm font-medium text-indigo-700 transition-colors hover:border-indigo-400 hover:bg-indigo-50 dark:border-indigo-700 dark:bg-indigo-900/20 dark:text-indigo-300 dark:hover:bg-indigo-900/30"
                                >
                                    <CalculatorIcon class="h-4 w-4" />
                                    Desglosar el coste (promedio y último precio)
                                </button>
                            </div>

                            <div>
                                <InputLabel for="precio_venta_producto" :value="lang().t('app.label.precio_venta_producto') || 'Precio preventa'" />
                                <div
                                    id="precio_venta_producto"
                                    class="mt-1 flex h-10 w-full items-center justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 text-sm font-semibold text-gray-700 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-200"
                                >
                                    <span>{{ formatdinero(precioVentaDisplay) }}</span>
                                    <div class="flex items-center gap-2">
                                        <span
                                            :class="
                                                esPrecioManual
                                                    ? 'rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200'
                                                    : 'rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200'
                                            "
                                        >
                                            {{ esPrecioManual ? 'Manual (.990)' : '300% del coste' }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="aproximarPrecio990"
                                            v-show="!esPrecioManual"
                                            class="rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-200 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-800"
                                            v-tooltip="lang().t('app.tooltip.aproximar_precio_990') || 'Aproximar a X.990'"
                                        >
                                            <CurrencyDollarIcon class="h-4 w-4" />
                                        </button>
                                    </div>
                                </div>
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Se calcula solo: un 300% del coste vigente, redondeado al millar superior.
                                    <span v-if="esPrecioManual" class="ml-1 text-amber-600 dark:text-amber-400"> (Convertido a formato .990) </span>
                                </p>
                                <InputError class="mt-2" :message="form.errors.precio_venta_producto" />
                            </div>

                            <div>
                                <InputLabel for="precio_real" value="Precio real (opcional)" />
                                <TextInput
                                    id="precio_real"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="mt-1 block w-full"
                                    v-model="form.precio_real"
                                    placeholder="$0"
                                    :error="form.errors.precio_real"
                                />
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Precio real del mercado, digitado por el usuario. No se modifica al recalcular el precio de venta.
                                </p>
                                <InputError class="mt-2" :message="form.errors.precio_real" />
                            </div>

                            <div>
                                <InputLabel for="comparacion_precio_real" value="Comparación con precio venta" />
                                <div
                                    id="comparacion_precio_real"
                                    class="mt-1 flex h-10 w-full items-center gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 text-sm font-semibold dark:border-gray-700 dark:bg-gray-900/40"
                                >
                                    <template v-if="comparacionPrecioReal.configurado">
                                        <span
                                            :class="
                                                comparacionPrecioReal.diferencia >= 0
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : 'text-rose-600 dark:text-rose-400'
                                            "
                                        >
                                            {{ formatdinero(comparacionPrecioReal.diferencia) }}
                                        </span>
                                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                            ({{ comparacionPrecioReal.porcentaje! >= 0 ? '+' : ''
                                            }}{{ comparacionPrecioReal.porcentaje!.toFixed(1) }}% sobre precio venta)
                                        </span>
                                    </template>
                                    <span v-else class="text-xs font-normal text-gray-400 dark:text-gray-500">
                                        Digite un precio real para comparar.
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Diferencia: precio de venta menos precio real. Porcentaje calculado sobre el precio de venta.
                                </p>
                            </div>

                            <div>
                                <InputLabel for="ganancia_producto" value="Ganancia" />
                                <div
                                    id="ganancia_producto"
                                    class="mt-1 flex h-10 w-full items-center gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 text-sm font-semibold dark:border-gray-700 dark:bg-gray-900/40"
                                >
                                    <span
                                        :class="ganancia.valor >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'"
                                    >
                                        {{ formatdinero(ganancia.valor) }}
                                    </span>
                                    <span v-if="ganancia.porcentaje !== null" class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                        ({{ ganancia.porcentaje >= 0 ? '+' : '' }}{{ ganancia.porcentaje.toFixed(1) }}% del coste)
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Diferencia entre el precio venta y el coste vigente; se recalcula al guardar el producto y con cada OP que lo use.
                                </p>
                            </div>

                            <div class="md:col-span-3">
                                <InputLabel for="Observaciones" :value="lang().t('app.label.Observaciones') || 'Observaciones'" />
                                <textarea
                                    id="Observaciones"
                                    rows="2"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-indigo-600 dark:focus:ring-indigo-600"
                                    v-model="form.Observaciones"
                                    placeholder="Observaciones adicionales (opcional)"
                                ></textarea>
                                <InputError class="mt-2" :message="form.errors.Observaciones" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pie -->
                <div
                    class="flex justify-end gap-3 rounded-b-lg border-t border-gray-200 bg-gray-50 px-6 py-4 dark:border-gray-700 dark:bg-gray-800/50"
                >
                    <SecondaryButton :disabled="form.processing" type="button" @click="emit('close')">
                        {{ lang().t('app.button.close') }}
                    </SecondaryButton>
                    <PrimaryButton class="ml-3" :class="{ 'opacity-25': form.processing }" :disabled="form.processing" type="submit">
                        {{ lang().t('app.button.save') }} {{ form.processing ? '...' : '' }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>

        <!-- Desglose del coste de producción -->
        <Modal :show="desgloseAbierto" @close="desgloseAbierto = false" maxWidth="xl5" closeable>
            <div class="max-h-[85vh] overflow-y-auto p-6">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div>
                        <h3 class="flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-gray-100">
                            <CalculatorIcon class="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                            Cómo se calcula el coste de producción
                        </h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Coste por unidad = suma de (consumo × precio del material) + coste de los procesos.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="desgloseAbierto = false"
                        class="rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-200 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-800"
                        aria-label="Cerrar"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Cómo se obtiene cada precio -->
                <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 dark:border-sky-800 dark:bg-sky-900/20">
                        <p class="text-xs font-semibold tracking-wide text-sky-800 uppercase dark:text-sky-300">Promedio</p>
                        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">
                            Promedio aritmético de <b>todos</b> los precios registrados del material. Si un material tuvo
                            un precio viejo muy alto y luego bajó, el promedio queda cargado hacia arriba.
                        </p>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-800 dark:bg-emerald-900/20">
                        <p class="text-xs font-semibold tracking-wide text-emerald-800 uppercase dark:text-emerald-300">Último precio</p>
                        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">
                            Solo el precio de la <b>compra más reciente</b> del material. Refleja lo que cuesta reponerlo hoy.
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50 text-[11px] font-semibold tracking-wider text-gray-500 uppercase dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-400">
                                <th class="px-3 py-2.5 text-left font-semibold">Material</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Consumo</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Precio prom.</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Subtotal prom.</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Precio último</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Subtotal último</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <tr
                                v-for="(fila, i) in desgloseCostos.filas"
                                :key="i"
                                :class="fila.precioPromedio !== fila.precioUltimo ? 'bg-amber-50/70 dark:bg-amber-900/10' : ''"
                            >
                                <td class="px-3 py-2 text-gray-800 dark:text-gray-200">
                                    {{ fila.nombre }}
                                    <span v-if="fila.sinLista" class="ml-1 text-[10px] text-amber-600 dark:text-amber-400">(fuera de lista: usa costo teórico)</span>
                                    <span
                                        v-if="fila.preciosRegistrados !== null && fila.preciosRegistrados > 1"
                                        class="ml-1 rounded-full bg-gray-200 px-1.5 py-0.5 text-[10px] font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                        :title="`${fila.preciosRegistrados} precios registrados`"
                                    >
                                        {{ fila.preciosRegistrados }} precios
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700 dark:text-gray-300">{{ fila.consumo }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700 dark:text-gray-300">{{ formatdinero(fila.precioPromedio) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums font-medium text-sky-700 dark:text-sky-300">{{ formatdinero(fila.subtotalPromedio) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700 dark:text-gray-300">{{ formatdinero(fila.precioUltimo) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums font-medium text-emerald-700 dark:text-emerald-300">{{ formatdinero(fila.subtotalUltimo) }}</td>
                            </tr>
                            <tr v-if="!desgloseCostos.filas.length">
                                <td colspan="6" class="px-3 py-3 text-center text-xs text-gray-400 dark:text-gray-500">
                                    La ficha no tiene materiales.
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-gray-200 bg-gray-50/70 text-sm font-semibold dark:border-gray-700 dark:bg-gray-900/40">
                                <td class="px-3 py-2 text-left text-gray-700 dark:text-gray-300" colspan="3">Subtotal materiales</td>
                                <td class="px-3 py-2 text-right tabular-nums text-sky-700 dark:text-sky-300">{{ formatdinero(desgloseCostos.totalMaterialesPromedio) }}</td>
                                <td></td>
                                <td class="px-3 py-2 text-right tabular-nums text-emerald-700 dark:text-emerald-300">{{ formatdinero(desgloseCostos.totalMaterialesUltimo) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Procesos -->
                <div class="mt-3 rounded-xl border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <tr v-for="(proceso, i) in desgloseCostos.procesos" :key="`proc-${i}`">
                                <td class="px-3 py-2 text-gray-800 dark:text-gray-200">Proceso · {{ proceso.nombre }}</td>
                                <td class="w-40 px-3 py-2 text-right tabular-nums font-medium text-gray-700 dark:text-gray-300">{{ formatdinero(proceso.coste) }}</td>
                            </tr>
                            <tr v-if="!desgloseCostos.procesos.length">
                                <td class="px-3 py-3 text-center text-xs text-gray-400 dark:text-gray-500">Sin procesos.</td>
                            </tr>
                            <tr class="border-t border-gray-200 bg-gray-50/70 font-semibold dark:border-gray-700 dark:bg-gray-900/40">
                                <td class="px-3 py-2 text-left text-gray-700 dark:text-gray-300">Subtotal procesos</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700 dark:text-gray-300">{{ formatdinero(desgloseCostos.totalProcesos) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Totales -->
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="flex items-center justify-between rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 dark:border-sky-800 dark:bg-sky-900/20">
                        <div>
                            <p class="text-xs font-semibold tracking-wide text-sky-800 uppercase dark:text-sky-300">Total promedio</p>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">Materiales al promedio + procesos</p>
                        </div>
                        <span class="text-lg font-bold tabular-nums text-sky-800 dark:text-sky-200">{{ formatdinero(desgloseCostos.totalPromedio) }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 dark:border-emerald-800 dark:bg-emerald-900/20">
                        <div>
                            <p class="text-xs font-semibold tracking-wide text-emerald-800 uppercase dark:text-emerald-300">Total último precio</p>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">Materiales al último precio + procesos</p>
                        </div>
                        <span class="text-lg font-bold tabular-nums text-emerald-800 dark:text-emerald-200">{{ formatdinero(desgloseCostos.totalUltimo) }}</span>
                    </div>
                </div>

                <p v-if="desgloseCostos.totalPromedio !== desgloseCostos.totalUltimo" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                    Las filas resaltadas tienen precios distintos según el método. La diferencia entre ambos totales
                    ({{ formatdinero(desgloseCostos.diferencia) }}) viene de esos materiales.
                </p>
            </div>
        </Modal>
    </section>
</template>
