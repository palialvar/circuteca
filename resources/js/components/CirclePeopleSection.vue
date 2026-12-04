<script>
import CirclePeopleList from './CirclePeopleList.vue';
import PaginationControls from './PaginationControls.vue';
import RequestStatusFilter from './RequestStatusFilter.vue';
import LibraryScrollArea from './LibraryScrollArea.vue';

export default {
    name: 'CirclePeopleSection',

    components: { CirclePeopleList, PaginationControls, RequestStatusFilter, LibraryScrollArea },

    props: {
        section: { type: Object, required: true },
        state: { type: Object, required: true },
        busy: { type: Boolean, default: false },
    },

    emits: ['status-change', 'page-change', 'retry', 'focus-search', 'request', 'accept', 'reject'],

    computed: {
        emptyStateMessage() {
            if (this.state.status !== 'rejected') return this.section.empty;

            return this.section.key === 'incoming'
                ? 'No tenés solicitudes recibidas que hayas rechazado.'
                : 'No tenés solicitudes enviadas que hayan sido rechazadas.';
        },
    },
};
</script>

<template>
    <section
        class="circle-people-section"
        :aria-labelledby="'circle-section-' + section.key"
    >
        <h2 :id="'circle-section-' + section.key" class="h5">{{ section.title }}</h2>

        <RequestStatusFilter
            v-if="section.key !== 'members'"
            :id="'request-status-' + section.key"
            :model-value="state.status"
            :disabled="busy"
            @update:model-value="$emit('status-change', $event)"
        />

        <div v-if="state.error" class="alert alert-danger" role="alert">
            {{ state.error }}
            <button
                type="button"
                class="btn btn-outline-secondary ms-2"
                :disabled="busy"
                @click="$emit('retry')"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <p v-if="state.loading" role="status">Cargando...</p>

        <template v-else-if="state.loaded">
            <template v-if="!state.items.length">
                <p
                    class="section-empty"
                    :class="{ 'request-empty': section.key !== 'members' }"
                    role="status"
                >{{ emptyStateMessage }}</p>
                <a
                    v-if="section.key === 'members'"
                    href="#person-query"
                    @click.prevent="$emit('focus-search')"
                >
                    Buscar personas
                </a>
            </template>

            <CirclePeopleList
                v-else-if="section.mode !== 'members'"
                :people="state.items"
                :mode="section.mode"
                :busy="busy"
                @request="$emit('request', $event)"
                @accept="$emit('accept', $event)"
                @reject="$emit('reject', $event)"
            />

            <LibraryScrollArea
                v-else
                class="members-scroll-area"
                list-selector=".people-list-members"
                label="Personas de Tu Círculo"
                :visible-items="4"
            >
                <CirclePeopleList :people="state.items" mode="members" :busy="busy" />
            </LibraryScrollArea>

            <PaginationControls
                :page="state.page"
                :last-page="state.lastPage"
                :disabled="busy"
                :label="'Páginas de ' + section.title"
                @page-change="$emit('page-change', $event)"
            />
        </template>
    </section>
</template>

<style scoped>
.circle-people-section {
    min-width: 0;
}

.members-scroll-area {
    margin-right: 0;
}

h2 {
    margin-bottom: 16px;
    color: var(--circuteca-text);
    font-size: 1.25rem;
    font-weight: 700;
}

.section-empty {
    margin-bottom: 12px;
    padding: 20px;
    border-radius: 10px;
    background: var(--circuteca-surface);
}

.request-empty {
    display: flex;
    align-items: center;
    min-height: 78px;
}
</style>
