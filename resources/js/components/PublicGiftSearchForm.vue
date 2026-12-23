<script>
import { focusFirstInvalid } from '../services/formFeedback';
export default {
    name: 'PublicGiftSearchForm',

    props: {
        idPrefix: { type: String, default: 'public-gift' },
        label: { type: String, default: 'Título, autor o ISBN' },
        searchLabel: { type: String, default: 'Buscar libros disponibles para regalo' },
        modelValue: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
        loading: { type: Boolean, default: false },
        canClear: { type: Boolean, default: false },
        error: { type: String, default: '' },
    },

    emits: [
        'update:modelValue',
        'search',
        'clear',
    ],

    watch: {
        error() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
    },

    methods: {
        focusInput() {
            this.$refs.input?.focus();
        },

        search() {
            if (this.disabled || this.loading) return;

            this.$emit('search');
        },

        clear() {
            if (this.disabled || this.loading || !this.canClear) return;

            this.$emit('clear');
        },
    },
};
</script>

<template>
    <form
        novalidate
        role="search"
        :aria-label="searchLabel"
        @submit.prevent="search"
    >
        <label :for="idPrefix + '-query'" class="form-label">
            {{ label }}
        </label>

        <div class="search-controls">
            <div class="input-group">
                <input
                    :id="idPrefix + '-query'"
                    ref="input"
                    :value="modelValue"
                    class="form-control"
                    type="search"
                    maxlength="120"
                    placeholder="¿Qué libro estás buscando?"
                    :disabled="disabled || loading"
                    :aria-invalid="Boolean(error)"
                    :aria-describedby="idPrefix + '-query-error'"
                    @input="
                        $emit('update:modelValue', $event.target.value)
                    "
                >

                <button
                    v-if="canClear"
                    type="button"
                    class="btn btn-outline-secondary search-clear-button"
                    aria-label="Limpiar búsqueda"
                    title="Limpiar búsqueda"
                    :disabled="disabled || loading || !canClear"
                    @click="clear"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <button
                type="submit"
                class="search-icon-button"
                :disabled="disabled || loading"
                :aria-label="loading ? 'Buscando libros' : searchLabel"
            >
                <img src="/lupa-buscar.png" alt="" width="31" height="30">
            </button>
        </div>

        <p
            :id="idPrefix + '-query-error'"
            class="text-danger small mt-1"
        >
            {{ error }}
        </p>
    </form>
</template>

<style scoped>
.search-controls {
    box-shadow: var(--circuteca-control-shadow);
    display: flex;
    align-items: stretch;
    min-height: 44px;
    border: 1px solid var(--circuteca-green);
    border-radius: 10px;
}

.search-controls:focus-within {
    outline: 3px solid rgb(74 94 45 / 25%);
    outline-offset: 2px;
}

.form-label {
    font-weight: 600;
}

.search-controls .input-group {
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

input[type='search']::-webkit-search-cancel-button {
    -webkit-appearance: none;
    appearance: none;
}

.text-danger:empty {
    display: none;
}
</style>
