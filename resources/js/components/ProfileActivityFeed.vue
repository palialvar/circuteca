<script>
import PaginationControls from './PaginationControls.vue';
import LibraryScrollArea from './LibraryScrollArea.vue';

export default {
    name: 'ProfileActivityFeed',

    components: { PaginationControls, LibraryScrollArea },

    props: {
        activities: { type: Array, required: true },
        loading: { type: Boolean, default: false },
        error: { type: String, default: '' },
        page: { type: Number, default: 1 },
        lastPage: { type: Number, default: 1 },
        disabled: { type: Boolean, default: false },
    },

    emits: ['retry', 'page-change'],

    methods: {
        formatDate(value) {
            const date = new Date(value);

            if (Number.isNaN(date.getTime())) {
                return 'Fecha no disponible';
            }

            return date.toLocaleString('es-AR', {
                dateStyle: 'medium',
                timeStyle: 'short',
            });
        },
    },
};
</script>

<template>
    <section aria-labelledby="profile-activity-title">
        <h2 id="profile-activity-title">Tu actividad</h2>

        <div v-if="error" class="alert alert-danger" role="alert">
            <p class="mb-2">{{ error }}</p>
            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="disabled || loading"
                @click="$emit('retry')"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <p v-if="loading" role="status">Cargando actividad...</p>

        <template v-else-if="!error">
            <p v-if="!activities.length" class="activity-empty" role="status">
                Todavía no tenés actividad registrada.
            </p>

            <LibraryScrollArea
                v-else
                class="activity-scroll-area"
                list-selector=".activity-list"
                label="Historial de tu actividad"
                :visible-items="10"
                :scroll-on-mobile="true"
            >
                <ol class="activity-list">
                    <li v-for="activity in activities" :key="activity.id">
                        <p class="mb-1 text-break">{{ activity.description }}</p>
                        <time :datetime="activity.created_at" class="small">
                            {{ formatDate(activity.created_at) }}
                        </time>
                    </li>
                </ol>
            </LibraryScrollArea>

            <PaginationControls
                :page="page"
                :last-page="lastPage"
                :disabled="disabled || loading"
                label="Páginas de tu actividad"
                @page-change="$emit('page-change', $event)"
            />
        </template>
    </section>
</template>

<style scoped>
h2 {
    margin: 0 0 20px;
    font-size: 1.5rem;
    font-weight: 700;
}

.activity-list {
    display: grid;
    gap: 16px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.activity-scroll-area {
    --scroll-area-height-limit: 60dvh;
    margin-right: 0;
    padding-right: 8px;
}

.activity-list li,
.activity-empty {
    padding: 20px;
    background: var(--circuteca-surface);
    border-radius: 10px;
    overflow-wrap: anywhere;
}

.activity-list li {
    border-inline-start: 4px solid var(--circuteca-green);
}

.activity-list time {
    display: block;
    margin-top: 8px;
    color: var(--circuteca-green);
}
</style>
