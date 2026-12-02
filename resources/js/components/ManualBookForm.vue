<script>
import { focusFirstInvalid } from '../services/formFeedback';
import { optimizeBookCover } from '../services/bookCoverImage';
export default {
    name: 'ManualBookForm',

    props: {
        busy: {
            type: Boolean,
            default: false,
        },

        errors: {
            type: Object,
            default: () => ({}),
        },

        duplicateWarning: {
            type: String,
            default: '',
        },
    },

    emits: ['submit', 'cancel', 'change'],

    data() {
        return {
            title: '',
            authors: '',
            genres: '',
            isbn: '',
            publisher: '',
            published_date: '',
            description: '',
            reading_status: 'to_read',
            cover: null,
            coverError: '',
            isPreparingCover: false,
            coverSelectionId: 0,

            textFields: [
                {
                    name: 'title',
                    label: 'Título',
                    required: true,
                    maxlength: 500,
                },
                {
                    name: 'isbn',
                    label: 'ISBN',
                    maxlength: 32,
                    help: 'Opcional. ISBN de 10 o 13 caracteres.',
                },
                {
                    name: 'publisher',
                    label: 'Editorial',
                    maxlength: 500,
                },
                {
                    name: 'published_date',
                    label: 'Fecha de publicación',
                    maxlength: 10,
                    help: 'Podés ingresar el año, año-mes o año-mes-día: 2024, 2024-02 o 2024-02-29.',
                },
            ],
        };
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    beforeUnmount() {
        this.coverSelectionId++;
    },

    methods: {
        fieldError(field) {
            const key = Object.keys(this.errors).find(
                (name) => name === field || name.startsWith(field + '.')
            );

            return key ? this.errors[key]?.[0] ?? '' : '';
        },

        listEntries(value) {
            return value
                .split(/[,\r\n]+/)
                .map((entry) => entry.trim())
                .filter(Boolean);
        },

        changed() {
            this.$emit('change');
        },

        async selectCover(event) {
            const selectionId = ++this.coverSelectionId;
            const input = event.target;
            this.cover = null;
            this.coverError = '';
            this.isPreparingCover = false;
            this.changed();
            const file = input.files?.[0];

            if (!file) {
                return;
            }
            this.isPreparingCover = true;
            try {
                const optimized = await optimizeBookCover(file);
                if (selectionId !== this.coverSelectionId) return;
                this.cover = optimized;
            } catch (error) {
                if (selectionId !== this.coverSelectionId) return;
                this.coverError = error.message;
                input.value = '';
            } finally {
                if (selectionId === this.coverSelectionId) this.isPreparingCover = false;
            }
        },

        submit(confirmDuplicate = false) {
            if (this.busy || this.isPreparingCover || this.coverError) return;

            this.$emit('submit', {
                title: this.title,
                authors: this.listEntries(this.authors),
                genres: this.listEntries(this.genres),
                isbn: this.isbn,
                publisher: this.publisher,
                published_date: this.published_date,
                description: this.description,
                reading_status: this.reading_status,
                cover: this.cover,
                confirm_duplicate: confirmDuplicate,
            });
        },
    },
};
</script>

<template>
    <form
        novalidate
        :aria-busy="busy || isPreparingCover"
        @submit.prevent="submit(Boolean(duplicateWarning))"
    >
        <p>
            El título y el estado de lectura son obligatorios.
            Los demás datos son opcionales.
        </p>

        <fieldset :disabled="busy">
            <div
                v-for="field in textFields"
                :key="field.name"
                class="mb-3"
            >
                <label
                    :for="'manual-' + field.name"
                    class="form-label"
                >
                    {{ field.label }}
                    {{ field.required ? '(obligatorio)' : '' }}
                </label>

                <input
                    :id="'manual-' + field.name"
                    v-model="$data[field.name]"
                    type="text"
                    class="form-control"
                    :required="field.required"
                    :maxlength="field.maxlength"
                    :aria-invalid="Boolean(fieldError(field.name))"
                    :aria-describedby="
                        'manual-' + field.name + '-help '
                        + 'manual-' + field.name + '-error'
                    "
                    @input="changed"
                >

                <p
                    :id="'manual-' + field.name + '-help'"
                    class="form-text"
                >
                    {{ field.help }}
                </p>

                <p
                    :id="'manual-' + field.name + '-error'"
                    class="text-danger small"
                >
                    {{ fieldError(field.name) }}
                </p>
            </div>

            <div class="mb-3">
                <label for="manual-authors" class="form-label">
                    Autores
                </label>

                <textarea
                    id="manual-authors"
                    v-model="authors"
                    class="form-control"
                    rows="2"
                    placeholder="Por ejemplo: Margaret Weis, Tracy Hickman"
                    :aria-invalid="Boolean(fieldError('authors'))"
                    aria-describedby="manual-authors-help manual-authors-error"
                    @input="changed"
                ></textarea>

                <p id="manual-authors-help" class="form-text">
                    Separá los autores con comas. También podés usar saltos
                    de línea. Podés agregar hasta 20.
                </p>

                <p id="manual-authors-error" class="text-danger small">
                    {{ fieldError('authors') }}
                </p>
            </div>

            <div class="mb-3">
                <label for="manual-genres" class="form-label">
                    Géneros
                </label>

                <textarea
                    id="manual-genres"
                    v-model="genres"
                    class="form-control"
                    rows="2"
                    placeholder="Por ejemplo: Novela, Fantasía, Historia"
                    :aria-invalid="Boolean(fieldError('genres'))"
                    aria-describedby="manual-genres-help manual-genres-error"
                    @input="changed"
                ></textarea>

                <p id="manual-genres-help" class="form-text">
                    Separá los géneros con comas. También podés usar saltos
                    de línea. Podés agregar hasta 20.
                </p>

                <p id="manual-genres-error" class="text-danger small">
                    {{ fieldError('genres') }}
                </p>
            </div>

            <div class="mb-3">
                <label for="manual-description" class="form-label">
                    Sinopsis
                </label>

                <textarea
                    id="manual-description"
                    v-model="description"
                    class="form-control"
                    rows="5"
                    maxlength="20000"
                    :aria-invalid="Boolean(fieldError('description'))"
                    aria-describedby="manual-description-error"
                    @input="changed"
                ></textarea>

                <p id="manual-description-error" class="text-danger small">
                    {{ fieldError('description') }}
                </p>
            </div>

            <div class="mb-3">
                <label for="manual-reading-status" class="form-label">
                    Lectura (obligatorio)
                </label>

                <select
                    id="manual-reading-status"
                    v-model="reading_status"
                    class="form-select"
                    required
                    :aria-invalid="Boolean(fieldError('reading_status'))"
                    aria-describedby="manual-reading-status-error"
                    @change="changed"
                >
                    <option value="to_read">Por leer</option>
                    <option value="reading">Leyendo</option>
                    <option value="read">Leído</option>
                </select>

                <p id="manual-reading-status-error" class="text-danger small">
                    {{ fieldError('reading_status') }}
                </p>
            </div>

            <div class="mb-4">
                <label for="manual-cover" class="form-label">
                    Portada
                </label>

                <input
                    id="manual-cover"
                    type="file"
                    class="form-control"
                    accept="image/jpeg,image/png,image/webp"
                    :aria-invalid="
                        Boolean(coverError || fieldError('cover'))
                    "
                    aria-describedby="manual-cover-help manual-cover-status manual-cover-error"
                    @change="selectCover"
                >

                <p id="manual-cover-help" class="form-text">
                    Elegí una foto JPG, PNG o WebP de hasta 20 MB.
                    La ajustamos automáticamente para que ocupe menos espacio,
                    sin recortarla.
                </p>

                <p id="manual-cover-status" class="form-text" role="status" aria-live="polite">
                    {{ isPreparingCover ? 'Preparando portada…' : cover ? 'Portada lista para guardar.' : '' }}
                </p>

                <p id="manual-cover-error" class="text-danger small">
                    {{ coverError || fieldError('cover') }}
                </p>
            </div>

            <div
                v-if="duplicateWarning"
                class="duplicate-warning p-3 mb-4"
                role="alert"
            >
                <p class="mb-0">{{ duplicateWarning }}</p>
            </div>

            <div class="d-flex flex-wrap gap-3">
                <button
                    type="submit"
                    class="btn btn-primary"
                    :disabled="isPreparingCover || Boolean(coverError)"
                >
                    <span class="button-label">{{
                        isPreparingCover
                            ? 'Preparando portada…'
                            : busy
                            ? 'Guardando...'
                            : duplicateWarning
                                ? 'Agregar otro ejemplar'
                                : 'Agregar a Tu Biblioteca'
                    }}</span>
                </button>

                <button
                    type="button"
                    class="btn btn-outline-secondary"
                    @click="$emit('cancel')"
                ><span class="button-label">Cancelar</span></button>
            </div>
        </fieldset>
    </form>
</template>

<style scoped>
fieldset {
    min-width: 0;
}

textarea {
    resize: vertical;
}

.duplicate-warning {
    background: #F0ECE3;
    border-left: 4px solid #E9C46A;
    overflow-wrap: anywhere;
}
</style>
