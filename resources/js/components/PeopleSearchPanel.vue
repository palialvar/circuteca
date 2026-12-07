<script>
import CirclePeopleList from './CirclePeopleList.vue';
import PaginationControls from './PaginationControls.vue';
import PeopleSearchForm from './PeopleSearchForm.vue';

export default {
    name: 'PeopleSearchPanel',

    components: { CirclePeopleList, PaginationControls, PeopleSearchForm },

    props: {
        modelValue: { type: String, default: '' },
        mobileTitle: { type: String, default: '' },
        state: { type: Object, required: true },
        busy: { type: Boolean, default: false },
    },

    emits: ['update:modelValue', 'search', 'clear', 'retry', 'page-change', 'request', 'accept', 'reject'],

    methods: {
        focusInput() {
            this.$refs.form?.focusInput();
        },
    },
};
</script>

<template>
    <aside class="people-search-panel" aria-labelledby="people-search-title">
        <h2 id="people-search-title" class="panel-title" :class="{ 'has-mobile-title': mobileTitle }">
            <span class="default-title">Buscar personas</span>
            <span v-if="mobileTitle" class="mobile-title">{{ mobileTitle }}</span>
        </h2>

        <PeopleSearchForm
            ref="form"
            class="panel-search-form"
            :model-value="modelValue"
            :disabled="busy"
            :loading="state.loading"
            :can-clear="Boolean(modelValue || state.searched || state.error)"
            :error="state.errors.q?.[0] ?? ''"
            @update:model-value="$emit('update:modelValue', $event)"
            @search="$emit('search')"
            @clear="$emit('clear')"
        />

        <div v-if="state.error" class="alert alert-danger search-error" role="alert">
            <span>{{ state.error }}</span>
            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="busy"
                @click="$emit('retry')"
            ><span class="button-label">Reintentar</span></button>
        </div>
        <p v-if="state.loading" role="status">Buscando personas...</p>

        <template v-if="state.searched">
            <p v-if="!state.items.length" class="search-empty" role="status">
                No encontramos personas con ese nombre.
            </p>
            <div v-else class="people-results" role="region" aria-label="Resultados de búsqueda de personas" tabindex="0">
                <CirclePeopleList
                    :people="state.items"
                    :busy="busy"
                    @request="$emit('request', $event)"
                    @accept="$emit('accept', $event)"
                    @reject="$emit('reject', $event)"
                />
            </div>
            <PaginationControls
                :page="state.page"
                :last-page="state.lastPage"
                :disabled="busy"
                label="Páginas de búsqueda de personas"
                @page-change="$emit('page-change', $event)"
            />
        </template>
    </aside>
</template>

<style scoped>
.people-search-panel {
    min-width: 0;
    padding-top: 6px;
}

.panel-title {
    margin: 0 0 44px;
    color: var(--circuteca-text);
    font-size: var(--circuteca-search-title-size);
    line-height: 1.4;
    font-weight: 600;
    text-align: left;
}

.search-empty {
    padding: 16px;
    border-radius: 10px;
    background: var(--circuteca-surface);
}

.panel-search-form {
    margin-bottom: 20px;
}

.search-error {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
}

.search-error .btn {
    flex-shrink: 0;
}

.people-results {
    position: relative;
    max-height: min(600px, 60dvh);
    padding-right: 8px;
    overflow-y: auto;
    overscroll-behavior-y: contain;
    scrollbar-width: thin;
    scrollbar-color: var(--circuteca-green) transparent;
}

.people-results:focus-visible {
    outline: 2px solid var(--circuteca-green);
    outline-offset: 3px;
}

.people-results::-webkit-scrollbar { width: 10px; }
.people-results::-webkit-scrollbar-track { background: transparent; }
.people-results::-webkit-scrollbar-thumb {
    background: var(--circuteca-green);
    border-radius: 10px;
}
.people-results::-webkit-scrollbar-button {
    display: none;
    width: 0;
    height: 0;
}
@supports selector(::-webkit-scrollbar) {
    .people-results {
        scrollbar-width: auto;
        scrollbar-color: auto;
    }
}

.people-search-panel :deep(.person-row) {
    flex-direction: column;
    align-items: flex-start;
}

.people-search-panel :deep(.person-actions) {
    width: 100%;
    justify-content: flex-start;
}

.people-search-panel :deep(.person-actions .btn) {
    font-size: 0.9rem;
}

@media (max-width: 991px) {
    .people-search-panel {
        padding-top: 0;
    }

    .panel-title {
        margin-bottom: 28px;
        text-align: left;
    }

}

.mobile-title {
    display: none;
}

@media (max-width: 991px) {
    .has-mobile-title .default-title {
        display: none;
    }

    .mobile-title {
        display: inline;
    }

}
</style>
