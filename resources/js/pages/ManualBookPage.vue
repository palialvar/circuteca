<script>
import ManualBookForm from '../components/ManualBookForm.vue';
import { createManualBook } from '../services/books';

export default {
    name: 'ManualBookPage',

    components: {
        ManualBookForm,
    },

    data() {
        return {
            saving: false,
            error: '',
            errors: {},
            duplicateWarning: '',
            createdItem: null,
        };
    },

    beforeRouteLeave() {
        return !this.saving;
    },

    methods: {
        clearFeedback() {
            this.error = '';
            this.errors = {};
            this.duplicateWarning = '';
        },

        async save(input) {
            if (this.saving || this.createdItem) return;

            this.saving = true;
            this.error = '';
            this.errors = {};
            this.duplicateWarning = '';

            try {
                this.createdItem = await createManualBook(input);
            } catch (problem) {
                this.errors = problem.errors ?? {};

                if (
                    problem.status === 409
                    && this.errors.confirm_duplicate?.length
                ) {
                    this.duplicateWarning =
                        this.errors.confirm_duplicate[0];
                } else {
                    this.error = problem.status === 422
                        ? 'Revisá los campos indicados antes de guardar.'
                        : problem.message;
                }
            } finally {
                this.saving = false;
            }
        },

        cancel() {
            if (this.saving) return;

            this.$router.push({ name: 'library' });
        },
    },
};
</script>

<template>
    <section
        class="manual-book-page"
        aria-labelledby="manual-book-title"
    >
        <h1 id="manual-book-title" class="h3 mb-4">Carga manual</h1>
        <RouterLink
            :to="{ name: 'library' }"
            class="d-inline-block mb-3"
            :aria-disabled="saving"
            @click="saving && $event.preventDefault()"
        >
            Volver a Tu Biblioteca
        </RouterLink>

        <div v-if="createdItem">
            <div class="alert alert-success" role="status">
                Agregaste “{{ createdItem.book.title }}”
                a tu biblioteca.
            </div>

            <div class="d-flex flex-wrap gap-3">
                <RouterLink
                    :to="{
                        name: 'library-item',
                        params: {
                            libraryItemId: createdItem.id,
                        },
                    }"
                    class="btn btn-primary"
                >
                    Ver el libro
                </RouterLink>

                <RouterLink
                    :to="{ name: 'library' }"
                    class="btn btn-outline-secondary"
                >
                    Ir a Tu Biblioteca
                </RouterLink>
            </div>
        </div>

        <template v-else>
            <p class="mb-4">
                Registrá un ejemplar de tu biblioteca sin buscarlo
                en Google Books.
            </p>

            <div
                v-if="error"
                class="alert alert-danger"
                role="alert"
            >
                {{ error }}
            </div>

            <ManualBookForm
                :busy="saving"
                :errors="errors"
                :duplicate-warning="duplicateWarning"
                @submit="save"
                @cancel="cancel"
                @change="clearFeedback"
            />
        </template>
    </section>
</template>

<style scoped>
.manual-book-page {
    max-width: 760px;
    margin-inline: auto;
}

h1,
.alert {
    overflow-wrap: anywhere;
}
</style>
