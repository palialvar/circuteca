<script>
import { focusFirstInvalid } from '../services/formFeedback';

export default {
    name: 'BookSynopsisForm',
    props: {
        description: { type: String, default: '' },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['save'],
    data() {
        return { editing: false, draft: '', problem: '' };
    },
    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },
    methods: {
        edit() {
            this.draft = this.description;
            this.problem = '';
            this.editing = true;
            this.$nextTick(() => this.$refs.synopsis?.focus());
        },
        cancel() {
            this.editing = false;
            this.draft = '';
            this.problem = '';
        },
        save() {
            if (this.busy) return;
            this.problem = this.draft.length > 20000 ? 'La sinopsis no puede superar los 20000 caracteres.' : '';
            if (this.problem) {
                this.$nextTick(() => focusFirstInvalid(this.$el));
                return;
            }
            this.$emit('save', this.draft);
        },
    },
};
</script>

<template>
    <div>
        <div class="copy-edit-heading">
            <slot name="heading" />
            <button v-if="!editing" type="button" class="btn btn-outline-primary copy-edit-button" :disabled="busy" @click="edit">
                <span class="button-label">{{ description ? 'Editar sinopsis' : 'Agregar sinopsis' }}</span>
            </button>
        </div>
        <form v-if="editing" class="mt-3" novalidate @submit.prevent="save">
            <label for="copy-synopsis" class="form-label">Sinopsis</label>
            <textarea id="copy-synopsis" ref="synopsis" v-model="draft" class="form-control" rows="7"
                :disabled="busy" :aria-invalid="Boolean(problem || errors.synopsis)"
                aria-describedby="copy-synopsis-help copy-synopsis-error"></textarea>
            <p id="copy-synopsis-help" class="form-text">Hasta 20000 caracteres. Los cambios se aplican solo a este ejemplar.</p>
            <p id="copy-synopsis-error" class="text-danger" role="alert">{{ problem || errors.synopsis?.[0] || '' }}</p>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary" :disabled="busy">
                    <span class="button-label">{{ busy ? 'Guardando…' : 'Guardar sinopsis' }}</span>
                </button>
                <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="cancel">
                    <span class="button-label">Cancelar</span>
                </button>
            </div>
        </form>
    </div>
</template>
