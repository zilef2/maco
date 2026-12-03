<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import type { FilaConsumo } from '@/composables/materialesConcretosOp';
import { ExclamationTriangleIcon } from '@heroicons/vue/24/solid';
import { computed, ref, type PropType } from 'vue';

/**
 * Aviso de los materiales que la OP va a gastar y no tienen precio: la orden se
 * costearía en cero. Muestra un renglón por material y, cuando son más de
 * `maxVisibles`, los deja ver completos en un modal en vez de alargar el párrafo.
 */
const props = defineProps({
    filas: { type: Array as PropType<FilaConsumo[]>, default: () => [] },
    maxVisibles: { type: Number, default: 4 },
});

const verTodos = ref(false);

const sinPrecio = computed(() => props.filas.filter((fila) => fila.necesita > 0 && fila.precio_unitario <= 0));

const visibles = computed(() => sinPrecio.value.slice(0, props.maxVisibles));

const ocultos = computed(() => Math.max(sinPrecio.value.length - props.maxVisibles, 0));

const cantidad = (valor: number): string => {
    const numero = Number(valor) || 0;
    return Number.isInteger(numero) ? numero.toLocaleString() : numero.toLocaleString(undefined, { maximumFractionDigits: 2 });
};
</script>

<template>
    <div v-if="sinPrecio.length" class="rounded-md border border-rose-300 bg-rose-50 p-3 dark:border-rose-800/60 dark:bg-rose-950/30">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="flex items-center gap-1.5 text-xs font-semibold text-rose-800 dark:text-rose-300">
                    <ExclamationTriangleIcon class="h-4 w-4 shrink-0" />
                    Sin precio registrado
                    <span
                        class="rounded-full bg-rose-200/70 px-1.5 py-0.5 text-[11px] font-semibold text-rose-800 tabular-nums dark:bg-rose-900/60 dark:text-rose-200"
                    >
                        {{ sinPrecio.length }}
                    </span>
                </p>
                <p class="mt-0.5 text-xs text-rose-700 dark:text-rose-300/90">
                    La orden se costearía en cero, así que hay que registrar el precio del material antes de guardarla.
                </p>
            </div>
            <button
                v-if="ocultos"
                type="button"
                class="shrink-0 rounded-md border border-rose-300 bg-white/70 px-2 py-1 text-xs font-semibold text-rose-700 transition hover:bg-white focus:ring-2 focus:ring-rose-400 focus:outline-none dark:border-rose-700 dark:bg-rose-900/40 dark:text-rose-200 dark:hover:bg-rose-900/70"
                @click="verTodos = true"
            >
                Ver todos ({{ sinPrecio.length }})
            </button>
        </div>

        <ul class="mt-2 divide-y divide-rose-200 dark:divide-rose-900/60">
            <li
                v-for="fila in visibles"
                :key="fila.material_id"
                class="flex items-center justify-between gap-3 py-1 text-xs text-rose-800 dark:text-rose-200"
            >
                <span class="min-w-0 truncate font-medium" :title="fila.nombre">{{ fila.nombre }}</span>
                <span class="flex shrink-0 items-center gap-2 tabular-nums">
                    <span class="text-rose-700/90 dark:text-rose-300/80"> {{ cantidad(fila.necesita) }} {{ fila.unidad || 'u' }} </span>
                    <span class="rounded border border-rose-300 px-1 py-0.5 text-[10px] font-semibold uppercase dark:border-rose-700">
                        sin precio
                    </span>
                </span>
            </li>
        </ul>

        <p v-if="ocultos" class="mt-1.5 text-[11px] text-rose-700/90 dark:text-rose-300/80">
            y {{ ocultos }} material{{ ocultos === 1 ? '' : 'es' }} más sin precio.
        </p>

        <Modal :show="verTodos" @close="verTodos = false" :maxWidth="'lg'" closeable>
            <div class="p-6">
                <div class="flex items-start justify-between gap-3 border-b pb-3 dark:border-gray-700">
                    <div class="min-w-0">
                        <h3 class="text-base font-medium text-gray-900 dark:text-gray-100">Materiales sin precio</h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Son {{ sinPrecio.length }} y la orden se costearía en cero. Registra el precio de cada uno antes de guardarla.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 text-lg leading-none font-bold text-gray-400 transition hover:text-gray-600 dark:hover:text-gray-200"
                        title="Cerrar"
                        aria-label="Cerrar"
                        @click="verTodos = false"
                    >
                        ✕
                    </button>
                </div>

                <div class="mt-3 max-h-[60vh] overflow-y-auto">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-white dark:bg-gray-800">
                            <tr class="text-left text-xs text-gray-500 uppercase dark:text-gray-400">
                                <th class="py-1 pr-2 font-semibold">#</th>
                                <th class="py-1 pr-2 font-semibold">Material</th>
                                <th class="py-1 pr-2 text-right font-semibold">Necesita</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(fila, indice) in sinPrecio"
                                :key="fila.material_id"
                                class="border-t border-gray-100 text-gray-700 dark:border-gray-700/60 dark:text-gray-300"
                            >
                                <td class="py-1.5 pr-2 text-xs text-gray-400 tabular-nums dark:text-gray-500">{{ indice + 1 }}</td>
                                <td class="py-1.5 pr-2">{{ fila.nombre }}</td>
                                <td class="py-1.5 pr-2 text-right tabular-nums">{{ cantidad(fila.necesita) }} {{ fila.unidad || 'u' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex justify-end border-t pt-3 dark:border-gray-700">
                    <button
                        type="button"
                        class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                        @click="verTodos = false"
                    >
                        Cerrar
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
