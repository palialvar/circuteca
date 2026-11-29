<script>
import { getAuthState, logout, subscribeToAuthChanges } from '../../services/auth';

export default {
    name: 'AdminLayout',

    data() {
        return { session: getAuthState(), unsubscribeAuth: null };
    },

    mounted() {
        this.unsubscribeAuth = subscribeToAuthChanges((session) => {
            this.session = session;
        });
    },

    beforeUnmount() {
        this.unsubscribeAuth?.();
    },

    methods: {
        async signOut() {
            if (await logout()) {
                await this.$router.replace({ name: 'login' });
            }
        },
    },
};
</script>

<template>
    <div class="admin-area">
        <header class="admin-header border-bottom">
            <div class="admin-header-content container py-3 d-flex flex-wrap gap-4">
                <RouterLink :to="{ name: 'admin-dashboard' }" class="admin-brand" aria-label="Administración de Circuteca">
                    <img src="/logo.png" alt="Circuteca" class="admin-logo">
                </RouterLink>
                <nav class="d-flex flex-wrap gap-3" aria-label="Administración">
                    <RouterLink :to="{ name: 'admin-dashboard' }" exact-active-class="admin-active">
                        Resumen
                    </RouterLink>
                    <RouterLink :to="{ name: 'admin-users' }" active-class="admin-active">
                        Usuarios
                    </RouterLink>
                    <RouterLink :to="{ name: 'home' }">Volver a Circuteca</RouterLink>
                </nav>
                <div class="admin-account ms-auto d-flex flex-wrap gap-3">
                    <span>{{ session.user?.name }}</span>
                    <button type="button" class="btn btn-outline-secondary"
                        :disabled="session.busy" @click="signOut">
                        Cerrar sesión
                    </button>
                </div>
            </div>
        </header>
        <div class="admin-content container py-4">
            <p class="admin-label visually-hidden">Panel de administración</p>
            <RouterView v-slot="{ Component }">
                <component :is="Component" :key="$route.path" />
            </RouterView>
        </div>
    </div>
</template>

<style scoped>
.admin-header { background: #F0ECE3; }
.admin-logo { display: block; width: 160px; max-width: 100%; height: auto; }
.admin-brand { display: inline-flex; flex-shrink: 0; }
.admin-header-content, .admin-account { align-items: center; }
.admin-active { font-weight: 800; }
.admin-label { color: #4A5E2D; font-weight: 700; }
nav a { padding-block: 8px; }
.admin-area :deep(a),
.admin-area :deep(a:hover) { text-decoration: none; }

@media (min-width: 992px) {
    .admin-header-content { align-items: flex-end; }
    .admin-account { align-items: baseline; }
    nav a { padding-block: 0; }
    .admin-account .btn { margin-block: calc(-1 * var(--bs-btn-padding-y)); }
}
</style>
