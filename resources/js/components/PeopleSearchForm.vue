<script>
import { focusFirstInvalid } from '../services/formFeedback';
export default {
    name: 'PeopleSearchForm',

    props: {
        modelValue: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
        loading: { type: Boolean, default: false },
        canClear: { type: Boolean, default: false },
        error: { type: String, default: '' },
    },

    emits: ['update:modelValue', 'search', 'clear'],

    watch: {
        error() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
    },

    methods: {
        focusInput() {
            this.$refs.input?.focus();
        },
    },
};
</script>

<template>
    <form novalidate class="people-search-form" @submit.prevent="!disabled && !loading && $emit('search')">
        <label for="person-query" class="form-label">Buscar personas por nombre</label>

        <div class="search-controls">
            <div class="input-group">
                <input
                    id="person-query"
                    ref="input"
                    :value="modelValue"
                    class="form-control"
                    type="search"
                    minlength="2"
                    maxlength="100"
                    required
                    :disabled="disabled || loading"
                    :aria-invalid="Boolean(error)"
                    aria-describedby="person-query-error"
                    @input="$emit('update:modelValue', $event.target.value)"
                >
                <button
                    v-if="canClear"
                    type="button"
                    class="btn btn-outline-secondary search-clear-button"
                    aria-label="Limpiar búsqueda de personas"
                    title="Limpiar búsqueda"
                    :disabled="disabled || loading || !canClear"
                    @click="$emit('clear')"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <button
                type="submit"
                class="search-icon-button"
                :disabled="disabled || loading"
                :aria-label="loading ? 'Buscando personas' : 'Buscar personas'"
            >
                <img src="/lupa-buscar.png" alt="" width="31" height="30" aria-hidden="true">
            </button>
        </div>

        <p id="person-query-error" class="text-danger small">{{ error }}</p>
    </form>
</template>

<style scoped>
#person-query::-webkit-search-cancel-button {
    -webkit-appearance: none;
    appearance: none;
}

.form-label {
    font-size: var(--circuteca-search-label-size);
    line-height: 1.5;
    font-weight: 600;
}

.search-controls {
    box-shadow: var(--circuteca-control-shadow);
    display: flex;
    min-height: 44px;
    border: 1px solid var(--circuteca-green);
    border-radius: 10px;
}

.search-controls:focus-within {
    outline: 3px solid rgb(74 94 45 / 25%);
    outline-offset: 2px;
}

.input-group {
    flex: 1;
    min-width: 0;
}

.form-control,
.input-group .btn {
    border: 0;
    background: transparent;
}

.form-control {
    box-shadow: none;
    min-width: 0;
    padding-inline: 10px;
    border-radius: 10px 0 0 10px;
}

.input-group .btn {
    width: 36px;
    padding: 0;
}

.search-icon-button {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 44px;
    padding: 0;
    border: 0;
    border-radius: 0 10px 10px 0;
    background: transparent;
    cursor: pointer;
}

.search-icon-button img {
    display: block;
    width: 31px;
    height: 30px;
    object-fit: contain;
}

.search-icon-button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>
