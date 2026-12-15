<script>
import { loadDashboard } from '../services/admin';
import EvolutionChart from '../components/EvolutionChart.vue';

export default {
    name: 'AdminDashboardPage',

    components: { EvolutionChart },

    data() {
        return {
            loading: false,
            error: '',
            statistics: null,
            evolution: null,
            period: '30',
            requestVersion: 0,
            userSeries: [{ key: 'users', label: 'Nuevas cuentas', color: '#4A5E2D' }],
            bookSeries: [{ key: 'books', label: 'Ejemplares agregados', color: '#D96C4F' }],
            circulationSeries: [
                { key: 'loans', label: 'Préstamos iniciados', color: '#4A5E2D' },
                { key: 'returns', label: 'Devoluciones', color: '#D96C4F' },
                { key: 'gifts', label: 'Regalos entregados', color: '#93619E' },
            ],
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
            const version = ++this.requestVersion;
            this.loading = true;
            this.error = '';
            try {
                const result = await loadDashboard(this.period);
                if (version !== this.requestVersion) return;
                this.statistics = result.statistics;
                this.evolution = result.evolution;
            } catch (problem) {
                if (version !== this.requestVersion) return;
                this.error = problem.message;
            } finally {
                if (version === this.requestVersion) this.loading = false;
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
        <section class="evolution-section" aria-labelledby="evolution-title">
            <div class="evolution-heading">
                <h2 id="evolution-title">Evolución de Circuteca</h2>
                <div class="period-field">
                    <label for="dashboard-period" class="form-label">Período</label>
                    <select id="dashboard-period" v-model="period" class="form-select" :disabled="loading" @change="load">
                        <option value="30">Últimos 30 días</option>
                        <option value="90">Últimos 90 días</option>
                        <option value="year">Este año</option>
                    </select>
                </div>
            </div>
            <template v-if="evolution && !loading && !error">
                <p class="evolution-note">Del {{ evolution.from }} al {{ evolution.to }} · Agrupado por {{ evolution.interval === 'day' ? 'día' : evolution.interval === 'week' ? 'semana' : 'mes' }}. Los gráficos muestran nuevas acciones del período; las tarjetas muestran los totales actuales.</p>
                <div class="evolution-grid">
                    <EvolutionChart title="Crecimiento de usuarios" description="Cuentas creadas en cada intervalo, incluidas las desactivadas." :points="evolution.points" :series="userSeries" :interval="evolution.interval" />
                    <EvolutionChart title="Libros incorporados" description="Altas registradas en el historial, incluso si luego se quitó el ejemplar. Las altas anteriores al historial no se reconstruyen." :points="evolution.points" :series="bookSeries" :interval="evolution.interval" />
                    <EvolutionChart class="circulation-chart" title="Circulación de libros" description="Movimientos según la fecha del préstamo, la devolución o la entrega del regalo." :points="evolution.points" :series="circulationSeries" :interval="evolution.interval" lines />
                </div>
            </template>
        </section>
        <RouterLink :to="{ name: 'admin-users' }" class="btn btn-primary mt-3"><span class="button-label">Administrar usuarios</span></RouterLink>
    </section>
</template>

<style scoped>
.statistics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 12px; }
.statistic { padding: 14px 16px; background: var(--circuteca-surface); border: 1px solid #D8D3C9; border-radius: 8px; }
dt { font-weight: 600; font-size: 14px; }
dd { margin: 6px 0 0; font-size: 1.6rem; color: var(--circuteca-green); font-weight: 800; }
.evolution-section { margin-top: 32px; }
.evolution-heading { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; margin-bottom: 16px; }
.evolution-heading h2 { font-size: 26px; font-weight: 700; margin: 0; }
.period-field { display: grid; }
.evolution-note { font-size: 14px; }
.evolution-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
.circulation-chart { grid-column: 1 / -1; }
@media (max-width: 767px) { .evolution-grid { grid-template-columns: minmax(0, 1fr); } .statistics-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
