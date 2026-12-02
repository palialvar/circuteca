<script>
import CirculationMovementCard from './CirculationMovementCard.vue';
import PaginationControls from './PaginationControls.vue';

export default {
    name: 'CirculationHistory',

    components: { CirculationMovementCard, PaginationControls },

    props: {
        movements: { type: Array, required: true },
        loading: { type: Boolean, default: false },
        error: { type: String, default: '' },
        page: { type: Number, default: 1 },
        lastPage: { type: Number, default: 1 },
        disabled: { type: Boolean, default: false },
        title: { type: String, default: 'Historial del ejemplar' },
        headingLevel: { type: Number, default: 2 },
        emptyMessage: { type: String, default: 'Este ejemplar todavía no tiene movimientos registrados.' },
    },

    emits: ['retry', 'page-change', 'complete'],
};
</script>

<template>
    <section aria-labelledby="circulation-history-title">
        <component :is="'h' + headingLevel" id="circulation-history-title" class="h5 mb-3">
            {{ title }}
        </component>

        <div v-if="error" class="alert alert-danger" role="alert">
            <p class="mb-2">{{ error }}</p>
            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="disabled || loading"
                @click="$emit('retry')"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <p v-if="loading" role="status">Cargando movimientos...</p>

        <template v-else-if="!error">
            <p v-if="!movements.length" role="status">{{ emptyMessage }}</p>

            <ol v-else class="movement-list list-unstyled">
                <li v-for="movement in movements" :key="movement.id">
                    <CirculationMovementCard
                        :movement="movement"
                        :heading-level="headingLevel + 1"
                        :disabled="disabled || loading"
                        @complete="$emit('complete', $event)"
                    />
                </li>
            </ol>

            <PaginationControls
                :page="page"
                :last-page="lastPage"
                :disabled="disabled || loading"
                label="Páginas del historial del ejemplar"
                @page-change="$emit('page-change', $event)"
            />
        </template>
    </section>
</template>

<style scoped>
.movement-list {
    display: grid;
    gap: 16px;
    margin: 0;
}
</style>
