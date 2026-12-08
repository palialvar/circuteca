<script>
import { bookLanguageLabel } from '../services/bookLanguage';
import EditImageButton from './EditImageButton.vue';
export default {
    name: 'BookDetails',
    components: { EditImageButton },
    methods: { bookLanguageLabel },

    props: {
        book: { type: Object, required: true },
        editableCover: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },
    emits: ['edit-cover'],

    data() {
        return {
            failedCover: false,
        };
    },

    watch: {
        'book.id'() {
            this.failedCover = false;
        },

        'book.thumbnail'() {
            this.failedCover = false;
        },
    },
};
</script>

<template>
    <section aria-label="Datos del libro">
        <div class="book-summary">
            <div class="detail-cover">
                <img
                    v-if="book.thumbnail && !failedCover"
                    :src="book.thumbnail"
                    :alt="'Portada de ' + book.title"
                    width="120"
                    height="180"
                    @error="failedCover = true"
                >

                <img v-else src="/no-cover.png" alt="Sin portada" width="120" height="180">
                <EditImageButton v-if="editableCover" class="cover-edit-control"
                    :disabled="busy" :label="'Cambiar portada de ' + book.title" @edit="$emit('edit-cover')" />
            </div>

            <div class="book-metadata">
                <p class="mb-3">
                    {{ (book.authors ?? []).join(', ') || 'Autor no disponible' }}
                </p>

                <dl class="metadata-list">
                    <dt>ISBN</dt>
                    <dd>{{ book.isbn || 'No disponible' }}</dd>

                    <dt>Editorial</dt>
                    <dd>{{ book.publisher || 'No disponible' }}</dd>

                    <dt>Publicación</dt>
                    <dd>{{ book.published_date || 'No disponible' }}</dd>
                    <dt>Idioma</dt>
                    <dd>
                        <slot name="language-actions" :language-label="bookLanguageLabel(book.language)">
                            {{ bookLanguageLabel(book.language) }}
                        </slot>
                    </dd>
                </dl>

            </div>
        </div>

        <slot name="cover-editor" />

        <section class="mt-4" aria-labelledby="book-synopsis-title">
            <div class="mb-3">
                <slot name="synopsis-actions">
                    <h2 id="book-synopsis-title" class="h5 mb-0">Sinopsis</h2>
                </slot>
            </div>

            <p class="book-description mb-0">
                {{ book.description || 'Sinopsis no disponible.' }}
            </p>
        </section>
    </section>
</template>

<style scoped>
.book-summary {
    display: grid;
    grid-template-columns: 120px minmax(0, 1fr);
    align-items: start;
    gap: 24px;
}

.detail-cover {
    position: relative;
    width: 120px;
    height: 180px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #F0ECE3;
    border: 1px solid #D8D3C9;
}

.detail-cover img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.book-metadata {
    min-width: 0;
    overflow-wrap: anywhere;
}

.metadata-list {
    display: grid;
    grid-template-columns: 110px minmax(0, 1fr);
    gap: 8px 16px;
    margin-bottom: 16px;
}

.metadata-list dd {
    margin: 0;
}


.book-description {
    white-space: pre-line;
    overflow-wrap: anywhere;
}

@media (max-width: 575px) {
    .book-summary {
        grid-template-columns: minmax(0, 1fr);
    }

    .metadata-list {
        grid-template-columns: minmax(0, 1fr);
        gap: 4px;
    }

    .metadata-list dd {
        margin-bottom: 8px;
    }
}
</style>
