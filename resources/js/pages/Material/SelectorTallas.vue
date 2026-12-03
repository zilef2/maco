<script setup lang="ts">
import TextInput from '@/components/TextInput.vue';
import InputLabel from '@/components/InputLabel.vue';
import { dividirLista } from '@/lib/utils';
import { computed, ref, watch } from 'vue';

/**
 * Las tallas se tocan, no se despliegan: todas van a la vista para ver de una vez
 * cuántos materiales se van a crear y cuál falta. La lista sale de parámetros
 * (categoría: material, subcategoría: talla_tamano) más lo que ya usa un material,
 * y un valor escrito antes —una medida de cordón, por ejemplo— se queda visible como
 * ficha para que se pueda quitar sin tener que reescribirlo.
 *
 * Dos formas de decirlas, según el tipo de talla:
 *  - Alfabética (XS, S, M, Única…): fichas, y se pueden marcar varias.
 *  - Numérica (la horma 30 a 41): un rango «desde–hasta», que se traduce a una talla
 *    por número —el número manda en la OP, así que cada talla es su material—.
 *
 * «No aplica» es la única talla que no se acompaña: si se marca, deja de tener sentido
 * marcar cualquier otra.
 */
const props = withDefaults(defineProps<{
    opciones?: any[];
    modelValue?: string;
    multiple?: boolean;
    placeholder?: string;
}>(), {
    opciones: () => [],
    modelValue: '',
    multiple: true,
    placeholder: 'S, M, L',
});

const emit = defineEmits<{ (event: 'update:modelValue', valor: string): void }>();

type Modo = 'alfa' | 'numerica';

/** Para no armar mil materiales por un rango escrito de travesura. */
const MAXIMO_DEL_RANGO = 60;

const esNumero = (texto: string): boolean => /^\d+(?:[.,]\d+)?$/.test(texto.trim());

const numero = (texto: string): number => Number(texto.trim().replace(',', '.'));

/** «30-41», «30 - 41» o «30–41» → [30, 41]. */
const leerRango = (texto: string): [number, number] | null => {
    const partes = /^\s*(\d+(?:[.,]\d+)?)\s*[-–]\s*(\d+(?:[.,]\d+)?)\s*$/.exec(texto ?? '');

    return partes ? [numero(partes[1]), numero(partes[2])] : null;
};

/** Sin un solo valor se resalta lo primero que trajo el material, no la lista vieja entera. */
const elegidas = computed<string[]>(() => (props.multiple
    ? dividirLista(props.modelValue)
    : dividirLista(props.modelValue).slice(0, 1)));

const misma = (una: string, otra: string): boolean =>
    una.toLowerCase() === otra.toLowerCase();

const estaElegida = (talla: string): boolean => elegidas.value.some((valor) => misma(talla, valor));

const esExclusiva = (talla: string): boolean => talla.trim().toLowerCase() === 'no aplica';

/** Con «No aplica» marcada, las demás fichas se bloquean. */
const hayExclusiva = computed(() => elegidas.value.some(esExclusiva));

const bloqueada = (talla: string): boolean => hayExclusiva.value && !estaElegida(talla);

const nombresParametrizados = computed<string[]>(() => props.opciones
    .map((opcion: any) => String(opcion?.nombre ?? '').trim())
    .filter((nombre: string) => nombre !== ''));

/** Las letras van en fichas; los números se escriben como rango, así que no se repiten acá. */
const nombres = computed<string[]>(() => {
    const alfabeticas = nombresParametrizados.value.filter((nombre) => !esNumero(nombre));

    return [
        ...alfabeticas,
        // Lo elegido que no está en la lista sigue siendo una talla del material.
        ...elegidas.value.filter((talla) => !esNumero(talla)
            && !alfabeticas.some((nombre) => misma(nombre, talla))),
    ];
});

/** El rango numérico que tienen las fichas de la horma (33 a 41, por lo general). */
const limiteParametrizado = computed<[number, number] | null>(() => {
    const numeros = nombresParametrizados.value.filter(esNumero).map(numero).sort((a, b) => a - b);

    return numeros.length ? [numeros[0], numeros[numeros.length - 1]] : null;
});

const desde = ref('');
const hasta = ref('');

/** Numérico cuando lo que hay es un rango o puro número; alfabética en caso contrario. */
const inferirModo = (): Modo => {
    const valores = dividirLista(props.modelValue);
    if (!valores.length) return 'alfa';

    return valores.some((valor) => leerRango(valor) !== null || esNumero(valor)) ? 'numerica' : 'alfa';
};

const modo = ref<Modo>(inferirModo());

const cambiarModo = (nuevo: Modo) => {
    modo.value = nuevo;

    if (nuevo === 'numerica') {
        const rango = leerRango(props.modelValue);
        const numeros = dividirLista(props.modelValue).filter(esNumero).map(numero).sort((a, b) => a - b);
        const [menor, mayor] = rango ?? (numeros.length ? [numeros[0], numeros[numeros.length - 1]] : []);

        desde.value = menor === undefined ? '' : String(menor);
        hasta.value = mayor === undefined ? '' : String(mayor);
    }
};

/** Al cambiar de material (o al limpiar el formulario) el rango vuelve a leer sus números. */
watch(() => props.modelValue, (nuevo: string) => {
    if (modo.value !== 'numerica') return;

    // Un valor sin números no borra lo que se está escribiendo: solo llega cuando el
    // rango se emite, y ahí los números coinciden con lo que ya está en las cajas.
    if (nuevo === '') {
        desde.value = '';
        hasta.value = '';

        return;
    }

    if (leerRango(nuevo) || dividirLista(nuevo).some(esNumero)) cambiarModo('numerica');
});

const rangoInvalido = computed(() => {
    if (desde.value === '' || (props.multiple && hasta.value === '')) return true;
    if (!esNumero(desde.value)) return true;
    if (props.multiple && !esNumero(hasta.value)) return true;

    return props.multiple && numero(hasta.value) < numero(desde.value);
});

/** Cada número entre los dos extremos, en orden. Con un solo valor, esa es la talla. */
const tallasDelRango = computed<number[]>(() => {
    if (rangoInvalido.value) return [];

    const inicial = numero(desde.value);
    const ultima = props.multiple ? numero(hasta.value) : inicial;

    if (!Number.isInteger(inicial) || !Number.isInteger(ultima)) return [inicial];

    return Array.from({ length: Math.min(ultima - inicial + 1, MAXIMO_DEL_RANGO) }, (_, indice) => inicial + indice);
});

/** Se emite al salir de la caja: mientras se escribe, un número a medias no borra la talla. */
const emitirRango = () => {
    if (desde.value === '' && hasta.value === '') {
        emit('update:modelValue', '');

        return;
    }

    if (!rangoInvalido.value) emit('update:modelValue', tallasDelRango.value.join(', '));
};

/** La talla rebota al tocarse: avisa que entró sin tener que leer la ficha. */
const rebotada = ref('');
const golpe = ref(0);

const saltar = (talla: string) => {
    rebotada.value = talla;
    ++golpe.value;
};

const claseRebote = (talla: string): string => (rebotada.value === talla
    ? (golpe.value % 2 ? 'ficha-rebote-a' : 'ficha-rebote-b')
    : '');

const toggle = (talla: string) => {
    saltar(talla);

    // «No aplica» entra sola: al marcarla se baja lo demás y las fichas se bloquean.
    if (esExclusiva(talla)) {
        emit('update:modelValue', estaElegida(talla) ? '' : talla);

        return;
    }

    if (bloqueada(talla)) return;

    if (!props.multiple) {
        emit('update:modelValue', estaElegida(talla) ? '' : talla);

        return;
    }

    emit('update:modelValue', (estaElegida(talla)
        ? elegidas.value.filter((valor) => !misma(talla, valor))
        : [...elegidas.value, talla]
    ).join(', '));
};
</script>

<template>
    <TextInput v-if="!opciones.length" class="mt-1 block w-full" :model-value="modelValue" :placeholder="placeholder"
        @update:model-value="emit('update:modelValue', String($event ?? ''))" />

    <div v-else class="mt-1 space-y-2">
        <!-- El filtro: la talla se escribe con letras o con números, nunca con las dos cosas -->
        <div class="inline-flex rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 p-0.5">
            <button v-for="opcion in ([['alfa', 'Alfabética'], ['numerica', 'Numérica']] as [Modo, string][])"
                :key="opcion[0]" type="button" :aria-pressed="modo === opcion[0]"
                @click="cambiarModo(opcion[0])"
                class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                :class="modo === opcion[0]
                    ? 'bg-white dark:bg-gray-800 text-indigo-700 dark:text-indigo-300 shadow'
                    : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'">
                {{ opcion[1] }}
            </button>
        </div>

        <!-- Alfabética: una ficha por talla, todas a la vista -->
        <div v-if="modo === 'alfa'" class="flex flex-wrap gap-1.5">
            <button v-for="talla in nombres" :key="talla" type="button"
                :aria-pressed="estaElegida(talla)" :disabled="bloqueada(talla)"
                @click="toggle(talla)"
                class="rounded-lg border px-3 py-1.5 text-sm font-medium transition-colors"
                :class="[
                    claseRebote(talla),
                    bloqueada(talla) ? 'cursor-not-allowed opacity-40' : '',
                    estaElegida(talla)
                        ? 'border-indigo-600 bg-indigo-600 text-white shadow'
                        : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800',
                ]">
                {{ talla }}
            </button>
        </div>

        <!-- Numérica: del primer número al último, una talla por número -->
        <div v-else class="flex flex-wrap items-end gap-3">
            <div>
                <InputLabel for="talla-desde" value="Desde" />
                <input id="talla-desde" v-model="desde" type="number" min="0" step="1" :disabled="hayExclusiva"
                    class="mt-1 block w-24 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 focus:border-indigo-500 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-40"
                    placeholder="30" @change="emitirRango" />
            </div>
            <template v-if="multiple">
                <span class="pb-2.5 text-gray-400 dark:text-gray-500">–</span>
                <div>
                    <InputLabel for="talla-hasta" value="Hasta" />
                    <input id="talla-hasta" v-model="hasta" type="number" min="0" step="1" :disabled="hayExclusiva"
                        class="mt-1 block w-24 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 focus:border-indigo-500 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-40"
                        placeholder="41" @change="emitirRango" />
                </div>
            </template>
            <button type="button" :aria-pressed="estaElegida('No aplica')"
                class="rounded-lg border px-3 py-2 text-xs font-medium transition-colors"
                :class="[claseRebote('No aplica'),
                    estaElegida('No aplica')
                        ? 'border-indigo-600 bg-indigo-600 text-white shadow'
                        : 'border-gray-200 dark:border-gray-700 bg-white text-gray-500 hover:bg-gray-100 dark:bg-gray-900/40 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-800']"
                @click="toggle('No aplica')">
                No aplica
            </button>
        </div>

        <p v-if="hayExclusiva" class="text-xs text-gray-500 dark:text-gray-400">
            «No aplica» es la única talla: si quieres tallas —con letras o con números—, quítala.
        </p>

        <p v-else-if="modo === 'numerica'" class="text-xs"
            :class="rangoInvalido ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400'">
            <template v-if="rangoInvalido">
                Escribe los dos números, de menor a mayor (ej. 30 a 41).
            </template>
            <template v-else>
                {{ tallasDelRango.length }} {{ tallasDelRango.length === 1 ? 'talla' : 'tallas' }}:
                <span class="font-mono">{{ tallasDelRango.join(', ') }}</span>
                <template v-if="limiteParametrizado && (tallasDelRango[0] < limiteParametrizado[0] || tallasDelRango[tallasDelRango.length - 1] > limiteParametrizado[1])">
                    — fuera de la horma parametrizada ({{ limiteParametrizado[0] }} a {{ limiteParametrizado[1] }}).
                </template>
            </template>
        </p>
    </div>
</template>

<style scoped>
/* Dos clases iguales que se alternan: cambiar de nombre reinicia la animación. */
@keyframes ficha-rebote {
    0% { transform: scale(1); }
    35% { transform: scale(1.18); }
    65% { transform: scale(0.94); }
    100% { transform: scale(1); }
}

.ficha-rebote-a,
.ficha-rebote-b {
    animation: ficha-rebote 260ms ease-out;
}
</style>
