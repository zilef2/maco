<script setup lang="ts">
import { formatDate, zilef_nuber_format } from '@/global.ts';
import { use } from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import VChart from 'vue-echarts';
import { computed } from 'vue';

use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    /** La serie cronológica de `material_prices`: filas { fecha, precio }. */
    precios: {
        type: Array as () => any[],
        default: () => [],
    },
});

const dinero = (valor: any): string => '$' + zilef_nuber_format(valor, 0, false);

// Una fecha «YYYY-MM-DD» se leería como UTC y en Colombia saldría el día anterior.
const fechaCorta = (valor: any): string => {
    const texto = String(valor ?? '').slice(0, 10);
    return /^\d{4}-\d{2}-\d{2}$/.test(texto)
        ? formatDate(new Date(`${texto}T12:00:00`))
        : formatDate(texto);
};

const serie = computed(() =>
    (props.precios ?? [])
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
    <!-- Orientativa: una franja chiquita y el tooltip dice el día -->
    <div v-if="serie.length"
        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50/70 px-3 py-2 dark:border-gray-700 dark:bg-gray-800/40">
        <div class="min-w-0">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-gray-500 dark:text-gray-400">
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
</template>
