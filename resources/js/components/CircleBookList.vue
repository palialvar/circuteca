<script>
import MessageUserButton from './MessageUserButton.vue';

export default {
    name: 'CircleBookList',
    components: { MessageUserButton },

    props: {
        items: { type: Array, required: true },
        showAvailability: { type: Boolean, default: true },
        canRequest: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        ownerId: { type: Number, default: null },
        headingTag: {
            type: String,
            default: 'h2',
            validator: (value) => ['h2', 'h3'].includes(value),
        },
    },

    emits: ['request'],

    data() {
        return {
            failedCovers: new Set(),
        };
    },

    methods: {
        unavailableLabel(item) {
            return { reserved: 'Reservado', loaned: 'Prestado', gift_pending: 'Pendiente de entrega', gifted: 'Regalado' }[item.availability_status] ?? '';
        },
        offersLoan(item) {
            return [
                'available_for_loan',
                'available_for_loan_and_gift',
            ].includes(item.availability_status);
        },

        offersGift(item) {
            return [
                'available_for_gift',
                'available_for_loan_and_gift',
            ].includes(item.availability_status);
        },

        request(item, type) {
            if (
                !this.canRequest
                || this.busy
                || item.request_status === 'pending'
            ) {
                return;
            }

            const allowed = type === 'loan'
                ? this.offersLoan(item)
                : type === 'gift' && this.offersGift(item);

            if (allowed) {
                this.$emit('request', item, type);
            }
        },
    },
};
</script>

<template>
    <ul class="circle-book-list list-unstyled mb-0" :aria-busy="busy">
        <li
            v-for="item in items"
            :key="item.id"
            class="book-row"
            :class="{
                'without-availability': !showAvailability,
            }"
        >
            <div class="book-cover">
                <img
                    v-if="
                        item.book.thumbnail
                        && !failedCovers.has(item.book.id)
                    "
                    :src="item.book.thumbnail"
                    :alt="'Portada de ' + item.book.title"
                    loading="lazy"
                    @error="failedCovers.add(item.book.id)"
                >

                <img v-else src="/no-cover.png" alt="Sin portada" loading="lazy">
            </div>

            <div class="book-info">
                <component :is="headingTag" class="book-title">
                    <RouterLink v-if="ownerId && showAvailability"
                        :to="{ name: 'circle-book', params: { userId: ownerId, libraryItemId: item.id } }"
                        :aria-disabled="busy" @click="busy && $event.preventDefault()">
                        {{ item.book.title }}
                    </RouterLink>
                    <template v-else>{{ item.book.title }}</template>
                </component>

                <p class="book-author">
                    {{
                        (item.book.authors ?? []).join(', ')
                        || 'Autor no disponible'
                    }}
                </p>
            </div>

            <div
                v-if="
                    showAvailability
                    && (offersLoan(item) || offersGift(item) || unavailableLabel(item))
                "
                class="availability-actions"
            >
                <template v-if="unavailableLabel(item)">
                    <span class="availability-label available-loan">{{ unavailableLabel(item) }}</span>
                    <MessageUserButton v-if="canRequest && ownerId && ['pending', 'reserved'].includes(item.request_status)"
                        :user-id="ownerId" :disabled="busy" />
                </template>
                <template v-else-if="canRequest">
                    <button
                        v-if="item.request_status === 'pending'"
                        type="button"
                        class="btn btn-outline-secondary"
                        disabled
                        :aria-label="
                            'Solicitud pendiente para '
                            + item.book.title
                        "
                    ><span class="button-label">Solicitud pendiente</span></button>

                    <template v-else>
                        <button
                            v-if="offersLoan(item)"
                            type="button"
                            class="btn btn-primary"
                            :disabled="busy"
                            :aria-label="
                                'Solicitar préstamo de '
                                + item.book.title
                            "
                            @click="request(item, 'loan')"
                        ><span class="button-label">Solicitar préstamo</span></button>

                        <button
                            v-if="offersGift(item)"
                            type="button"
                            class="btn btn-outline-primary"
                            :disabled="busy"
                            :aria-label="
                                'Solicitar regalo de '
                                + item.book.title
                            "
                            @click="request(item, 'gift')"
                        ><span class="button-label">Solicitar regalo</span></button>
                    </template>
                    <MessageUserButton v-if="ownerId && ['pending', 'accepted'].includes(item.request_status)"
                        :user-id="ownerId" :disabled="busy" />
                </template>

                <template v-else>
                    <span
                        v-if="offersLoan(item)"
                        class="availability-label available-loan"
                    >
                        Disponible préstamo
                    </span>

                    <span
                        v-if="offersGift(item)"
                        class="availability-label available-gift"
                    >
                        Disponible regalo
                    </span>
                </template>
            </div>
        </li>
    </ul>
</template>

<style scoped>
.circle-book-list {
    display: grid;
    gap: 24px;
    min-width: 0;
}

.book-row {
    box-sizing: border-box;
    display: grid;
    grid-template-columns: 75px minmax(0, 1fr) auto;
    align-items: start;
    gap: 16px 20px;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    min-height: 156px;
    padding: 20px;
    border-radius: 10px;
    background: var(--circuteca-surface);
    color: var(--circuteca-text);
}

.book-row.without-availability {
    grid-template-columns: 75px minmax(0, 1fr);
}

.book-cover {
    display: grid;
    place-items: center;
    width: 75px;
    height: 116px;
}

.book-cover img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center top;
    filter: drop-shadow(3px 3px 3px rgb(0 0 0 / 20%));
}

.book-info {
    min-width: 0;
    overflow-wrap: anywhere;
}

.book-title {
    margin: 0 0 12px;
    font-size: 1.125rem;
    font-weight: 600;
    line-height: 1.35;
}

.book-author {
    margin: 0;
    font-size: 0.9rem;
    font-style: italic;
    line-height: 1.4;
}

.book-title a,
.book-title a:hover,
.book-title a:focus {
    color: inherit;
    text-decoration: none;
}

.availability-actions {
    display: flex;
    align-self: center;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    min-width: 0;
    max-width: 420px;
}

.availability-actions .btn {
    max-width: 100%;
    min-height: 44px;
    white-space: normal;
    overflow-wrap: anywhere;
}

.availability-label {
    padding: 6px 10px;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 700;
    color: var(--circuteca-text);
}

.available-loan {
    background: #E9C46A;
}

.available-gift {
    background: #BA80C4;
}

@media (max-width: 767px) {
    .book-row {
        grid-template-columns: 75px minmax(0, 1fr);
        gap: 16px;
        padding: 16px;
        min-height: 148px;
    }

    .availability-actions {
        grid-column: 1 / -1;
        justify-content: flex-start;
        max-width: 100%;
    }

    .availability-actions .btn {
        flex: 1 1 150px;
    }

    .book-title {
        font-size: 1.1rem;
    }
}

@media (max-width: 359px) {
    .book-row,
    .book-row.without-availability {
        grid-template-columns: 60px minmax(0, 1fr);
        column-gap: 12px;
    }

    .book-cover {
        width: 60px;
        height: 93px;
    }

    .book-title {
        font-size: 1rem;
    }

    .book-author {
        font-size: 0.8rem;
    }
}
</style>
