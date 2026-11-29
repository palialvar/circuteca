<script>
import { RouterLink } from 'vue-router';
import PaginationControls from '../components/PaginationControls.vue';
import PublicGiftList from '../components/PublicGiftList.vue';
import PublicGiftSearchForm from '../components/PublicGiftSearchForm.vue';
import { getPublicGifts } from '../services/publicGifts.js';
import { getAuthState, subscribeToAuthChanges } from '../services/auth';

export default {
    name: 'GiftCatalogPage',

    components: {
        RouterLink,
        PaginationControls,
        PublicGiftList,
        PublicGiftSearchForm,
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
        };
    },

    computed: {
        canClearSearch() {
            return Boolean(this.query || this.activeQuery);
        },

        resultsCountLabel() {
            return this.total === 1
                ? '1 libro disponible'
                : this.total + ' libros disponibles';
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

    beforeRouteLeave() {
        return !this.loading;
    },

    beforeRouteUpdate() {
        return !this.loading;
    },

    methods: {
        search() {
            if (this.loading) return;

            this.activeQuery = this.query.trim();

            return this.loadGifts(1);
        },

        async clearSearch() {
            if (this.loading) return;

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
    <section class="gift-catalog" aria-labelledby="gift-catalog-title">
        <header class="catalog-header">
            <div class="catalog-title-group">
                <h1 id="gift-catalog-title">Libros para regalar</h1>
                <img src="/regalo.png" class="catalog-title-icon" alt="" width="49" height="63">
            </div>

            <p class="mb-0">
                Descubrí libros que están buscando un nuevo estante.
            </p>
        </header>

        <div class="catalog-layout">
            <aside class="catalog-search" aria-labelledby="gift-search-title">
                <h2 id="gift-search-title">Buscar un libro</h2>
                <PublicGiftSearchForm
                    ref="searchForm"
                    v-model="query"
                    :loading="loading"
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
                >
                    Registrarse para acceder a los libros
                </RouterLink>
            </aside>

            <div class="catalog-results" :aria-busy="loading">
                <div v-if="error" class="alert alert-danger" role="alert">
                    <p class="mb-2">{{ error }}</p>

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :disabled="loading"
                        @click="loadGifts(requestedPage)"
                    >
                        Reintentar
                    </button>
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
                        >
                            Ver todos los regalos
                        </button>
                    </div>

                    <template v-else>
                        <PublicGiftList
                            :items="items"
                            :disabled="loading"
                            :viewer-id="user?.id ?? null"
                        />

                        <PaginationControls
                            :page="page"
                            :last-page="lastPage"
                            :disabled="loading"
                            label="Páginas de libros disponibles para regalo"
                            @page-change="loadGifts"
                        />
                    </template>
                </template>
            </div>
        </div>
    </section>
</template>

<style scoped>
.catalog-header {
    margin-bottom: 32px;
}

.catalog-title-group {
    display: flex;
    align-items: center;
    gap: 28px;
    margin-bottom: 16px;
}

.catalog-title-group h1 {
    min-width: 0;
    margin: 0;
    font-size: 2.5rem;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.catalog-title-icon {
    flex-shrink: 0;
    width: auto;
    height: 63px;
    object-fit: contain;
}

.catalog-layout {
    display: grid;
    grid-template-columns: minmax(0, 7fr) minmax(280px, 3fr);
    grid-template-areas: 'results search';
    align-items: start;
    gap: 56px;
}

.catalog-search {
    grid-area: search;
    min-width: 0;
}

.catalog-search h2 {
    margin: 0 0 44px;
    font-size: 1.75rem;
    font-weight: 600;
    text-align: center;
}

.catalog-results {
    grid-area: results;
    min-width: 0;
}

.catalog-register {
    display: block;
    width: 100%;
    margin-top: 24px;
    margin-inline: auto;
    white-space: normal;
}

.catalog-search {
    display: flex;
    flex-direction: column;
}

.catalog-register {
    align-self: center;
}

.catalog-results-count {
    margin-bottom: 20px;
}

.gift-catalog :deep(.btn) {
    border-radius: 10px;
}

.empty-results {
    padding: 24px;
    border-radius: 10px;
    background: var(--circuteca-surface);
}

@media (max-width: 991px) {
    .catalog-layout {
        grid-template-columns: minmax(0, 1fr);
        grid-template-areas: 'search' 'results';
        gap: 24px;
    }

    .catalog-title-group {
        gap: 16px;
    }

    .catalog-title-group h1 {
        font-size: clamp(1.75rem, 8vw, 2.5rem);
    }

    .catalog-title-icon {
        height: 60px;
    }

    .catalog-search h2 {
        margin-bottom: 20px;
        font-size: 1.5rem;
        text-align: left;
    }
}
</style>
