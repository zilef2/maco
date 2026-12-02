<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import { formatDate, zilef_nuber_format } from '@/global.ts';
import { use } from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import VChart from 'vue-echarts';
import axios from 'axios';
import { computed, reactive, watch } from 'vue';

use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    show: Boolean,
    material: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);

const state = reactive({
    loading: false,
    movimientos: [] as any[],
    precios: [] as Array<{ fecha: string; precio: number }>,
    error: '',
});

const cargarMovimientos = async () => {
    if (!props.material?.id) return;

    state.loading = true;
    state.error = '';
    try {
        const response = await axios.get(route('Material.movimientos', props.material.id));
        const res = response.data?.movimientos;
        state.movimientos = Array.isArray(res) ? res : (res?.data ?? []);
        state.precios = Array.isArray(response.data?.precios) ? response.data.precios : [];
    } catch {
        state.error = 'No fue posible cargar el historial.';
    } finally {
        state.loading = false;
    }
};

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen && props.material) {
            cargarMovimientos();
        } else {
            state.movimientos = [];
            state.precios = [];
        }
    }
);

const dinero = (valor: any): string => '$' + zilef_nuber_format(valor, 0, false);

// Una fecha «YYYY-MM-DD» se leería como UTC y en Colombia saldría el día anterior.
const fechaCorta = (valor: any): string => {
    const texto = String(valor ?? '').slice(0, 10);
    return /^\d{4}-\d{2}-\d{2}$/.test(texto)
        ? formatDate(new Date(`${texto}T12:00:00`))
        : formatDate(texto);
};

const serie = computed(() =>
    (state.precios ?? [])
        .map((precio) => ({
            fecha: String(precio?.fecha ?? '').slice(0, 10),
            precio: Number(precio?.precio),
        }))
        .filter((punto) => punto.fecha !== '' && Number.isFinite(punto.precio)),
);

const variacionTotal = computed<number | null>(() => {
    if (serie.value.length < 2) return null;
    const primero = serie.value[0].precio;
    if (!primero) return null;
    const ultimo = serie.value[serie.value.length - 1].precio;
    return ((ultimo - primero) / primero) * 100;
});

/**
 * El costo no vive en el movimiento: el servidor lo resuelve contra el histórico de
 * precios y lo manda como `costo` (nulo si el movimiento es más viejo que el primer
 * precio registrado). La tabla va del más nuevo al más viejo, así que el cambio se
 * compara con la fila de abajo; en la última fila de la página no hay con qué.
 */
const filas = computed(() =>
    state.movimientos.map((mov, indice) => {
        const costo = mov?.costo === null || mov?.costo === undefined ? null : Number(mov.costo);
        const vieja = state.movimientos[indice + 1];
        const anterior =
            vieja?.costo === null || vieja?.costo === undefined ? null : Number(vieja.costo);
        const variacion =
            costo !== null && anterior !== null && anterior > 0 && costo !== anterior
                ? ((costo - anterior) / anterior) * 100
                : null;

        return { mov, costo, anterior, variacion };
    }),
);

const opcionGrafica = computed(() => ({
    animation: false,
    grid: { left: 2, right: 2, top: 4, bottom: 4 },
    xAxis: {
        type: 'category',
        show: false,
        boundaryGap: false,
        data: serie.value.map((punto) => punto.fecha),
    },
    yAxis: { type: 'value', show: false, scale: true },
    tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'line', lineStyle: { color: '#94a3b8', width: 1 } },
        formatter: (params: any) => {
            const punto = Array.isArray(params) ? params[0] : params;
            if (!punto) return '';
            return `${fechaCorta(punto.axisValue)}<br/><b>${dinero(punto.data)}</b>`;
        },
    },
    series: [
        {
            type: 'line',
            data: serie.value.map((punto) => punto.precio),
            smooth: true,
            symbol: 'none',
            lineStyle: { width: 1.6, color: '#0ea5e9' },
            areaStyle: { color: '#0ea5e9', opacity: 0.12 },
        },
    ],
}));
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="emit('close')" :maxWidth="'xl3'">
            <div class="p-6">
                <div class="flex justify-between items-start border-b border-gray-200 dark:border-gray-700 pb-3 mb-4">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                            Historial de Existencias
                        </h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            {{ props.material?.nombre_base }} (Código: {{ props.material?.codigo_material || '-' }})
                        </p>
                    </div>
                    <div class="text-right">
                        <span class="text-xs text-gray-500 dark:text-gray-400">Existencia actual</span>
                        <p class="text-base font-bold text-gray-900 dark:text-gray-100">
                            {{ props.material?.existencia_actual ?? 0 }} {{ props.material?.unidad_inventario || '' }}
                        </p>
                    </div>
                </div>

                <!-- La gráfica es orientativa: una franja chiquita y el tooltip dice el día -->
                <div v-if="!state.loading && !state.error && serie.length"
                    class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50/70 px-3 py-2 dark:border-gray-700 dark:bg-gray-800/40">
                    <div class="min-w-0">
                        <p
                            class="text-[10px] font-semibold uppercase tracking-[0.08em] text-gray-500 dark:text-gray-400">
                            Costo del material en el tiempo
                        </p>
                        <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-gray-600 dark:text-gray-300">
                            <span class="tabular-nums">{{ dinero(serie[0].precio) }}</span>
                            <span class="text-gray-400 dark:text-gray-500">{{ fechaCorta(serie[0].fecha) }}</span>
                            <template v-if="serie.length > 1">
                                <span class="text-gray-400 dark:text-gray-500">→</span>
                                <span class="font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                    {{ dinero(serie[serie.length - 1].precio) }}
                                </span>
                                <span class="text-gray-400 dark:text-gray-500">
                                    {{ fechaCorta(serie[serie.length - 1].fecha) }}
                                </span>
                                <span v-if="variacionTotal !== null" class="font-semibold tabular-nums"
                                    :class="variacionTotal > 0
                                        ? 'text-red-600 dark:text-red-400'
                                        : 'text-green-600 dark:text-green-400'">
                                    {{ variacionTotal > 0 ? '▲' : '▼' }}
                                    {{ zilef_nuber_format(Math.abs(variacionTotal), 1) }}%
                                </span>
                            </template>
                            <span v-else class="text-gray-400 dark:text-gray-500">· un solo precio registrado</span>
                        </p>
                    </div>
                    <VChart v-if="serie.length > 1" :option="opcionGrafica" autoresize class="h-14 w-60 shrink-0" />
                </div>

                <div v-if="state.loading" class="py-12 text-center text-gray-500 dark:text-gray-400">
                    <svg class="animate-spin h-8 w-8 mx-auto text-primary mb-3" xmlns="http://www.w3.org/2000/svg"
                        fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                        </circle>
                        <path class="opacity-75" fill="currentColor"
                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                        </path>
                    </svg>
                    Cargando histórico de movimientos...
                </div>

                <div v-else-if="state.error"
                    class="p-4 bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 rounded-lg text-sm">
                    {{ state.error }}
                </div>

                <div v-else-if="state.movimientos.length === 0"
                    class="py-8 text-center text-gray-500 dark:text-gray-400 text-sm">
                    No se registran movimientos históricos para este material.
                </div>

                <div v-else class="overflow-x-auto max-h-96 scrollbar-table">
                    <table class="w-full text-sm text-left">
                        <thead
                            class="text-xs uppercase bg-gray-50 dark:bg-gray-700/50 text-gray-600 dark:text-gray-300 border-b dark:border-gray-700 sticky top-0">
                            <tr>
                                <th class="px-3 py-2.5">Fecha</th>
                                <th class="px-3 py-2.5">Tipo</th>
                                <th class="px-3 py-2.5 text-center">Cambio</th>
                                <th class="px-3 py-2.5 text-center">Existencia</th>
                                <th class="px-3 py-2.5 text-center">Costo</th>
                                <th class="px-3 py-2.5">Motivo</th>
                                <th class="px-3 py-2.5">Usuario</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="fila in filas" :key="fila.mov.id"
                                class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                <td class="px-3 py-2.5 whitespace-nowrap text-xs text-gray-600 dark:text-gray-400">
                                    {{ formatDate(fila.mov.created_at, 'conLaHora') }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 text-xs font-semibold rounded-full capitalize" :class="{
                                        'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300': fila.mov.tipo_movimiento === 'entrada' || (Number(fila.mov.existencia_nueva) > Number(fila.mov.existencia_anterior) && fila.mov.tipo_movimiento !== 'salida'),
                                        'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300': fila.mov.tipo_movimiento === 'salida' || (Number(fila.mov.existencia_nueva) < Number(fila.mov.existencia_anterior) && fila.mov.tipo_movimiento !== 'entrada'),
                                        'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300': fila.mov.tipo_movimiento === 'inicial',
                                        'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300': fila.mov.tipo_movimiento === 'ajuste',
                                    }">
                                        {{ fila.mov.tipo_movimiento }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-center font-medium">
                                    <span v-if="Number(fila.mov.existencia_nueva) > Number(fila.mov.existencia_anterior)"
                                        class="text-green-600 dark:text-green-400 font-semibold">
                                        +{{ Number(fila.mov.cantidad) }} (Aumentó)
                                    </span>
                                    <span
                                        v-else-if="Number(fila.mov.existencia_nueva) < Number(fila.mov.existencia_anterior)"
                                        class="text-red-600 dark:text-red-400 font-semibold">
                                        -{{ Number(fila.mov.cantidad) }} (Disminuyó)
                                    </span>
                                    <span v-else class="text-gray-500 dark:text-gray-400">
                                        {{ Number(fila.mov.cantidad) }}
                                    </span>
                                </td>
                                <td
                                    class="px-3 py-2.5 whitespace-nowrap text-center text-xs text-gray-600 dark:text-gray-300">
                                    <span class="text-gray-400 dark:text-gray-500">{{ Number(fila.mov.existencia_anterior)
                                        }}</span>
                                    <span class="mx-1 font-bold">→</span>
                                    <span class="font-semibold text-gray-900 dark:text-gray-100">{{
                                        Number(fila.mov.existencia_nueva) }}</span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-center">
                                    <div class="flex flex-col items-center gap-0.5">
                                        <span v-if="fila.costo !== null"
                                            class="font-medium tabular-nums text-gray-900 dark:text-gray-100"
                                            :title="fila.mov.costo_desde
                                                ? 'Precio vigente desde ' + fechaCorta(fila.mov.costo_desde)
                                                : ''">
                                            {{ dinero(fila.costo) }}
                                        </span>
                                        <span v-else class="text-xs text-gray-400 dark:text-gray-500"
                                            title="Ese día el material aún no tenía precio registrado">—</span>
                                        <span v-if="fila.variacion !== null"
                                            class="text-[10px] font-semibold tabular-nums"
                                            :class="fila.variacion > 0
                                                ? 'text-red-600 dark:text-red-400'
                                                : 'text-green-600 dark:text-green-400'"
                                            :title="`En el movimiento anterior: ${dinero(fila.anterior)}`">
                                            {{ fila.variacion > 0 ? '▲' : '▼' }}
                                            {{ zilef_nuber_format(Math.abs(fila.variacion), 1) }}%
                                        </span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-xs text-gray-700 dark:text-gray-300 max-w-xs truncate"
                                    :title="fila.mov.motivo || ''">
                                    {{ fila.mov.motivo || '-' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                                    {{ fila.mov.user?.name || '-' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end mt-6 pt-3 border-t border-gray-200 dark:border-gray-700">
                    <SecondaryButton @click="emit('close')">
                        Cerrar
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
