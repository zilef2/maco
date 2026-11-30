<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps({
    show: Boolean,
});

const emit = defineEmits(['close', 'created']);

const form = useForm({
    nombre: '',
});

const errorNombre = ref<string | null>(null);

function closeModal() {
    emit('close');
    form.reset();
    form.clearErrors();
    errorNombre.value = null;
}

async function crearCategoria() {
    errorNombre.value = null;
    form.clearErrors('nombre');

    if (!form.nombre.trim()) {
        errorNombre.value = 'El nombre es obligatorio';
        return;
    }

    form.post(route('lista-desplegable.store'), {
        preserveScroll: true,
        onSuccess: () => {
            emit('created', form.nombre);
            closeModal();
        },
        onError: (errors) => {
            if (errors.nombre) {
                errorNombre.value = errors.nombre;
            }
        },
    });
}

watch(() => props.show, (visible) => {
    if (visible) {
        form.reset();
        form.clearErrors();
        errorNombre.value = null;
    }
});
</script>

<template>
    <Modal :show="props.show" @close="closeModal" maxWidth="md">
        <form class="p-6" @submit.prevent="crearCategoria">
            <div class="mb-4">
                <h2 class="text-lg font-medium text-foreground">
                    Nueva categoría de proveedor
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Agrega una nueva categoría para clasificar proveedores (ej. Cuero, Tela, Herraje).
                </p>
            </div>

            <div v-if="errorNombre"
                class="mb-4 flex items-start gap-2 rounded-lg border border-destructive/20 bg-destructive/10 px-4 py-3 text-sm text-destructive dark:border-destructive/30 dark:bg-destructive/10">
                <svg class="mt-0.5 h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd"
                        d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                        clip-rule="evenodd" />
                </svg>
                <span>{{ errorNombre }}</span>
            </div>

            <div class="mb-4">
                <label for="nombre" class="block text-sm font-medium text-foreground mb-1">
                    Nombre de la categoría
                </label>
                <input
                    id="nombre"
                    type="text"
                    v-model="form.nombre"
                    placeholder="Ej. Cuero, Tela, Herraje..."
                    class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/30"
                    :class="{ 'border-destructive focus:border-destructive focus:ring-destructive/30': errorNombre }"
                    @keydown.enter.prevent="crearCategoria"
                />
            </div>

            <div class="flex justify-end gap-2">
                <SecondaryButton type="button" :disabled="form.processing" @click="closeModal">
                    Cancelar
                </SecondaryButton>
                <PrimaryButton type="submit" :disabled="form.processing">
                    <span v-if="form.processing">Guardando…</span>
                    <span v-else>Guardar</span>
                </PrimaryButton>
            </div>
        </form>
    </Modal>
</template>