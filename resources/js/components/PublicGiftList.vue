<script>
import { RouterLink } from 'vue-router';

export default {
    name: 'PublicGiftList',

    components: {
        RouterLink,
    },

    props: {
        items: { type: Array, required: true },
        disabled: { type: Boolean, default: false },
        viewerId: { type: Number, default: null },
    },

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

                <span v-else class="small text-center">
                    Sin portada
                </span>
            </div>

            <div class="gift-info">
                <h2 class="h5 mb-2">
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
                </h2>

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

            <span v-if="item.is_reserved" class="gift-reserved">Reservado</span>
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
    align-items: center;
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
    filter: drop-shadow(4px 4px 4px rgb(0 0 0 / 25%));
}

.gift-info {
    grid-area: info;
    min-width: 0;
    overflow-wrap: anywhere;
}

.gift-info h2 {
    font-size: 1.125rem;
    font-weight: 600;
}

.gift-info h2 a {
    color: var(--circuteca-text);
    text-decoration: none;
}

.gift-info h2 a:hover {
    color: var(--circuteca-green);
    text-decoration: underline;
}

.gift-author {
    font-style: italic;
}

.gift-reserved {
    grid-area: status;
    padding: 8px 14px;
    border-radius: 10px;
    background: var(--circuteca-yellow, #E9C46A);
    color: var(--circuteca-text);
    font-weight: 700;
}

@media (max-width: 767px) {
    .gift-row {
        grid-template-columns: 75px minmax(0, 1fr);
        grid-template-areas: 'cover info' 'status status';
        gap: 12px 16px;
        padding: 16px;
    }

    .gift-reserved {
        justify-self: end;
    }
}

</style>
