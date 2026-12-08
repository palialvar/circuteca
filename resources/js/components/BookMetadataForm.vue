<script>
import { bookLanguageLabel } from '../services/bookLanguage';

export default {
    name: 'BookMetadataForm',
    props: {
        field: { type: String, required: true },
        value: { type: String, default: '' },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['save'],
    data() { return { editing: false, draft: '' }; },
    computed: {
        label() { return this.field === 'title' ? 'título' : 'idioma'; },
    },
    methods: {
        edit() {
            this.draft = this.field === 'language' && this.value ? bookLanguageLabel(this.value) : this.value;
            this.editing = true;
            this.$nextTick(() => this.$refs.input?.focus());
        },
        cancel() { this.editing = false; },
        save() {
            if (this.busy) return;
            this.$emit('save', { [this.field]: this.draft.trim() || null });
        },
    },
};
</script>

<template>
    <div class="copy-metadata-form">
        <div class="copy-edit-heading">
            <slot name="heading" />
            <button v-if="!editing" type="button" class="btn btn-outline-primary copy-edit-button" :disabled="busy" @click="edit">
                <span class="button-label">{{ !value && field === 'language' ? 'Agregar idioma' : 'Editar ' + label }}</span>
            </button>
        </div>
        <form v-if="editing" class="mt-3" @submit.prevent="save">
            <label :for="'copy-' + field" class="form-label">{{ field === 'title' ? 'Título' : 'Idioma' }}</label>
            <input :id="'copy-' + field" ref="input" v-model="draft" class="form-control"
                :disabled="busy" :required="field === 'title'" :maxlength="field === 'title' ? 500 : 100"
                :list="field === 'language' ? 'copy-language-options' : undefined"
                :aria-invalid="Boolean(errors[field])" :aria-describedby="'copy-' + field + '-help copy-' + field + '-error'">
            <datalist v-if="field === 'language'" id="copy-language-options">
                <option v-for="language in ['Español', 'Inglés', 'Portugués', 'Francés', 'Italiano', 'Alemán', 'Japonés', 'Chino', 'Catalán', 'Multilingüe']" :key="language" :value="language" />
            </datalist>
            <p :id="'copy-' + field + '-help'" class="form-text">Los cambios se aplican solo a este ejemplar.</p>
            <p v-if="errors[field]" :id="'copy-' + field + '-error'" class="text-danger" role="alert">{{ errors[field][0] }}</p>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary" :disabled="busy"><span class="button-label">{{ busy ? 'Guardando…' : 'Guardar ' + label }}</span></button>
                <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="cancel"><span class="button-label">Cancelar</span></button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.copy-metadata-form { min-width: 0; }
.copy-metadata-form form { max-width: 600px; font-weight: normal; }
</style>
