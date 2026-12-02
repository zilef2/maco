<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';

const props = defineProps({
    show: Boolean,
    material: { type: Object as () => any, default: null },
});

const emit = defineEmits(['close']);

const texto = (): string => String(props.material?.observaciones ?? '').trim();
</script>

<template>
    <Modal :show="props.show" @close="emit('close')" maxWidth="lg" closeable>
        <div class="p-5">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-200 pb-3 dark:border-gray-700">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Observaciones</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ props.material?.nombre_material || props.material?.nombre_base || 'Material' }}
                        <span v-if="props.material?.codigo_material" class="text-xs">
                            · Código {{ props.material.codigo_material }}
                        </span>
                    </p>
                </div>
                <SecondaryButton type="button" @click="emit('close')">Cerrar</SecondaryButton>
            </div>

            <p v-if="texto()"
                class="mt-4 max-h-[50vh] overflow-y-auto whitespace-pre-line break-words text-sm leading-relaxed text-gray-800 selection:bg-amber-200 dark:text-gray-200">
                {{ texto() }}
            </p>
            <p v-else class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                Este material no tiene observaciones. Se escriben en «Editar material».
            </p>
        </div>
    </Modal>
</template>
