<script>
import { focusFirstInvalid } from '../services/formFeedback';
import SearchResults from './SearchResults.vue';
import IsbnScannerDialog from './IsbnScannerDialog.vue';
import { searchBooks } from '../services/books';
export default {
    name: 'BookSearch',
    components: { SearchResults, IsbnScannerDialog },
    props: {
        disabled: { type: Boolean, default: false },
        compact: { type: Boolean, default: false },
        idPrefix: { type: String, default: 'book-search' },
    },
    emits: ['select', 'busy'],
    data() {
        return {
            query: '',
            activeQuery: '',
            results: [],
            loading: false,
            searched: false,
            error: '',
            warning: '',
            errors: {},
            page: 0,
            hasMore: false,
        };
    },
    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },
    methods: {
        searchScannedIsbn(isbn) {
            if (this.disabled || this.loading) return;
            this.query = isbn;
            this.run(0);
        },
        async run(targetPage = 0) {
            if (this.disabled || this.loading) return;

            if (targetPage === 0) {
                this.activeQuery = this.query.trim();
            }

            this.$emit('select', null);
            this.loading = true;
            this.searched = false;
            this.error = '';
            this.warning = '';
            this.errors = {};
            this.results = [];
            this.$emit('busy', true);

            try {
                const data = await searchBooks(this.activeQuery, targetPage);
                this.results = data.items;
                this.page = data.page;
                this.hasMore = data.has_more;
                this.warning = data.warning ?? '';
                this.searched = true;
            } catch (problem) {
                this.error = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.loading = false;
                this.$emit('busy', false);
            }
        },
        selectBook(book) {
            if (this.disabled || this.loading) return;
            this.searched = false;
            this.results = [];
            this.$emit('select', book);
        },
        clear() {
            if (this.disabled || this.loading) return;
            this.query = '';
            this.activeQuery = '';
            this.results = [];
            this.searched = false;
            this.error = '';
            this.warning = '';
            this.errors = {};
            this.page = 0;
            this.hasMore = false;
            this.$emit('select', null);
            this.$refs.input?.focus();
        },
    },
};
</script>

<template>
    <component
        :is="compact ? 'div' : 'section'"
        :class="{ 'compact-search': compact, 'mb-4': !compact }"
        :aria-labelledby="compact ? undefined : idPrefix + '-title'"
    >
        <h2 v-if="!compact" :id="idPrefix + '-title'" class="h5">Buscar un libro</h2>
        <form novalidate @submit.prevent="run(0)">
            <label :id="idPrefix + '-label'" :for="idPrefix + '-query'" class="form-label">
                {{ compact ? 'Buscar un libro por título o ISBN' : 'Título o ISBN' }}
            </label>
            <div class="search-controls d-flex gap-2">
                <div class="input-group">
                    <input :id="idPrefix + '-query'" ref="input" v-model="query" class="form-control" required
                        minlength="2" maxlength="200" :disabled="disabled || loading"
                        :aria-invalid="Boolean(errors.q?.length)" :aria-describedby="idPrefix + '-error'">
                    <button type="button" class="btn btn-outline-secondary search-clear-button"
                        v-if="!compact || query || searched || error"
                        aria-label="Limpiar búsqueda" title="Limpiar búsqueda"
                        :disabled="disabled || loading || (!query && !searched && !error)"
                        @click="clear"><span aria-hidden="true">&times;</span></button>
                </div>
                <button
                    class="btn flex-shrink-0"
                    :class="compact ? 'search-icon-button' : 'btn-primary'"
                    :disabled="disabled || loading"
                    :aria-label="loading ? 'Buscando libros' : 'Buscar libro'"
                >
                    <img v-if="compact" src="/lupa-buscar.png" alt="" width="31" height="30" aria-hidden="true">
                    <template v-else>{{ loading ? 'Buscando...' : 'Buscar' }}</template>
                </button>
            </div>
            <p :id="idPrefix + '-error'" class="text-danger small mb-0">{{ errors.q?.[0] }}</p>
        </form>
        <button type="button" class="btn btn-outline-primary scan-isbn-button"
            :disabled="disabled || loading" @click="$refs.scanner.open()">Escanear ISBN</button>
        <IsbnScannerDialog ref="scanner" @detected="searchScannedIsbn" />
        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <div v-if="searched && warning" class="alert alert-info" role="status">{{ warning }}</div>
        <p v-if="loading" role="status">Buscando libros...</p>
        <template v-if="searched">
            <p v-if="!results.length" role="status">
                {{ hasMore ? 'No hay resultados nuevos en esta página. Podés consultar la siguiente.' : 'No encontramos libros para esta búsqueda.' }}
            </p>
            <SearchResults v-else :books="results" :disabled="disabled || loading" @select="selectBook" />
            <div v-if="results.length || page > 0 || hasMore" class="d-flex gap-2 mt-3">
                <button type="button" class="btn btn-outline-secondary" :disabled="disabled || loading || page === 0" @click="run(page - 1)"><span class="button-label">Anterior</span></button>
                <button type="button" class="btn btn-outline-secondary" :disabled="disabled || loading || !hasMore || page >= 50" @click="run(page + 1)"><span class="button-label">Siguiente</span></button>
            </div>
        </template>
    </component>
</template>

<style scoped>
.scan-isbn-button {
    display: block;
    margin: 24px 0 0;
}

.compact-search .form-label {
    font-size: var(--circuteca-search-label-size);
    line-height: 1.5;
    font-weight: 600;
}

.compact-search .search-controls {
    box-shadow: var(--circuteca-control-shadow);
    gap: 0 !important;
    min-height: 44px;
    border: 1px solid var(--circuteca-green);
    border-radius: 10px;
}

.compact-search .search-controls:focus-within {
    outline: 3px solid rgb(74 94 45 / 25%);
    outline-offset: 2px;
}

.compact-search .input-group {
    min-width: 0;
    flex: 1;
}

.compact-search .form-control,
.compact-search .input-group .btn {
    border: 0;
    background: transparent;
}

.compact-search .form-control {
    box-shadow: none;
    padding-inline: 10px;
    border-radius: 10px 0 0 10px;
}

.compact-search .input-group .btn {
    width: 36px;
    padding: 0;
}

.search-icon-button {
    display: grid;
    place-items: center;
    width: 44px;
    padding: 0;
    border: 0;
    border-radius: 0 10px 10px 0;
    background: transparent;
}

.search-icon-button img {
    display: block;
    width: 31px;
    height: 30px;
    object-fit: contain;
}

.search-icon-button:disabled {
    opacity: 0.5;
}

.compact-search :deep(.result-row) {
    grid-template-columns: 44px minmax(0, 1fr) auto;
    gap: 8px;
}

.compact-search :deep(.cover) {
    width: 44px;
    height: 68px;
}

.compact-search :deep(.result-row > button) {
    padding: 6px;
    font-size: 0.8rem;
}
</style>
