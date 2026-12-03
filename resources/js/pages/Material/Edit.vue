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
import { formatdinero } from '@/global.ts';
import { ClipboardDocumentListIcon, ExclamationTriangleIcon, SwatchIcon } from '@heroicons/vue/24/solid';
import { useForm } from '@inertiajs/vue3';
import { dividirLista as trozos, normalizarFragmentoCodigo } from '@/lib/utils';
import { computed, reactive, watch, watchEffect } from 'vue';
import '@vuepic/vue-datepicker/dist/main.css'
import vSelect from "vue-select";
import "vue-select/dist/vue-select.css";

// --------------------------- ** -------------------------

const props = defineProps({
    show: Boolean,
    title: String,
    Materiala: Object,
    titulos: Object, //parametros de la clase principal
    losSelect: Object,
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
    // Cada valor escrito acá crea un material hermano del que se está editando.
    nuevas_tallas: '',
    nuevos_colores: '',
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

/** Las tres formas que puede tener un material; la elegida decide los campos. */
const ROLES: Array<{ value: RolMaterial; label: string; descripcion: string }> = [
    {
        value: 'base',
        label: 'Material base',
        descripcion: 'Representa a toda la familia. No lleva color, talla ni existencia propios: la ficha técnica se anota aquí y su precio es el de la familia.',
    },
    {
        value: 'hijo',
        label: 'Hijo de una base',
        descripcion: 'Un material concreto de una base (TEL-ALG-001-05). Hereda el par y la unidad de su base; reasignarla le da un código nuevo.',
    },
    {
        value: 'huerfano',
        label: 'Huérfano',
        descripcion: 'No tiene base arriba: la ficha lo cita directo y se consume tal cual. Lleva un solo valor de talla y uno de color.',
    },
];

// Una base no tiene datos propios de variante ni de existencia: se ocultan y no se
// envían, para no pisar lo que ya tiene guardado. Su precio lo anota la familia.
const camposOmitidosPorBase = [
    'existencia_actual',
    'modelo_diseno_acabado',
    'color',
    'talla_tamano',
    'variante_atributo_sugerido',
    'proveedor_habitual',
];

/**
 * Lo que el hijo toma de su base y por eso no se edita en su ficha. El nombre base no
 * está acá: él formó el nombre de este material, así que se puede corregir.
 */
const camposDeLaBase = ['categoria', 'codigo_categoria', 'codigo_base', 'unidad_inventario'];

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

const esMaterialProcesado = computed(() => Number(form.material_procesado) === 1);

/** Solo los materiales marcados como base pueden adoptar hijos. */
const basesDisponibles = computed<any[]>(() =>
    ((props.losSelect?.materiales ?? []) as any[]).filter((m: any) => Boolean(m?.generico)),
);

const baseElegida = computed<any>(() => {
    const id = Number(form.material_base_id);

    return basesDisponibles.value.find((b: any) => Number(b.id) === id) ?? null;
});

/** La base que tiene arriba el material que se edita (base_id viene de losSelect). */
const baseActual = computed<number | null>(() => {
    const fila = ((props.losSelect?.materiales ?? []) as any[]).find(
        (m: any) => Number(m.id) === Number(props.Materiala?.id),
    );

    return Number(fila?.base_id ?? 0) || null;
});

/** Los hijos de la base elegida, incluido el material que se está editando. */
const hermanos = computed<any[]>(() => {
    const codigo = String(baseElegida.value?.codigo_material ?? '').toUpperCase();
    if (!codigo) return [];

    return ((props.losSelect?.materiales ?? []) as any[])
        .filter((m: any) => {
            const propio = String(m?.codigo_material ?? '').toUpperCase();

            return propio !== codigo && propio.startsWith(codigo + '-');
        })
        .sort((a: any, b: any) => String(a.codigo_material).localeCompare(String(b.codigo_material)));
});

const descripcionRol = computed(() =>
    ROLES.find((rol) => rol.value === form.rol)?.descripcion ?? '',
);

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

/**
 * «Maneja talla» no se digita: es consecuencia de marcar la talla, igual que
 * lo decide el servidor al crear los hijos de una base.
 */
const sincronizarManejaTalla = (): void => {
    form.maneja_talla = trozos(form.talla_tamano).length > 0;
};

watch(() => form.talla_tamano, sincronizarManejaTalla);

/**
 * Las tallas que no distinguen a un material no entran en su nombre: «Badana ele
 * Rojo Única» es lo mismo que «Badana ele Rojo».
 */
const SIN_TALLA_EN_NOMBRE = ['no aplica', 'unica', 'única'];

/** Un material es una presentación: su color y su talla. */
type Presentacion = { color: string; talla: string };

/** Cada talla con cada color, en el orden en que el servidor los crea. */
const combinaciones = (tallas: string[], colores: string[]): Presentacion[] =>
    (colores.length ? colores : ['']).flatMap((color) =>
        (tallas.length ? tallas : ['']).map((talla) => ({ color, talla }))
    );

/** Comparar sin distinguir mayúsculas, como hace el servidor. */
const claveDe = (presentacion: Presentacion): string =>
    `${presentacion.color.toLowerCase()}|${presentacion.talla.toLowerCase()}`;

const nombreDe = ({ color, talla }: Presentacion): string => {
    if (color && talla) return `El color ${color} en la talla ${talla}`;

    return color ? `El color ${color}` : `La talla ${talla}`;
};

/** El par del material abierto (un solo valor por campo, ya validado abajo). */
const presentacionPropia = computed<Presentacion>(() => ({
    color: trozos(form.color)[0] ?? '',
    talla: trozos(form.talla_tamano)[0] ?? '',
}));

/**
 * El nombre automático de una presentación: nombre base, su color y su talla —la
 * misma regla del modelo y la que muestra el listado—. Es la sugerencia del campo
 * «Nombre del material», que arranca con el nombre guardado; el modelo recalcula el
 * nombre solo mientras sea el automático, así que un nombre comercial escrito a mano
 * no se pierde por editar otro campo.
 */
const nombreDePresentacion = (presentacion: Presentacion): string => {
    const talla = SIN_TALLA_EN_NOMBRE.includes(presentacion.talla.toLowerCase()) ? '' : presentacion.talla;

    return `${form.nombre_base ?? ''} ${presentacion.color} ${talla}`.replace(/\s+/g, ' ').trim();
};

const nombreMaterialAutomatico = computed(() => nombreDePresentacion(presentacionPropia.value));

/**
 * Lo que crea «Agregar variantes»: cada talla nueva sale con el color del material
 * y cada color nuevo con su talla, igual que en el servidor.
 */
const presentacionesNuevas = computed<Presentacion[]>(() => [
    ...trozos(form.nuevas_tallas).map((talla) => ({ color: presentacionPropia.value.color, talla })),
    ...trozos(form.nuevos_colores).map((color) => ({ color, talla: presentacionPropia.value.talla })),
]);

/**
 * Los pares que ya gastan los demás hijos de la base. Si el material abierto o los
 * valores nuevos repiten uno, el listado queda con dos materiales iguales.
 *
 * @returns clave «color|talla» → código del hermano que la tiene
 */
const variantasTomadas = computed<Map<string, string>>(() => {
    const tomadas = new Map<string, string>();

    hermanos.value
        .filter((hijo: any) => Number(hijo?.id) !== Number(props.Materiala?.id))
        .forEach((hijo: any) => {
            const codigo = String(hijo?.codigo_material ?? '');

            combinaciones(trozos(hijo?.talla_tamano), trozos(hijo?.color)).forEach((presentacion) =>
                tomadas.set(claveDe(presentacion), codigo)
            );
        });

    return tomadas;
});

/** «COM-COR-002-41 (Negro·41)»: ver qué par está ocupado antes de escribir otro. */
const presentacionDelHermano = (hijo: any): string => {
    const pares = combinaciones(trozos(hijo?.talla_tamano), trozos(hijo?.color))
        .filter((presentacion) => presentacion.color !== '' || presentacion.talla !== '')
        .map((presentacion) => [presentacion.color, presentacion.talla].filter(Boolean).join('·'))
        .join(' / ');

    return `${hijo?.codigo_material ?? ''}${pares ? ` (${pares})` : ''}`;
};

/** Lo que el servidor rechazaría al guardar, avisado antes de enviar. */
const conflictosVariantes = computed<string[]>(() => {
    if (esBase.value) return [];

    const conflictos: string[] = [];

    // La ficha lleva un solo valor de cada uno, sea hijo o huérfano: para otra
    // presentación existe «Agregar variantes», que crea su propio material.
    (['talla_tamano', 'color'] as const).forEach((campo) => {
        if (trozos(form[campo]).length > 1) {
            conflictos.push(`Un material lleva un solo valor en ${campo === 'color' ? 'Color' : 'Talla / tamaño'}.`);
        }
    });

    const anotadas = new Map<string, string>();
    const registrar = (presentacion: Presentacion, origen: string) => {
        const clave = claveDe(presentacion);
        if (clave === '|') return;

        const dueña = variantasTomadas.value.get(clave);

        if (dueña) {
            conflictos.push(`${nombreDe(presentacion)} ya lo tiene el material ${dueña}.`);
        } else if (anotadas.has(clave)) {
            conflictos.push(`${nombreDe(presentacion)} se repite: ya lo trae ${anotadas.get(clave)}.`);
        }

        anotadas.set(clave, origen);
    };

    if (esHijo.value) registrar(presentacionPropia.value, 'este material');

    presentacionesNuevas.value.forEach((presentacion) => registrar(presentacion, 'Agregar variantes'));

    return conflictos;
});

const mayorConsecutivo = (prefijo: string): number => {
    const codigos = [
        ...((props.losSelect?.materiales ?? []) as any[]).map((m: any) => m?.codigo_material),
        props.Materiala?.codigo_material,
    ];

    return codigos.reduce((max: number, codigo: any) => {
        const texto = String(codigo ?? '').toUpperCase();
        if (!texto.startsWith(prefijo + '-')) return max;

        const numero = Number(texto.split('-').pop());

        return Number.isFinite(numero) && numero > max ? numero : max;
    }, 0);
};

/** Número más alto del par: COM-CAP-055 y COM-CAP-055-34 valen 55. */
const mayorNumeroDelPar = (prefijo: string): number => {
    const codigos = [
        ...((props.losSelect?.materiales ?? []) as any[]).map((m: any) => m?.codigo_material),
        props.Materiala?.codigo_material,
    ];

    return codigos.reduce((max: number, codigo: any) => {
        const texto = String(codigo ?? '').toUpperCase();
        if (!texto.startsWith(prefijo + '-')) return max;

        const numero = Number(texto.split('-')[2] ?? '');

        return Number.isFinite(numero) && numero > max ? numero : max;
    }, 0);
};

/**
 * El prefijo que usan los materiales nuevos: el código de la base cuando el que
 * se edita es un hijo, o el par (2 primeros tramos) cuando está huérfano.
 */
const prefijoDeLosNuevos = computed(() => {
    if (esHijo.value) return String(baseElegida.value?.codigo_material ?? '').toUpperCase();

    const codigo = String(props.Materiala?.codigo_material ?? '').toUpperCase();

    return codigo.split('-').slice(0, 2).join('-');
});

/**
 * Los códigos que van a tener los materiales nuevos, en el orden en que se crean, con
 * el nombre que sale para cada uno: el servidor los deja vacíos y el modelo arma el
 * automático, así que un color por material —nunca la lista entera.
 */
const nombresNuevos = computed<{ codigo: string; nombre: string }[]>(() => {
    const prefijo = prefijoDeLosNuevos.value;
    if (esBase.value || !prefijo || !presentacionesNuevas.value.length) return [];

    const nombres = presentacionesNuevas.value.map((presentacion) =>
        nombreDePresentacion(presentacion));

    if (esHijo.value) {
        let mayor = mayorConsecutivo(prefijo);

        // Si el material todavía no cuelga de esa base, el servidor le da primero
        // un código nuevo a él y los hermanos siguen desde ahí.
        const propio = String(props.Materiala?.codigo_material ?? '').toUpperCase();
        if (!propio.startsWith(prefijo + '-')) ++mayor;

        return nombres.map((nombre) =>
            ({ codigo: `${prefijo}-${String(++mayor).padStart(2, '0')}`, nombre }));
    }

    let mayor = mayorNumeroDelPar(prefijo);

    return nombres.map((nombre) =>
        ({ codigo: `${prefijo}-${String(++mayor).padStart(3, '0')}`, nombre }));
});

/**
 * En la edición la ficha es un solo par: las listas son para «Agregar variantes»,
 * que crea un material por cada talla o color nuevo con el par del material abierto.
 */
const ayudaVariante = (campo: string): string => {
    const etiqueta = campo === 'color' ? 'color' : 'talla';

    return `Un solo valor, sin comas. Para otra ${etiqueta} usa «Agregar variantes» más abajo: crea un material con su par.`;
};

const fichaBloqueada = computed(() => Boolean(props.Materiala?.ficha_bloqueada));
const fichaBloqueoDetalle = computed(() => props.Materiala?.ficha_bloqueo_detalle ?? '');

// Histórico de precios del material (tabla material_prices): cada compra o
// cambio de precio anota una fila. De ahí salen el «último precio» (la primera)
// y el «precio promedio» (la media de todas) que usan los costos. El listado manda
// `price_history` (fecha y precio); `prices` es la relación completa, para cuando
// la ficha llega cargada por otro camino.
const historialPrecios = computed<any[]>(() =>
    [...((props.Materiala?.price_history ?? props.Materiala?.prices ?? []) as any[])].sort(
        (a, b) =>
            String(b.fecha ?? '').localeCompare(String(a.fecha ?? '')) ||
            Number(b.id ?? 0) - Number(a.id ?? 0),
    ),
);

const precioPromedio = computed<number>(() => {
    const filas = historialPrecios.value;
    if (!filas.length) return 0;
    const suma = filas.reduce((total, fila) => total + (Number(fila.precio) || 0), 0);
    return Math.round((suma / filas.length) * 100) / 100;
});

const fechaCorta = (valor: any): string => String(valor ?? '').slice(0, 10);

const camposBloqueados = ['codigo_material', 'existencia_actual'];
const esCampoBloqueado = (campo: string) => camposBloqueados.includes(campo) && campo !== 'estado';

// Campos que la edición nunca envía: el precio y la fecha de última compra solo
// los define el formulario «Registrar compra». A una base se le suman los datos
// de variante y de existencia que no le aplican; a un hijo, los que hereda de su
// base y las líneas de su ficha, porque la receta se anota en la base. El hijo sí
// envía su marca de procesado: es lo que lo vuelve producible en una OP.
const camposFueraDeEnvio = computed(() => Array.from(new Set([
    ...camposBloqueados,
    'last_purchase_price',
    'last_purchase_date',
    ...(esBase.value ? camposOmitidosPorBase : []),
    ...(esHijo.value ? [...camposDeLaBase, 'materiales'] : []),
])));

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

/**
 * Cambiar el rol a mano reordena el formulario: una base pierde los datos que no
 * le aplican y un hijo toma los que hereda. Se hace acá y no en un watch del rol,
 * para que abrir el formulario con los datos de la fila no borre lo que la fila ya
 * tiene guardado.
 */
const elegirRol = (nuevo: RolMaterial) => {
    form.rol = nuevo;
    form.generico = nuevo === 'base';

    if (nuevo === 'base') {
        camposOmitidosPorBase.forEach((campo) => {
            form[campo] = campo === 'existencia_actual' ? 0 : '';
        });
        form.maneja_color = false;
        sincronizarManejaTalla();
        form.maneja_otra_variante = false;
    }

    if (nuevo === 'hijo') {
        sincronizarManejaTalla();

        if (!form.material_base_id) {
            form.material_base_id = baseActual.value ?? basesDisponibles.value[0]?.id ?? null;
        }
    }
};

watchEffect(() => {
    if (props.show) {
        form.errors = {}
        props.titulos.forEach(names => {
            const valor = props.Materiala[names['order']];
            form[names['order']] = names['type'] === 'boolean'
                ? Number(valor) === 1 || valor === true
                : valor;
        });
        // El rol de la fila: base si está marcada, hijo si su código cuelga de una
        // base, huérfano si no tiene nada arriba.
        form.rol = form.generico ? 'base' : (baseActual.value ? 'hijo' : 'huerfano');
        // Se lee del prop y no de form: leer form.talla_tamano acá ataría este
        // efecto a cada tecla y recargaría el formulario mientras se escribe.
        form.maneja_talla = trozos(props.Materiala?.talla_tamano).length > 0;
        form.material_base_id = baseActual.value;
        form.nuevas_tallas = '';
        form.nuevos_colores = '';
        // Al abrir la ficha se vuelve al diccionario, aunque la vez anterior se
        // haya escrito un código a mano.
        Object.keys(codigoUi).forEach((campo) => {
            codigoUi[campo].escribiendo = false;
        });
        // El nombre guardado en la fila, con los espacios de sobra que trajeron las
        // subidas viejas quitados. No se reemplaza por el automático: muchos materiales
        // del Excel tienen su nombre comercial y editar otro campo no lo debe borrar.
        form.nombre_material = String(props.Materiala?.nombre_material ?? '').replace(/\s+/g, ' ').trim();
        // Se normaliza desde el prop, no desde form: leer form.estado aquí convertiría
        // el efecto en dependiente de sí mismo y desharía el toggle al pulsarlo.
        form.estado = estadoActivo(props.Materiala?.estado) ? 'Activo' : 'Inactivo';
        
        // Cargar precio de última compra
        if (props.Materiala && props.Materiala.last_purchase_price) {
            form.last_purchase_price = props.Materiala.last_purchase_price;
            form.last_purchase_date = props.Materiala.last_purchase_date || new Date().toISOString().split('T')[0];
        } else {
            form.last_purchase_price = '';
            form.last_purchase_date = new Date().toISOString().split('T')[0];
        }

        form.materiales = (props.Materiala?.ficha_materiales ?? []).map((fila: any) => ({
            material_componente_id: fila.material_componente_id,
            consumo_estandar: fila.consumo_estandar,
            unidad_medida: fila.unidad_medida ?? '',
            costo_asociado_teorico: fila.costo_asociado_teorico ?? '',
        }));
    }
})

const update = () => {
    if (conflictosVariantes.value.length) {
        return;
    }

    const respaldo: Record<string, any> = {};
    camposFueraDeEnvio.value.forEach(campo => {
        respaldo[campo] = form[campo];
        delete form[campo];
    });

    form.put(route('Material.update', props.Materiala?.id), {
        preserveScroll: true,
        onSuccess: () => {
            emit("close")
            form.reset()
        },
        onError: () => null,
        onFinish: () => {
            camposFueraDeEnvio.value.forEach(campo => {
                form[campo] = respaldo[campo];
            });
        },
    })
}
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="emit('close')" :maxWidth="'xl6'">
            <form class="p-0" @submit.prevent="update">
                <!-- Encabezado: el estado va acá para que se cambie sin bajar -->
                <div class="flex items-start justify-between gap-4 px-6 pt-6 pb-4 border-b border-gray-200 dark:border-gray-700 bg-gradient-to-r from-indigo-50 via-white to-violet-50 dark:from-gray-800 dark:via-gray-800 dark:to-gray-800 rounded-t-lg">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white">
                                <ClipboardDocumentListIcon class="w-5 h-5" />
                            </span>
                            {{ lang().t('app.label.edit') }} {{ props.title }}
                        </h2>
                        <p class="mt-1.5 text-sm text-gray-500 dark:text-gray-400 pl-10">
                            Modifica los datos del material. La existencia no es editable y el rol decide qué se puede cambiar.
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

                        <!-- El rol decide qué campos se editan después -->
                        <div class="mb-5">
                            <span class="block text-sm font-medium text-gray-800 dark:text-gray-200">
                                ¿Qué es este material?
                            </span>
                            <div class="mt-1.5 inline-flex w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 p-1">
                                <button v-for="rol in ROLES" :key="rol.value" type="button"
                                    :aria-pressed="form.rol === rol.value"
                                    @click="elegirRol(rol.value)"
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
                                    Todavía no hay materiales base. Crea primero la base para poder asignarle hijos.
                                </p>
                            </div>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Si eliges otra base, el material recibe un código nuevo de esa familia
                                <span v-if="baseElegida" class="font-mono">{{ baseElegida.codigo_material }}-XX</span>.
                                Las OPs lo siguen apuntando a él, no a su código.
                            </p>
                            <p v-if="hermanos.length" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Hijos de {{ baseElegida?.codigo_material }} con su par (color · talla):
                                <span class="font-mono">{{ hermanos.map(presentacionDelHermano).join(', ') }}</span>
                            </p>
                            <InputError class="mt-1" :message="form.errors.material_base_id" />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                            <template v-for="(atributosform, indice) in camposVisibles" :key="indice">

                                <!-- código material: lo arma el servidor con el par categoría/base -->
                                <div v-if="atributosform.idd === 'codigo_material'">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />
                                    <TextInput :id="atributosform.idd" class="mt-1 block w-full bg-gray-100 dark:bg-gray-800/60 cursor-not-allowed opacity-70"
                                        v-model="form[atributosform.idd]" disabled />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        <template v-if="esHijo">
                                            Es el código de la familia: el prefijo de su base más un consecutivo. Si le
                                            cambias la base, el servidor le da el siguiente código libre de esa familia.
                                        </template>
                                        <template v-else-if="esBase">
                                            Una base se queda con el código del par (TEX-LFI-004) sin consecutivo: de ahí
                                            cuelgan los códigos de sus hijos.
                                        </template>
                                        <template v-else>
                                            Se formó con el código de la categoría y el código base (TEX-LFI-004). La forma
                                            del código no define el rol: eso lo decide la selección de arriba. Si lo
                                            cambias a hijo, pasa al código de la familia de la base que elijas.
                                        </template>
                                    </p>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- nombre material: el guardado, editable; automático si se deja vacío -->
                                <div v-else-if="atributosform.idd === 'nombre_material'">
                                    <InputLabel for="nombre_material" value="Nombre del material" />
                                    <TextInput id="nombre_material" type="text" class="mt-1 block w-full"
                                        v-model="form.nombre_material"
                                        :placeholder="nombreMaterialAutomatico"
                                        :error="form.errors.nombre_material" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Es el nombre base más el color y la talla
                                        (<span class="font-medium">{{ nombreMaterialAutomatico || '—' }}</span>). Se
                                        recalcula solo mientras sea el automático: un nombre propio —el comercial que
                                        Trajo el Excel— se queda escrito.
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
                                            Determina el prefijo del código y su nombre base viene con él
                                            (LFI — Lona Fidenza Lafayette). Con «Otro» se escribe un código
                                            nuevo, de hasta 3 letras.
                                        </template>
                                        <template v-else>
                                            Determina el prefijo del código y su categoría viene con él
                                            (COM — Componentes). Con «Otro» se escribe un código nuevo, de
                                            hasta 3 letras.
                                        </template>
                                    </p>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- proveedor habitual: FK hacia Proveedor -->
                                <div v-else-if="atributosform.idd === 'proveedor_habitual'">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />
                                    <v-select :id="atributosform.idd"
                                        class="mt-1 block w-full"
                                        :options="props.losSelect?.proveedor_habitual || []"
                                        label="nombre"
                                        :reduce="(item: any) => item.id"
                                        v-model="form[atributosform.idd]"
                                        :placeholder="atributosform.label"
                                        :disabled="esCampoBloqueado(atributosform.idd)" />
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <div v-else-if="atributosform.type === 'foreign'" id="SelectVue">
                                    <label name="labelSelectVue"> {{ lang().t('app.label')[atributosform.label] || atributosform.label }} </label>
                                    <v-select :options="props.losSelect[0]" v-model="form[atributosform.idd]"
                                        :reduce="element => element.value" label="name"
                                        :disabled="esCampoBloqueado(atributosform.idd)"></v-select>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- tiempo -->
                                <div v-else-if="atributosform.type === 'time'" id="SelectVue">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label]" />
                                    <TextInput :id="atributosform.idd" :type="atributosform.type" class="mt-1 block w-full"
                                        v-model="form[atributosform.idd]" required :placeholder="atributosform.label"
                                        :error="form.errors[atributosform.idd]" step="3600"
                                        :disabled="esCampoBloqueado(atributosform.idd)" />
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- variantes: el material abierto es un solo par color · talla -->
                                <div v-else-if="['color', 'talla_tamano'].includes(atributosform.idd)">
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label] || atributosform.label" />
                                    <SelectorColores v-if="atributosform.idd === 'color'"
                                        v-model="form[atributosform.idd]"
                                        :opciones="((props.losSelect?.color ?? []) as any[])" :multiple="false"
                                        placeholder="Rojo" />
                                    <SelectorTallas v-else v-model="form[atributosform.idd]"
                                        :opciones="((props.losSelect?.talla_tamano ?? []) as any[])" :multiple="false"
                                        placeholder="S" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ ayudaVariante(atributosform.idd) }}
                                    </p>
                                    <p v-if="atributosform.idd === 'talla_tamano'" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        «Maneja talla» queda en
                                        <span :class="form.maneja_talla
                                            ? 'font-medium text-emerald-600 dark:text-emerald-400'
                                            : 'text-gray-400 dark:text-gray-500'">{{ form.maneja_talla ? 'sí' : 'no' }}</span>
                                        : se activa sola al marcar la talla y no se puede tocar.
                                    </p>
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>

                                <!-- normal -->
                                <div v-else>
                                    <InputLabel :for="atributosform.label"
                                        :value="lang().t('app.label')[atributosform.label]" />
                                    <TextInput :id="atributosform.idd" :type="atributosform.type" class="mt-1 block w-full"
                                        v-model="form[atributosform.idd]" :required="!['observaciones', 'modelo_diseno_acabado', 'color', 'talla_tamano', 'variante_atributo_sugerido'].includes(atributosform.idd)" :placeholder="atributosform.label"
                                        :error="form.errors[atributosform.idd]"
                                        :disabled="esCampoBloqueado(atributosform.idd)"
                                        :class="esCampoBloqueado(atributosform.idd) ? 'bg-gray-100 dark:bg-gray-800/60 cursor-not-allowed opacity-70' : ''" />
                                    <InputError class="mt-2" :message="form.errors[atributosform.idd]" />
                                </div>
                            </template>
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

                    <!-- Ficha técnica del material procesado (el hijo hereda la de su base) -->
                    <div v-if="esMaterialProcesado && !esHijo">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Ficha de Producto
                        </h3>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3 pl-6">
                            Materiales y consumos necesarios para fabricar una unidad de este material procesado.
                        </p>
                        <div v-if="fichaBloqueada"
                            class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200">
                            La ficha no se puede modificar porque el material está en la OP {{ fichaBloqueoDetalle }}.
                        </div>
                        <EditorMateriales v-model="form.materiales" :opciones="props.losSelect"
                            :errors="form.errors" :disabled="fichaBloqueada" />
                        <InputError class="mt-2" :message="form.errors.materiales" />
                        <InputError class="mt-2" :message="form.errors.materiales_procesados" />
                    </div>

                    <!-- Un hijo procesado no lleva receta propia: gasta la de su base -->
                    <div v-if="esMaterialProcesado && esHijo">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Ficha de Producto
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
                                La base
                                {{ baseElegida?.codigo_material ?? 'del material' }} todavía no tiene ficha: anótela allí
                                antes de registrar la OP.
                            </p>
                        </div>
                        <InputError class="mt-2" :message="form.errors.material_procesado" />
                    </div>

                    <!-- Tallas y colores nuevos: cada uno crea un material hermano -->
                    <div v-if="!esBase">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-1">
                            <SwatchIcon class="w-4 h-4 text-gray-400 dark:text-gray-500" />
                            Agregar variantes
                        </h3>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3 pl-6">
                            Cada talla que marques crea un material con el color de este, y cada color nuevo con su
                            talla; las tallas se tocan en las fichas, el color se elige de la lista.
                            {{ esHijo
                                ? 'Salen como hijos de ' + (baseElegida?.codigo_material ?? 'la base') + '.'
                                : 'Salen como materiales del mismo par, sin base arriba.' }}
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                            <div>
                                <InputLabel for="nuevas_tallas" value="Tallas nuevas" />
                                <SelectorTallas id="nuevas_tallas" v-model="form.nuevas_tallas"
                                    :opciones="((props.losSelect?.talla_tamano ?? []) as any[])" placeholder="XL, XXL" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Hoy: {{ form.talla_tamano || 'sin talla' }}
                                </p>
                            </div>
                            <div>
                                <InputLabel for="nuevos_colores" value="Colores nuevos" />
                                <SelectorColores v-model="form.nuevos_colores"
                                    :opciones="((props.losSelect?.color ?? []) as any[])" placeholder="Verde, Negro" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Hoy: {{ form.color || 'sin color' }}
                                </p>
                            </div>
                        </div>
                        <p v-if="nombresNuevos.length" class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Se crearán {{ nombresNuevos.length }}
                            {{ nombresNuevos.length === 1 ? 'material' : 'materiales' }}:
                            <span v-for="nuevo in nombresNuevos" :key="nuevo.codigo"
                                class="mr-2 inline-flex items-center gap-1 rounded-md border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 px-1.5 py-0.5 font-mono text-[11px]">
                                {{ nuevo.codigo }} · {{ nuevo.nombre }}
                            </span>
                        </p>
                        <InputError class="mt-2" :message="form.errors.nuevas_tallas" />
                        <InputError class="mt-2" :message="form.errors.nuevos_colores" />
                    </div>

                    <!-- La variante tiene que quedar única dentro de la familia -->
                    <div v-if="conflictosVariantes.length"
                        class="flex items-start gap-2 rounded-lg border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-900/20 px-3 py-2">
                        <ExclamationTriangleIcon class="w-4 h-4 text-red-500 shrink-0 mt-0.5" />
                        <div>
                            <p v-for="conflicto in conflictosVariantes" :key="conflicto"
                                class="text-xs text-red-700 dark:text-red-300">
                                {{ conflicto }}
                            </p>
                            <p class="mt-0.5 text-xs text-red-600/80 dark:text-red-400/80">
                                Un mismo color puede estar en otra talla; lo que vive en un solo material de la familia
                                es el par color · talla.
                            </p>
                        </div>
                    </div>

                    <!-- Precio de última compra -->
                    <div>
                        <template v-if="!esBase">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1.5 mb-4">
                            <span class="inline-flex h-4 w-4 items-center justify-center rounded bg-indigo-600 text-white text-[10px]">
                                $
                            </span>
                            Precio de última compra
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4 pl-6">
                            Solo se puede modificar desde el formulario «Registrar compra». Es el precio de la familia:
                            comprarle a cualquier hijo anota el mismo número en la base y en sus hermanos.
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
                            <div>
                                <InputLabel for="last_purchase_price" value="Precio" />
                                <TextInput id="last_purchase_price"
                                    type="number"
                                    class="mt-1 block w-full bg-gray-100 dark:bg-gray-800/60 cursor-not-allowed opacity-70"
                                    v-model="form.last_purchase_price"
                                    placeholder="0.00"
                                    :error="form.errors.last_purchase_price"
                                    step="0.01"
                                    min="0"
                                    disabled />
                                <InputError class="mt-2" :message="form.errors.last_purchase_price" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Se actualiza al registrar una compra a este material o a uno de sus hermanos
                                </p>
                            </div>
                            <div>
                                <InputLabel for="last_purchase_date" value="Fecha" />
                                <TextInput id="last_purchase_date"
                                    type="date"
                                    class="mt-1 block w-full bg-gray-100 dark:bg-gray-800/60 cursor-not-allowed opacity-70"
                                    v-model="form.last_purchase_date"
                                    :error="form.errors.last_purchase_date"
                                    disabled />
                                <InputError class="mt-2" :message="form.errors.last_purchase_date" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    La define cada registro de compra
                                </p>
                            </div>
                        </div>
                        </template>
                        <div v-else
                            class="rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50/60 dark:bg-indigo-900/20 px-4 py-3 mb-4">
                            <p class="text-sm font-medium text-gray-800 dark:text-gray-200">
                                Una base no se compra: su precio lo anota su familia
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                Registrar una compra a cualquier hijo escribe el mismo precio aquí y en todos sus
                                hermanos, así que la base queda siempre con el precio vigente de la familia.
                            </p>
                        </div>

                        <!-- Histórico de precios (material_prices) -->
                        <div class="mt-5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                    Histórico de precios
                                    <span class="ml-1 font-medium normal-case tracking-normal text-gray-400 dark:text-gray-500">
                                        {{ historialPrecios.length }}
                                        {{ historialPrecios.length === 1 ? 'registro' : 'registros' }}
                                    </span>
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Promedio:
                                    <span class="font-semibold tabular-nums text-gray-700 dark:text-gray-200">
                                        {{ formatdinero(precioPromedio) }}
                                    </span>
                                </p>
                            </div>
                            <div
                                class="mt-2 max-h-44 overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                <table class="w-full text-xs">
                                    <thead
                                        class="sticky top-0 bg-gray-50 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                        <tr>
                                            <th class="px-3 py-1.5 text-left font-medium">Fecha</th>
                                            <th class="px-3 py-1.5 text-right font-medium">Precio</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                        <tr v-for="(fila, indice) in historialPrecios" :key="fila.id ?? indice">
                                            <td
                                                class="px-3 py-1.5 tabular-nums text-gray-600 dark:text-gray-300">
                                                {{ fechaCorta(fila.fecha) }}
                                            </td>
                                            <td
                                                class="px-3 py-1.5 text-right font-semibold tabular-nums text-gray-800 dark:text-gray-100">
                                                {{ formatdinero(fila.precio) }}
                                                <span v-if="indice === 0"
                                                    class="ml-1 rounded-full bg-sky-100 px-1.5 py-0.5 text-[10px] font-medium text-sky-800 dark:bg-sky-900/40 dark:text-sky-200">
                                                    último
                                                </span>
                                            </td>
                                        </tr>
                                        <tr v-if="!historialPrecios.length">
                                            <td colspan="2"
                                                class="px-3 py-3 text-center text-gray-400 dark:text-gray-500">
                                                Este material todavía no tiene precios registrados.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                La primera fila es el «último precio» y la media de todas es el «precio promedio»: el
                                parámetro «Costos de materiales en las OPs» decide cuál de los dos se usa.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Pie -->
                <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-3 bg-gray-50 dark:bg-gray-800/50 rounded-b-lg">
                    <SecondaryButton :disabled="form.processing" @click="emit('close')"> {{ lang().t('app.button.close')
                        }}
                    </SecondaryButton>
                    <PrimaryButton class="ml-3" :class="{ 'opacity-25': form.processing || conflictosVariantes.length }"
                        :disabled="form.processing || conflictosVariantes.length">
                        {{ lang().t('app.button.save') }} {{ form.processing ? '...' : '' }}
                    </PrimaryButton>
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
