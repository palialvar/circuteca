<script>
import { addBook } from '../services/books';
import { focusFirstInvalid } from '../services/formFeedback';

export default {
    name: 'BookConfirmation',

    props: {
        book: { type: Object, required: true },
        disabled: { type: Boolean, default: false },
    },

    emits: ['added', 'cancel', 'busy'],

    data() {
        return {
            status: '',
            saving: false,
            pendingDestination: '',
            error: '',
            errors: {},
            duplicateWarning: '',
        };
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    methods: {
        async save(destination, confirmDuplicate = false) {
            if (this.disabled || this.saving) return;
            if (destination === 'library' && !this.status) {
                this.errors = { reading_status: ['Seleccioná el estado de lectura.'] };
                return;
            }

            this.saving = true;
            this.pendingDestination = destination;
            this.error = '';
            this.errors = {};

            if (destination !== 'library' || !confirmDuplicate) {
                this.duplicateWarning = '';
            }

            this.$emit('busy', true);

            try {
                const input = this.book.book_id
                    ? { book_id: this.book.book_id }
                    : { volume_id: this.book.google_volume_id };

                if (destination === 'library') {
                    input.reading_status = this.status;

                    if (confirmDuplicate) {
                        input.confirm_duplicate = true;
                    }
                }

                const item = await addBook(destination, input);

                this.$emit('added', item, destination);
            } catch (problem) {
                this.errors = problem.errors ?? {};

                if (
                    destination === 'library'
                    && problem.status === 409
                    && this.errors.confirm_duplicate?.length
                ) {
                    this.duplicateWarning =
                        this.errors.confirm_duplicate[0];
                } else {
                    this.error = problem.message;
                }
            } finally {
                this.saving = false;
                this.pendingDestination = '';
                this.$emit('busy', false);
            }
        },
    },
};
</script>

<template>
    <section
        class="border-top border-bottom py-4 mb-4"
        aria-labelledby="selected-title"
    >
        <h2 id="selected-title" class="h4">{{ book.title }}</h2>

        <p>{{ book.authors.join(', ') || 'Autor no disponible' }}</p>

        <dl class="row">
            <dt class="col-sm-3">ISBN</dt>
            <dd class="col-sm-9">{{ book.isbn || 'No disponible' }}</dd>

            <dt class="col-sm-3">Editorial</dt>
            <dd class="col-sm-9">
                {{ book.publisher || 'No disponible' }}
            </dd>

            <dt class="col-sm-3">Publicacion</dt>
            <dd class="col-sm-9">
                {{ book.published_date || 'No disponible' }}
            </dd>
        </dl>

        <p v-if="book.description" class="description">
            {{ book.description }}
        </p>


        <div
            v-if="error"
            class="alert alert-danger mt-3"
            role="alert"
        >
            {{ error }}
        </div>

        <div class="collection-actions mt-3">
            <button
                type="button"
                class="btn btn-outline-primary wishlist-action"
                :disabled="disabled || saving"
                @click="save('wishlist')"
            >
                <span class="button-label">{{ pendingDestination === 'wishlist'
                    ? 'Guardando...'
                    : 'Agregar a Tu Wishlist' }}</span>
            </button>

            <form novalidate @submit.prevent="save('library')">
                <fieldset :disabled="disabled || saving">
                    <label for="reading-status" class="form-label">
                        Lectura
                    </label>

                    <div class="library-actions">
                        <select
                            id="reading-status"
                            v-model="status"
                            class="form-select"
                            required
                            :aria-invalid="Boolean(errors.reading_status?.length)"
                            aria-describedby="status-error"
                        >
                            <option disabled value="">
                                Seleccionar estado
                            </option>
                            <option value="to_read">Por leer</option>
                            <option value="reading">Leyendo</option>
                            <option value="read">Leído</option>
                        </select>

                        <button
                            v-if="!duplicateWarning"
                            type="submit"
                            class="btn btn-primary"
                        >
                            <span class="button-label">{{ pendingDestination === 'library'
                                ? 'Guardando...'
                                : 'Agregar a Tu Biblioteca' }}</span>
                        </button>
                    </div>

                    <p
                        id="status-error"
                        class="text-danger small mb-0"
                    >
                        {{ errors.reading_status?.[0] }}
                    </p>

                    <div
                        v-if="duplicateWarning"
                        class="duplicate-warning mt-3 p-3"
                        role="alert"
                    >
                        <p>{{ duplicateWarning }}</p>

                        <div class="d-flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="btn btn-primary"
                                @click="save('library', true)"
                            >
                                <span class="button-label">{{ pendingDestination === 'library'
                                    ? 'Guardando...'
                                    : 'Agregar otro ejemplar' }}</span>
                            </button>

                            <button
                                type="button"
                                class="btn btn-outline-secondary"
                                @click="$emit('cancel')"
                            ><span class="button-label">Cancelar</span></button>
                        </div>
                    </div>
                </fieldset>
            </form>
        </div>

        <button
            v-if="!duplicateWarning"
            type="button"
            class="btn btn-outline-secondary mt-3"
            :disabled="disabled || saving"
            @click="$emit('cancel')"
        ><span class="button-label">Cancelar</span></button>
    </section>
</template>

<style scoped>
.description,
dd,
h2 {
    overflow-wrap: anywhere;
}

.collection-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 24px;
}

.wishlist-action {
    margin-top: 32px;
}

.library-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.form-select {
    width: 220px;
    max-width: 100%;
}

.duplicate-warning {
    background: #F0ECE3;
    border-left: 4px solid #E9C46A;
    overflow-wrap: anywhere;
}

@media (max-width: 575px) {
    .collection-actions {
        flex-direction: column;
        gap: 16px;
    }

    .wishlist-action {
        margin-top: 0;
    }

    .collection-actions form,
    .form-select {
        width: 100%;
    }
}
</style>
