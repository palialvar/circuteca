<script>
export default {
    name: 'WishlistBookCard',

    props: {
        item: { type: Object, required: true },
        busy: { type: Boolean, default: false },
    },

    emits: ['remove'],

    data() {
        return { failedCover: false };
    },

    computed: {
        bookDetails() {
            return this.item.book;
        },

        authorNamesText() {
            return (this.bookDetails.authors ?? []).join(', ') || 'Autor no disponible';
        },
    },

    watch: {
        'bookDetails.thumbnail'() {
            this.failedCover = false;
        },
    },

    methods: {
        remove() {
            if (this.busy) return;

            this.$emit('remove', this.item);
        },
    },
};
</script>

<template>
    <article
        class="wishlist-book-card"
        :aria-labelledby="'wishlist-book-title-' + item.id"
        :aria-busy="busy"
    >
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

        <div class="book-info">
            <h2 :id="'wishlist-book-title-' + item.id" class="book-title">
                {{ bookDetails.title }}
            </h2>
            <p class="book-author">{{ authorNamesText }}</p>
        </div>

        <button
            type="button"
            class="remove-button"
            :disabled="busy"
            :aria-label="'Quitar ' + bookDetails.title + ' de Tu Wishlist'"
            title="Quitar de Tu Wishlist"
            @click="remove"
        >
            <img
                src="/eliminar.png"
                alt=""
                width="33"
                height="30"
                aria-hidden="true"
            >
        </button>
    </article>
</template>

<style scoped>
.wishlist-book-card {
    box-sizing: border-box;
    width: 100%;
    max-width: 100%;
    display: grid;
    grid-template-columns: 75px minmax(0, 1fr) 44px;
    grid-template-areas: "cover info remove";
    gap: 12px 20px;
    align-items: start;
    min-width: 0;
    min-height: 156px;
    padding: 20px;
    border-radius: 10px;
    background: var(--circuteca-surface);
    color: var(--circuteca-text);
}

.book-cover {
    grid-area: cover;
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
    grid-area: info;
    min-width: 0;
}

.book-title {
    min-width: 0;
    margin: 0 0 12px;
    font-size: 1.125rem;
    font-weight: 600;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.book-author {
    min-width: 0;
    margin: 0;
    font-size: 0.9rem;
    font-style: italic;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.remove-button {
    grid-area: remove;
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    cursor: pointer;
}

.remove-button img {
    display: block;
    width: 33px;
    height: 30px;
    object-fit: contain;
}

.remove-button:hover:not(:disabled) {
    background: rgb(74 94 45 / 8%);
}

.remove-button:focus-visible {
    outline: 3px solid var(--circuteca-green);
    outline-offset: 3px;
}

.remove-button:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

@media (min-width: 992px) {
    .remove-button {
        margin-top: calc(21px + var(--circuteca-label-control-gap));
    }
}

@media (max-width: 575px) {
    .wishlist-book-card {
        gap: 12px 16px;
        padding: 16px;
        min-height: 148px;
    }

    .book-title {
        font-size: 1.1rem;
    }
}

@media (max-width: 359px) {
    .wishlist-book-card {
        grid-template-columns: 60px minmax(0, 1fr) 44px;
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
