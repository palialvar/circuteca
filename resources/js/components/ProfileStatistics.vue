<script>
export default {
    name: 'ProfileStatistics',

    props: {
        statistics: {
            type: Object,
            required: true,
        },
    },

    data() {
        return {
            metrics: [
                { key: 'library_total', label: 'Ejemplares en biblioteca' },
                { key: 'read_total', label: 'Ejemplares leídos' },
                { key: 'wishlist_total', label: 'En wishlist' },
                { key: 'loaned_total', label: 'Prestados' },
                { key: 'available_for_gift_total', label: 'Para regalar' },
            ],
        };
    },
};
</script>

<template>
    <section aria-labelledby="profile-statistics-title">
        <h2 id="profile-statistics-title">
            Estadísticas
        </h2>

        <dl class="profile-statistics">
            <div v-for="metric in metrics" :key="metric.key">
                <dt>{{ metric.label }}</dt>
                <dd>{{ statistics[metric.key] ?? 0 }}</dd>
            </div>
        </dl>
    </section>
</template>

<style scoped>
h2 {
    margin: 0 0 20px;
    font-size: 1.5rem;
    font-weight: 700;
}

.profile-statistics {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 140px), 1fr));
    gap: 16px;
    margin: 0;
}

.profile-statistics > div {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 20px;
    background: var(--circuteca-surface);
    border-radius: 10px;
}

.profile-statistics dt {
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.profile-statistics dd {
    margin: 8px 0 0;
    color: var(--circuteca-green);
    font-size: 32px;
    font-weight: 800;
}

@media (max-width: 575px) {
    .profile-statistics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .profile-statistics > div {
        padding: 16px;
    }
}
</style>
