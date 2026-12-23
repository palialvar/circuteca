<script>
import { RouterLink } from 'vue-router';
import CircleBookList from '../components/CircleBookList.vue';
import PublicGiftSearchForm from '../components/PublicGiftSearchForm.vue';
import PaginationControls from '../components/PaginationControls.vue';
import { api } from '../api';
import { requestBook } from '../services/bookRequests';

export default {
    name: 'CircleBooksPage',

    components: {
        RouterLink,
        CircleBookList,
        PublicGiftSearchForm,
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
            query: '',
            activeQuery: '',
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
                this.query = '';
                this.activeQuery = '';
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
        search() {
            if (this.isCircleLibraryBusy) return;
            this.activeQuery = this.query.trim();
            this.loadBooks(1);
        },
        clearSearch() {
            if (this.isCircleLibraryBusy) return;
            this.query = '';
            this.search();
            this.$nextTick(() => this.$refs.searchForm?.focusInput());
        },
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
                if (this.activeQuery) parameters.set('q', this.activeQuery);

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
        <h1 id="circle-books-title" class="h3 mb-4">{{ person ? 'Biblioteca de ' + person.name : 'Biblioteca' }}</h1>
        <RouterLink
            :to="{ name: 'circle' }"
            class="d-inline-block mb-3"
            :aria-disabled="isCircleLibraryBusy"
            @click="isCircleLibraryBusy && $event.preventDefault()"
        >
            Volver a Tu Círculo
        </RouterLink>

        <div class="circle-library-filters">
            <PublicGiftSearchForm
                ref="searchForm"
                v-model="query"
                id-prefix="circle-library"
                label="Título o autor"
                search-label="Buscar en esta biblioteca"
                :disabled="isCircleLibraryBusy"
                :can-clear="Boolean(query || activeQuery)"
                @search="search"
                @clear="clearSearch"
            />
            <div class="availability-filter">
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
                        Todos
                    </option>
                    <option value="available_for_loan_and_gift">
                        Préstamo y Regalo
                    </option>

                    <option value="available_for_loan">
                        Disponible préstamo
                    </option>

                </select>
            </div>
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
            Cargando biblioteca...
        </p>

        <template v-else-if="loaded">
            <p v-if="!items.length" role="status">
                {{ activeQuery ? 'No hay libros que coincidan con esta búsqueda y disponibilidad.' : availability === 'all'
                    ? 'Esta persona no tiene libros visibles en su biblioteca.'
                    : 'No hay libros disponibles con este filtro.' }}
            </p>

            <CircleBookList
                v-else
                :items="items"
                :can-request="true"
                :owner-id="person?.id"
                :busy="isCircleLibraryBusy"
                @request="sendBookRequest"
            />

            <PaginationControls
                :page="page"
                :last-page="lastPage"
                :disabled="isCircleLibraryBusy"
                label="Páginas de la biblioteca"
                @page-change="loadBooks"
            />
        </template>
    </section>
</template>

<style scoped>
.circle-library-filters {
    display: grid;
    grid-template-columns: minmax(0, 450px) minmax(0, 320px);
    align-items: start;
    gap: 24px;
    margin-bottom: 24px;
}
@media (max-width: 767px) {
    .circle-library-filters { grid-template-columns: minmax(0, 1fr); gap: 16px; }
}
.availability-filter {
    width: 320px;
    max-width: 100%;
}
</style>
