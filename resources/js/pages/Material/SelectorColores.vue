<script setup lang="ts">
import TextInput from '@/components/TextInput.vue';
import { dividirLista } from '@/lib/utils';
import { computed } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';

/**
 * El color se elige de la lista de parámetros (categoría: material, subcategoría:
 * color), no se escribe: «Rojo» y «roja» serían dos colores distintos al comparar el
 * par color · talla de la familia.
 *
 * El formulario guarda los colores como texto («Rojo, Azul»), que es la forma en la
 * que el servidor los cruza con las tallas, así que la lista se parte acá y se
 * vuelve a unir al emitir.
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
    placeholder: 'Negro, Blanco',
});

const emit = defineEmits<{ (event: 'update:modelValue', valor: string): void }>();

const colores = computed(() => dividirLista(props.modelValue));

/** Lo que ve el selector: la lista entera o el primero, según se pueda repetir. */
const seleccion = computed(() => (props.multiple ? colores.value : (colores.value[0] ?? null)));

/** Un color ya elegido vuelve a tocarse en el desplegable y se quita. */
const elegir = (valor: any) => {
    const elegidos = props.multiple
        ? (Array.isArray(valor) ? valor : [])
        : (valor ? [valor] : []);

    emit('update:modelValue', dividirLista(elegidos.map((color) => String(color ?? '')).join(', ')).join(', '));
};
</script>

<template>
    <v-select v-if="opciones.length" class="mt-1 block w-full" :options="opciones" label="nombre"
        :reduce="(opcion: any) => opcion.nombre" :model-value="seleccion" :multiple="multiple"
        :close-on-select="!multiple" :placeholder="placeholder" @update:model-value="elegir" />

    <!-- Sin lista parametrizada no hay de dónde elegir: se deja escribir. -->
    <TextInput v-else class="mt-1 block w-full" :model-value="modelValue" :placeholder="placeholder"
        @update:model-value="emit('update:modelValue', String($event ?? ''))" />
</template>
