<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import EditorMateriales from '@/pages/FichaTecnicaMateriales/EditorMateriales.vue';
import SelectorColores from '@/pages/Material/SelectorColores.vue';
import SelectorTallas from '@/pages/Material/SelectorTallas.vue';
import { ClipboardDocumentListIcon, ExclamationTriangleIcon, SwatchIcon } from '@heroicons/vue/24/solid';
import { useForm} from '@inertiajs/vue3';
import { dividirLista as trozos, normalizarFragmentoCodigo } from '@/lib/utils';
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

const camposOcultos = computed(() => [
    ...(esBase.value ? camposOmitidosPorBase : []),
    ...(esHijo.value ? camposDeLaBase : []),
]);

const etiquetaCampo = (campo: string, fallback = campo): string =>
    lang().t('app.label')[campo] || fallback;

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

/**
 * El nombre base de los hijos se digita, pero cambiar de base lo sugiere: entra el
 * de la familia y quien crea puede afinarlo («Badana ele» en vez de «Capellada»). Si
 * ya estaba editado a mano, no se pisa.
 */
watch(baseElegida, (nueva: any, anterior: any) => {
    const escrito = String(form.nombre_base ?? '').trim();
    const heredado = String(anterior?.nombre_base ?? '').trim();

    if (escrito === '' || escrito === heredado) {
        form.nombre_base = String(nueva?.nombre_base ?? '');
    }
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

/** Un material es una presentación: su color y su talla. */
type Presentacion = { color: string; talla: string };

/**
 * Cada talla con cada color, que es como los crea el servidor: «41, 42» con
 * «Negro» son dos hijos (41-Negro y 42-Negro), no tres materiales.
 */
const combinaciones = (tallas: string[], colores: string[]): Presentacion[] =>
    (colores.length ? colores : ['']).flatMap((color) =>
        (tallas.length ? tallas : ['']).map((talla) => ({ color, talla }))
    );

/** Sin distinguir mayúsculas, para comparar con lo que ya tiene la familia. */
const claveDe = (presentacion: Presentacion): string =>
    `${presentacion.color.toLowerCase()}|${presentacion.talla.toLowerCase()}`;

/** «El color Negro en la talla 41», como lo llama el servidor al rechazarlo. */
const nombreDe = ({ color, talla }: Presentacion): string => {
    if (color && talla) return `El color ${color} en la talla ${talla}`;

    return color ? `El color ${color}` : `La talla ${talla}`;
};

/** Los materiales que se van a crear, uno por presentación. */
const presentacionesPorCrear = computed<Presentacion[]>(() =>
    combinaciones(trozos(form.talla_tamano), trozos(form.color))
);

/**
 * «Maneja talla» no se digita: es consecuencia de escribir la talla, igual que
 * lo decide el servidor al crear los hijos de una base.
 */
const sincronizarManejaTalla = (): void => {
    form.maneja_talla = trozos(form.talla_tamano).length > 0;
};

watch(() => form.talla_tamano, sincronizarManejaTalla);

/**
 * El nombre con el que nace cada material: el nombre base más SU color. «Rojo, Azul»
 * son dos materiales y dos nombres («Badana ele Rojo», «Badana ele Azul»), nunca una
 * lista. Es la misma regla del servidor y la que muestra el listado.
 */
const nombreBaseEfectivo = computed(() =>
    String(form.nombre_base ?? '').trim() || String(baseElegida.value?.nombre_base ?? '').trim()
);

/**
 * «Badana ele Rojo 41»: el nombre base, el color y la talla de este material. Las
 * tallas que no distinguen (única, no aplica) no se escriben, y es la misma regla del
 * modelo al guardar.
 */
const SIN_TALLA_EN_NOMBRE = ['no aplica', 'unica', 'única'];

const nombreDelMaterial = (color: string, talla = ''): string => {
    const tallaVisible = SIN_TALLA_EN_NOMBRE.includes(talla.trim().toLowerCase()) ? '' : talla.trim();

    return `${nombreBaseEfectivo.value} ${color} ${tallaVisible}`.replace(/\s+/g, ' ').trim();
};

/** La vista previa del campo muestra el primero de la tanda. */
const nombreMaterialAutomatico = computed(() =>
    nombreDelMaterial(trozos(form.color)[0] ?? '', trozos(form.talla_tamano)[0] ?? '')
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

    return presentacionesPorCrear.value.map(() =>
        `${prefijo}-${String(++mayor).padStart(2, '0')}`);
});

const ayudaVariante = (campo: string): string => {
    if (campo === 'color') {
        return esHijo.value
            ? 'Se eligen de la lista de colores del material. Cada color crea su hijo con su nombre: «Badana ele Rojo» y «Badana ele Azul».'
            : 'Se eligen de la lista de colores del material; cada color sale como un material propio del mismo par de códigos.';
    }

    return esHijo.value
        ? 'Las tallas van todas a la vista y se marcan una por una. Cada talla con su color es un hijo; solo choca el par exacto que ya tiene otro.'
        : 'Las tallas van todas a la vista y se marcan una por una. Cada talla marcada sale como un material propio del mismo par de códigos.';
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
 * Lo que no deja crear el material: el par de color y talla que otro hijo de la
 * base ya tiene. El index no admite dos materiales de la misma base con el mismo
 * par, y el servidor verifica lo mismo al guardar. Un huérfano no tiene base arriba
 * ni familia con qué comparar: cada valor del formulario sale como su propio
 * material, con su código del par.
 */
const conflictosVariantes = computed<string[]>(() => {
    if (!esHijo.value) return [];

    const tomadas = new Map<string, string>();
    hijosDeLaBase.value.forEach((hijo: any) => {
        const codigo = String(hijo?.codigo_material ?? '');

        combinaciones(trozos(hijo?.talla_tamano), trozos(hijo?.color)).forEach((presentacion) =>
            tomadas.set(claveDe(presentacion), codigo)
        );
    });

    return presentacionesPorCrear.value
        .filter((presentacion) => tomadas.has(claveDe(presentacion)))
        .map((presentacion) => `${nombreDe(presentacion)} ya lo tiene el material ${tomadas.get(claveDe(presentacion))}.`);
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

    // Un hijo también se puede fabricar: es el artículo concreto de una talla. Su
    // receta, en cambio, se anota en la base.
    if (nuevo === 'hijo') {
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

/** El par (COM-CAP) que forma el código de un material sin base. */
const prefijoDelPar = computed(() => {
    const cat = normalizarFragmentoCodigo(form.codigo_categoria) || abreviar(form.categoria);
    const base = normalizarFragmentoCodigo(form.codigo_base) || abreviar(form.nombre_base);

    return cat && base ? `${cat}-${base}` : '';
});

// Número más alto usado por el par, contando base e hijos: COM-CAP-055 y
// COM-CAP-055-34 valen 55. Es el mismo criterio del servidor, que tampoco
// mira la forma del código para saber si el material es base.
const mayorNumeroDelPar = computed(() => {
    const prefijo = prefijoDelPar.value;
    if (!prefijo) return 0;

    const listaMateriales = [
        ...(Array.isArray(props.materiales) ? props.materiales : []),
        ...(Array.isArray(props.losSelect?.materiales) ? props.losSelect.materiales : []),
    ];

    return listaMateriales.reduce((max: number, m: any) => {
        const cod = (m?.codigo_material
            || (typeof m?.name === 'string' && m.name.includes('—') ? m.name.split('—')[0].trim() : '')
        || '').toUpperCase();
        if (!cod.startsWith(prefijo + '-')) return max;

        const numero = parseInt(cod.split('-')[2] ?? '', 10);

        return Number.isFinite(numero) && numero > max ? numero : max;
    }, 0);
});

/**
 * Los códigos que va a dar el servidor a cada material que no cuelga de una base:
 * el siguiente número libre del par, uno por presentación. Una base es siempre una
 * sola fila, así que también le sirve la previsión.
 */
const codigosDelPar = computed<string[]>(() => {
    const prefijo = prefijoDelPar.value;
    if (!prefijo || esHijo.value) return [];

    let mayor = mayorNumeroDelPar.value;

    return presentacionesPorCrear.value.map(() =>
        `${prefijo}-${String(++mayor).padStart(3, '0')}`);
});

/** Lo que se va a crear: un material por presentación, con su código previsto. */
const codigosPorCrear = computed<string[]>(() =>
    esHijo.value ? codigosHijos.value : codigosDelPar.value
);

/** El código y el nombre de cada material de la tanda, en el orden en que se crean. */
const materialesPorCrear = computed<Array<{ codigo: string; nombre: string }>>(() =>
    presentacionesPorCrear.value.map((presentacion, indice) => ({
        codigo: codigosPorCrear.value[indice] ?? '',
        nombre: nombreDelMaterial(presentacion.color, presentacion.talla),
    }))
);

const generarCodigoMaterial = () => {
    // Ninguno se numera a mano: el servidor reparte los códigos al crear la lista
    // (el de la base más un consecutivo para el hijo, el siguiente libre del par
    // para el huérfano). Aquí solo se muestra el primero de la tanda.
    form.codigo_material = codigosPorCrear.value[0] ?? '';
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
                            Registrando {{ props.title }}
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
                            <p v-if="esHijo && materialesPorCrear.length" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Se crearán {{ materialesPorCrear.length }} hijos de
                                {{ baseElegida?.codigo_material ?? 'la base' }}:
                                <span v-for="hijo in materialesPorCrear" :key="hijo.codigo || hijo.nombre"
                                    class="mt-1 mr-1 inline-block rounded bg-gray-100 dark:bg-gray-800 px-1.5 py-0.5 font-mono">
                                    {{ hijo.codigo }} · {{ hijo.nombre }}
                                </span>
                            </p>
                            <InputError class="mt-1" :message="form.errors.material_base_id" />
                        </div>

                        <!-- El par de color y talla tiene que quedar único en la familia -->
                        <div v-if="conflictosVariantes.length"
                            class="mb-5 flex items-start gap-2 rounded-lg border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-900/20 px-3 py-2">
                            <ExclamationTriangleIcon class="w-4 h-4 text-red-500 shrink-0 mt-0.5" />
                            <div>
                                <p v-for="conflicto in conflictosVariantes" :key="conflicto"
                                    class="text-xs text-red-700 dark:text-red-300">
                                    {{ conflicto }}
                                </p>
                                <p class="mt-0.5 text-xs text-red-600/80 dark:text-red-400/80">
                                    Un mismo color puede estar en otra talla y otra talla en otro color; lo que no se
                                    repite en la familia es el par completo.
                                </p>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">
                                    Identificación y códigos
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                                    <div v-if="!esHijo">
                                        <InputLabel for="codigo_categoria" :value="etiquetaCampo('codigo_categoria')" />
                                        <v-select v-if="!codigoEsOtro('codigo_categoria')" id="codigo_categoria"
                                            class="mt-1 block w-full"
                                            :options="opcionesCodigo('codigo_categoria')"
                                            label="etiqueta"
                                            :reduce="(opcion: any) => opcion.valor"
                                            :model-value="normalizarFragmentoCodigo(form.codigo_categoria) || null"
                                            :reset-on-options-change="false"
                                            placeholder="Elegir un código"
                                            @update:model-value="(opcion: any) => elegirCodigo('codigo_categoria', opcion)" />
                                        <div v-else class="mt-1 flex items-start gap-2">
                                            <TextInput id="codigo_categoria" type="text"
                                                class="block w-full uppercase tracking-widest"
                                                v-model="form.codigo_categoria" :maxlength="3"
                                                placeholder="TEX"
                                                @blur="form.codigo_categoria = normalizarFragmentoCodigo(form.codigo_categoria)"
                                                :error="form.errors.codigo_categoria" />
                                            <button type="button" @click="dejarDeEscribirCodigo('codigo_categoria')"
                                                class="shrink-0 rounded-md border border-gray-200 dark:border-gray-700 px-2.5 py-2 text-xs font-medium text-gray-600 dark:text-gray-300 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800">
                                                Elegir de la lista
                                            </button>
                                        </div>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se elige del diccionario y su categoría viene con él (COM — Componentes). Con «Otro» se escribe un código nuevo, de hasta 3 letras.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.codigo_categoria" />
                                    </div>

                                    <div v-if="!esHijo">
                                        <InputLabel for="categoria" :value="etiquetaCampo('categoria')" />
                                        <TextInput v-if="codigoEsOtro('codigo_categoria')"
                                            id="categoria" type="text" class="mt-1 block w-full"
                                            v-model="form.categoria" placeholder="Nombre de la categoría nueva"
                                            :error="form.errors.categoria" />
                                        <v-select v-else-if="props.losSelect?.categoria?.length"
                                            id="categoria"
                                            class="mt-1 block w-full"
                                            :options="props.losSelect.categoria"
                                            label="nombre"
                                            :reduce="(item: any) => item.nombre"
                                            v-model="form.categoria"
                                            placeholder="categoria" />
                                        <p v-else class="mt-1 text-xs text-red-500 dark:text-red-400">
                                            Falta configurar la subcategoria: categoria
                                        </p>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Están todas las categorías con materiales, más lo parametrizado. Al elegir el código de categoría su nombre viene solo, y al escribir «Otro» se escribe el nombre acá.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.categoria" />
                                    </div>

                                    <div v-if="!esHijo">
                                        <InputLabel for="codigo_base" :value="etiquetaCampo('codigo_base')" />
                                        <v-select v-if="!codigoEsOtro('codigo_base')" id="codigo_base"
                                            class="mt-1 block w-full"
                                            :options="opcionesCodigo('codigo_base')"
                                            label="etiqueta"
                                            :reduce="(opcion: any) => opcion.valor"
                                            :model-value="normalizarFragmentoCodigo(form.codigo_base) || null"
                                            :reset-on-options-change="false"
                                            placeholder="Elegir un código"
                                            @update:model-value="(opcion: any) => elegirCodigo('codigo_base', opcion)" />
                                        <div v-else class="mt-1 flex items-start gap-2">
                                            <TextInput id="codigo_base" type="text"
                                                class="block w-full uppercase tracking-widest"
                                                v-model="form.codigo_base" :maxlength="3"
                                                placeholder="LFI"
                                                @blur="form.codigo_base = normalizarFragmentoCodigo(form.codigo_base)"
                                                :error="form.errors.codigo_base" />
                                            <button type="button" @click="dejarDeEscribirCodigo('codigo_base')"
                                                class="shrink-0 rounded-md border border-gray-200 dark:border-gray-700 px-2.5 py-2 text-xs font-medium text-gray-600 dark:text-gray-300 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800">
                                                Elegir de la lista
                                            </button>
                                        </div>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se elige del diccionario y su nombre base viene con él (LFI — Lona Fidenza Lafayette). Con «Otro» se escribe un código nuevo, de hasta 3 letras, y al lado su nombre.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.codigo_base" />
                                    </div>

                                    <div>
                                        <InputLabel for="nombre_base" :value="etiquetaCampo('nombre_base')" />
                                        <TextInput id="nombre_base" type="text" class="mt-1 block w-full"
                                            v-model="form.nombre_base" placeholder="Badana ele"
                                            :error="form.errors.nombre_base" />
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se digita: cada material lleva este nombre más su color
                                            <span v-if="materialesPorCrear[0]?.nombre" class="font-medium text-gray-700 dark:text-gray-300">
                                                («{{ materialesPorCrear[0].nombre }}»)
                                            </span>. Al elegir una base ya viene escrito el de la familia; cámbialo si los hijos se llaman distinto.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.nombre_base" />
                                    </div>

                                    <div>
                                        <InputLabel for="codigo_material" :value="etiquetaCampo('codigo_material')" />
                                        <TextInput id="codigo_material"
                                            class="mt-1 block w-full bg-gray-50 dark:bg-gray-800/60 font-mono font-medium"
                                            :model-value="codigosPorCrear.join(', ')" disabled
                                            :placeholder="esHijo ? 'Se arma con el código de la base' : 'Se genera automáticamente'" />
                                        <p v-if="esHijo" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Cada talla con su color sale como un material propio de
                                            {{ baseElegida?.codigo_material ?? 'la base' }}. Si no eliges ninguno, se crea un solo hijo sin variante.
                                        </p>
                                        <p v-else-if="codigosPorCrear.length > 1" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se crearán {{ codigosPorCrear.length }} materiales sin base, uno por talla con su color:
                                            <span v-for="material in materialesPorCrear" :key="material.codigo"
                                                class="mt-1 mr-1 inline-block rounded bg-gray-100 dark:bg-gray-800 px-1.5 py-0.5 font-mono">
                                                {{ material.codigo }} · {{ material.nombre }}
                                            </span>
                                            La existencia del formulario queda en
                                            <span class="font-mono">{{ codigosPorCrear[0] }}</span> y los demás arrancan en cero; el precio se anota en todos.
                                        </p>
                                        <p v-else class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se forma con el código de la categoría y el código base, más el siguiente número libre de esa combinación (TEX-LFI-004). El código no dice qué rol tiene el material: eso lo define la selección de arriba. Ningún número puede ser 0.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.codigo_material" />
                                    </div>

                                    <div>
                                        <InputLabel for="nombre_material" value="Nombre del material" />
                                        <TextInput id="nombre_material"
                                            class="mt-1 block w-full bg-gray-50 dark:bg-gray-800/60"
                                            :model-value="nombreMaterialAutomatico" disabled
                                            placeholder="Se arma con el nombre base y el color" />
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Es el nombre base más el color de cada material, con los espacios de sobra quitados: «Badana ele» con Rojo y Azul da «Badana ele Rojo» y «Badana ele Azul». Acá se ve el primero; el servidor escribe el de cada fila al guardar.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.nombre_material" />
                                    </div>
                                </div>
                            </div>

                            <div class="border-t border-gray-100 dark:border-gray-800 pt-5">
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">
                                    Clasificación e inventario
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                                    <div v-if="!esHijo">
                                        <InputLabel for="unidad_inventario" :value="etiquetaCampo('unidad_inventario')" />
                                        <v-select v-if="props.losSelect?.unidad_inventario?.length"
                                            id="unidad_inventario"
                                            class="mt-1 block w-full"
                                            :options="props.losSelect.unidad_inventario"
                                            label="nombre"
                                            :reduce="(item: any) => item.nombre"
                                            v-model="form.unidad_inventario"
                                            placeholder="unidad_inventario" />
                                        <p v-else class="mt-1 text-xs text-red-500 dark:text-red-400">
                                            Falta configurar la subcategoria: unidad_inventario
                                        </p>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se carga desde parámetros (categoría: material).
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.unidad_inventario" />
                                    </div>

                                    <div v-if="!esBase">
                                        <InputLabel for="existencia_actual" :value="etiquetaCampo('existencia_actual')" />
                                        <TextInput id="existencia_actual" type="number" step="any" min="0"
                                            class="mt-1 block w-full"
                                            v-model="form.existencia_actual" required placeholder="0"
                                            :error="form.errors.existencia_actual" />
                                        <InputError class="mt-2" :message="form.errors.existencia_actual" />
                                    </div>

                                    <div v-if="!esBase">
                                        <InputLabel for="modelo_diseno_acabado" :value="etiquetaCampo('modelo_diseno_acabado')" />
                                        <v-select v-if="props.losSelect?.modelo_diseno_acabado?.length"
                                            id="modelo_diseno_acabado"
                                            class="mt-1 block w-full"
                                            :options="props.losSelect.modelo_diseno_acabado"
                                            label="nombre"
                                            :reduce="(item: any) => item.nombre"
                                            v-model="form.modelo_diseno_acabado"
                                            placeholder="modelo_diseno_acabado" />
                                        <p v-else class="mt-1 text-xs text-red-500 dark:text-red-400">
                                            Falta configurar la subcategoria: modelo_diseno_acabado
                                        </p>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Se carga desde parámetros (categoría: material).
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.modelo_diseno_acabado" />
                                    </div>

                                    <div v-if="!esBase">
                                        <InputLabel for="proveedor_habitual" :value="etiquetaCampo('proveedor_habitual')" />
                                        <v-select v-if="hayProveedores"
                                            id="proveedor_habitual"
                                            class="mt-1 block w-full"
                                            :options="props.losSelect?.proveedor_habitual || []"
                                            label="nombre"
                                            :reduce="(item: any) => item.id"
                                            v-model="form.proveedor_habitual"
                                            placeholder="proveedor_habitual" />
                                        <div v-else
                                            class="mt-1 flex items-start gap-2 rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 px-3 py-2">
                                            <ExclamationTriangleIcon class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                                            <p class="text-xs text-amber-700 dark:text-amber-300">
                                                No hay proveedores registrados. Registre al menos un proveedor antes de crear materiales.
                                            </p>
                                        </div>
                                        <InputError class="mt-2" :message="form.errors.proveedor_habitual" />
                                    </div>

                                    <div class="md:col-span-2">
                                        <InputLabel for="observaciones" :value="etiquetaCampo('observaciones')" />
                                        <TextInput id="observaciones" type="text" class="mt-1 block w-full"
                                            v-model="form.observaciones" placeholder="Observaciones"
                                            :error="form.errors.observaciones" />
                                        <InputError class="mt-2" :message="form.errors.observaciones" />
                                    </div>
                                </div>
                            </div>

                            <div v-if="!esBase" class="border-t border-gray-100 dark:border-gray-800 pt-5">
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">
                                    Variantes
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                                    <div>
                                        <InputLabel for="color" :value="etiquetaCampo('color')" />
                                        <SelectorColores id="color" v-model="form.color"
                                            :opciones="props.losSelect?.color ?? []" />
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            {{ ayudaVariante('color') }}
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.color" />
                                    </div>

                                    <div>
                                        <InputLabel for="talla_tamano" :value="etiquetaCampo('talla_tamano')" />
                                        <SelectorTallas id="talla_tamano" v-model="form.talla_tamano"
                                            :opciones="props.losSelect?.talla_tamano ?? []" />
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            {{ ayudaVariante('talla_tamano') }}
                                        </p>
                                        <p v-if="form.talla_tamano"
                                            class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            «Maneja talla» queda en
                                            <span :class="form.maneja_talla
                                                ? 'font-medium text-emerald-600 dark:text-emerald-400'
                                                : 'text-gray-400 dark:text-gray-500'">{{ form.maneja_talla ? 'sí' : 'no' }}</span>
                                            : se activa solo al marcar una talla y no se puede tocar.
                                        </p>
                                        <InputError class="mt-2" :message="form.errors.talla_tamano" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Atributos del material (una sola columna, toggles grandes) -->
                    <div v-if="camposBooleanos.length">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Atributos del material
                        </h3>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3 pl-6">
                            Activa los atributos que aplican a este material.
                        </p>
                        <div class="space-y-2 max-w-2xl">
                            <div v-for="atributosform in camposBooleanos" :key="atributosform.idd"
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

                    <!-- Ficha técnica del material procesado -->
                    <div v-if="esMaterialProcesado && !esHijo">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Ficha técnica
                        </h3>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3 pl-6">
                            Define los materiales y consumos necesarios para fabricar una unidad de este material procesado.
                            <template v-if="!esBase && codigosPorCrear.length > 1">
                                La misma receta cubre a los {{ codigosPorCrear.length }} materiales: del formulario sale una
                                sola ficha con varios objetivos.
                            </template>
                        </p>
                        <EditorMateriales v-model="form.materiales" :opciones="props.losSelect" :errors="form.errors" />
                        <InputError class="mt-2" :message="form.errors.materiales" />
                        <InputError class="mt-2" :message="form.errors.materiales_procesados" />
                    </div>

                    <!-- Un hijo procesado no lleva receta propia: gasta la de su base -->
                    <div v-if="esMaterialProcesado && esHijo">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Ficha técnica
                        </h3>
                        <div
                            class="rounded-xl border px-4 py-3 max-w-2xl"
                            :class="baseElegida?.tiene_ficha
                                ? 'border-indigo-200 dark:border-indigo-800 bg-indigo-50/60 dark:bg-indigo-900/20'
                                : 'border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20'">
                            <p class="text-sm font-medium text-gray-800 dark:text-gray-200">
                                La receta de este hijo es la de su base
                                <span class="font-mono">{{ baseElegida?.codigo_material ?? '' }}</span>
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                Marcarlo como procesado alcanza para que una OP lo produzca y le suba la existencia en su
                                talla. Los materiales y consumos se anotan una sola vez en la familia.
                            </p>
                            <p v-if="!baseElegida?.tiene_ficha" class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                                {{ baseElegida ? `La base ${baseElegida.codigo_material} todavía no tiene ficha: anótela allí antes de registrar la OP.` : 'Elige la base para saber dónde va su receta.' }}
                            </p>
                        </div>
                        <InputError class="mt-2" :message="form.errors.material_procesado" />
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
                                : (codigosPorCrear.length > 1
                                    ? 'Obligatorio. Es el precio de última compra de cada uno de los materiales que se creen.'
                                    : 'Este campo es obligatorio. Registre el precio de la última compra del material.') }}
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
                            Una base no se compra: su precio lo anota su familia
                        </p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            Comprar a cualquiera de sus hijos escribe el mismo precio en la base y en todos los
                            hermanos. Si la base todavía no tiene hijos, queda sin precio hasta la primera compra.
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
