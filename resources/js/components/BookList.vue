<script>
import LibraryBookCard from './LibraryBookCard.vue';
import WishlistBookCard from './WishlistBookCard.vue';

export default {
    name: 'BookList',

    components: {
        LibraryBookCard,
        WishlistBookCard,
    },

    props: {
        items: { type: Array, required: true },
        kind: { type: String, default: 'library' },
        busy: { type: Boolean, default: false },
    },

    emits: [
        'remove',
        'status-change',
        'availability-change',
        'rating-change',
    ],
};
</script>

<template>
    <p v-if="!items.length" role="status">
        <template v-if="kind === 'library'">Todavía no agregaste libros a tu biblioteca.</template>
        <template v-else>
            <span class="wishlist-empty-desktop">Tu Wishlist está vacía.</span>
            <span class="wishlist-empty-mobile">Toca el botón "+" para agregar libros a tu lista de libros que quisieras tener.</span>
        </template>
    </p>

    <ul
        v-else-if="kind === 'library'"
        class="library-list list-unstyled"
    >
        <li v-for="item in items" :key="item.id">
            <LibraryBookCard
                :item="item"
                :busy="busy"
                @remove="$emit('remove', $event)"
                @status-change="
                    (entry, status) => $emit('status-change', entry, status)
                "
                @availability-change="
                    (entry, status) => $emit('availability-change', entry, status)
                "
                @rating-change="
                    (entry, rating) => $emit('rating-change', entry, rating)
                "
            />
        </li>
    </ul>

    <ul v-else class="wishlist-list list-unstyled">
        <li v-for="item in items" :key="item.id">
            <WishlistBookCard
                :item="item"
                :busy="busy"
                @remove="$emit('remove', $event)"
            />
        </li>
    </ul>
</template>

<style scoped>
.wishlist-empty-mobile { display: none; }

@media (max-width: 991px) {
    .wishlist-empty-desktop { display: none; }
    .wishlist-empty-mobile {
        display: block;
        text-align: left;
        font-size: calc(1em + 3pt);
        line-height: 1.4;
    }
}

.library-list,
.wishlist-list {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 24px;
    min-width: 0;
    width: 100%;
    margin: 0;
}

.library-list > li,
.wishlist-list > li {
    min-width: 0;
}
</style>
