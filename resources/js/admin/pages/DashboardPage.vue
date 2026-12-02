<script>
import { loadDashboard } from '../services/admin';

export default {
    name: 'AdminDashboardPage',

    data() {
        return {
            loading: false,
            error: '',
            statistics: null,
            labels: {
                users: 'Usuarios registrados',
                active_users: 'Usuarios activos',
                inactive_users: 'Usuarios desactivados',
                administrators: 'Administradores activos',
                library_items: 'Ejemplares en bibliotecas',
                wishlist_items: 'Libros en wishlists',
                active_loans: 'Préstamos en curso',
                returned_loans: 'Préstamos devueltos',
                delivered_gifts: 'Regalos entregados',
                public_gifts: 'Ejemplares en el catálogo público',
                reservations: 'Reservas activas',
            },
        };
    },

    mounted() {
        this.load();
    },

    methods: {
        async load() {
            this.loading = true;
            this.error = '';
            try {
                const result = await loadDashboard();
                this.statistics = result.statistics;
            } catch (problem) {
                this.error = problem.message;
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>

<template>
    <section aria-labelledby="admin-dashboard-title">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <h1 id="admin-dashboard-title" class="h3 mb-0">Resumen de Circuteca</h1>
            <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load"><span class="button-label">Actualizar estadísticas</span></button>
        </div>
        <p v-if="loading" role="status">Cargando estadísticas...</p>
        <div v-else-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <dl v-else-if="statistics" class="statistics-grid">
            <div v-for="(label, key) in labels" :key="key" class="statistic">
                <dt>{{ label }}</dt>
                <dd>{{ statistics[key] ?? 0 }}</dd>
            </div>
        </dl>
        <RouterLink :to="{ name: 'admin-users' }" class="btn btn-primary mt-3"><span class="button-label">Administrar usuarios</span></RouterLink>
    </section>
</template>

<style scoped>
.statistics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; }
.statistic { padding: 24px; background: #F0ECE3; border: 1px solid #D8D3C9; border-radius: 8px; }
dt { font-weight: 600; }
dd { margin: 12px 0 0; font-size: 2rem; color: #4A5E2D; font-weight: 800; }
</style>
