<script>
import BookSearch from './BookSearch.vue';
import BookConfirmation from './BookConfirmation.vue';

export default {
    name: 'AddBookPanel',

    components: {
        BookSearch,
        BookConfirmation,
    },

    props: {
        selected: { type: Object, default: null },
        disabled: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },

    emits: ['select', 'added', 'cancel', 'search-busy', 'save-busy', 'manual-navigation'],

    methods: {
        navigateManually(event) {
            if (this.busy) {
                event.preventDefault();
                return;
            }

            this.$emit('manual-navigation');
        },
    },
};
</script>

<template>
    <section class="add-book-panel" aria-labelledby="add-book-title">
        <h2 id="add-book-title" class="panel-title">Agregar un libro</h2>

        <BookSearch
            compact
            id-prefix="add-book"
            :disabled="disabled"
            @select="$emit('select', $event)"
            @busy="$emit('search-busy', $event)"
        />

        <template v-if="!selected">
            <p class="panel-separator">o</p>

            <RouterLink
                :to="{ name: 'manual-book' }"
                class="btn btn-primary manual-entry-link"
                :class="{ disabled: busy }"
                :aria-disabled="busy"
                :tabindex="busy ? -1 : 0"
                @click="navigateManually"
            ><span class="button-label">Carga manual</span></RouterLink>
        </template>

        <BookConfirmation
            v-else
            :key="selected.book_id ? 'local-' + selected.book_id : selected.google_volume_id"
            :book="selected"
            :disabled="busy"
            @added="(item, destination) => $emit('added', item, destination)"
            @cancel="$emit('cancel')"
            @busy="$emit('save-busy', $event)"
        />
    </section>
</template>

<style scoped>
.add-book-panel {
    min-width: 0;
    overflow-wrap: anywhere;
}

.panel-title {
    margin: 0 0 44px;
    color: var(--circuteca-text);
    font-size: 1.75rem;
    font-weight: 600;
    text-align: center;
}

.panel-separator {
    margin: 32px 0;
    font-size: 1.25rem;
    text-align: center;
}

.manual-entry-link {
    display: block;
    width: 244px;
    max-width: 100%;
    margin-inline: auto;
    border-radius: 10px;
    text-align: center;
}

.add-book-panel :deep(.collection-actions) {
    flex-direction: column;
    align-items: stretch;
    gap: 16px;
}

.add-book-panel :deep(.wishlist-action) {
    margin-top: 0;
}

.add-book-panel :deep(.collection-actions .form-select) {
    width: 100%;
}

@media (max-width: 991px) {
    .panel-title {
        padding-inline: 20px;
        margin-bottom: 28px;
    }

    .panel-separator {
        margin-block: 36px;
    }
}
</style>
