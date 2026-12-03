<script>
import { optimizeBookCover } from '../services/bookCoverImage';

export default {
    name: 'BookCoverForm',
    props: {
        busy: { type: Boolean, default: false },
        hasCustomCover: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['save', 'restore'],
    data() {
        return { editing: false, preparing: false, cover: null, problem: '', selection: 0 };
    },
    beforeUnmount() { this.selection++; },
    methods: {
        cancel() {
            this.selection++;
            this.editing = false;
            this.preparing = false;
            this.cover = null;
            this.problem = '';
        },
        async selectCover(event) {
            const selection = ++this.selection;
            const file = event.target.files?.[0];
            this.cover = null;
            this.problem = '';
            if (!file) return;
            this.preparing = true;
            try {
                const cover = await optimizeBookCover(file);
                if (selection === this.selection) this.cover = cover;
            } catch (problem) {
                if (selection === this.selection) this.problem = problem.message;
            } finally {
                if (selection === this.selection) this.preparing = false;
            }
        },
        save() {
            if (!this.busy && !this.preparing && this.cover) this.$emit('save', this.cover);
        },
    },
};
</script>

<template>
    <section class="mb-4" aria-labelledby="copy-cover-heading">
        <h2 id="copy-cover-heading" class="h5">Portada de tu ejemplar</h2>
        <p class="form-text">La imagen que elijas se aplica solo a este ejemplar.</p>
        <button v-if="!editing" type="button" class="btn btn-outline-primary" :disabled="busy" @click="editing = true">
            <span class="button-label">Cambiar portada</span>
        </button>
        <form v-else novalidate @submit.prevent="save">
            <label for="copy-cover-file" class="form-label">Nueva portada</label>
            <input id="copy-cover-file" type="file" class="form-control" accept="image/jpeg,image/png,image/webp"
                :disabled="busy" :aria-invalid="Boolean(problem || errors.cover)"
                aria-describedby="copy-cover-help copy-cover-error" @change="selectCover">
            <p id="copy-cover-help" class="form-text">JPG, PNG o WebP de hasta 20 MB. La imagen se achica y optimiza automáticamente.</p>
            <p v-if="preparing" role="status">Preparando portada…</p>
            <p id="copy-cover-error" class="text-danger" role="alert">{{ problem || errors.cover?.[0] || '' }}</p>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary" :disabled="busy || preparing || !cover">
                    <span class="button-label">{{ busy ? 'Guardando…' : 'Guardar portada' }}</span>
                </button>
                <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="cancel">
                    <span class="button-label">Cancelar</span>
                </button>
            </div>
        </form>
        <button v-if="hasCustomCover && !editing" type="button" class="btn btn-outline-secondary ms-2" :disabled="busy" @click="$emit('restore')">
            <span class="button-label">Volver a la portada original</span>
        </button>
    </section>
</template>
