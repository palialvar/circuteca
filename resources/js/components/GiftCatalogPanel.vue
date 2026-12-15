<script>
import { RouterLink } from 'vue-router';
import PaginationControls from './PaginationControls.vue';
import PublicGiftList from './PublicGiftList.vue';
import PublicGiftSearchForm from './PublicGiftSearchForm.vue';
import { getPublicGifts } from '../services/publicGifts.js';
import { getAuthState, subscribeToAuthChanges } from '../services/auth';
import { requestBook } from '../services/bookRequests.js';

export default {
    name: 'GiftCatalogPanel',

    components: {
        RouterLink,
        PaginationControls,
        PublicGiftList,
        PublicGiftSearchForm,
    },

    props: {
        nested: { type: Boolean, default: false },
    },

    data() {
        return {
            user: getAuthState().user,
            unsubscribeAuth: null,
            query: '',
            activeQuery: '',
            items: [],
            page: 1,
            requestedPage: 1,
            lastPage: 1,
            total: 0,
            loading: false,
            loaded: false,
            error: '',
            errors: {},
            requestingId: null,
            requestError: '',
            requestNotice: '',
        };
    },

    computed: {
        isBusy() {
            return this.loading || this.requestingId !== null;
        },

        canClearSearch() {
            return Boolean(this.query || this.activeQuery);
        },

        resultsCountLabel() {
            return this.total === 1
                ? '1 libro en el catálogo:'
                : this.total + ' libros en el catálogo:';
        },
    },

    mounted() {
        this.unsubscribeAuth = subscribeToAuthChanges((state) => {
            this.user = state.user;
        });
        this.loadGifts(1);
    },

    beforeUnmount() {
        this.unsubscribeAuth?.();
    },

    methods: {
        async requestGift(item) {
            if (!this.user || this.loading || this.requestingId !== null
                || item.is_reserved || item.owner.id === this.user.id) return;

            this.requestingId = item.id;
            this.requestError = '';
            this.requestNotice = '';
            try {
                const response = await requestBook(item.id, 'gift');
                item.is_reserved = true;
                item.requested_by_viewer = true;
                this.requestNotice = response.message;
            } catch (problem) {
                this.requestError = problem.message;
                if ([404, 409].includes(problem.status)) await this.loadGifts(this.page);
            } finally {
                this.requestingId = null;
            }
        },

        search() {
            if (this.loading || this.requestingId !== null) return;

            this.activeQuery = this.query.trim();

            return this.loadGifts(1);
        },

        async clearSearch() {
            if (this.loading || this.requestingId !== null) return;

            this.query = '';
            this.activeQuery = '';

            await this.loadGifts(1);
            await this.$nextTick();

            this.$refs.searchForm?.focusInput();
        },

        async loadGifts(page = 1) {
            if (this.loading) return;

            this.loading = true;
            this.loaded = false;
            this.error = '';
            this.errors = {};
            this.items = [];
            this.total = 0;
            this.requestedPage = page;

            try {
                const response = await getPublicGifts(
                    this.activeQuery,
                    page
                );

                this.items = response.items;
                this.page = response.page;
                this.lastPage = response.last_page;
                this.total = response.total;
                this.loaded = true;
            } catch (problem) {
                this.error = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>

<template>
        <div class="catalog-layout">
            <aside class="catalog-search" aria-labelledby="gift-search-title">
                <component :is="nested ? 'h3' : 'h2'" id="gift-search-title" class="catalog-search-title">Buscar un libro en el Catálogo Público</component>
                <PublicGiftSearchForm
                    ref="searchForm"
                    v-model="query"
                    :loading="loading || requestingId !== null"
                    :can-clear="canClearSearch"
                    :error="errors.q?.[0] ?? ''"
                    @search="search"
                    @clear="clearSearch"
                />
                <RouterLink
                    v-if="!user"
                    :to="{ name: 'register', query: { redirect: '/' } }"
                    class="btn btn-primary catalog-register"
                    :aria-disabled="loading ? 'true' : undefined"
                    @click="loading && $event.preventDefault()"
                ><span class="button-label">Registrarse para acceder a los libros</span></RouterLink>
            </aside>

            <div class="catalog-results component-scrollbar" :aria-busy="loading">
                <div v-if="requestNotice" class="alert alert-success" role="status">
                    <p class="mb-2">{{ requestNotice }}</p>
                    <RouterLink :to="{ name: 'circle' }">Ver tus solicitudes en Tu Círculo</RouterLink>
                </div>
                <div v-if="requestError" class="alert alert-danger" role="alert">{{ requestError }}</div>
                <div v-if="error" class="alert alert-danger" role="alert">
                    <p class="mb-2">{{ error }}</p>

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :disabled="loading"
                        @click="loadGifts(requestedPage)"
                    ><span class="button-label">Reintentar</span></button>
                </div>

                <p v-if="loading" role="status">
                    Cargando libros disponibles para regalo...
                </p>

                <template v-else-if="loaded">
                    <p v-if="activeQuery" class="text-break mb-2">
                        Resultados para: <strong>{{ activeQuery }}</strong>
                    </p>

                    <p class="catalog-results-count small" role="status">
                        {{ resultsCountLabel }}
                    </p>

                    <div v-if="!items.length" class="empty-results">
                        <p class="mb-0">
                            {{ activeQuery
                                ? 'No encontramos libros disponibles para regalo con esa búsqueda.'
                                : 'Todavía no hay libros disponibles para regalo.' }}
                        </p>

                        <button
                            v-if="activeQuery"
                            type="button"
                            class="btn btn-outline-primary mt-3"
                            @click="clearSearch"
                        ><span class="button-label">Ver todos los regalos</span></button>
                    </div>

                    <template v-else>
                        <PublicGiftList
                            :items="items"
                            :heading-tag="nested ? 'h3' : 'h2'"
                            :disabled="loading || requestingId !== null"
                            :viewer-id="user?.id ?? null"
                            :requesting-id="requestingId"
                            @request-gift="requestGift"
                        />

                        <PaginationControls
                            :page="page"
                            :last-page="lastPage"
                            :disabled="loading || requestingId !== null"
                            label="Páginas de libros disponibles para regalo"
                            @page-change="loadGifts"
                        />
                    </template>
                </template>
            </div>
        </div>
</template>

<style scoped>
.catalog-layout {
    --catalog-count-line-height: 21px;
    --catalog-count-spacing: 20px;
    display: grid;
    grid-template-columns: minmax(0, 7fr) minmax(280px, 3fr);
    grid-template-areas: 'results search';
    align-items: start;
    gap: 56px;
}

.catalog-search {
    grid-area: search;
    min-width: 0;
    margin-top: calc(var(--catalog-count-line-height) + var(--catalog-count-spacing));
}

.catalog-search-title {
    margin: 0 0 44px;
    font-size: 1.75rem;
    font-weight: 600;
    text-align: left;
}

.catalog-results {
    grid-area: results;
    min-width: 0;
}

.catalog-register {
    display: block;
    width: 100%;
    margin-top: 24px;
    margin-inline: 0;
    white-space: normal;
}

.catalog-search {
    display: flex;
    flex-direction: column;
}

.catalog-register {
    align-self: flex-start;
}

.catalog-results-count {
    line-height: var(--catalog-count-line-height);
    margin-bottom: var(--catalog-count-spacing);
}

.catalog-layout :deep(.btn) {
    border-radius: 10px;
}

.empty-results {
    padding: 24px;
    border-radius: 10px;
    background: var(--circuteca-surface);
}

@media (max-width: 991px) {
    .catalog-search {
        margin-top: 0;
    }

    .catalog-layout {
        grid-template-columns: minmax(0, 1fr);
        grid-template-areas: 'search' 'results';
        gap: 24px;
    }

    .catalog-search-title {
        margin-bottom: 20px;
        font-size: 1.5rem;
        text-align: left;
    }
}
</style>
