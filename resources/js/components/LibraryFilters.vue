<script>
export default {
    name: 'LibraryFilters',

    props: {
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
            return this.author !== ''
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
                author: value,
                genre: this.genre,
                withoutGenre: this.withoutGenre,
            });
        },

        changeGenre(value) {
            if (this.disabled) return;

            this.$emit('change', {
                author: this.author,
                genre: value.startsWith('genre:')
                    ? value.slice(6)
                    : '',
                withoutGenre: value === 'missing',
            });
        },

        clear() {
            if (this.disabled) return;

            this.$emit('change', {
                author: '',
                genre: '',
                withoutGenre: false,
            });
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
.filter-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 189px)) auto;
    align-items: flex-end;
    justify-content: start;
    gap: 12px 72px;
}

.filter-field {
    min-width: 0;
}

.filter-field .form-label {
    margin-bottom: 0;
    font-size: 16px;
    font-weight: 700;
}

.filter-field .form-select {
    width: 100%;
    min-width: 0;
    min-height: 42px;
    padding-block: 8px;
    border-color: var(--circuteca-green);
    border-radius: 10px;
    background-image: url('/library/chevron.svg');
    background-size: 18px 8.74741px;
    font-size: 16px;
    line-height: 24px;
}

@media (max-width: 1199px) {
    .filter-fields {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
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
