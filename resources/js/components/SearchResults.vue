<script>
export default {
    name: 'SearchResults',
    props: {
        books: { type: Array, required: true },
        disabled: { type: Boolean, default: false },
    },
    emits: ['select'],
    methods: {
        resultKey(book) {
            return book.book_id ? 'local-' + book.book_id : 'google-' + book.google_volume_id;
        },
    },
    data() {
        return { failedCovers: new Set() };
    },
};
</script>

<template>
    <div class="results" tabindex="0" role="region" aria-label="Resultados de busqueda">
        <ul class="list-unstyled mb-0">
            <li v-for="book in books" :key="resultKey(book)" class="result-row border-bottom">
                <div class="cover">
                    <img v-if="book.thumbnail && !failedCovers.has(resultKey(book))"
                        :src="book.thumbnail" :alt="'Portada de ' + book.title" loading="lazy"
                        @error="failedCovers.add(resultKey(book))">
                    <img v-else src="/no-cover.png" alt="Sin portada" loading="lazy">
                </div>
                <div class="result-info">
                    <h3 class="h6 mb-1 result-title" :title="book.title">{{ book.title }}</h3>
                    <p class="small mb-1 single-line" :title="book.authors.join(', ')">
                        {{ book.authors.join(', ') || 'Autor no disponible' }}
                    </p>
                    <p class="small mb-0 single-line"
                        :title="(book.publisher || '') + ' ' + (book.isbn || '')">
                        {{ book.isbn ? 'ISBN ' + book.isbn : book.publisher || 'Sin ISBN disponible' }}
                    </p>
                </div>
                <button type="button" class="btn btn-outline-primary" :disabled="disabled"
                    :aria-label="'Seleccionar ' + book.title"
                    @click="$emit('select', book)"><span class="button-label">Seleccionar</span></button>
            </li>
        </ul>
    </div>
</template>

<style scoped>
.results {
    --row-height: 112px;
    max-height: min(calc(5 * var(--row-height)), 60vh);
    overflow-y: auto;
    overscroll-behavior: contain;
}
.results:focus-visible { outline: 3px solid #4A5E2D; outline-offset: 3px; }
.result-row {
    height: var(--row-height);
    display: grid;
    grid-template-columns: 52px minmax(0, 1fr) auto;
    gap: 12px;
    align-items: center;
    padding: 12px 8px 12px 0;
}
.cover {
    width: 52px; height: 80px;
    display: flex; align-items: center; justify-content: center;
    background: #F0ECE3;
}
.cover img { width: 100%; height: 100%; object-fit: contain; }
.result-info { min-width: 0; }
.result-title {
    display: -webkit-box; -webkit-box-orient: vertical;
    -webkit-line-clamp: 2; overflow: hidden; overflow-wrap: anywhere;
}
.single-line { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
</style>
