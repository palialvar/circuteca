<script>
import BookList from '../components/BookList.vue';
import LibraryFilters from '../components/LibraryFilters.vue';
import PaginationControls from '../components/PaginationControls.vue';
import AddBookPanel from '../components/AddBookPanel.vue';
import AddBookDialog from '../components/AddBookDialog.vue';
import LibraryScrollArea from '../components/LibraryScrollArea.vue';
import RemoveBookDialog from '../components/RemoveBookDialog.vue';
import GiftCatalogPanel from '../components/GiftCatalogPanel.vue';
import {
    loadBookCollections,
    loadLibraryPage,
    removeBook,
    updateLibraryBook,
} from '../services/books';

export default {
    name: 'CollectionPage',

    components: {
        BookList,
        LibraryFilters,
        PaginationControls,
        AddBookPanel,
        AddBookDialog,
        LibraryScrollArea,
        RemoveBookDialog,
        GiftCatalogPanel,
    },

    props: {
        collection: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            library: [],
            wishlist: [],
            loading: true,
            loaded: false,
            loadFailed: false,
            removing: false,
            updating: false,
            searching: false,
            saving: false,
            error: '',
            notice: '',
            selected: null,
            addBookOpen: false,
            pendingRemoval: null,

            page: 1,
            requestedPage: 1,
            lastPage: 1,
            total: 0,

            filters: {
                q: '',
                author: '',
                genre: '',
                withoutGenre: false,
            },

            filterOptions: {
                authors: [],
                genres: [],
                has_without_genre: false,
            },
        };
    },

    computed: {
        currentCollection() {
            return this.collection;
        },

        visibleBooks() {
            return this.currentCollection === 'library'
                ? this.library
                : this.wishlist;
        },

        isCollectionBusy() {
            return this.loading
                || this.removing
                || this.updating
                || this.searching
                || this.saving;
        },

        hasActiveFilters() {
            return this.filters.q !== '' || this.filters.author !== ''
                || this.filters.genre !== ''
                || this.filters.withoutGenre;
        },
    },

    watch: {
        collection() {
            this.pendingRemoval = null;
            this.selected = null;
            this.addBookOpen = false;
            this.load();
        },
    },

    mounted() {
        this.load();
    },

    beforeRouteUpdate() {
        return !this.isCollectionBusy && !this.$refs.giftCatalog?.isBusy;
    },

    beforeRouteLeave() {
        return !this.isCollectionBusy && !this.$refs.giftCatalog?.isBusy;
    },

    methods: {
        clearFeedback() {
            this.error = '';
            this.notice = '';
        },

        applyLibraryPage(result) {
            this.library = result.items;
            this.page = result.page;
            this.requestedPage = result.page;
            this.lastPage = result.last_page;
            this.total = result.total;
            this.filterOptions = result.filter_options;
        },

        async load() {
            this.loading = true;
            this.loadFailed = false;
            this.clearFeedback();

            try {
                const collections = await loadBookCollections();

                this.filters = {
                    q: '',
                    author: '',
                    genre: '',
                    withoutGenre: false,
                };

                this.applyLibraryPage(collections.libraryPage);
                this.wishlist = collections.wishlist;
                this.loaded = true;
            } catch (problem) {
                this.error = problem.message;
                this.loadFailed = true;
            } finally {
                this.loading = false;
            }
        },

        async loadLibrary(page = 1) {
            this.loading = true;
            this.loadFailed = false;
            this.requestedPage = page;
            this.error = '';

            try {
                let result = await loadLibraryPage({
                    ...this.filters,
                    page,
                });

                if (result.page > result.last_page) {
                    this.requestedPage = result.last_page;

                    result = await loadLibraryPage({
                        ...this.filters,
                        page: result.last_page,
                    });
                }

                this.applyLibraryPage(result);
            } catch (problem) {
                this.error = problem.message;
                this.loadFailed = true;
            } finally {
                this.loading = false;
            }
        },

        changeFilters(filters) {
            if (this.isCollectionBusy) return;

            this.filters = { ...filters };
            this.clearFeedback();

            return this.loadLibrary(1);
        },

        changePage(page) {
            if (
                this.isCollectionBusy
                || page === this.page
                || page < 1
                || page > this.lastPage
            ) {
                return;
            }

            this.clearFeedback();

            return this.loadLibrary(page);
        },

        retry() {
            if (this.isCollectionBusy) return;

            if (this.loaded && this.currentCollection === 'library') {
                return this.loadLibrary(this.requestedPage);
            }

            return this.load();
        },

        requestRemoval(item) {
            if (this.isCollectionBusy || this.pendingRemoval) return;
            this.pendingRemoval = { item, destination: this.currentCollection };
        },

        cancelRemoval() {
            if (!this.removing) this.pendingRemoval = null;
        },

        async confirmRemoval() {
            const pending = this.pendingRemoval;
            if (!pending || this.isCollectionBusy) return;
            if (pending.destination !== this.currentCollection) {
                this.pendingRemoval = null;
                return;
            }
            await this.remove(pending.item);
            this.pendingRemoval = null;
        },

        async remove(item) {
            if (this.isCollectionBusy) return;

            const destination = this.currentCollection;

            this.removing = true;
            this.clearFeedback();

            try {
                await removeBook(destination, item.id);

                this.notice = destination === 'library'
                    ? 'Quitaste el libro de tu biblioteca.'
                    : 'Quitaste el libro de tu wishlist.';

                if (destination === 'library') {
                    await this.loadLibrary(this.page);
                } else {
                    this.wishlist = this.wishlist.filter(
                        (entry) => entry.id !== item.id
                    );
                }
            } catch (problem) {
                this.error = problem.message;
            } finally {
                this.removing = false;
            }
        },

        async updateLibraryField(item, field, value) {
            if (this.isCollectionBusy || value === item[field]) return;

            this.updating = true;
            this.clearFeedback();

            try {
                const updated = await updateLibraryBook(
                    item.id,
                    { [field]: value }
                );

                this.library = this.library.map(
                    (entry) => entry.id === item.id ? updated : entry
                );

                this.notice = field === 'rating'
                    ? 'Actualizaste el puntaje del libro.'
                    : 'Actualizaste el estado del libro.';
            } catch (problem) {
                this.error = problem.message;
            } finally {
                this.updating = false;
            }
        },

        updateStatus(item, status) {
            return this.updateLibraryField(
                item,
                'reading_status',
                status
            );
        },

        updateRating(item, rating) {
            return this.updateLibraryField(item, 'rating', rating);
        },

        updateAvailability(item, status) {
            if (this.isCollectionBusy) return;

            if (status === 'loaned') {
                return this.$router.push({
                    name: 'library-item',
                    params: {
                        libraryItemId: item.id,
                    },
                    query: {
                        action: 'loan',
                    },
                });
            }

            return this.updateLibraryField(
                item,
                'availability_status',
                status
            );
        },

        selectBook(book) {
            this.selected = book;

            if (!this.loadFailed) {
                this.clearFeedback();
            }
        },

        async added(item, destination) {
            this.selected = null;
            this.clearFeedback();

            this.notice = destination === 'library'
                ? 'Agregaste el libro a tu biblioteca.'
                : 'Agregaste el libro a tu wishlist.';

            if (destination === 'library') {
                await this.loadLibrary(1);
            } else {
                this.wishlist = [
                    item,
                    ...this.wishlist.filter(
                        (entry) => entry.id !== item.id
                    ),
                ];
            }

            this.addBookOpen = false;
        },
    },
};
</script>

<template>
    <section
        class="collection-page"
        :class="{ 'library-page': currentCollection === 'library' }"
        aria-label="Tus libros"
    >
        <header class="collection-heading">
            <h1 class="collection-title">
                {{ currentCollection === 'library' ? 'Tu Biblioteca' : 'Tu Wishlist' }}
            </h1>
            <img
                v-if="currentCollection === 'library'"
                src="/biblioteca.png"
                alt=""
                class="library-heading-icon"
                width="66"
                height="63"
                aria-hidden="true"
            >
            <span v-else class="wishlist-heading-icons" aria-hidden="true">
                <img
                    src="/marcador-prestado.png"
                    alt=""
                    width="54"
                    height="63"
                >
                <img
                    src="/regalo.png"
                    alt=""
                    width="49"
                    height="63"
                >
            </span>
        </header>

        <div class="collection-layout library-layout">
            <LibraryFilters
                v-if="currentCollection === 'library' && loaded"
                :authors="filterOptions.authors"
                :query="filters.q"
                :genres="filterOptions.genres"
                :has-without-genre="filterOptions.has_without_genre"
                :author="filters.author"
                :genre="filters.genre"
                :without-genre="filters.withoutGenre"
                :disabled="isCollectionBusy"
                @change="changeFilters"
            />

            <div class="collection-content">

                <div
                    v-if="notice"
                    class="alert alert-success"
                    role="status"
                >
                    {{ notice }}
                </div>

                <div
                    v-if="error"
                    class="alert alert-danger"
                    role="alert"
                >
                    <p class="mb-0">{{ error }}</p>

                    <button
                        v-if="loadFailed"
                        type="button"
                        class="btn btn-outline-secondary mt-3"
                        :disabled="isCollectionBusy"
                        @click="retry"
                    ><span class="button-label">Reintentar</span></button>
                </div>

                <p v-if="loading" role="status">
                    Cargando tus libros...
                </p>

                <template v-else-if="loaded && !loadFailed">
                    <div v-if="currentCollection === 'wishlist' && wishlist.length" class="wishlist-add-row">
                        <span>Agregar libros</span>
                        <button type="button" class="add-book-mobile wishlist-add-button"
                            aria-label="Agregar un libro" aria-haspopup="dialog" aria-controls="add-book-dialog"
                            :aria-expanded="addBookOpen" :disabled="isCollectionBusy" @click="addBookOpen = true">
                            <img src="/add-book-mobile.png" alt="" width="56" height="56" aria-hidden="true">
                        </button>
                    </div>
                    <p
                        v-if="currentCollection === 'library'"
                        class="result-count mb-3"
                        role="status"
                    >
                        {{ total }}
                        {{ total === 1 ? 'ejemplar encontrado' : 'ejemplares encontrados' }}.
                    </p>

                    <p
                        v-if="currentCollection === 'library' && !visibleBooks.length"
                        role="status"
                    >
                        {{
                            hasActiveFilters
                                ? 'No hay libros que coincidan con estos filtros.'
                                : 'Todavía no agregaste libros a tu biblioteca.'
                        }}
                    </p>

                    <LibraryScrollArea
                        v-else
                        :class="{ 'empty-wishlist-scroll': currentCollection === 'wishlist' && !visibleBooks.length }"
                        :visible-items="currentCollection === 'wishlist' ? 3 : 4"
                        :scroll-on-mobile="currentCollection === 'wishlist'"
                        :list-selector="currentCollection === 'library' ? '.library-list' : '.wishlist-list'"
                        :label="currentCollection === 'library' ? 'Ejemplares de Tu Biblioteca' : 'Libros de Tu Wishlist'"
                    >
                        <BookList
                            :items="visibleBooks"
                            :kind="currentCollection"
                            :busy="isCollectionBusy"
                            @remove="requestRemoval"
                            @status-change="updateStatus"
                            @availability-change="updateAvailability"
                            @rating-change="updateRating"
                        />
                    </LibraryScrollArea>

                    <PaginationControls
                        v-if="currentCollection === 'library'"
                        :page="page"
                        :last-page="lastPage"
                        :disabled="isCollectionBusy"
                        label="Páginas de Tu Biblioteca"
                        @page-change="changePage"
                    />
                </template>

                <button
                    v-if="!(currentCollection === 'wishlist' && loaded && !loadFailed && wishlist.length)"
                    type="button"
                    class="add-book-mobile"
                    :class="{ 'empty-wishlist-add': currentCollection === 'wishlist' && loaded && !loadFailed && !wishlist.length }"
                    aria-label="Agregar un libro"
                    aria-haspopup="dialog"
                    aria-controls="add-book-dialog"
                    :aria-expanded="addBookOpen"
                    :disabled="isCollectionBusy"
                    @click="addBookOpen = true"
                >
                    <img src="/add-book-mobile.png" alt="" width="56" height="56" aria-hidden="true">
                </button>
            </div>

            <AddBookDialog
                v-model="addBookOpen"
                :busy="isCollectionBusy"
            >
                <AddBookPanel
                    :selected="selected"
                    :disabled="loading || !loaded || removing || updating || saving"
                    :busy="isCollectionBusy"
                    @select="selectBook"
                    @added="added"
                    @cancel="selected = null"
                    @search-busy="searching = $event"
                    @save-busy="saving = $event"
                    @manual-navigation="addBookOpen = false"
                />
            </AddBookDialog>
        </div>

        <section
            v-if="currentCollection === 'wishlist'"
            class="wishlist-gifts"
            aria-labelledby="wishlist-gifts-title"
        >
            <h2 id="wishlist-gifts-title">Libros para regalar</h2>
            <GiftCatalogPanel ref="giftCatalog" nested />
        </section>

        <RemoveBookDialog
            v-if="pendingRemoval"
            :title="pendingRemoval.item.book?.title || 'Libro sin título'"
            :collection="pendingRemoval.destination"
            :busy="removing"
            @confirm="confirmRemoval"
            @cancel="cancelRemoval"
        />

    </section>
</template>

<style scoped>
.collection-heading {
    display: flex;
    align-items: center;
    gap: 28px;
    margin-bottom: 32px;
}

.collection-heading h1 {
    min-width: 0;
    margin: 0;
    overflow-wrap: anywhere;
}

.collection-title {
    color: var(--circuteca-text);
    font-size: 2.5rem;
    font-weight: 800;
}

.library-heading-icon {
    display: block;
    width: 66px;
    height: 63px;
    object-fit: contain;
}

.wishlist-heading-icons {
    display: flex;
    align-items: center;
    flex-shrink: 0;
    gap: 16px;
}

.wishlist-heading-icons img {
    display: block;
    height: 63px;
    object-fit: contain;
}

.library-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 386px;
    align-items: start;
    gap: 40px;
}

.collection-content {
    min-width: 0;
}

.wishlist-gifts {
    margin-top: 48px;
}

.wishlist-gifts > h2 {
    margin: 0 0 28px;
    font-weight: 700;
}

.result-count {
    font-size: 0.875rem;
}

.wishlist-add-row,
.add-book-mobile {
    display: none;
}

@media (max-width: 991px) {
    .collection-page {
        padding-bottom: 88px;
    }

    .collection-page:not(.library-page) :deep(.library-scroll-area),
    .wishlist-gifts :deep(.catalog-results) {
        padding-inline: 0;
        overflow-y: auto;
        scrollbar-gutter: stable both-edges;
    }

    .collection-page:not(.library-page) :deep(.empty-wishlist-scroll) {
        scrollbar-gutter: auto;
        overflow: visible;
    }

    .library-layout {
        display: block;
    }

    .collection-heading {
        justify-content: flex-start;
        gap: 16px;
        margin-bottom: 28px;
    }

    .collection-title {
        font-size: clamp(1.75rem, 8vw, 2.5rem);
    }

    .wishlist-heading-icons {
        gap: 12px;
    }

    .wishlist-heading-icons img {
        width: auto;
        height: 49px;
    }

    .library-heading-icon {
        flex-shrink: 0;
        width: 60px;
        height: 60px;
    }

    .add-book-mobile {
        position: fixed;
        right: max(18px, env(safe-area-inset-right));
        bottom: calc(var(--circuteca-mobile-nav-height) + 12px);
        z-index: 100;
        display: grid;
        place-items: center;
        width: 56px;
        height: 56px;
        padding: 0;
        border: 0;
        border-radius: 50%;
        background: transparent;
        cursor: pointer;
        filter: drop-shadow(0 3px 4px rgb(48 53 42 / 25%));
    }

    .add-book-mobile img {
        display: block;
        width: 56px;
        height: 56px;
    }

    .add-book-mobile.empty-wishlist-add {
        position: static;
        margin-top: 16px;
        margin-inline: auto;
    }

    .wishlist-add-row {
        display: flex;
        align-items: center;
        justify-content: flex-start;
        gap: 16px;
        margin-bottom: 20px;
        font-size: 1.125rem;
    }

    .add-book-mobile.wishlist-add-button {
        position: static;
        flex-shrink: 0;
    }

    .add-book-mobile:focus-visible {
        outline: 3px solid var(--circuteca-green);
        outline-offset: 4px;
    }

    .add-book-mobile:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

}

.library-page .collection-heading {
    gap: 40px;
    margin: 0 0 30px 4px;
}

.library-page .collection-title {
    font-weight: 700;
    line-height: 58px;
}

.library-page :deep(.library-filters) {
    margin: 0 0 17px 4px !important;
}

.library-page .result-count {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px !important;
    overflow: hidden;
    clip-path: inset(50%);
}

.library-page :deep(.library-list) {
    gap: 38px;
}

.library-page :deep(.library-scroll-area) {
    margin-right: 0;
    padding-right: 20px;
}

@media (min-width: 992px) {
    .collection-page.library-page .library-layout {
        row-gap: 0;
    }

    .library-page :deep(.library-filters) {
        grid-column: 1;
        grid-row: 1;
        margin-right: calc(20px + var(--circuteca-scrollbar-size)) !important;
    }

    .library-page .collection-content {
        grid-column: 1;
        grid-row: 2;
    }

    .library-page :deep(.add-book-sidebar) {
        grid-column: 2;
        grid-row: 2;
        padding-top: 0;
    }
}

@media (min-width: 992px) and (max-width: 1279px) {
    .collection-page .library-layout {
        grid-template-columns: minmax(0, 1fr) 300px;
        gap: 28px;
    }

}

@media (max-width: 991px) {
    .library-page .collection-heading {
        gap: 37px;
        margin: 0 14px 21px 18px;
    }

    .library-page .collection-title {
        font-size: clamp(30px, 9.7vw, 40px);
        white-space: nowrap;
        line-height: 58px;
    }

    .library-page .library-heading-icon {
        width: 66px;
        height: 63px;
    }

    .library-page .library-layout {
        display: block;
    }

    .library-page :deep(.library-filters) {
        margin: 0 0 20px 4px !important;
    }

    .library-page :deep(.library-list) {
        gap: 22px;
    }

    .library-page :deep(.library-scroll-area) {
        padding-right: 0;
    }

    .collection-page .add-book-mobile, .collection-page .add-book-mobile img {
        width: 40px;
        height: 40px;
    }

    .collection-page .add-book-mobile {
        right: 12px;
        bottom: calc(var(--circuteca-mobile-nav-height) + 12px);
    }

    .library-page .add-book-mobile {
        bottom: calc(var(--circuteca-mobile-nav-height) + 56px);
    }

}

@media (max-width: 389px) {
    .library-page .collection-heading {
        gap: 18px;
        margin-left: 4px;
    }

    .library-page .library-heading-icon {
        width: 55px;
        height: 55px;
    }

}
</style>
