<script>
import { RouterLink } from 'vue-router';
import CircleBookList from '../components/CircleBookList.vue';
import PaginationControls from '../components/PaginationControls.vue';
import { api } from '../api';
import { requestBook } from '../services/bookRequests';

export default {
    name: 'CircleBooksPage',

    components: {
        RouterLink,
        CircleBookList,
        PaginationControls,
    },

    props: {
        userId: { type: String, required: true },
    },

    data() {
        return {
            person: null,
            items: [],
            availability: 'all',
            page: 1,
            requestedPage: 1,
            lastPage: 1,
            loading: false,
            loaded: false,
            error: '',
            saving: false,
            notice: '',
            actionError: '',
        };
    },

    computed: {
        isCircleLibraryBusy() {
            return this.loading || this.saving;
        },
    },

    watch: {
        userId: {
            immediate: true,
            handler() {
                this.person = null;
                this.items = [];
                this.availability = 'all';
                this.page = 1;
                this.requestedPage = 1;
                this.lastPage = 1;
                this.notice = '';
                this.actionError = '';

                this.loadBooks(1);
            },
        },
    },

    beforeRouteLeave() {
        return !this.isCircleLibraryBusy;
    },

    beforeRouteUpdate() {
        return !this.isCircleLibraryBusy;
    },

    methods: {
        async sendBookRequest(item, type) {
            if (this.isCircleLibraryBusy || item.request_status === 'pending') {
                return;
            }

            const allowedStatuses = type === 'loan'
                ? [
                    'available_for_loan',
                    'available_for_loan_and_gift',
                ]
                : type === 'gift'
                    ? [
                        'available_for_gift',
                        'available_for_loan_and_gift',
                    ]
                    : [];

            if (!allowedStatuses.includes(item.availability_status)) {
                return;
            }

            this.saving = true;
            this.actionError = '';
            this.notice = '';

            let refresh = false;

            try {
                const response = await requestBook(item.id, type);

                item.request_status = response.request.status;
                this.notice = response.message;
            } catch (problem) {
                this.actionError = problem.message;

                refresh = [403, 404, 409].includes(problem.status);
            } finally {
                this.saving = false;
            }

            if (refresh) {
                await this.loadBooks(this.page);
            }
        },

        async loadBooks(page = 1) {
            if (this.isCircleLibraryBusy) return;

            this.loading = true;
            this.loaded = false;
            this.error = '';
            this.items = [];
            this.requestedPage = page;

            try {
                const parameters = new URLSearchParams({
                    availability: this.availability,
                    page: String(page),
                });

                const response = await api(
                    '/circle/'
                    + encodeURIComponent(this.userId)
                    + '/books?'
                    + parameters.toString()
                );

                this.person = response.person;
                this.items = response.items;
                this.page = response.page;
                this.lastPage = response.last_page;
                this.loaded = true;
            } catch (problem) {
                this.error = problem.message;

                if ([403, 404].includes(problem.status)) {
                    this.person = null;
                }
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>

<template>
    <section aria-labelledby="circle-books-title">
        <h1 id="circle-books-title" class="h3 mb-4">Libros disponibles</h1>
        <RouterLink
            :to="{ name: 'circle' }"
            class="d-inline-block mb-3"
            :aria-disabled="isCircleLibraryBusy"
            @click="isCircleLibraryBusy && $event.preventDefault()"
        >
            Volver a Tu Círculo
        </RouterLink>

        <p v-if="person" class="mb-4">
            {{ person.name }}
        </p>

        <div class="availability-filter mb-4">
            <label
                for="circle-availability"
                class="form-label"
            >
                Disponibilidad
            </label>

            <select
                id="circle-availability"
                v-model="availability"
                class="form-select"
                :disabled="isCircleLibraryBusy"
                @change="loadBooks(1)"
            >
                <option value="all">
                    Préstamo y regalo
                </option>

                <option value="available_for_loan">
                    Disponible préstamo
                </option>

                <option value="available_for_gift">
                    Disponible regalo
                </option>
            </select>
        </div>

        <div
            v-if="notice"
            class="alert alert-success"
            role="status"
        >
            {{ notice }}
        </div>

        <div
            v-if="actionError"
            class="alert alert-danger"
            role="alert"
        >
            {{ actionError }}
        </div>

        <div
            v-if="error"
            class="alert alert-danger"
            role="alert"
        >
            <p class="mb-2">{{ error }}</p>

            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="isCircleLibraryBusy"
                @click="loadBooks(requestedPage)"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <p v-if="loading" role="status">
            Cargando libros disponibles...
        </p>

        <template v-else-if="loaded">
            <p v-if="!items.length" role="status">
                {{ availability === 'all'
                    ? 'Esta persona no tiene libros disponibles para préstamo o regalo.'
                    : 'No hay libros disponibles con este filtro.' }}
            </p>

            <CircleBookList
                v-else
                :items="items"
                :can-request="true"
                :busy="isCircleLibraryBusy"
                @request="sendBookRequest"
            />

            <PaginationControls
                :page="page"
                :last-page="lastPage"
                :disabled="isCircleLibraryBusy"
                label="Páginas de libros disponibles"
                @page-change="loadBooks"
            />
        </template>
    </section>
</template>

<style scoped>
.availability-filter {
    width: 320px;
    max-width: 100%;
}
</style>
