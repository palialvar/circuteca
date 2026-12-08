<script>
export default {
    name: 'ProfileStatistics',

    props: {
        showHeading: { type: Boolean, default: true },
        statistics: {
            type: Object,
            required: true,
        },
    },

    data() {
        return {
            metrics: [
                { key: 'library_total', label: 'Ejemplares en biblioteca', icon: '/biblioteca.png' },
                { key: 'read_total', label: 'Ejemplares leídos', icon: '/marcador-leido.png' },
                { key: 'wishlist_total', label: 'En wishlist', icon: '/marcador-lila.png' },
                { key: 'loaned_total', label: 'Prestados', icon: '/marcador-prestado.png' },
                { key: 'available_for_gift_total', label: 'Para regalar', icon: '/regalo.png' },
            ],
        };
    },
};
</script>

<template>
    <section aria-labelledby="profile-statistics-title">
        <h2 v-if="showHeading" id="profile-statistics-title">
            Estadísticas
        </h2>

        <dl class="profile-statistics">
            <div v-for="metric in metrics" :key="metric.key">
                <dt>{{ metric.label }}</dt>
                <dd>
                    <span>{{ statistics[metric.key] ?? 0 }}</span>
                    <img :src="metric.icon" alt="" width="32" height="36">
                </dd>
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
    grid-template-columns: repeat(3, minmax(0, 1fr));
    grid-auto-rows: 1fr;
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
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 8px 0 0;
    color: var(--circuteca-green);
    font-size: 32px;
    font-weight: 800;
}

.profile-statistics dd img {
    width: 32px;
    height: 36px;
    object-fit: contain;
    flex-shrink: 0;
}

@media (max-width: 575px) {
    .profile-statistics {
        gap: 12px;
    }

    .profile-statistics > div {
        padding: 12px;
    }

    .profile-statistics dd { font-size: 28px; gap: 6px; }
    .profile-statistics dd img { width: 24px; height: 30px; }
}
</style>
