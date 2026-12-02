<script>
import { RouterLink } from 'vue-router';

export default {
    name: 'CirculationMovementCard',

    components: { RouterLink },

    props: {
        movement: { type: Object, required: true },
        current: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        showActions: { type: Boolean, default: true },
        headingLevel: { type: Number, default: 3 },
    },

    emits: ['complete'],

    computed: {
        movementTypeLabel() {
            return this.movement.type === 'loan' ? 'Préstamo' : 'Regalo';
        },

        movementStatusLabel() {
            const labels = {
                loaned: 'Prestado',
                returned: 'Devuelto',
                pending_delivery: 'Pendiente de entrega',
                delivered: 'Entregado',
            };

            return labels[this.movement.status] ?? this.movement.status;
        },

        canCompleteMovement() {
            return ['loaned', 'pending_delivery'].includes(this.movement.status);
        },
    },

    methods: {
        formatDate(value) {
            if (!value) return 'Fecha no disponible';

            const date = new Date(value + 'T00:00:00');

            return Number.isNaN(date.getTime())
                ? 'Fecha no disponible'
                : date.toLocaleDateString('es-AR', { dateStyle: 'medium' });
        },

        complete() {
            if (this.disabled || !this.canCompleteMovement) return;

            this.$emit('complete', this.movement);
        },
    },
};
</script>

<template>
    <article class="movement-card" :class="{ 'current-movement': current }" :data-movement-id="movement.id">
        <div class="movement-heading">
            <component :is="'h' + headingLevel" class="movement-title">
                {{ movementTypeLabel }}{{ current ? ' actual' : '' }}
            </component>
            <span class="movement-status">{{ movementStatusLabel }}</span>
        </div>

        <p class="movement-recipient">
            Destinatario:
            <RouterLink
                v-if="movement.recipient_user_id"
                :to="{ name: 'user-profile', params: { userId: movement.recipient_user_id } }"
                :aria-disabled="disabled"
                @click="disabled && $event.preventDefault()"
            >
                {{ movement.recipient_name }}
            </RouterLink>
            <span v-else>{{ movement.recipient_name }}</span>
        </p>

        <dl class="movement-dates">
            <dt>Inicio</dt>
            <dd>
                <time :datetime="movement.started_on">{{ formatDate(movement.started_on) }}</time>
            </dd>
            <template v-if="movement.completed_on">
                <dt>{{ movement.type === 'loan' ? 'Devolución' : 'Entrega' }}</dt>
                <dd>
                    <time :datetime="movement.completed_on">{{ formatDate(movement.completed_on) }}</time>
                </dd>
            </template>
        </dl>

        <button
            v-if="canCompleteMovement && showActions"
            type="button"
            class="btn btn-primary"
            :disabled="disabled"
            @click="complete"
        >
            <span class="button-label">{{ movement.type === 'loan' ? 'Registrar devolución' : 'Confirmar entrega' }}</span>
        </button>
    </article>
</template>

<style scoped>
.movement-card {
    min-width: 0;
    padding: 20px;
    border: 1px solid transparent;
    border-radius: 10px;
    background: var(--circuteca-surface);
    overflow-wrap: anywhere;
}

.current-movement {
    border-color: var(--circuteca-green);
}

.movement-heading {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
    margin-bottom: 12px;
}

.movement-title {
    margin: 0;
    font-size: 1.125rem;
    font-weight: 600;
}

.movement-status {
    font-size: 0.875rem;
    font-weight: 700;
}

.movement-recipient {
    margin-bottom: 12px;
}

.movement-dates {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: 6px 20px;
    margin-bottom: 16px;
    font-size: 0.875rem;
}

.movement-dates dd {
    margin: 0;
}

.btn {
    border-radius: 10px;
}
</style>
