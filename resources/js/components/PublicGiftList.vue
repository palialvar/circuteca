<script>
import { RouterLink } from 'vue-router';
import MessageUserButton from './MessageUserButton.vue';

export default {
    name: 'PublicGiftList',

    components: {
        RouterLink,
        MessageUserButton,
    },

    props: {
        items: { type: Array, required: true },
        disabled: { type: Boolean, default: false },
        viewerId: { type: Number, default: null },
        requestingId: { type: Number, default: null },
        headingTag: { type: String, default: 'h2' },
    },

    emits: ['request-gift'],

    data() {
        return {
            failedCovers: new Set(),
        };
    },
};
</script>

<template>
    <ul class="public-gift-list list-unstyled mb-0">
        <li
            v-for="item in items"
            :key="item.id"
            class="gift-row"
        >
            <div class="gift-cover">
                <img
                    v-if="
                        item.book.thumbnail
                        && !failedCovers.has(item.book.id)
                    "
                    :src="item.book.thumbnail"
                    :alt="'Portada de ' + item.book.title"
                    loading="lazy"
                    width="80"
                    height="120"
                    @error="failedCovers.add(item.book.id)"
                >

                <img v-else src="/no-cover.png" alt="Sin portada" loading="lazy" width="80" height="120">
            </div>

            <div class="gift-info">
                <component :is="headingTag" class="gift-title h5 mb-2">
                    <RouterLink
                        :to="{
                            name: 'public-gift',
                            params: {
                                libraryItemId: item.id,
                            },
                        }"
                        :aria-disabled="disabled ? 'true' : undefined"
                        @click="disabled && $event.preventDefault()"
                    >
                        {{ item.book.title }}
                    </RouterLink>
                </component>

                <p class="gift-author mb-2">
                    {{
                        (item.book.authors ?? []).join(', ')
                        || 'Autor no disponible'
                    }}
                </p>

                <p class="small mb-1">
                    <strong class="me-1">Lo ofrece:</strong>
                    <RouterLink
                        v-if="viewerId"
                        :to="viewerId === item.owner.id
                            ? { name: 'profile' }
                            : { name: 'circle', query: { person: String(item.owner.id) } }"
                        :aria-disabled="disabled ? 'true' : undefined"
                        @click="disabled && $event.preventDefault()"
                    >
                        {{ item.owner.name }}
                    </RouterLink>
                    <template v-else>{{ item.owner.name }}</template>
                </p>

                <p class="small mb-0">
                    <strong>Ciudad:</strong>
                    {{ item.owner.city || 'Ciudad sin especificar' }}
                </p>
            </div>

            <div v-if="item.is_reserved || (viewerId && viewerId !== item.owner.id)" class="gift-actions"
                :class="{ 'with-message': viewerId && item.requested_by_viewer && viewerId !== item.owner.id }">
                <span v-if="item.is_reserved" class="gift-reserved">{{ viewerId && item.requested_by_viewer ? 'Tu reserva' : 'Reservado' }}</span>
                <button v-else type="button" class="btn btn-primary" :disabled="disabled || requestingId !== null"
                    :aria-label="'Solicitar como regalo: ' + item.book.title"
                    @click="$emit('request-gift', item)">
                    <span class="button-label">{{ requestingId === item.id ? 'Enviando solicitud...' : 'Solicitar regalo' }}</span>
                </button>
                <MessageUserButton v-if="viewerId && item.requested_by_viewer && viewerId !== item.owner.id"
                    :user-id="item.owner.id" :book-title="item.book.title" :disabled="disabled || requestingId !== null" />
            </div>
        </li>
    </ul>
</template>

<style scoped>
.public-gift-list {
    display: grid;
    gap: 24px;
}

.gift-row {
    display: grid;
    grid-template-columns: 75px minmax(0, 1fr) auto;
    grid-template-areas: 'cover info status';
    align-items: start;
    gap: 12px 20px;
    padding: 24px;
    border-radius: 10px;
    background: var(--circuteca-surface);
}

.gift-cover {
    grid-area: cover;
    align-self: start;
    width: 75px;
    height: 116px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--circuteca-paper);
}

.gift-cover img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center top;
    filter: drop-shadow(4px 4px 4px rgb(0 0 0 / 25%));
}

.gift-info {
    grid-area: info;
    min-width: 0;
    overflow-wrap: anywhere;
}

.gift-title {
    font-size: 1.125rem;
    font-weight: 600;
}

.gift-title a {
    color: var(--circuteca-text);
    text-decoration: none;
}

.gift-title a:hover {
    color: var(--circuteca-green);
    text-decoration: underline;
}

.gift-author {
    font-style: italic;
}

.gift-reserved {
    padding: 8px 14px;
    border-radius: 10px;
    background: var(--circuteca-yellow, #E9C46A);
    color: var(--circuteca-text);
    font-weight: 700;
}

.gift-actions {
    grid-area: status;
    align-self: center;
    display: grid;
    justify-items: end;
    gap: 10px;
    width: 190px;
    max-width: 100%;
}

.gift-actions .btn { max-width: 100%; white-space: normal; }

@media (min-width: 768px) {
    .gift-actions.with-message {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        width: auto;
    }
}

@media (max-width: 767px) {
    .gift-row {
        grid-template-columns: 75px minmax(0, 1fr);
        grid-template-areas: 'cover info' 'status status';
        gap: 12px 16px;
        padding: 16px;
    }

    .gift-actions {
        justify-self: start;
        justify-items: start;
        width: 100%;
    }
}

</style>
