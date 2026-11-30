<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import EditorMateriales from '@/pages/FichaTecnicaMateriales/EditorMateriales.vue';
import { ClipboardDocumentListIcon, ExclamationTriangleIcon, SwatchIcon } from '@heroicons/vue/24/solid';
import { useForm} from '@inertiajs/vue3';
import { normalizarFragmentoCodigo } from '@/lib/utils';
import { onMounted, computed, reactive, watch, watchEffect } from 'vue';
import '@vuepic/vue-datepicker/dist/main.css'
import vSelect from "vue-select";
import "vue-select/dist/vue-select.css";

// --------------------------- ** -------------------------

const props = defineProps({
    show: Boolean,
    title: String,
    roles: Object,
    titulos: Object, //parametros de la clase principal
    losSelect: Object,
    numberPermissions: Number,
    materiales: { type: Array as () => any[], default: () => [] },
})
const emit = defineEmits(["close"]);

//very usefull
const justNames = props.titulos.map(names => {
    if (names['order'] !== 'noquiero'
        // &&
        // names['order'] !== 'noquiero1'
    )
        return names['order']
})
/** Qué es el material dentro de su familia. */
type RolMaterial = 'base' | 'hijo' | 'huerfano';
const form = useForm({
    ...Object.fromEntries(justNames.map(field => [field, ''])),
    // Deben existir desde el inicio: useForm solo envía las claves iniciales.
    last_purchase_price: '',
    last_purchase_date: new Date().toISOString().split('T')[0],
    materiales: [] as any[],
    // El rol (base | hijo | huerfano) manda sobre los campos del formulario.
    rol: 'huerfano' as RolMaterial,
    material_base_id: null as number | null,
});
onMounted(() => {
    if (props.numberPermissions === 100) {

        const valueRAn = Math.floor(Math.random() * (1000) + 1)
        form.categoria = 'categoria genenerica ' + (valueRAn);
        form.nombre_base = 'nombre genenerico ' + (valueRAn);
        form.unidad_inventario = 'unidad genenerica ' + (valueRAn);
        form.maneja_color = false;
        form.maneja_talla = false;
        form.maneja_otra_variante = false;
        form.estado = 'Activo';
        form.modelo_diseno_acabado = props.losSelect?.modelo_diseno_acabado?.[0]?.nombre ?? props.losSelect?.variante_atributo_sugerido?.[0]?.nombre ?? ('variante genenerica ' + (valueRAn));
        form.variante_atributo_sugerido = form.modelo_diseno_acabado;
        form.color = 'Rojo, Azul';
        form.talla_tamano = 'S, M';
        // Las listas de variantes solo valen para un hijo: el relleno de prueba
        // elige la primera base si existe, si no deja un huérfano de un solo valor.
        const primeraBase = basesDisponibles.value[0] ?? null;
        form.rol = primeraBase ? 'hijo' : 'huerfano';
        form.material_base_id = primeraBase?.id ?? null;
        if (!primeraBase) {
            form.color = 'Rojo';
            form.talla_tamano = 'S';
        }
        form.proveedor_habitual = props.losSelect?.proveedor_habitual?.[0]?.id ?? null;
        form.observaciones = 'observaciones genenericas ' + (valueRAn);

        // form.hora_inicial = '0'+valueRAn+':00'//temp
        // form.fecha = '2023-06-01'

    }
});

const printForm: Array<{ idd: string; label: string; type: string }> = [];
props.titulos.forEach((names: any) => {
    if (names['order'] !== 'noquiero'
        // && names['order'] !== 'noquiero1'
    )
        printForm.push({
            idd: names['order'], label: names['label'], type: names['type']
        })
});

const camposNormales = printForm.filter((campo) => campo.type !== 'boolean');
const camposBooleanos = printForm.filter(
    (campo) => campo.type === 'boolean' && !['generico', 'maneja_color', 'maneja_otra_variante', 'maneja_talla'].includes(campo.idd),
);

/** Qué es el material dentro de su familia: la base, un hijo o uno sin base. */
const ROLES: Array<{ value: RolMaterial; label: string; descripcion: string }> = [
    {
        value: 'base',
        label: 'Material base',
        descripcion: 'Representa a toda la familia. No lleva color, talla, existencia ni precio propios: la ficha técnica se anota aquí y su precio sale del promedio de sus hijos.',
    },
    {
        value: 'hijo',
        label: 'Hijo de una base',
        descripcion: 'Un material concreto de una base (TEL-ALG-001-05). Escribe varias tallas o varios colores y se crea un material por cada valor.',
    },
    {
        value: 'huerfano',
        label: 'Huérfano',
        descripcion: 'No tiene base arriba: la ficha lo cita directo y se consume tal cual. Lleva un solo valor de talla y uno de color.',
    },
];

// Una base no tiene datos propios de variante ni de compra: se ocultan, se
// limpian y dejan de ser obligatorios. Su precio lo aporta el promedio de sus
// similares, así que tampoco se pide al crearla.
const camposOmitidosPorBase = [
    'existencia_actual',
    'modelo_diseno_acabado',
    'color',
    'talla_tamano',
    'variante_atributo_sugerido',
    'proveedor_habitual',
];

/** Lo que el hijo toma prestado de su base y por eso no se digita. */
const camposDeLaBase = ['categoria', 'codigo_categoria', 'nombre_base', 'codigo_base', 'unidad_inventario'];

const esBase = computed(() => form.rol === 'base');
const esHijo = computed(() => form.rol === 'hijo');

const camposOcultos = computed(() => [
    ...(esBase.value ? camposOmitidosPorBase : []),
    ...(esHijo.value ? camposDeLaBase : []),
]);

/** `estado` se cambia desde el encabezado, siempre a la vista. */
const camposVisibles = computed(() => camposNormales.filter(
    (campo) => !camposOcultos.value.includes(campo.idd) && campo.idd !== 'estado',
));

const camposBooleanosVisibles = computed(() => camposBooleanos.filter(
    (campo) => !(esHijo.value && campo.idd === 'material_procesado'),
));

const hayProveedores = computed(() => (props.losSelect?.proveedor_habitual?.length || 0) > 0);
const esMaterialProcesado = computed(() => Number(form.material_procesado) === 1);

/** Solo los materiales marcados como base pueden adoptar hijos. */
const basesDisponibles = computed<any[]>(() =>
    ((props.losSelect?.materiales ?? []) as any[]).filter((m: any) => Boolean(m?.generico)),
);

const baseElegida = computed<any>(() => {
    const id = Number(form.material_base_id);

    return basesDisponibles.value.find((b: any) => Number(b.id) === id) ?? null;
});

const descripcionRol = computed(() =>
    ROLES.find((rol) => rol.value === form.rol)?.descripcion ?? '',
);

// Un hijo no depende de que existan proveedores registrados y necesita su base
// elegida; una base no lleva ninguno.
const puedeCrear = computed(() => (esBase.value
    || (hayProveedores.value && (!esHijo.value || Boolean(baseElegida.value))))
    && conflictosVariantes.value.length === 0);

/* --------------------------------------------------------------------------
 * Los dos códigos que forman el prefijo (COM-CAP) salen del diccionario de
 * materiales: se eligen de la lista y traen su nombre largo — LFI es «Lona
 * Fidenza Lafayette» —, así el nombre base se deduce del código base. «Otro»
 * deja escribir uno nuevo, que queda registrado al guardar.
 * ------------------------------------------------------------------------ */
const OTRO_CODIGO = '__otro__';

/** El campo que se quedó escribiendo a mano, aunque su código ya esté en la lista. */
const codigoUi = reactive<Record<string, { escribiendo: boolean }>>({
    codigo_categoria: { escribiendo: false },
    codigo_base: { escribiendo: false },
});

/** A qué lista del diccionario pertenece cada campo. */
const listaDeCodigo = (campo: string): string =>
    (campo === 'codigo_categoria' ? 'codigos_categoria' : 'codigos_base');

/** Las opciones guardadas, sin la de «Otro». */
const codigosConocidos = (campo: string): any[] =>
    (((props.losSelect?.[listaDeCodigo(campo)]) ?? []) as any[])
        .map((codigo: any) => ({
            valor: normalizarFragmentoCodigo(codigo?.abreviatura),
            nombre: String(codigo?.nombre ?? '').trim(),
        }))
        .filter((codigo: any) => codigo.valor !== '')
        .map((codigo: any) => ({ ...codigo, etiqueta: `${codigo.valor} — ${codigo.nombre}` }));

const opcionesCodigo = (campo: string): any[] => [
    ...codigosConocidos(campo),
    { valor: OTRO_CODIGO, nombre: '', etiqueta: 'Otro: escribir un código nuevo' },
];

/** Cuándo toca mostrar la caja de texto en vez del selector. */
const codigoEsOtro = (campo: string): boolean => {
    if (codigoUi[campo].escribiendo) return true;

    const disponibles = codigosConocidos(campo);
    // Con el diccionario todavía en camino no hay nada que elegir: mejor el
    // selector vacío que una caja que desaparece cuando bajan las listas.
    if (!disponibles.length) return false;

    const valor = normalizarFragmentoCodigo(form[campo]);

    return valor !== '' && !disponibles.some((codigo: any) => codigo.valor === valor);
};

const elegirCodigo = (campo: string, opcion: any) => {
    const valor = typeof opcion === 'string' ? opcion : (opcion?.valor ?? '');

    if (valor === OTRO_CODIGO) {
        form[campo] = '';
        codigoUi[campo].escribiendo = true;

        return;
    }

    codigoUi[campo].escribiendo = false;
    form[campo] = valor;

    const nombre = codigosConocidos(campo).find((codigo: any) => codigo.valor === valor)?.nombre ?? '';
    if (nombre === '') return;

    // El código arrastra su nombre largo: es la deducción del par.
    if (campo === 'codigo_categoria') {
        form.categoria = nombre;
    } else {
        form.nombre_base = nombre;
    }
};

/** Volver a la lista: si el código escrito no está en el diccionario, se vacía. */
const dejarDeEscribirCodigo = (campo: string) => {
    const valor = normalizarFragmentoCodigo(form[campo]);

    codigoUi[campo].escribiendo = false;
    form[campo] = codigosConocidos(campo).some((codigo: any) => codigo.valor === valor) ? valor : '';
};

/** «S, M» en una celda de variante son dos valores, no uno (y «S, S» es uno solo). */
const trozos = (texto: any): string[] => {
    const vistos = new Set<string>();

    return String(texto ?? '')
        .split(/[,;]/)
        .map((trozo) => trozo.trim())
        .filter((trozo) => {
            const clave = trozo.toLowerCase();
            if (trozo === '' || vistos.has(clave)) return false;
            vistos.add(clave);

            return true;
        });
};

/** Cada talla es un material y cada color es otro: las listas van separadas. */
const valoresHijos = computed<Array<{ tipo: string; nombre: string }>>(() => [
    ...trozos(form.talla_tamano).map((nombre) => ({ tipo: 'talla', nombre })),
    ...trozos(form.color).map((nombre) => ({ tipo: 'color', nombre })),
]);

/**
 * «Maneja talla» no se digita: es consecuencia de escribir la talla, igual que
 * lo decide el servidor al crear los hijos de una base.
 */
const sincronizarManejaTalla = (): void => {
    form.maneja_talla = trozos(form.talla_tamano).length > 0;
};

watch(() => form.talla_tamano, sincronizarManejaTalla);

/**
 * El nombre del material tampoco se digita: es el nombre base con su color, el
 * mismo que arma el servidor y el que muestra el listado.
 */
const nombreMaterialAutomatico = computed(() =>
    `${form.nombre_base ?? ''} ${form.color ?? ''}`.replace(/\s+/g, ' ').trim()
);

const sincronizarNombreMaterial = (): void => {
    form.nombre_material = nombreMaterialAutomatico.value;
};

watch(nombreMaterialAutomatico, sincronizarNombreMaterial);

const mayorConsecutivo = (prefijo: string): number =>
    ((props.losSelect?.materiales ?? []) as any[]).reduce((max: number, m: any) => {
        const codigo = String(m?.codigo_material ?? '').toUpperCase();
        if (!codigo.startsWith(prefijo + '-')) return max;

        const numero = Number(codigo.split('-').pop());

        return Number.isFinite(numero) && numero > max ? numero : max;
    }, 0);

/** Los códigos que va a tener cada hijo, en el orden en que se crean. */
const codigosHijos = computed<string[]>(() => {
    const prefijo = String(baseElegida.value?.codigo_material ?? '').toUpperCase();
    if (!esHijo.value || !prefijo) return [];

    let mayor = mayorConsecutivo(prefijo);

    return (valoresHijos.value.length ? valoresHijos.value : [null]).map(() =>
        `${prefijo}-${String(++mayor).padStart(2, '0')}`);
});

const ayudaVariante = (campo: string): string => {
    const etiqueta = campo === 'color' ? 'color' : 'talla';

    return esHijo.value
        ? `Un material por cada ${etiqueta}: escribe «S, M» y se crean dos hijos de la base. Ninguna puede coincidir con la ${etiqueta} de otro hijo.`
        : `Un solo valor, sin comas: el material queda identificado por su ${etiqueta}.`;
};

/** Los hijos que ya tiene la base elegida, con la talla y el color de cada uno. */
const hijosDeLaBase = computed<any[]>(() => {
    const familia = String(baseElegida.value?.codigo_material ?? '').toUpperCase();
    if (!familia) return [];

    return ((props.losSelect?.materiales ?? []) as any[]).filter(
        (m: any) => String(m?.codigo_material ?? '').toUpperCase().startsWith(familia + '-'),
    );
});

/**
 * Lo que no deja crear el material: una variante que otro hijo de la base ya
 * tiene y, fuera de un hijo, la lista de tallas o colores que solo cabe en la
 * familia. El index no admite dos materiales de la misma base en la misma talla,
 * y el servidor verifica lo mismo al guardar.
 */
const conflictosVariantes = computed<string[]>(() => {
    if (esBase.value) return [];

    if (!esHijo.value) {
        return (['talla_tamano', 'color'] as const)
            .filter((campo) => trozos(form[campo]).length > 1)
            .map((campo) => `Un material sin base lleva un solo valor en ${campo === 'color' ? 'Color' : 'Talla / tamaño'}.`);
    }

    const tomadas = new Map<string, string>();
    hijosDeLaBase.value.forEach((hijo: any) => {
        const codigo = String(hijo?.codigo_material ?? '');
        trozos(hijo?.talla_tamano).forEach((valor) => tomadas.set('talla|' + valor.toLowerCase(), codigo));
        trozos(hijo?.color).forEach((valor) => tomadas.set('color|' + valor.toLowerCase(), codigo));
    });

    return valoresHijos.value
        .filter((valor) => tomadas.has(valor.tipo + '|' + valor.nombre.toLowerCase()))
        .map((valor) => `${valor.tipo === 'color' ? 'El color' : 'La talla'} ${valor.nombre} ya la tiene el material ${tomadas.get(valor.tipo + '|' + valor.nombre.toLowerCase())}.`);
});

watch(() => form.rol, (nuevo) => {
    form.generico = nuevo === 'base';

    if (nuevo === 'base') {
        camposOmitidosPorBase.forEach((campo) => {
            form[campo] = campo === 'existencia_actual' ? 0 : '';
        });
        form.maneja_color = false;
        sincronizarManejaTalla();
        form.maneja_otra_variante = false;
    }

    // La ficha vive en la base: un hijo no se declara procesado.
    if (nuevo === 'hijo') {
        form.material_procesado = 0;
        sincronizarManejaTalla();
    }

    generarCodigoMaterial();
});

const estadoActivo = (valor: any): boolean => {
    const texto = String(valor ?? '').trim().toLowerCase();
    return texto === 'activo' || texto === '1' || texto === 'true';
};

const toggleEstado = () => {
    form.estado = estadoActivo(form.estado) ? 'Inactivo' : 'Activo';
};

const toggleActivo = (campo: string, valor: any): boolean => {
    if (campo === 'material_procesado') {
        return Number(valor) === 1;
    }
    return !!valor;
};

const toggleBoolean = (campo: string) => {
    if (campo === 'material_procesado') {
        form[campo] = Number(form[campo]) === 1 ? 0 : 1;
        return;
    }
    form[campo] = !form[campo];
};

const descripcionToggle = (campo: string, activo: boolean): string => {
    if (campo === 'material_procesado') {
        return activo ? 'Sí, este material es procesado' : 'No, este material no es procesado';
    }
    return activo ? 'Sí, este material lo maneja' : 'No aplica para este material';
};

const state = reactive({
    camposFaltantes: [] as string[],
});

const abreviar = (nombre: string | null | undefined): string => {
    if (!nombre) return '';
    const sinAcentos = String(nombre)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
    const palabras = (sinAcentos.match(/[A-Za-z]+/g) || []).map((p) => p.toUpperCase());
    if (palabras.length === 0) return '';
    if (palabras.length === 1) return palabras[0].slice(0, 3);

    let abreviatura = '';
    for (let letra = 0; abreviatura.length < 3; letra++) {
        let agrego = false;
        for (const palabra of palabras) {
            if (palabra[letra] && abreviatura.length < 3) {
                abreviatura += palabra[letra];
                agrego = true;
            }
        }
        if (!agrego) break;
    }
    return abreviatura.slice(0, 3);
};

const generarCodigoMaterial = () => {
    // Un hijo no se numera solo: su código es el de la base más un consecutivo, y
    // eso lo calcula el servidor al crear cada material de la lista.
    if (esHijo.value) {
        form.codigo_material = '';
        return;
    }

    const cat = normalizarFragmentoCodigo(form.codigo_categoria) || abreviar(form.categoria);
    const base = normalizarFragmentoCodigo(form.codigo_base) || abreviar(form.nombre_base);

    if (!cat || !base) {
        form.codigo_material = '';
        return;
    }

    const prefijo = `${cat}-${base}`;

    const listaMateriales = [
        ...(Array.isArray(props.materiales) ? props.materiales : []),
        ...(Array.isArray(props.losSelect?.materiales) ? props.losSelect.materiales : []),
    ];

    // Número más alto usado por el par, contando base e hijos: COM-CAP-055 y
    // COM-CAP-055-34 valen 55. Es el mismo criterio del servidor, que tampoco
    // mira la forma del código para saber si el material es base.
    const mayor = listaMateriales.reduce((max: number, m: any) => {
        const cod = (m?.codigo_material
            || (typeof m?.name === 'string' && m.name.includes('—') ? m.name.split('—')[0].trim() : '')
        || '').toUpperCase();
        if (!cod.startsWith(prefijo + '-')) return max;

        const numero = parseInt(cod.split('-')[2] ?? '', 10);

        return Number.isFinite(numero) && numero > max ? numero : max;
    }, 0);

    form.codigo_material = `${prefijo}-${String(mayor + 1).padStart(3, '0')}`;
};

watch(
    () => [form.categoria, form.codigo_categoria, form.nombre_base, form.codigo_base, form.generico],
    () => {
        generarCodigoMaterial();
    }
);

const camposIgnorados = [
    'codigo_material',
    'codigo_categoria',
    'codigo_base',
    'nombre_material',
    'observaciones',
    'modelo_diseno_acabado',
    'color',
    'talla_tamano',
    'variante_atributo_sugerido',
];

function ValidarVacios() {
    const faltantes: string[] = [];
    printForm.forEach(element => {
        if (element.type === 'boolean') return;
        if (camposIgnorados.includes(element.idd)) return;
        if (camposOcultos.value.includes(element.idd)) return;

        const valor = form[element.idd];
        if (valor === '' || valor === null || valor === undefined) {
            faltantes.push(element.idd);
        }
    });
    // Validar precio de última compra (obligatorio salvo en las bases)
    if (!esBase.value && (!form.last_purchase_price || form.last_purchase_price === '' || Number(form.last_purchase_price) < 0)) {
        faltantes.push('last_purchase_price');
    }
    if (esHijo.value && !form.material_base_id) {
        faltantes.push('material_base_id');
    }
    // Una variante repetida en la familia no se crea: se avisa en el pie.
    if (conflictosVariantes.value.length) {
        faltantes.push('talla o color repetido');
    }
    state.camposFaltantes = faltantes;
    return faltantes.length === 0;
}

const create = () => {
    if (ValidarVacios()) {
        // console.log("🧈 debu pieza_id:", form.pieza_id);
        form.post(route('Material.store'), {
            preserveScroll: true,
            onSuccess: () => {
                emit("close")
                form.reset()
            },
            onError: () => null,
            onFinish: () => null,
        })
    }
}

watchEffect(() => {
    if (props.show) {
        form.errors = {}
        state.camposFaltantes = [];
        printForm.forEach((campo) => {
            if (campo.type === 'boolean' && (form[campo.idd] === '' || form[campo.idd] == null)) {
                form[campo.idd] = false;
            }
        });
        if (form.material_procesado === '' || form.material_procesado == null) {
            form.material_procesado = 0;
        }
        if (form.estado === '' || form.estado == null) {
            form.estado = 'Activo';
        }
        if (form.existencia_actual === '' || form.existencia_actual == null) {
            form.existencia_actual = 0;
        }
        // Al abrir el modal de nuevo siempre se empieza eligiendo del diccionario.
        Object.keys(codigoUi).forEach((campo) => {
            codigoUi[campo].escribiendo = false;
        });
        sincronizarNombreMaterial();
        generarCodigoMaterial();
    }
});
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="emit('close')" :maxWidth="'xl6'">
            <form class="p-0" @submit.prevent="create">
                <!-- Encabezado: el estado va acá para que se cambie sin bajar -->
                <div class="flex items-start justify-between gap-4 px-6 pt-6 pb-4 border-b border-gray-200 dark:border-gray-700 bg-gradient-to-r from-indigo-50 via-white to-violet-50 dark:from-gray-800 dark:via-gray-800 dark:to-gray-800 rounded-t-lg">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white">
                                <ClipboardDocumentListIcon class="w-5 h-5" />
                            </span>
                            {{ lang().t('app.label.add') }} {{ props.title }}
                        </h2>
                        <p class="mt-1.5 text-sm text-gray-500 dark:text-gray-400 pl-10">
                            Completa los datos del nuevo material.
                        </p>
                    </div>

                    <div class="shrink-0 flex flex-col items-end gap-1">
                        <div role="switch" tabindex="0" :aria-checked="estadoActivo(form.estado)"
                            aria-label="Estado del material"
                            @click="toggleEstado"
                            @keydown.space.prevent="toggleEstado"
                            class="flex items-center gap-2 rounded-full border px-3 py-1.5 cursor-pointer transition-colors"
                            :class="estadoActivo(form.estado)
                                ? 'border-emerald-300 dark:border-emerald-700 bg-emerald-50/80 dark:bg-emerald-900/20'
                                : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 hover:border-gray-300 dark:hover:border-gray-600'">
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-200">
                                {{ estadoActivo(form.estado) ? 'Activo' : 'Inactivo' }}
                            </span>
                            <span class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors duration-200"
                                :class="estadoActivo(form.estado) ? 'bg-emerald-600' : 'bg-gray-300 dark:bg-gray-600'">
                                <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform duration-200"
                                    :class="estadoActivo(form.estado) ? 'translate-x-4' : 'translate-x-0.5'" />
                            </span>
                        </div>
                        <InputError :message="form.errors.estado" />
                    </div>
                </div>

                <div class="px-6 py-5 space-y-7 max-h-[70vh] overflow-y-auto scrollbar-table">
                    <!-- Información general -->
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-4">
                            <ClipboardDocumentListIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Información general
                        </h3>

                        <!-- El rol decide qué campos se piden después -->
                        <div class="mb-5">
                            <span class="block text-sm font-medium text-gray-800 dark:text-gray-200">
                                ¿Qué es este material?
                            </span>
                            <div class="mt-1.5 inline-flex w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 p-1">
                                <button v-for="rol in ROLES" :key="rol.value" type="button"
                                    :aria-pressed="form.rol === rol.value"
                                    @click="form.rol = rol.value"
                                    class="flex-1 rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                                    :class="form.rol === rol.value
                                        ? 'bg-indigo-600 text-white shadow'
                                        : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800'">
                                    {{ rol.label }}
                                </button>
                            </div>
                            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">{{ descripcionRol }}</p>
                            <InputError class="mt-1" :message="form.errors.rol ?? form.errors.generico" />
                        </div>

                        <div v-if="esHijo" class="mb-5">
                            <InputLabel for="material_base_id" value="Material base" />
                            <v-select v-if="basesDisponibles.length" id="material_base_id"
                                class="mt-1 block w-full" :options="basesDisponibles" label="name"
                                :reduce="(item: any) => item.id" v-model="form.material_base_id"
                                placeholder="TEL-ALG-001 — Algodón" />
                            <div v-else
                                class="mt-1 flex items-start gap-2 rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 px-3 py-2">
                                <ExclamationTriangleIcon class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                                <p class="text-xs text-amber-700 dark:text-amber-300">
                                    Todavía no hay materiales base. Crea primero la base para poder agregarle hijos.
                                </p>
                            </div>
                            <p v-if="codigosHijos.length" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Se crearán {{ codigosHijos.length }} materiales:
                                <span class="font-mono">{{ codigosHijos.join(', ') }}</span>
                            </p>
                            <InputError class="mt-1" :message="form.errors.material_base_id" />
                        </div>

                        <!-- La talla y el color tienen que quedar únicos en la familia -->
                        <div v-if="conflictosVariantes.length"
                            class="mb-5 flex items-start gap-2 rounded-lg border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-900/20 px-3 py-2">
                            <ExclamationTriangleIcon class="w-4 h-4 text-red-500 shrink-0 mt-0.5" />
                            <div>
                                <p v-for="conflicto in conflictosVariantes" :key="conflicto"
                                    class="text-xs text-red-700 dark:text-red-300">
                                    {{ conflicto }}
                                </p>
                                <p class="mt-0.5 text-xs text-red-600/80 dark:text-red-400/80">
                                    Cada variante de la base vive en un solo material.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                            <template v-for="(atributosform, indice) in camposVisibles" :key="indice">

                                <!-- código material: lo arma el servidor con el par categoría/base -->
                                <div v-if="atributosform.idd === 'codigo_material'">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />
                                    <TextInput :id="atributosform.idd" class="mt-1 block w-full bg-gray-50 dark:bg-gray-800/60 font-mono font-medium"
                                        :model-value="esHijo ? codigosHijos.join(', ') : form.codigo_material" disabled
                                        :placeholder="esHijo ? 'Se arma con el código de la base' : 'Se genera automáticamente'" />
                                    <p v-if="esHijo" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Cada talla y cada color escribidos abajo sale como un material propio de
                                        {{ baseElegida?.codigo_material ?? 'la base' }}. Si no escribes ninguno, se crea
                                        un solo hijo sin variante.
                                    </p>
                                    <p v-else class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Se forma con el código de la categoría y el código base, más el siguiente número
                                        libre de esa combinación (TEX-LFI-004). El código no dice qué rol tiene el
                                        material: eso lo define la selección de arriba. Ningún número puede ser 0.
                                    </p>
                                    <InputError class="mt-2" :message="form.errors.codigo_material" />
                                </div>

                                <!-- nombre material: el nombre base con su color, nunca se digita -->
                                <div v-else-if="atributosform.idd === 'nombre_material'">
                                    <InputLabel for="nombre_material" value="Nombre del material" />
                                    <TextInput id="nombre_material"
                                        class="mt-1 block w-full bg-gray-50 dark:bg-gray-800/60"
                                        :model-value="nombreMaterialAutomatico" disabled
                                        placeholder="Se arma con el nombre base y el color" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Es el nombre base más el color, con espacios de sobra quitados. El listado
                                        muestra este nombre y el servidor lo escribe solo al guardar.
                                    </p>
                                    <InputError class="mt-2" :message="form.errors.nombre_material" />
                                </div>

                                <!-- par de códigos que forma el prefijo del material -->
                                <div v-else-if="['codigo_categoria', 'codigo_base'].includes(atributosform.idd)">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />

                                    <v-select v-if="!codigoEsOtro(atributosform.idd)" :id="atributosform.idd"
                                        class="mt-1 block w-full"
                                        :options="opcionesCodigo(atributosform.idd)"
                                        label="etiqueta"
                                        :reduce="(opcion: any) => opcion.valor"
                                        :model-value="normalizarFragmentoCodigo(form[atributosform.idd]) || null"
                                        :reset-on-options-change="false"
                                        placeholder="Elegir un código"
                                        @update:model-value="(opcion: any) => elegirCodigo(atributosform.idd, opcion)" />

                                    <div v-else class="mt-1 flex items-start gap-2">
                                        <TextInput :id="atributosform.idd" type="text"
                                            class="block w-full uppercase tracking-widest"
                                            v-model="form[atributosform.idd]" :maxlength="3"
                                            :placeholder="atributosform.idd === 'codigo_categoria' ? 'TEX' : 'LFI'"
                                            @blur="form[atributosform.idd] = normalizarFragmentoCodigo(form[atributosform.idd])"
                                            :error="form.errors[atributosform.idd]" />
                                        <button type="button" @click="dejarDeEscribirCodigo(atributosform.idd)"
                                            class="shrink-0 rounded-md border border-gray-200 dark:border-gray-700 px-2.5 py-2 text-xs font-medium text-gray-600 dark:text-gray-300 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800">
                                            Elegir de la lista
                                        </button>
                                    </div>

                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        <template v-if="atributosform.idd === 'codigo_base'">
                                            Se elige del diccionario y su nombre base viene con él
                                            (LFI — Lona Fidenza Lafayette). Con «Otro» se escribe un código
                                            nuevo, de hasta 3 letras, y abajo su nombre.
                                        </template>
                                        <template v-else>
                                            Se elige del diccionario y su categoría viene con él
                                            (COM — Componentes). Con «Otro» se escribe un código nuevo, de
                                            hasta 3 letras.
                                        </template>
                                    </p>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- proveedor habitual: seleccionable de la entidad Proveedor (FK) -->
                                <div v-else-if="atributosform.idd === 'proveedor_habitual'">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />
                                    <v-select v-if="hayProveedores"
                                        :id="atributosform.idd"
                                        class="mt-1 block w-full"
                                        :options="props.losSelect?.proveedor_habitual || []"
                                        label="nombre"
                                        :reduce="(item: any) => item.id"
                                        v-model="form[atributosform.idd]"
                                        :placeholder="atributosform.label"
                                    />
                                    <div v-else
                                        class="mt-1 flex items-start gap-2 rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 px-3 py-2">
                                        <ExclamationTriangleIcon class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                                        <p class="text-xs text-amber-700 dark:text-amber-300">
                                            No hay proveedores registrados. Registre al menos un proveedor antes de crear materiales.
                                        </p>
                                    </div>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- selects desde parámetros (categoría: material) -->
                                <div v-else-if="['unidad_inventario', 'categoria', 'variante_atributo_sugerido', 'modelo_diseno_acabado'].includes(atributosform.idd)">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />

                                    <!-- Con un código de categoría nuevo no hay lista que sirva: se escribe. -->
                                    <TextInput v-if="atributosform.idd === 'categoria' && codigoEsOtro('codigo_categoria')"
                                        :id="atributosform.idd" type="text" class="mt-1 block w-full"
                                        v-model="form.categoria" placeholder="Nombre de la categoría nueva"
                                        :error="form.errors.categoria" />

                                    <v-select v-else-if="props.losSelect?.[atributosform.idd]?.length"
                                        :id="atributosform.idd"
                                        class="mt-1 block w-full"
                                        :options="props.losSelect[atributosform.idd]"
                                        label="nombre"
                                        :reduce="(item: any) => item.nombre"
                                        v-model="form[atributosform.idd]"
                                        :placeholder="atributosform.label"
                                    />
                                    <p class="mt-1 text-xs text-red-300 dark:text-red-400" v-else>Falta configurar la subcategoria: {{ atributosform.label }}</p>
                                    <p v-if="atributosform.idd === 'categoria'" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Están todas las categorías con materiales, más lo parametrizado. Al elegir el
                                        código de categoría su nombre viene solo, y al escribir «Otro» se escribe el
                                        nombre acá.
                                    </p>
                                    <p v-else class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Se carga desde parámetros (categoría: material).
                                    </p>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <div v-else-if="atributosform.type === 'foreign'" id="SelectVue">
                                    <label name="labelSelectVue"> {{ atributosform.label }} </label>
                                    <v-select :options="props.losSelect[0]" v-model="form[atributosform.idd]"
                                        :reduce="element => element.value" label="name"></v-select>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- tiempo -->
                                <div v-else-if="atributosform.type === 'time'" id="SelectVue">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label]" />
                                    <TextInput :id="atributosform.idd" :type="atributosform.type" class="mt-1 block w-full"
                                        v-model="form[atributosform.idd]" required :placeholder="atributosform.label"
                                        :error="form.errors[atributosform.idd]" step="3600" />
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- variantes: hijo = un material por valor, huérfano = un solo valor -->
                                <div v-else-if="['color', 'talla_tamano'].includes(atributosform.idd)">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />
                                    <TextInput :id="atributosform.idd" :type="atributosform.type" class="mt-1 block w-full"
                                        v-model="form[atributosform.idd]" :placeholder="esHijo ? 'S, M, L' : 'S'"
                                        :error="form.errors[atributosform.idd]" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ ayudaVariante(atributosform.idd) }}
                                    </p>
                                    <p v-if="atributosform.idd === 'talla_tamano'" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        «Maneja talla» queda en
                                        <span :class="form.maneja_talla
                                            ? 'font-medium text-emerald-600 dark:text-emerald-400'
                                            : 'text-gray-400 dark:text-gray-500'">{{ form.maneja_talla ? 'sí' : 'no' }}</span>
                                        : se activa solo al escribir la talla y no se puede tocar.
                                    </p>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- normal -->
                                <div v-else>
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label]" />
                                    <TextInput :id="atributosform.idd" :type="atributosform.type" class="mt-1 block w-full"
                                        v-model="form[atributosform.idd]" :required="atributosform.idd !== 'observaciones'" :placeholder="atributosform.label"
                                        :error="form.errors[atributosform.idd]" />
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Atributos del material (una sola columna, toggles grandes) -->
                    <div v-if="camposBooleanosVisibles.length">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Atributos del material
                        </h3>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3 pl-6">
                            Activa los atributos que aplican a este material.
                        </p>
                        <div class="space-y-2 max-w-2xl">
                            <div v-for="atributosform in camposBooleanosVisibles" :key="atributosform.idd"
                                role="switch" tabindex="0"
                                :aria-checked="toggleActivo(atributosform.idd, form[atributosform.idd])"
                                @click="toggleBoolean(atributosform.idd)"
                                @keydown.space.prevent="toggleBoolean(atributosform.idd)"
                                class="flex items-center justify-between gap-4 px-4 py-3 rounded-xl border cursor-pointer transition-colors"
                                :class="toggleActivo(atributosform.idd, form[atributosform.idd])
                                    ? 'border-indigo-300 dark:border-indigo-700 bg-indigo-50/70 dark:bg-indigo-900/20'
                                    : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 hover:border-gray-300 dark:hover:border-gray-600'">
                                <div>
                                    <span class="block text-sm font-medium text-gray-800 dark:text-gray-200">
                                        {{ lang().t('app.label')[atributosform.label] || atributosform.label }} 
                                    </span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                        {{ descripcionToggle(atributosform.idd, toggleActivo(atributosform.idd, form[atributosform.idd])) }}
                                    </span>
                                    <InputError class="mt-1" :message="form.errors[atributosform.idd]" />
                                </div>
                                <span class="relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors duration-200"
                                    :class="toggleActivo(atributosform.idd, form[atributosform.idd]) ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform duration-200"
                                        :class="toggleActivo(atributosform.idd, form[atributosform.idd]) ? 'translate-x-6' : 'translate-x-1'" />
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Ficha técnica del material procesado (la base la hereda a sus hijos) -->
                    <div v-if="esMaterialProcesado && !esHijo">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Ficha técnica
                        </h3>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3 pl-6">
                            Define los materiales y consumos necesarios para fabricar una unidad de este material procesado.
                        </p>
                        <EditorMateriales v-model="form.materiales" :opciones="props.losSelect" :errors="form.errors" />
                        <InputError class="mt-2" :message="form.errors.materiales" />
                        <InputError class="mt-2" :message="form.errors.materiales_procesados" />
                    </div>

                    <!-- Precio de última compra -->
                    <div v-if="!esBase">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-4">
                            <span class="inline-flex h-4 w-4 items-center justify-center rounded bg-indigo-600 text-white text-[10px]">
                                $
                            </span>
                            Precio de última compra
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4 pl-6">
                            {{ esHijo
                                ? 'Obligatorio. Se anota como el precio de cada material que se cree.'
                                : 'Este campo es obligatorio. Registre el precio de la última compra del material.' }}
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                            <div>
                                <InputLabel for="last_purchase_price" value="Precio" />
                                <TextInput id="last_purchase_price"
                                    type="number"
                                    class="mt-1 block w-full"
                                    v-model="form.last_purchase_price"
                                    placeholder="0.00"
                                    :error="form.errors.last_purchase_price"
                                    required
                                    step="0.01"
                                    min="0" />
                                <InputError class="mt-2" :message="form.errors.last_purchase_price" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Ingrese el precio unitario del último pedido
                                </p>
                            </div>
                            <div>
                                <InputLabel for="last_purchase_date" value="Fecha" />
                                <TextInput id="last_purchase_date"
                                    type="date"
                                    class="mt-1 block w-full"
                                    v-model="form.last_purchase_date"
                                    :error="form.errors.last_purchase_date"
                                    required />
                                <InputError class="mt-2" :message="form.errors.last_purchase_date" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Fecha de la última compra
                                </p>
                            </div>
                        </div>
                    </div>
                    <div v-else
                        class="rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50/60 dark:bg-indigo-900/20 px-4 py-3">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">
                            Una base no registra precio ni fecha de compra
                        </p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            Su precio es el promedio de los precios de sus similares de la misma categoría y nombre base.
                        </p>
                    </div>
                </div>

                <!-- Pie -->
                <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex items-center justify-between gap-3 bg-gray-50 dark:bg-gray-800/50 rounded-b-lg">
                    <p v-if="state.camposFaltantes.length" class="flex items-center gap-1.5 text-sm text-red-600 dark:text-red-400">
                        <ExclamationTriangleIcon class="w-4 h-4 shrink-0" />
                        Campos faltantes: {{ state.camposFaltantes.join(', ') }}
                    </p>
                    <span v-else></span>
                    <div class="flex gap-3">
                        <SecondaryButton :disabled="form.processing" @click="emit('close')"> {{ lang().t('app.button.close')
                            }}
                        </SecondaryButton>
                        <PrimaryButton class="ml-3" :class="{ 'opacity-25': form.processing || !puedeCrear }"
                            :disabled="form.processing || !puedeCrear">
                            {{ lang().t('app.button.add') }} {{ form.processing ? '...' : '' }}
                        </PrimaryButton>
                    </div>
                </div>
            </form>
        </Modal>
    </section>
</template>

<style>
[name="labelSelectVue"],
.muted {
    color: #1b416699;
}

[name="labelSelectVue"] {
    /* font-size: 22px; */
    font-weight: 600;
}
</style>
