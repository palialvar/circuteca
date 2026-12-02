<script>
import { focusFirstInvalid } from '../services/formFeedback';
export default {
    name: 'CompleteCirculationForm',

    props: {
        movement: { type: Object, required: true },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },

    emits: ['submit', 'cancel'],

    data() {
        const date = new Date();
        const today = [
            date.getFullYear(),
            String(date.getMonth() + 1).padStart(2, '0'),
            String(date.getDate()).padStart(2, '0'),
        ].join('-');

        return {
            completedOn: today,
            today,
        };
    },

    computed: {
        isLoanMovement() {
            return this.movement.type === 'loan';
        },
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    methods: {
        submit() {
            if (this.busy) return;

            this.$emit('submit', this.completedOn);
        },
    },
};
</script>

<template>
    <form novalidate class="completion-form" @submit.prevent="submit">
        <fieldset :disabled="busy" class="border-0 p-0 m-0">
            <legend class="h5 mb-3">
                {{ isLoanMovement ? 'Registrar devolución' : 'Confirmar entrega' }}
            </legend>

            <p class="text-break">
                {{ movement.book_title }} · {{ movement.recipient_name }}
            </p>

            <div class="mb-3">
                <label for="circulation-completed-on" class="form-label">
                    {{ isLoanMovement ? 'Fecha de devolución' : 'Fecha de entrega' }}
                </label>

                <input
                    id="circulation-completed-on"
                    v-model="completedOn"
                    class="form-control"
                    type="date"
                    required
                    :min="movement.started_on"
                    :max="today"
                    :aria-invalid="Boolean(errors.completed_on?.length)"
                    aria-describedby="circulation-completed-on-error"
                >

                <p
                    id="circulation-completed-on-error"
                    class="text-danger small"
                >
                    {{ errors.completed_on?.[0] }}
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">
                    <span class="button-label">{{ busy
                        ? 'Guardando...'
                        : (isLoanMovement ? 'Registrar devolución' : 'Confirmar entrega') }}</span>
                </button>

                <button
                    type="button"
                    class="btn btn-outline-secondary"
                    @click="$emit('cancel')"
                ><span class="button-label">Cancelar</span></button>
            </div>
        </fieldset>
    </form>
</template>

<style scoped>
.completion-form {
    width: 100%;
    max-width: 480px;
}

.completion-form fieldset {
    min-width: 0;
}
</style>
