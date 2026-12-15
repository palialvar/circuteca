<script>
import { RouterLink } from 'vue-router';
import BookStatusSelect from './BookStatusSelect.vue';
import BookRatingInput from './BookRatingInput.vue';

export default {
    name: 'LibraryBookCard',

    components: {
        RouterLink,
        BookStatusSelect,
        BookRatingInput,
    },

    props: {
        item: {
            type: Object,
            required: true,
        },

        busy: {
            type: Boolean,
            default: false,
        },
    },

    emits: [
        'remove',
        'status-change',
        'availability-change',
        'rating-change',
    ],

    data() {
        return {
            failedCover: false,
        };
    },

    computed: {
        readingStatusOptions() {
            return [
                { value: 'to_read', label: 'Por leer', marker: '/marcador-terr.png' },
                { value: 'reading', label: 'Leyendo', marker: '/marcador-amarillo.png' },
                { value: 'read', label: 'Leído', marker: '/marcador-leido.png' },
            ];
        },

        availabilityStatusOptions() {
            return [
                { value: 'not_offered', label: 'Privado', marker: '/marcador-privado.png' },
                { value: 'available_for_loan', label: 'Disponible préstamo', marker: '/marcador-lila.png' },
                { value: 'loaned', label: 'Prestado', marker: '/marcador-prestado.png' },
                { value: 'available_for_loan_and_gift', label: 'Préstamo y Regalo', marker: '/regalo.png' },
                { value: 'gift_pending', label: 'Pendiente entrega', marker: '/marcador-privado.png', disabled: true },
                { value: 'gifted', label: 'Regalado', marker: '/marcador-privado.png', disabled: true },
                { value: 'reserved', label: 'Reservado', marker: '/marcador-privado.png', disabled: true },
            ];
        },

        bookDetails() {
            return { ...this.item.book, thumbnail: this.item.cover_url ?? this.item.book.thumbnail };
        },

        authorNamesText() {
            return (this.bookDetails.authors ?? []).join(', ')
                || 'Autor no disponible';
        },

        isPublicGift() {
            return [
                'available_for_gift',
                'available_for_loan_and_gift',
            ].includes(this.item.availability_status);
        },

        isAvailabilityLocked() {
            return Boolean(
                this.item.active_circulation
                || this.item.active_reservation
            ) || [
                'loaned',
                'gift_pending',
                'gifted',
                'reserved',
            ].includes(this.item.availability_status);
        },

        hasPendingCirculation() {
            return Boolean(
                this.item.active_circulation
                || this.item.active_reservation
            ) || [
                'loaned',
                'gift_pending',
                'reserved',
            ].includes(this.item.availability_status);
        },

        isRemovalDisabled() {
            return this.busy || this.hasPendingCirculation;
        },

        giftHelpText() {
            if (this.isAvailabilityLocked) {
                return 'No podés cambiar esta opción en el estado actual.';
            }

            return this.isPublicGift
                ? 'Publicado en el catálogo público de regalos.'
                : 'Al marcarlo para regalo, será visible en el catálogo público.';
        },

        removeHelpText() {
            return this.hasPendingCirculation
                ? 'Finalizá el movimiento o cancelá la reserva antes de quitar el libro.'
                : 'Quitar este ejemplar de tu biblioteca.';
        },

        readingMarkerUrl() {
            const markers = {
                to_read: '/marcador-terr.png',
                reading: '/marcador-amarillo.png',
                read: '/marcador-leido.png',
            };

            return markers[this.item.reading_status] ?? null;
        },

        selectedAvailabilityStatus() {
            return this.item.availability_status === 'available_for_gift'
                ? 'available_for_loan_and_gift'
                : this.item.availability_status;
        },

        availabilityMarkerUrl() {
            const markers = {
                not_offered: '/marcador-privado.png',
                available_for_loan: '/marcador-lila.png',
                available_for_loan_and_gift: '/regalo.png',
                loaned: '/marcador-prestado.png',
                gift_pending: '/marcador-privado.png',
                gifted: '/marcador-privado.png',
                reserved: '/marcador-privado.png',
            };

            return markers[this.selectedAvailabilityStatus] ?? null;
        },

        activeCirculation() {
            return this.item.active_circulation;
        },

        recipientActionLabel() {
            return this.activeCirculation?.type === 'gift'
                ? 'Para entregar a:'
                : 'Prestado a:';
        },

        completionActionLabel() {
            return this.activeCirculation?.type === 'gift'
                ? 'Registrar entrega'
                : 'Registrar devolución';
        },
    },

    watch: {
        'bookDetails.thumbnail'() {
            this.failedCover = false;
        },
    },

    methods: {
        detailRoute(action = null) {
            const route = {
                name: 'library-item',
                params: {
                    libraryItemId: this.item.id,
                },
            };

            if (action) {
                route.query = { action };
            }

            return route;
        },


        changeStatus(event) {
            const status = event.target.value;

            event.target.value = this.item.reading_status;

            if (this.busy) return;

            this.$emit('status-change', this.item, status);
        },

        changeAvailability(event) {
            const selectedStatus = event.target.value;

            event.target.value = this.item.availability_status;

            if (this.busy || this.isAvailabilityLocked) return;

            this.$emit(
                'availability-change',
                this.item,
                selectedStatus
            );
        },

        remove() {
            if (this.isRemovalDisabled) return;

            this.$emit('remove', this.item);
        },
    },
};
</script>

<template>
    <article
        class="library-book-card"
        :aria-labelledby="'library-book-title-' + item.id"
        :aria-busy="busy"
    >
        <div class="card-content">
            <div class="book-heading">
                <div class="book-cover">
                    <img
                        v-if="bookDetails.thumbnail && !failedCover"
                        :src="bookDetails.thumbnail"
                        :alt="'Portada de ' + bookDetails.title"
                        loading="lazy"
                        @error="failedCover = true"
                    >

                    <img v-else src="/no-cover.png" alt="Sin portada" loading="lazy">
                </div>

                <div class="book-information">
                    <h2
                        :id="'library-book-title-' + item.id"
                        class="book-title"
                    >
                        <RouterLink
                            :to="detailRoute()"
                            :aria-disabled="busy"
                            @click="busy && $event.preventDefault()"
                        >
                            {{ bookDetails.title }}
                        </RouterLink>
                    </h2>

                    <p class="book-author">{{ authorNamesText }}</p>

                </div>
            </div>

            <div class="reading-control">
                <label
                    :for="'reading-status-' + item.id"
                    class="visually-hidden"
                >
                    Lectura:
                </label>

                <BookStatusSelect
                    :id="'reading-status-' + item.id"
                    class="status-select"
                    :value="item.reading_status"
                    :options="readingStatusOptions"
                    illustrated
                    :marker="readingMarkerUrl"
                    :disabled="busy"
                    :aria-label="'Estado de lectura de ' + bookDetails.title"
                    @change="changeStatus"
                />
            </div>

            <BookRatingInput
                :id="'rating-' + item.id"
                class="rating-control"
                :value="item.rating ?? null"
                :book-title="bookDetails.title"
                :disabled="busy"
                @change="$emit('rating-change', item, $event)"
            />

            <div class="availability-control">
                <label
                    :for="'availability-status-' + item.id"
                    class="form-label control-label"
                >
                    Estado:
                </label>

                <BookStatusSelect
                    :id="'availability-status-' + item.id"
                    class="status-select"
                    :value="selectedAvailabilityStatus"
                    :options="availabilityStatusOptions"
                    illustrated
                    :marker="availabilityMarkerUrl"
                    :disabled="busy || isAvailabilityLocked"
                    :aria-label="'Estado de disponibilidad de ' + bookDetails.title"
                    :aria-describedby="'gift-help-' + item.id"
                    @change="changeAvailability"
                />

                <RouterLink
                    v-if="isPublicGift"
                    :to="{ name: 'public-gift', params: { libraryItemId: item.id } }"
                    class="publication-link"
                    :aria-disabled="busy"
                    @click="busy && $event.preventDefault()"
                >Ver publicación</RouterLink>

                <div
                    v-if="item.availability_status === 'reserved'"
                    class="circulation-summary"
                >
                    <p v-if="item.active_reservation?.requester">
                        Reservado para:
                        {{ item.active_reservation.requester.name }}
                    </p>

                    <RouterLink
                        :to="{ name: 'circle' }"
                        :aria-disabled="busy"
                        @click="busy && $event.preventDefault()"
                    >
                        Gestionar reserva en Tu Círculo
                    </RouterLink>
                </div>

                <div
                    v-else-if="activeCirculation"
                    class="circulation-summary"
                >
                    <p>
                        {{ recipientActionLabel }}

                        <RouterLink
                            v-if="activeCirculation.recipient_user_id"
                            :to="{
                                name: 'user-profile',
                                params: {
                                    userId: activeCirculation.recipient_user_id,
                                },
                            }"
                            :aria-disabled="busy"
                            @click="busy && $event.preventDefault()"
                        >
                            {{ activeCirculation.recipient_name }}
                        </RouterLink>

                        <span v-else>
                            {{ activeCirculation.recipient_name }}
                        </span>
                    </p>

                    <RouterLink
                        :to="detailRoute('complete')"
                        :aria-disabled="busy"
                        @click="busy && $event.preventDefault()"
                    >
                        {{ completionActionLabel }}
                    </RouterLink>
                </div>

                <div
                    v-else-if="item.availability_status === 'loaned'"
                    class="circulation-summary"
                >
                    <p>Falta registrar a quién lo prestaste.</p>

                    <RouterLink
                        :to="detailRoute('loan')"
                        :aria-disabled="busy"
                        @click="busy && $event.preventDefault()"
                    >
                        Completar préstamo
                    </RouterLink>
                </div>
            </div>

            <button
                type="button"
                class="icon-button remove-button"
                :disabled="isRemovalDisabled"
                :aria-label="'Quitar ' + bookDetails.title + ' de tu biblioteca'"
                :aria-describedby="'remove-help-' + item.id"
                :title="removeHelpText"
                @click="remove"
            >
                <img
                    src="/library/delete.svg"
                    alt=""
                    width="28"
                    height="25"
                    aria-hidden="true"
                >
            </button>

        </div>

        <p
            :id="'gift-help-' + item.id"
            class="visually-hidden"
        >
            {{ giftHelpText }}
        </p>

        <p
            :id="'remove-help-' + item.id"
            class="visually-hidden"
        >
            {{ removeHelpText }}
        </p>
    </article>
</template>

<style scoped>
.library-book-card {
    box-sizing: border-box;
    position: relative;
    width: 100%;
    min-width: 0;
    min-height: 159px;
    padding: 24px 58px 19px 29px;
    border-radius: 10px;
    background: var(--circuteca-surface);
    color: var(--circuteca-text);
}

.card-content {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 194px 118px 79px 40px;
    column-gap: 20px;
    align-items: start;
    min-width: 0;
}

.book-heading {
    grid-column: 1;
    grid-row: 1;
    display: grid;
    grid-template-columns: 75px minmax(0, 1fr);
    gap: 15px;
    align-items: start;
    min-width: 0;
}

.book-cover {
    width: 75px;
    height: 116px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.book-cover img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center top;
    filter: drop-shadow(4px 4px 4px rgb(0 0 0 / 25%));
}

.book-information {
    min-width: 0;
    overflow-wrap: anywhere;
}

.book-title {
    margin: 0 0 12px;
    font-size: 20px;
    font-weight: 600;
    line-height: 1.35;
}

.book-title a {
    color: inherit;
    text-decoration: none;
}

.book-title a:hover {
    color: var(--circuteca-green);
    text-decoration: underline;
}

.book-author {
    margin: 0;
    font-size: 15px;
    font-style: italic;
    font-weight: 600;
    line-height: 1.35;
}

.reading-control {
    grid-column: 3;
    grid-row: 1;
    min-width: 0;
    margin-top: calc(25px + var(--circuteca-label-control-gap));
}

.availability-control {
    grid-column: 2;
    grid-row: 1;
    min-width: 0;
}

.control-label {
    display: block;
    font-size: 18px;
    font-weight: 600;
    line-height: 25px;
}

.rating-control {
    grid-column: 4;
    grid-row: 1;
    margin-top: calc(25px + var(--circuteca-label-control-gap));
}

.card-content :deep(.wrapping-status-select) {
    box-shadow: var(--circuteca-control-shadow);
    min-height: 36px;
    padding: 6px 25px 6px 6px;
    font-size: 16px;
    line-height: 22px;
    background-size: 20px 24px;
    background-position: right 4px top 5px;
}

.card-content :deep(.book-rating-input) {
    width: 68px;
}

.card-content :deep(.rating-selector) {
    padding: 5px 30px 5px 7px;
    font-size: 16px;
    line-height: 24px;
    background-size: 26px 25px;
}

.card-content :deep(.rating-selector .selected-label) {
    white-space: nowrap;
    transform: translateY(1px);
}

.circulation-summary {
    margin-top: 8px;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.circulation-summary p {
    margin-bottom: 4px;
}

.icon-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    cursor: pointer;
}

.icon-button:focus-visible {
    outline: 3px solid var(--circuteca-green);
    outline-offset: 3px;
}

.icon-button:hover:not(:disabled) {
    background: rgb(74 94 45 / 8%);
}

.icon-button:disabled {
    cursor: not-allowed;
    opacity: .45;
}

.remove-button {
    grid-column: 5;
    grid-row: 1;
    margin-top: calc(23px + var(--circuteca-label-control-gap));
    margin-left: 30px;
    width: 40px;
    height: 40px;
}

.remove-button img {
    display: block;
    width: 27.5px;
    height: 25px;
}

.publication-link {
    display: inline-block;
    margin-top: 4px;
    font-size: 11px;
    line-height: 1.3;
    text-align: left;
}

/* La distribuci?n compacta tambi?n cubre ventanas desktop intermedias. */
@media (min-width: 992px) and (max-width: 1279px) {
    .library-book-card {
        padding: 20px;
    }

    .card-content {
        grid-template-columns: minmax(0, 1fr) 118px 79px 40px;
        gap: 20px 12px;
    }

    .book-heading {
        grid-column: 1 / 4;
    }

    .availability-control {
        grid-column: 1;
        grid-row: 2;
    }

    .reading-control {
        grid-column: 2;
        grid-row: 2;
    }

    .rating-control {
        grid-column: 3;
        grid-row: 2;
    }

    .remove-button { grid-column: 4; grid-row: 2; }

}

@media (max-width: 991px) {
    .library-book-card {
        min-height: 0;
        padding: 16px 23px 20px;
    }

    .card-content {
        grid-template-columns: 75px minmax(0, 1fr) 79px 28px;
        grid-template-rows: min-content minmax(0, 1fr) auto auto;
        grid-template-areas:
            'cover title title title'
            'cover author author remove'
            'availability availability reading reading'
            'availability availability rating rating';
        gap: 16px 13px;
        align-items: center;
    }

    .book-heading, .book-information {
        display: contents;
    }

    .book-cover {
        grid-area: cover;
        align-self: start;
    }

    .book-title {
        grid-area: title;
        align-self: start;
        margin: 0 0 0 16px;
        font-size: 20px;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .book-author {
        align-self: start;
        grid-area: author;
        margin-left: 18px;
        font-size: 15px;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .rating-control {
        grid-area: rating;
        align-self: start;
        margin-top: 0;
        justify-self: start;
    }

    .remove-button {
        grid-area: remove;
        position: static;
        transform: translateY(-17px);
        justify-self: center;
        width: 40px;
        height: 40px;
        margin-top: 0;
        margin-left: 0;
    }

    .publication-link {
        margin: 0;
        flex-basis: 100%;
        text-align: left;
    }

    .reading-control {
        grid-area: reading;
        width: 100%;
        align-self: start;
        margin-top: calc(26px + var(--circuteca-label-control-gap));
    }

    .availability-control {
        grid-area: availability;
        width: 100%;
        justify-self: start;
        align-self: start;
        margin-top: 4px;
    }

    .control-label {
        font-size: 16px;
        line-height: 22px;
    }

}

@media (max-width: 389px) {
    .library-book-card {
        padding-inline: 16px;
    }

    .card-content {
        grid-template-columns: 65px minmax(0, 1fr) 68px 28px;
        column-gap: 8px;
    }

    .book-cover {
        width: 65px;
        height: 101px;
    }

    .book-title {
        margin-left: 6px;
    }

    .book-author {
        margin-left: 6px;
    }

    .card-content :deep(.book-rating-input) {
        width: 68px;
    }

    .card-content :deep(.rating-selector) {
        padding-right: 30px;
        font-size: 16px;
    }

}
</style>
