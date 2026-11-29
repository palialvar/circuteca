<script>
export default {
    name: 'RequestStatusFilter',

    props: {
        id: {
            type: String,
            required: true,
        },
        modelValue: {
            type: String,
            default: 'pending',
            validator: (value) => ['pending', 'rejected'].includes(value),
        },
        disabled: {
            type: Boolean,
            default: false,
        },
    },

    emits: ['update:modelValue'],

    computed: {
        selectedRequestStatus: {
            get() {
                return this.modelValue;
            },

            set(value) {
                this.$emit('update:modelValue', value);
            },
        },
    },
};
</script>

<template>
    <div class="request-status-filter mb-3">
        <label :for="id" class="form-label">Estado de solicitudes</label>

        <select
            :id="id"
            class="form-select"
            v-model="selectedRequestStatus"
            :disabled="disabled"
        >
            <option value="pending">Pendientes</option>
            <option value="rejected">Rechazadas</option>
        </select>
    </div>
</template>

<style scoped>
.request-status-filter {
    width: 100%;
    max-width: 280px;
}

.form-label {
    font-weight: 600;
}

.form-select {
    border-color: var(--circuteca-green);
    border-radius: 10px;
    background-color: transparent;
}
</style>
