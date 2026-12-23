<script>
import PublicGiftSearchForm from './PublicGiftSearchForm.vue';

export default {
    name: 'LibraryFilters',
    components: { PublicGiftSearchForm },
    data() { return { searchQuery: this.query }; },
    watch: { query(value) { this.searchQuery = value; } },

    props: {
        query: { type: String, default: '' },
        authors: {
            type: Array,
            default: () => [],
        },

        genres: {
            type: Array,
            default: () => [],
        },

        hasWithoutGenre: {
            type: Boolean,
            default: false,
        },

        author: {
            type: String,
            default: '',
        },

        genre: {
            type: String,
            default: '',
        },

        withoutGenre: {
            type: Boolean,
            default: false,
        },

        disabled: {
            type: Boolean,
            default: false,
        },
    },

    emits: ['change'],

    computed: {
        authorSelection: {
            get() {
                return this.author;
            },
            set(value) {
                this.changeAuthor(value);
            },
        },

        genreSelection: {
            get() {
                return this.selectedGenreValue;
            },
            set(value) {
                this.changeGenre(value);
            },
        },

        selectedGenreValue() {
            if (this.withoutGenre) {
                return 'missing';
            }

            return this.genre === ''
                ? ''
                : 'genre:' + this.genre;
        },

        hasActiveFilters() {
            return this.query !== '' || this.author !== ''
                || this.genre !== ''
                || this.withoutGenre;
        },

        isSelectedAuthorMissing() {
            return this.author !== ''
                && !this.authors.includes(this.author);
        },

        isSelectedGenreMissing() {
            return this.genre !== ''
                && !this.genres.includes(this.genre);
        },
    },

    methods: {
        changeAuthor(value) {
            if (this.disabled) return;

            this.$emit('change', {
                q: this.query,
                author: value,
                genre: this.genre,
                withoutGenre: this.withoutGenre,
            });
        },

        changeGenre(value) {
            if (this.disabled) return;

            this.$emit('change', {
                q: this.query,
                author: this.author,
                genre: value.startsWith('genre:')
                    ? value.slice(6)
                    : '',
                withoutGenre: value === 'missing',
            });
        },

        clear() {
            if (this.disabled) return;

            this.searchQuery = '';
            this.$emit('change', {
                q: '',
                author: '',
                genre: '',
                withoutGenre: false,
            });
        },
        search() {
            if (this.disabled) return;
            this.$emit('change', {
                q: this.searchQuery.trim(), author: this.author,
                genre: this.genre, withoutGenre: this.withoutGenre,
            });
        },
        clearSearch() {
            this.searchQuery = '';
            this.search();
            this.$nextTick(() => this.$refs.searchForm?.focusInput());
        },
    },
};
</script>

<template>
    <section
        class="library-filters mb-4"
        aria-labelledby="library-filters-title"
    >
        <h2 id="library-filters-title" class="visually-hidden">
            Filtrar Tu Biblioteca
        </h2>

        <div class="filter-fields">
            <div class="filter-field">
                <label
                    for="library-author-filter"
                    class="form-label"
                >
                    Filtrar por autor:
                </label>

                <select
                    id="library-author-filter"
                    class="form-select"
                    v-model="authorSelection"
                    :disabled="disabled"
                >
                    <option value="">Todos los autores</option>

                    <option
                        v-if="isSelectedAuthorMissing"
                        :value="author"
                    >
                        {{ author }}
                    </option>

                    <option
                        v-for="option in authors"
                        :key="option"
                        :value="option"
                    >
                        {{ option }}
                    </option>
                </select>
            </div>

            <div class="filter-field">
                <label
                    for="library-genre-filter"
                    class="form-label"
                >
                    Filtrar por género:
                </label>

                <select
                    id="library-genre-filter"
                    class="form-select"
                    v-model="genreSelection"
                    :disabled="disabled"
                >
                    <option value="">Todos los géneros</option>

                    <option
                        v-if="hasWithoutGenre || withoutGenre"
                        value="missing"
                    >
                        Sin género
                    </option>

                    <option
                        v-if="isSelectedGenreMissing"
                        :value="'genre:' + genre"
                    >
                        {{ genre }}
                    </option>

                    <option
                        v-for="option in genres"
                        :key="option"
                        :value="'genre:' + option"
                    >
                        {{ option }}
                    </option>
                </select>
            </div>

            <PublicGiftSearchForm
                ref="searchForm"
                v-model="searchQuery"
                class="library-search"
                id-prefix="library-filter"
                label="Título o autor"
                search-label="Buscar en Tu Biblioteca"
                :disabled="disabled"
                :can-clear="Boolean(searchQuery || query)"
                @search="search"
                @clear="clearSearch"
            />

            <button
                v-if="hasActiveFilters"
                type="button"
                class="btn btn-outline-secondary"
                :disabled="disabled || !hasActiveFilters"
                @click="clear"
            ><span class="button-label">Limpiar filtros</span></button>
        </div>
    </section>
</template>

<style scoped>
.library-search {
    grid-column: 3;
    width: 100%;
    min-width: 0;
}

.filter-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr)) minmax(0, 1.4fr);
    align-items: flex-end;
    justify-content: start;
    gap: 12px 20px;
}

.filter-fields > button {
    grid-column: 1 / -1;
    justify-self: start;
}

.filter-field {
    min-width: 0;
}

.filter-field .form-label {
    font-size: 16px;
    font-weight: 700;
}

.filter-field .form-select {
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding-block: 8px;
    border-color: var(--circuteca-green);
    border-radius: 10px;
    background-image: url('/library/chevron.svg');
    background-size: 18px 8.74741px;
    font-size: 16px;
    line-height: 24px;
}

@media (max-width: 991px) {
    .filter-fields {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .library-search {
        grid-column: 1 / -1;
        grid-row: 1;
    }

    .filter-fields > button {
        grid-column: 1 / -1;
        justify-self: start;
    }

}

@media (max-width: 991px) {
    .filter-fields {
        gap: 12px 23px;
    }

    .filter-field .form-select {
        padding-left: 8px;
        padding-right: 30px;
        background-position: right 8px center;
    }

}

@media (max-width: 389px) {
    .filter-field .form-select {
        font-size: 14px;
    }

}
</style>
