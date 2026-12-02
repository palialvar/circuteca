<script>
export default {
    name: 'BookStatusSelect',

    props: {
        id: { type: String, required: true },
        value: { type: String, required: true },
        options: { type: Array, required: true },
        marker: { type: String, default: null },
        disabled: { type: Boolean, default: false },
        ariaLabel: { type: String, required: true },
    },

    emits: ['change'],

    data() {
        return {
            selection: this.value,
        };
    },

    watch: {
        value(value) {
            this.selection = value;
        },
    },

    computed: {
        selectedOptionLabel() {
            const selected = this.options.find((option) => option.value === this.value);

            return selected?.displayLabel ?? selected?.label ?? '';
        },
    },

    methods: {
        change(event) {
            if (!this.disabled) {
                this.$emit('change', event);
            }

            // El padre confirma el valor al finalizar la operación.
            this.selection = this.value;
            event.target.value = this.value;
        },
    },
};
</script>

<template>
    <div
        class="wrapping-status-select"
        :class="{ 'is-disabled': disabled }"
        :style="{ backgroundImage: marker ? `url('${marker}')` : 'none' }"
    >
        <span class="selected-label" aria-hidden="true">{{ selectedOptionLabel }}</span>
        <select
            :id="id"
            v-model="selection"
            :disabled="disabled"
            :aria-label="ariaLabel"
            @change="change"
        >
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
                :disabled="option.disabled"
            >
                {{ option.label }}
            </option>
        </select>
    </div>
</template>

<style scoped>
.wrapping-status-select {
    position: relative;
    width: 100%;
    min-height: 40px;
    padding: 8px 38px 8px 10px;
    border: 1px solid var(--circuteca-green);
    border-radius: 10px;
    background-color: transparent;
    background-repeat: no-repeat;
    background-position: right 7px top 5px;
    background-size: 23px 27px;
    color: var(--circuteca-text);
    font-size: 0.95rem;
    line-height: 1.4;
}

.selected-label {
    display: block;
    white-space: normal;
    overflow-wrap: anywhere;
}

/* The native control keeps its keyboard and mobile picker behavior.
   The visible label determines the height and can wrap freely. */
select {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
    font: inherit;
}

.wrapping-status-select:focus-within {
    outline: 3px solid var(--circuteca-green);
    outline-offset: 3px;
}

.is-disabled select {
    cursor: not-allowed;
}
</style>
