<script>
import { RouterLink } from 'vue-router';
import PaginationControls from './PaginationControls.vue';
import { focusFirstInvalid } from '../services/formFeedback';

function today(timeZone = 'America/Argentina/Buenos_Aires') {
    const parts = new Intl.DateTimeFormat('en', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const value = (type) => parts.find((part) => part.type === type).value;

    return `${value('year')}-${value('month')}-${value('day')}`;
}

export default {
    name: 'BookRequestsSection',
    components: { RouterLink, PaginationControls },
    props: {
        direction: { type: String, required: true },
        state: { type: Object, required: true },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['respond', 'deliver', 'retry', 'page-change'],
    data() {
        return {
            deliveringId: null,
            deliveryDate: today(),
            maxDate: today(),
            labels: {
                pending: 'Pendiente de respuesta', reserved: 'Reservado',
                rejected: 'Rechazado', cancelled: 'Cancelado',
                fulfilled: 'Entrega registrada', unavailable: 'Ya no disponible',
            },
            failedCovers: new Set(),
        };
    },
    computed: {
        isIncomingRequest() { return this.direction === 'incoming'; },
    },
    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
        'state.items'() { this.deliveringId = null; },
    },
    methods: {
        openDelivery(item) {
            this.deliveringId = item.id;
            this.refreshDateLimit();
            this.deliveryDate = this.maxDate;
        },

        refreshDateLimit() {
            this.maxDate = today(this.state.timezone);
        },
    },
};
</script>

<template>
    <section class="book-requests-section" :class="{ 'incoming-requests': isIncomingRequest }" :aria-labelledby="'books-' + direction">
        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
            <h2 :id="'books-' + direction" class="h5 mb-0">
                {{ isIncomingRequest ? 'Solicitudes de libros recibidas' : 'Tus solicitudes de libros' }}
            </h2>
            <button type="button" class="btn btn-outline-secondary btn-sm"
                :disabled="busy" @click="$emit('retry')"><span class="button-label">Actualizar</span></button>
        </div>
        <p v-if="state.loading" role="status">Cargando solicitudes de libros...</p>
        <div v-else-if="state.error" class="alert alert-danger" role="alert">
            {{ state.error }}
            <button type="button" class="btn btn-outline-secondary ms-2"
                :disabled="busy" @click="$emit('retry')"><span class="button-label">Reintentar</span></button>
        </div>
        <template v-else-if="state.loaded">
            <p v-if="!state.items.length" class="section-empty" role="status">
                {{ isIncomingRequest ? 'No recibiste solicitudes de libros.' : 'Todavía no solicitaste libros.' }}
            </p>
            <ul v-else class="requests-list list-unstyled">
                <li v-for="item in state.items" :key="item.id" class="request-card" :class="{ 'request-card-completed': item.status === 'fulfilled' }">
                    <div class="request-cover">
                        <img
                            v-if="item.thumbnail && !failedCovers.has(item.thumbnail)"
                            :src="item.thumbnail"
                            :alt="'Portada de ' + item.title"
                            width="75"
                            height="116"
                            loading="lazy"
                            @error="failedCovers.add(item.thumbnail)"
                        >
                        <img v-else src="/no-cover.png" alt="Sin portada" loading="lazy" width="75" height="116">
                    </div>
                    <div class="request-content">
                    <h3 class="request-title text-break">{{ item.title }}</h3>
                    <p class="request-person mb-1">{{ isIncomingRequest ? 'Solicitante:' : 'Propietario:' }} {{ item.person.name }}</p>
                    <p class="request-status mb-2">
                        {{ item.type === 'loan' ? 'Préstamo' : 'Regalo' }} · {{ labels[item.status] }}
                    </p>
                    <div class="request-actions d-flex flex-wrap gap-2 align-items-center">
                        <template v-if="isIncomingRequest && item.status === 'pending'">
                            <button type="button" class="btn btn-primary" :disabled="busy"
                                @click="$emit('respond', item, 'accept')"><span class="button-label">{{ item.type === 'gift' ? 'Aceptar solicitud' : 'Aceptar y reservar' }}</span></button>
                            <button type="button" class="btn btn-outline-danger" :disabled="busy"
                                @click="$emit('respond', item, 'reject')"><span class="button-label">Rechazar</span></button>
                        </template>
                        <button v-if="isIncomingRequest && item.status === 'reserved' && deliveringId !== item.id"
                            type="button" class="btn btn-primary" :disabled="busy"
                            @click="openDelivery(item)"><span class="button-label">Registrar entrega</span></button>
                        <button v-if="item.status === 'reserved' || (!isIncomingRequest && item.status === 'pending')"
                            type="button" class="btn btn-outline-secondary" :disabled="busy"
                            @click="$emit('respond', item, 'cancel')">
                            <span class="button-label">{{ item.status === 'reserved' ? 'Cancelar reserva' : 'Cancelar solicitud' }}</span>
                        </button>
                        <RouterLink v-if="isIncomingRequest" class="request-detail-link" :to="{
                            name: 'library-item', params: { libraryItemId: item.library_item_id },
                        }" :aria-disabled="busy" @click="busy && $event.preventDefault()">Ver ejemplar</RouterLink>
                    </div>
                    <p v-if="item.status === 'reserved'" class="small mt-2 mb-0">
                        El ejemplar queda reservado hasta registrar la entrega o cancelar la reserva.
                    </p>
                    <div
                        v-if="isIncomingRequest && item.type === 'gift' && item.status === 'reserved' && item.reservation_contact?.email"
                        class="reservation-contact mt-3"
                    >
                        <p class="mb-1">
                            <strong class="me-1">Correo del solicitante:</strong>
                            <a :href="'mailto:' + item.reservation_contact.email">
                                {{ item.reservation_contact.email }}
                            </a>
                        </p>
                        <p class="mb-0">Contactalo para coordinar la entrega.</p>
                    </div>
                    <form v-if="isIncomingRequest && deliveringId === item.id && item.status === 'reserved'"
                        novalidate
                        class="delivery-form mt-3" @submit.prevent="$emit('deliver', item, deliveryDate)">
                        <fieldset :disabled="busy" class="border-0 p-0 m-0">
                            <legend class="h6">Entrega a {{ item.person.name }}</legend>
                            <p class="small">Confirmá la fecha en que entregaste físicamente el ejemplar.</p>
                            <label :for="'delivery-' + item.id" class="form-label">Fecha de entrega</label>
                            <input :id="'delivery-' + item.id" v-model="deliveryDate" type="date"
                                class="form-control delivery-date" required :min="item.reserved_at" :max="maxDate"
                                @focus="refreshDateLimit"
                                :aria-invalid="Boolean(errors.started_on)"
                                :aria-describedby="errors.started_on ? 'delivery-error-' + item.id : undefined">
                            <p v-if="errors.started_on" :id="'delivery-error-' + item.id" class="text-danger small">
                                {{ errors.started_on[0] }}
                            </p>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button type="submit" class="btn btn-primary"><span class="button-label">Confirmar entrega</span></button>
                                <button type="button" class="btn btn-outline-secondary"
                                    @click="deliveringId = null"><span class="button-label">Cancelar</span></button>
                            </div>
                        </fieldset>
                    </form>
                    </div>
                </li>
            </ul>
            <PaginationControls :page="state.page" :last-page="state.lastPage" :disabled="busy"
                :label="isIncomingRequest ? 'Solicitudes de libros recibidas' : 'Solicitudes de libros enviadas'"
                @page-change="$emit('page-change', $event)" />
        </template>
    </section>
</template>

<style scoped>
.book-requests-section {
    min-width: 0;
}

h2 {
    color: var(--circuteca-text);
    font-size: 1.25rem;
    font-weight: 700;
}

.requests-list {
    display: grid;
    gap: 16px;
    margin: 0;
}

.request-card,
.section-empty {
    min-width: 0;
    margin: 0;
    padding: 20px;
    border-radius: 10px;
    background: var(--circuteca-surface);
    color: var(--circuteca-text);
    overflow-wrap: anywhere;
}

.request-title {
    margin-bottom: 8px;
    font-size: 1.125rem;
    font-weight: 600;
    line-height: 1.35;
}

.request-card {
    display: grid;
    grid-template-columns: 75px minmax(0, 1fr);
    align-items: center;
    gap: 20px;
    min-height: 159px;
    padding: 22px 25px;
}

.request-content {
    min-width: 0;
}

.reservation-contact {
    padding: 12px 16px;
    border-left: 3px solid var(--circuteca-green);
    border-radius: 0 8px 8px 0;
    background: var(--circuteca-paper);
    overflow-wrap: anywhere;
}

.request-cover {
    display: flex;
    align-items: center;
    justify-content: center;
    align-self: start;
    width: 75px;
    height: 116px;
    background: var(--circuteca-paper);
}

.request-cover img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
    box-shadow: 3px 3px 4px rgb(0 0 0 / 18%);
}

@media (max-width: 575px) {
    .request-card {
        padding: 16px;
        gap: 16px;
        grid-template-columns: 60px minmax(0, 1fr);
    }

    .request-cover {
        width: 60px;
        height: 93px;
    }

    .request-content .btn {
        white-space: normal;
    }
}

.btn {
    border-radius: 10px;
}

.delivery-form {
    padding-top: 16px;
    border-top: 1px solid var(--circuteca-border);
}

.delivery-date {
    max-width: 260px;
    border-color: var(--circuteca-green);
    border-radius: 10px;
    background-color: var(--circuteca-paper);
}
</style>
