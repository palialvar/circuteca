<script>
import PaginationControls from './PaginationControls.vue';
import { focusFirstInvalid } from '../services/formFeedback';

export default {
    name: 'StartCirculationForm',

    components: { PaginationControls },

    props: {
        libraryItem: { type: Object, required: true },
        initialType: { type: String, default: 'loan' },
        editingMovement: { type: Object, default: null },
        recipients: { type: Array, default: () => [] },
        recipientsLoading: { type: Boolean, default: false },
        recipientsError: { type: String, default: '' },
        recipientsPage: { type: Number, default: 1 },
        recipientsLastPage: { type: Number, default: 1 },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },

    emits: [
        'submit',
        'cancel',
        'recipients-page-change',
        'retry-recipients',
    ],

    data() {
        const date = new Date();
        const today = [
            date.getFullYear(),
            String(date.getMonth() + 1).padStart(2, '0'),
            String(date.getDate()).padStart(2, '0'),
        ].join('-');

        const legacyLoan = this.libraryItem.availability_status === 'loaned'
            && !this.libraryItem.active_circulation;

        return {
            type: legacyLoan ? 'loan' : this.initialType,
            recipientType: this.editingMovement && !this.editingMovement.recipient_user_id ? 'external' : 'circle',
            recipientId: this.editingMovement?.recipient_user_id ?? '',
            recipientName: this.editingMovement?.recipient_name ?? '',
            selectedRecipient: this.editingMovement?.recipient_user_id ? { id: this.editingMovement.recipient_user_id, name: this.editingMovement.recipient_name } : null,
            startedOn: today,
            previousAvailability: '',
            today,
            movementTypes: [
                { value: 'loan', label: 'Préstamo' },
                { value: 'gift', label: 'Regalo' },
            ],
            recipientTypes: [
                { value: 'circle', label: 'Tu Círculo' },
                { value: 'external', label: 'Otra persona' },
            ],
        };
    },

    computed: {
        isLegacyLoan() {
            return this.libraryItem.availability_status === 'loaned'
                && !this.libraryItem.active_circulation;
        },

        circleRecipientOptions() {
            const options = [...this.recipients];

            if (
                this.selectedRecipient
                && !options.some((person) => person.id === this.selectedRecipient.id)
            ) {
                options.unshift(this.selectedRecipient);
            }

            return options;
        },

        isSubmissionDisabled() {
            return this.busy || (
                this.recipientType === 'circle'
                && (
                    this.recipientsLoading
                    || Boolean(this.recipientsError)
                )
            );
        },
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    methods: {
        rememberRecipient(event) {
            const id = Number(event.target.value);
            const person = this.circleRecipientOptions.find((entry) => entry.id === id);

            this.selectedRecipient = person
                ? { id: person.id, name: person.name }
                : null;
        },

        submit() {
            if (this.isSubmissionDisabled) return;

            const input = { recipient_type: this.recipientType };
            if (!this.editingMovement) {
                input.type = this.type;
                input.started_on = this.startedOn;
            }

            if (this.recipientType === 'circle') {
                input.recipient_user_id = this.recipientId;
            } else {
                input.recipient_name = this.recipientName;
            }

            if (!this.editingMovement && this.isLegacyLoan) {
                input.previous_availability = this.previousAvailability;
            }

            this.$emit('submit', input);
        },
    },
};
</script>

<template>
    <form novalidate class="start-circulation-form" @submit.prevent="submit">
        <fieldset :disabled="busy" class="border-0 p-0 m-0">
            <legend class="h5 mb-3">
                {{ editingMovement ? 'Editar destinatario del préstamo' : (isLegacyLoan ? 'Completar préstamo' : 'Registrar movimiento') }}
            </legend>

            <fieldset v-if="!editingMovement" class="border-0 p-0 mb-3" aria-describedby="circulation-type-error">
                <legend class="form-label">Tipo</legend>

                <div class="btn-group" role="group" aria-label="Tipo de movimiento">
                    <template v-for="option in movementTypes" :key="option.value">
                        <input
                            :id="'circulation-type-' + option.value"
                            v-model="type"
                            class="btn-check"
                            type="radio"
                            name="circulation-type"
                            :aria-invalid="Boolean(errors.type?.length)"
                            aria-describedby="circulation-type-error"
                            :value="option.value"
                            :disabled="isLegacyLoan && option.value === 'gift'"
                        >
                        <label
                            :for="'circulation-type-' + option.value"
                            class="btn btn-outline-primary"
                        >
                            <span class="button-label">{{ option.label }}</span>
                        </label>
                    </template>
                </div>

                <p id="circulation-type-error" class="text-danger small">
                    {{ errors.type?.[0] }}
                </p>
            </fieldset>

            <fieldset
                class="border-0 p-0 mb-3"
                aria-describedby="circulation-recipient-type-error"
            >
                <legend class="form-label">Destinatario</legend>

                <div class="btn-group" role="group" aria-label="Tipo de destinatario">
                    <template v-for="option in recipientTypes" :key="option.value">
                        <input
                            :id="'circulation-recipient-type-' + option.value"
                            v-model="recipientType"
                            class="btn-check"
                            type="radio"
                            name="circulation-recipient-type"
                            :aria-invalid="Boolean(errors.recipient_type?.length)"
                            aria-describedby="circulation-recipient-type-error"
                            :value="option.value"
                        >
                        <label
                            :for="'circulation-recipient-type-' + option.value"
                            class="btn btn-outline-primary"
                        >
                            <span class="button-label">{{ option.label }}</span>
                        </label>
                    </template>
                </div>

                <p id="circulation-recipient-type-error" class="text-danger small">
                    {{ errors.recipient_type?.[0] }}
                </p>
            </fieldset>

            <div v-if="recipientType === 'circle'" class="mb-3">
                <div v-if="recipientsError" class="alert alert-danger" role="alert">
                    <p class="mb-2">{{ recipientsError }}</p>

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :disabled="busy || recipientsLoading"
                        @click="$emit('retry-recipients')"
                    ><span class="button-label">Reintentar</span></button>
                </div>

                <p v-if="recipientsLoading" role="status">
                    Cargando personas de tu círculo...
                </p>

                <label for="circulation-recipient" class="form-label">
                    Persona de tu círculo
                </label>

                <select
                    id="circulation-recipient"
                    v-model="recipientId"
                    class="form-select"
                    required
                    :disabled="recipientsLoading || Boolean(recipientsError)"
                    :aria-invalid="Boolean(errors.recipient_user_id?.length)"
                    aria-describedby="circulation-recipient-error"
                    @change="rememberRecipient"
                >
                    <option disabled value="">Seleccionar persona</option>
                    <option
                        v-for="person in circleRecipientOptions"
                        :key="person.id"
                        :value="person.id"
                    >
                        {{ person.name }}
                    </option>
                </select>

                <p id="circulation-recipient-error" class="text-danger small">
                    {{ errors.recipient_user_id?.[0] }}
                </p>

                <p
                    v-if="!recipientsLoading && !recipientsError && !circleRecipientOptions.length"
                    role="status"
                >
                    No hay personas en tu círculo.
                </p>

                <PaginationControls
                    :page="recipientsPage"
                    :last-page="recipientsLastPage"
                    :disabled="busy || recipientsLoading"
                    label="Páginas de personas destinatarias"
                    @page-change="$emit('recipients-page-change', $event)"
                />
            </div>

            <div v-else class="mb-3">
                <label for="circulation-recipient-name" class="form-label">
                    Nombre de la persona
                </label>

                <input
                    id="circulation-recipient-name"
                    v-model="recipientName"
                    class="form-control"
                    type="text"
                    maxlength="100"
                    required
                    :aria-invalid="Boolean(errors.recipient_name?.length)"
                    aria-describedby="circulation-recipient-name-error"
                >

                <p id="circulation-recipient-name-error" class="text-danger small">
                    {{ errors.recipient_name?.[0] }}
                </p>
            </div>

            <div v-if="!editingMovement" class="mb-3">
                <label for="circulation-started-on" class="form-label">
                    {{ type === 'loan'
                        ? 'Fecha del préstamo'
                        : 'Fecha de registro del regalo' }}
                </label>

                <input
                    id="circulation-started-on"
                    v-model="startedOn"
                    class="form-control"
                    type="date"
                    required
                    :max="today"
                    :aria-invalid="Boolean(errors.started_on?.length)"
                    aria-describedby="circulation-started-on-error"
                >

                <p id="circulation-started-on-error" class="text-danger small">
                    {{ errors.started_on?.[0] }}
                </p>
            </div>

            <div v-if="!editingMovement && isLegacyLoan" class="mb-3">
                <label for="circulation-previous-availability" class="form-label">
                    Disponibilidad al devolver
                </label>

                <select
                    id="circulation-previous-availability"
                    v-model="previousAvailability"
                    class="form-select"
                    required
                    :aria-invalid="Boolean(errors.previous_availability?.length)"
                    aria-describedby="circulation-previous-availability-error"
                >
                    <option disabled value="">Seleccionar disponibilidad</option>
                    <option value="not_offered">Privado</option>
                    <option value="available_for_loan">Disponible préstamo</option>
                    <option value="available_for_loan_and_gift">Préstamo y Regalo</option>
                </select>

                <p id="circulation-previous-availability-error" class="text-danger small">
                    {{ errors.previous_availability?.[0] }}
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary" :disabled="isSubmissionDisabled">
                    <span class="button-label">{{ busy
                        ? 'Guardando...'
                        : editingMovement ? 'Guardar destinatario' : (type === 'loan'
                            ? 'Registrar préstamo'
                            : 'Registrar regalo pendiente') }}</span>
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
.start-circulation-form {
    width: 100%;
    max-width: 560px;
}

.start-circulation-form fieldset {
    min-width: 0;
}

.start-circulation-form .btn {
    white-space: normal;
}
</style>
