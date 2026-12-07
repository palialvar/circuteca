<script>
import { RouterLink } from 'vue-router';
import BookDetails from '../components/BookDetails.vue';
import MessageUserButton from '../components/MessageUserButton.vue';
import {
    getAuthState,
    subscribeToAuthChanges,
} from '../services/auth.js';
import { requestBook } from '../services/bookRequests.js';
import { getPublicGift } from '../services/publicGifts.js';

export default {
    name: 'PublicGiftPage',

    components: {
        RouterLink,
        BookDetails,
        MessageUserButton,
    },

    props: {
        libraryItemId: { type: String, required: true },
    },

    data() {
        return {
            session: getAuthState(),
            unsubscribeAuth: null,
            item: null,
            loading: false,
            saving: false,
            loadingError: '',
            actionError: '',
            notice: '',
            unavailable: false,
            requestSent: false,
        };
    },

    computed: {
        currentUser() {
            return this.session.user;
        },

        isGiftActionBusy() {
            return this.loading
                || this.saving
                || this.session.busy;
        },

        isOwnedByCurrentUser() {
            return Boolean(
                this.currentUser
                && this.item
                && this.currentUser.id === this.item.owner.id
            );
        },

        authenticationQuery() {
            return {
                redirect: this.$route.fullPath,
            };
        },
    },

    watch: {
        libraryItemId: {
            immediate: true,
            handler() {
                this.loadItem();
            },
        },
    },

    mounted() {
        this.unsubscribeAuth = subscribeToAuthChanges((state) => {
            this.session = state;
        });
    },

    beforeUnmount() {
        this.unsubscribeAuth?.();
    },

    beforeRouteLeave() {
        return !this.isGiftActionBusy;
    },

    beforeRouteUpdate() {
        return !this.isGiftActionBusy;
    },

    methods: {
        async loadItem() {
            if (this.isGiftActionBusy) return;

            this.loading = true;
            this.item = null;
            this.loadingError = '';
            this.actionError = '';
            this.notice = '';
            this.unavailable = false;
            this.requestSent = false;

            try {
                const response = await getPublicGift(
                    this.libraryItemId
                );

                this.item = response.item;
                this.requestSent = Boolean(response.item.requested_by_viewer);
            } catch (problem) {
                if (problem.status === 404) {
                    this.unavailable = true;
                } else {
                    this.loadingError = problem.message;
                }
            } finally {
                this.loading = false;
            }
        },

        async sendRequest() {
            if (
                this.isGiftActionBusy
                || !this.currentUser
                || !this.item
                || this.isOwnedByCurrentUser
                || this.requestSent
                || this.item.is_reserved
            ) {
                return;
            }

            this.saving = true;
            this.actionError = '';
            this.notice = '';

            try {
                const response = await requestBook(
                    this.item.id,
                    'gift'
                );

                this.requestSent = true;
                this.item.is_reserved = true;
                this.notice = response.message;
            } catch (problem) {
                this.actionError = problem.message;

                if (problem.status === 404) {
                    this.item = null;
                    this.unavailable = true;
                }
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>

<template>
    <section aria-labelledby="public-gift-title">
        <h1 id="public-gift-title" class="h3 mb-4 text-break">
            {{ item?.book.title ?? 'Libro para regalar' }}
        </h1>
        <RouterLink
            :to="{ name: 'home' }"
            class="d-inline-block mb-3"
            :aria-disabled="isGiftActionBusy"
            @click="isGiftActionBusy && $event.preventDefault()"
        >
            Volver a los libros para regalar
        </RouterLink>

        <p v-if="loading" role="status">
            Cargando libro...
        </p>

        <div
            v-if="loadingError"
            class="alert alert-danger"
            role="alert"
        >
            <p class="mb-2">{{ loadingError }}</p>

            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="isGiftActionBusy"
                @click="loadItem"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <div
            v-if="unavailable"
            class="alert alert-secondary"
            role="status"
        >
            Este ejemplar ya no está disponible para regalo
            o la publicación no existe.
        </div>

        <div
            v-if="actionError"
            class="alert alert-danger"
            role="alert"
        >
            {{ actionError }}
        </div>

        <div
            v-if="notice"
            class="alert alert-success"
            role="status"
        >
            {{ notice }}
        </div>

        <template v-if="item">
            <BookDetails
                :key="item.id"
                :book="item.book"
                class="mb-4"
            />

            <section
                class="border-top pt-4"
                aria-labelledby="public-gift-owner-title"
            >
                <h2 id="public-gift-owner-title" class="h5 mb-3">
                    Disponible para regalo
                </h2>

                <p class="mb-1 text-break">
                    <strong>Lo ofrece:</strong>
                    {{ item.owner.name }}
                </p>

                <p class="mb-4 text-break">
                    <strong>Ciudad:</strong>
                    {{ item.owner.city || 'Ciudad sin especificar' }}
                </p>

                <div v-if="!currentUser">
                    <p>
                        Ingresá o creá una cuenta para solicitar
                        este libro.
                    </p>

                    <div class="d-flex flex-wrap gap-2">
                        <RouterLink
                            :to="{
                                name: 'login',
                                query: authenticationQuery,
                            }"
                            class="btn btn-primary"
                            :aria-disabled="isGiftActionBusy"
                            @click="isGiftActionBusy && $event.preventDefault()"
                        ><span class="button-label">Ingresar</span></RouterLink>

                        <RouterLink
                            :to="{
                                name: 'register',
                                query: authenticationQuery,
                            }"
                            class="btn btn-outline-primary"
                            :aria-disabled="isGiftActionBusy"
                            @click="isGiftActionBusy && $event.preventDefault()"
                        ><span class="button-label">Crear cuenta</span></RouterLink>
                    </div>
                </div>

                <div v-else-if="isOwnedByCurrentUser">
                    <p>Este ejemplar pertenece a tu biblioteca.</p>

                    <RouterLink
                        :to="{
                            name: 'library-item',
                            params: {
                                libraryItemId: item.id,
                            },
                        }"
                        class="btn btn-outline-primary"
                        :aria-disabled="isGiftActionBusy"
                        @click="isGiftActionBusy && $event.preventDefault()"
                    ><span class="button-label">Ver mi ejemplar</span></RouterLink>
                </div>

                <div v-else>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="isGiftActionBusy || requestSent || item.is_reserved"
                        @click="sendRequest"
                    >
                        <span class="button-label">{{ saving
                            ? 'Enviando solicitud...'
                            : item.is_reserved && !requestSent
                                ? 'Reservado'
                            : requestSent
                                ? 'Solicitud enviada'
                                : 'Solicitar regalo' }}</span>
                    </button>
                    <MessageUserButton v-if="requestSent" :user-id="item.owner.id" :disabled="isGiftActionBusy" />
                    </div>

                    <p class="small mt-3 mb-0">
                        {{ item.is_reserved
                            ? 'El ejemplar está reservado hasta que se resuelva la solicitud y la entrega.'
                            : 'Al solicitar el regalo, el ejemplar queda reservado. El propietario debe aceptar la solicitud para coordinar la entrega.' }}
                    </p>

                    <RouterLink
                        v-if="requestSent"
                        :to="{ name: 'circle' }"
                        class="d-inline-block mt-3"
                        :aria-disabled="isGiftActionBusy"
                        @click="isGiftActionBusy && $event.preventDefault()"
                    >
                        Ver tus solicitudes en Tu Círculo
                    </RouterLink>
                </div>
            </section>
        </template>
    </section>
</template>
