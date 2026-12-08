<script>
import { RouterLink } from 'vue-router';
import BookDetails from '../components/BookDetails.vue';
import BookRatingInput from '../components/BookRatingInput.vue';
import { updateLibraryBook, updateLibraryCover, updateLibrarySynopsis, updateLibraryMetadata } from '../services/books';
import BookMetadataForm from '../components/BookMetadataForm.vue';
import BookSynopsisForm from '../components/BookSynopsisForm.vue';
import BookCoverForm from '../components/BookCoverForm.vue';
import CirculationHistory from '../components/CirculationHistory.vue';
import CirculationMovementCard from '../components/CirculationMovementCard.vue';
import CompleteCirculationForm from '../components/CompleteCirculationForm.vue';
import StartCirculationForm from '../components/StartCirculationForm.vue';
import {
    completeCirculation,
    getCirculationRecipients,
    getCirculations,
    getLibraryItem,
    startCirculation,
    updateCirculationRecipient,
} from '../services/circulations';

function pagedState() {
    return {
        items: [],
        page: 1,
        requestedPage: 1,
        lastPage: 1,
        loading: false,
        error: '',
    };
}

export default {
    name: 'LibraryItemPage',

    components: {
        BookMetadataForm,
        BookSynopsisForm,
        BookCoverForm,
        RouterLink,
        BookDetails,
        BookRatingInput,
        CirculationHistory,
        CirculationMovementCard,
        CompleteCirculationForm,
        StartCirculationForm,
    },

    props: {
        libraryItemId: { type: String, required: true },
    },

    data() {
        return {
            item: null,
            loading: false,
            loadError: '',
            saving: false,
            actionError: '',
            errors: {},
            notice: '',
            formMode: '',
            startType: 'loan',
            selectedMovement: null,
            history: pagedState(),
            recipients: pagedState(),

            readingLabels: {
                to_read: 'Por leer',
                reading: 'Leyendo',
                read: 'Leído',
            },

            availabilityLabels: {
                not_offered: 'Privado',
                available_for_loan: 'Disponible préstamo',
                available_for_gift: 'Disponible regalo',
                available_for_loan_and_gift:
                    'Disponible préstamo y regalo',
                loaned: 'Prestado',
                gift_pending: 'Pendiente de entrega',
                gifted: 'Regalado',
                reserved: 'Reservado',
            },
        };
    },

    computed: {
        copyBookDetails() {
            return {
                ...this.item?.book,
                thumbnail: this.item?.cover_url ?? this.item?.book?.thumbnail,
                description: this.item?.synopsis ?? this.item?.book?.description,
            };
        },
        activeCirculation() {
            return this.item?.active_circulation ?? null;
        },

        previousCirculations() {
            if (!this.activeCirculation) return this.history.items;

            return this.history.items.filter(
                (movement) => String(movement.id) !== String(this.activeCirculation.id)
            );
        },

        historyEmptyMessage() {
            if (this.history.lastPage > 1) {
                return 'No hay movimientos anteriores en esta página.';
            }

            return this.activeCirculation
                ? 'Este ejemplar todavía no tiene movimientos anteriores.'
                : 'Este ejemplar todavía no tiene movimientos registrados.';
        },

        isLegacyLoan() {
            return this.item?.availability_status === 'loaned'
                && !this.activeCirculation;
        },

        canStartCirculation() {
            return Boolean(
                this.item
                && !this.activeCirculation
                && !this.item.active_reservation
                && [
                    'not_offered',
                    'available_for_loan',
                    'available_for_gift',
                    'available_for_loan_and_gift',
                ].includes(this.item.availability_status)
            );
        },

        isLibraryItemBusy() {
            return this.loading
                || this.saving
                || this.history.loading
                || this.recipients.loading;
        },
    },

    watch: {
        libraryItemId: {
            immediate: true,
            handler() {
                this.loadItem();
            },
        },

        '$route.query.action'() {
            this.openRequestedAction();
        },
    },

    beforeRouteLeave() {
        return !this.isLibraryItemBusy;
    },

    beforeRouteUpdate() {
        return !this.isLibraryItemBusy;
    },

    methods: {
        async saveMetadata(metadata) {
            if (this.isLibraryItemBusy || !this.item) return;
            this.clearFeedback();
            this.saving = true;
            try {
                this.item = await updateLibraryMetadata(this.item.id, metadata);
                if ('title' in metadata) this.$refs.titleForm?.cancel();
                if ('language' in metadata) this.$refs.languageForm?.cancel();
                this.notice = 'Actualizaste los datos de tu ejemplar.';
            } catch (problem) {
                this.actionError = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.saving = false;
            }
        },
        async saveSynopsis(synopsis) {
            if (this.isLibraryItemBusy || !this.item) return;
            this.clearFeedback();
            this.saving = true;
            try {
                this.item = await updateLibrarySynopsis(this.item.id, synopsis);
                this.$refs.synopsisForm?.cancel();
                this.notice = 'Actualizaste la sinopsis de tu ejemplar.';
            } catch (problem) {
                this.actionError = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.saving = false;
            }
        },
        async saveCover(cover = null) {
            if (this.isLibraryItemBusy || !this.item) return;
            this.clearFeedback();
            this.saving = true;
            try {
                this.item = await updateLibraryCover(this.item.id, cover);
                this.$refs.coverForm?.cancel();
                this.notice = cover ? 'Actualizaste la portada de tu ejemplar.' : 'Restauraste la portada original.';
            } catch (problem) {
                this.actionError = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.saving = false;
            }
        },
        async updateRating(rating) {
            if (this.isLibraryItemBusy || !this.item || rating === this.item.rating) return;

            this.clearFeedback();
            this.saving = true;

            try {
                this.item = await updateLibraryBook(this.item.id, { rating });
                this.notice = 'Actualizaste el puntaje del libro.';
            } catch (problem) {
                this.actionError = problem.message;
            } finally {
                this.saving = false;
            }
        },

        clearFeedback() {
            this.actionError = '';
            this.errors = {};
            this.notice = '';
        },

        resetForm() {
            this.formMode = '';
            this.selectedMovement = null;
        },

        async loadItem() {
            if (this.isLibraryItemBusy) return;

            this.item = null;
            this.history = pagedState();
            this.recipients = pagedState();
            this.resetForm();
            this.clearFeedback();

            await this.refreshItem();
            this.openRequestedAction();
        },

        async refreshItem() {
            this.loading = true;
            this.loadError = '';

            try {
                this.item = await getLibraryItem(
                    this.libraryItemId
                );
            } catch (problem) {
                this.item = null;
                this.loadError = problem.message;
                this.resetForm();
            } finally {
                this.loading = false;
            }

            if (this.item) {
                await this.loadHistory(1);
            }
        },

        async loadHistory(page = 1) {
            if (this.history.loading || !this.item) return;

            this.history.loading = true;
            this.history.error = '';
            this.history.requestedPage = page;

            try {
                const response = await getCirculations(
                    this.libraryItemId,
                    page
                );

                this.history.items = response.items;
                this.history.page = response.page;
                this.history.lastPage = response.last_page;
            } catch (problem) {
                if ([403, 404].includes(problem.status)) {
                    this.item = null;
                    this.loadError = problem.message;
                    this.resetForm();
                } else {
                    this.history.error = problem.message;
                }
            } finally {
                this.history.loading = false;
            }
        },

        async loadRecipients(page = 1) {
            if (this.recipients.loading) return;

            this.recipients.loading = true;
            this.recipients.error = '';
            this.recipients.items = [];
            this.recipients.requestedPage = page;

            try {
                const response = await getCirculationRecipients(
                    page
                );

                this.recipients.items = response.items;
                this.recipients.page = response.page;
                this.recipients.lastPage = response.last_page;
            } catch (problem) {
                this.recipients.error = problem.message;
            } finally {
                this.recipients.loading = false;
            }
        },

        openRequestedAction() {
            if (!this.item || this.isLibraryItemBusy || this.formMode) return;

            const action = this.$route.query.action;

            if (action === 'loan' || action === 'gift') {
                this.openStart(action);
            } else if (
                action === 'complete'
                && this.activeCirculation
            ) {
                this.openComplete(this.activeCirculation);
            }
        },

        openStart(type) {
            if (this.isLibraryItemBusy || this.formMode) return;

            const allowed = type === 'loan'
                ? this.canStartCirculation || this.isLegacyLoan
                : type === 'gift' && this.canStartCirculation;

            if (!allowed) return;

            this.clearFeedback();
            this.startType = type;
            this.formMode = 'start';
            this.loadRecipients(1);
        },

        openEditRecipient() {
            if (this.isLibraryItemBusy || this.formMode || this.activeCirculation?.type !== 'loan') return;
            this.clearFeedback();
            this.selectedMovement = this.activeCirculation;
            this.formMode = 'recipient';
            this.loadRecipients(1);
        },

        openComplete(movement) {
            if (this.isLibraryItemBusy || this.formMode || !movement) return;

            if (
                !['loaned', 'pending_delivery'].includes(
                    movement.status
                )
            ) {
                return;
            }

            this.clearFeedback();
            this.selectedMovement = movement;
            this.formMode = 'complete';
        },

        cancelForm() {
            if (this.saving) return;

            this.resetForm();
            this.clearFeedback();
        },

        registerMovement(input) {
            if (this.formMode === 'recipient' && this.selectedMovement) {
                return this.performMovement(() => updateCirculationRecipient(this.selectedMovement.id, input));
            }
            if (this.formMode !== 'start') return;

            const id = this.libraryItemId;

            return this.performMovement(
                () => startCirculation(id, input)
            );
        },

        finishMovement(completedOn) {
            if (
                this.formMode !== 'complete'
                || !this.selectedMovement
            ) {
                return;
            }

            const id = this.selectedMovement.id;

            return this.performMovement(
                () => completeCirculation(id, completedOn)
            );
        },

        async performMovement(operation) {
            if (
                this.saving
                || this.loading
                || this.history.loading
            ) {
                return;
            }

            this.saving = true;
            this.clearFeedback();

            let refresh = false;

            try {
                const response = await operation();

                this.notice = response.message;
                this.resetForm();
                refresh = true;
            } catch (problem) {
                this.errors = problem.errors ?? {};

                if ([403, 404].includes(problem.status)) {
                    this.item = null;
                    this.loadError = problem.message;
                    this.resetForm();
                } else {
                    this.actionError = problem.message;

                    if (problem.status === 409) {
                        this.resetForm();
                        refresh = true;
                    }
                }
            } finally {
                this.saving = false;
            }

            if (refresh) {
                await this.refreshItem();
            }
        },
    },
};
</script>

<template>
    <section aria-labelledby="library-item-title">
        <BookMetadataForm v-if="item" :key="item.id" ref="titleForm" field="title"
            class="mb-4" :value="item.book.title" :busy="isLibraryItemBusy" :errors="errors" @save="saveMetadata">
            <template #heading><h1 id="library-item-title" class="h3 mb-0 text-break">{{ item.book.title }}</h1></template>
        </BookMetadataForm>
        <h1 v-else id="library-item-title" class="h3 mb-4">Ejemplar</h1>
        <RouterLink
            :to="{ name: 'library' }"
            class="d-inline-block mb-3"
            :aria-disabled="isLibraryItemBusy"
            @click="isLibraryItemBusy && $event.preventDefault()"
        >
            Volver a Tu Biblioteca
        </RouterLink>

        <div
            v-if="loadError"
            class="alert alert-danger"
            role="alert"
        >
            <p class="mb-2">{{ loadError }}</p>

            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="isLibraryItemBusy"
                @click="loadItem"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <div
            v-if="actionError"
            class="alert alert-danger"
            role="alert"
        >
            {{ actionError }}
        </div>

        <div
            v-if="notice"
            class="alert alert-success"
            role="status"
        >
            {{ notice }}
        </div>

        <p v-if="loading" role="status">
            Cargando ejemplar...
        </p>

        <template v-if="item">
            <div class="d-flex align-items-center gap-3 mb-4">
                <span>Puntaje:</span>
                <BookRatingInput
                    class="detail-rating"
                    :id="'detail-rating-' + item.id"
                    :value="item.rating ?? null"
                    :book-title="item.book.title"
                    :disabled="isLibraryItemBusy"
                    @change="updateRating"
                />
            </div>

            <BookDetails
                :key="item.id"
                :book="copyBookDetails"
                editable-cover
                :busy="isLibraryItemBusy"
                @edit-cover="$refs.coverForm?.edit()"
                class="mb-4"
            >
                <template #synopsis-actions>
                    <BookSynopsisForm ref="synopsisForm" :description="copyBookDetails.description ?? ''"
                        :busy="isLibraryItemBusy" :errors="errors" @save="saveSynopsis">
                        <template #heading><h2 id="book-synopsis-title" class="h5 mb-0">Sinopsis</h2></template>
                    </BookSynopsisForm>
                </template>
                <template #language-actions="{ languageLabel }">
                    <BookMetadataForm ref="languageForm" field="language" :value="copyBookDetails.language ?? ''"
                        :busy="isLibraryItemBusy" :errors="errors" @save="saveMetadata">
                        <template #heading><span>{{ languageLabel }}</span></template>
                    </BookMetadataForm>
                </template>
                <template #cover-editor>
                    <BookCoverForm ref="coverForm" :busy="isLibraryItemBusy" :has-custom-cover="Boolean(item.cover_url)"
                        :errors="errors" @save="saveCover" @restore="saveCover()" />
                </template>
            </BookDetails>

            <div class="circulation-layout border-top pt-4 mb-4">
            <section
                aria-labelledby="item-circulation-title"
            >
                <h2 id="item-circulation-title" class="h5 mb-3">
                    Circulación del ejemplar
                </h2>

                <p class="mb-1">
                    Lectura:
                    {{
                        readingLabels[item.reading_status]
                        ?? item.reading_status
                    }}
                </p>

                <p v-if="!activeCirculation" class="mb-3">
                    Estado:
                    {{
                        availabilityLabels[item.availability_status]
                        ?? item.availability_status
                    }}
                </p>

                <CirculationMovementCard
                    v-if="activeCirculation"
                    class="mt-3"
                    :movement="activeCirculation"
                    current
                    :show-actions="!formMode"
                    :disabled="isLibraryItemBusy || Boolean(formMode)"
                    @complete="openComplete"
                />

                <button
                    v-if="activeCirculation?.type === 'loan' && !formMode"
                    type="button"
                    class="btn btn-outline-primary mt-3"
                    :disabled="isLibraryItemBusy"
                    @click="openEditRecipient"
                ><span class="button-label">Editar destinatario</span></button>

                <div
                    v-if="item.availability_status === 'reserved'"
                    class="mb-3"
                >
                    <p
                        v-if="item.active_reservation?.requester"
                        class="mb-1"
                    >
                        Reservado para:
                        {{ item.active_reservation.requester.name }}
                    </p>

                    <RouterLink
                        :to="{ name: 'circle' }"
                        :aria-disabled="isLibraryItemBusy"
                        @click="isLibraryItemBusy && $event.preventDefault()"
                    >
                        Registrar entrega o cancelar reserva en Tu Círculo
                    </RouterLink>
                </div>

                <p v-if="isLegacyLoan" role="status">
                    Préstamo sin destinatario ni fecha registrados.
                </p>

                <div
                    v-if="!formMode && (canStartCirculation || isLegacyLoan)"
                    class="d-flex flex-wrap gap-2"
                >
                    <button
                        v-if="canStartCirculation || isLegacyLoan"
                        type="button"
                        class="btn btn-primary"
                        :disabled="isLibraryItemBusy"
                        @click="openStart('loan')"
                    >
                        <span class="button-label">{{ isLegacyLoan
                            ? 'Completar préstamo'
                            : 'Registrar préstamo' }}</span>
                    </button>

                    <button
                        v-if="canStartCirculation"
                        type="button"
                        class="btn btn-outline-primary"
                        :disabled="isLibraryItemBusy"
                        @click="openStart('gift')"
                    ><span class="button-label">Registrar regalo</span></button>
                </div>

                <StartCirculationForm
                    v-if="['start', 'recipient'].includes(formMode)"
                    class="mt-4"
                    :library-item="item"
                    :initial-type="startType"
                    :editing-movement="formMode === 'recipient' ? selectedMovement : null"
                    :recipients="recipients.items"
                    :recipients-loading="recipients.loading"
                    :recipients-error="recipients.error"
                    :recipients-page="recipients.page"
                    :recipients-last-page="recipients.lastPage"
                    :busy="saving"
                    :errors="errors"
                    @submit="registerMovement"
                    @cancel="cancelForm"
                    @recipients-page-change="loadRecipients"
                    @retry-recipients="
                        loadRecipients(recipients.requestedPage)
                    "
                />

                <CompleteCirculationForm
                    v-if="
                        formMode === 'complete'
                        && selectedMovement
                    "
                    class="mt-4"
                    :movement="selectedMovement"
                    :busy="saving"
                    :errors="errors"
                    @submit="finishMovement"
                    @cancel="cancelForm"
                />
            </section>

                <CirculationHistory
                    title="Movimientos anteriores"
                    :heading-level="2"
                    :empty-message="historyEmptyMessage"
                    :movements="previousCirculations"
                    :loading="history.loading"
                    :error="history.error"
                    :page="history.page"
                    :last-page="history.lastPage"
                    :disabled="isLibraryItemBusy || Boolean(formMode)"
                    @retry="loadHistory(history.requestedPage)"
                    @page-change="loadHistory"
                    @complete="openComplete"
                />
            </div>

        </template>
    </section>
</template>

<style scoped>
.detail-rating {
    width: 64px;
}

.detail-rating :deep(.rating-selector) {
    min-height: 38px;
    padding: 6px 30px 6px 7px;
    font-size: 14px;
    background-size: 24px 24px;
    background-position: right 4px center;
}

.detail-rating :deep(.selected-label) {
    transform: none;
    text-align: center;
}

.circulation-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 32px;
    align-items: start;
}

.circulation-layout > section {
    min-width: 0;
}

@media (min-width: 992px) {
    .circulation-layout {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
