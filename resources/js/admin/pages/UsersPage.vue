<script>
import PaginationControls from '../../components/PaginationControls.vue';
import { getAuthState } from '../../services/auth';
import { changeUserStatus, loadUsers } from '../services/admin';
import { focusFirstInvalid } from '../../services/formFeedback';

export default {
    name: 'AdminUsersPage',
    components: { PaginationControls },

    data() {
        return {
            q: '', status: 'all', filters: { q: '', status: 'all' },
            users: [], page: 1, lastPage: 1, total: 0, requestedPage: 1,
            loading: false, updating: false, error: '', notice: '', loadFailed: false,
            errors: {},
            emailsVisible: false,
            currentUserId: getAuthState().user?.id,
        };
    },

    computed: {
        isUserListBusy() { return this.loading || this.updating; },
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    mounted() { this.load(); },
    beforeRouteLeave() { return !this.updating; },

    methods: {
        search() {
            if (this.isUserListBusy) return;
            this.filters = { q: this.q.trim(), status: this.status };
            this.notice = '';
            this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';
            this.loadFailed = false;
            this.errors = {};
            this.requestedPage = page;
            try {
                let result = await loadUsers({ ...this.filters, page });
                if (result.page > result.last_page) {
                    result = await loadUsers({ ...this.filters, page: result.last_page });
                }
                this.users = result.items;
                this.page = result.page;
                this.lastPage = result.last_page;
                this.total = result.total;
            } catch (problem) {
                this.error = problem.message;
                this.loadFailed = true;
                this.errors = problem.errors ?? {};
            } finally {
                this.loading = false;
            }
        },

        async toggle(user) {
            if (this.isUserListBusy || user.id === this.currentUserId) return;
            if (user.is_active && !window.confirm(
                `¿Desactivar la cuenta de ${user.name}? Se conservarán sus libros y su historial.`
            )) return;
            this.updating = true;
            this.error = '';
            this.notice = '';
            try {
                await changeUserStatus(user.id, !user.is_active);
                this.notice = user.is_active ? 'Cuenta desactivada.' : 'Cuenta reactivada.';
                await this.load(this.page);
            } catch (problem) {
                this.error = problem.message;
            } finally {
                this.updating = false;
            }
        },
    },
};
</script>

<template>
    <section aria-labelledby="admin-users-title">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <h1 id="admin-users-title" class="h3 mb-0">Usuarios</h1>
            <RouterLink :to="{ name: 'admin-user-create' }" class="btn btn-primary"
                :aria-disabled="isUserListBusy" @click="isUserListBusy && $event.preventDefault()"><span class="button-label">Crear usuario</span></RouterLink>
        </div>
        <form novalidate class="row g-3 align-items-end mb-4" @submit.prevent="search">
            <div class="col-md-6">
                <label for="admin-search" class="form-label">Nombre o correo electrónico</label>
                <input id="admin-search" v-model="q" type="text" class="form-control" maxlength="100" :disabled="isUserListBusy"
                    :aria-invalid="Boolean(errors.q?.length)" aria-describedby="admin-search-error">
                <p id="admin-search-error" class="text-danger small mb-0">{{ errors.q?.[0] }}</p>
            </div>
            <div class="col-md-3">
                <label for="admin-status" class="form-label">Estado</label>
                <select id="admin-status" v-model="status" class="form-select" :disabled="isUserListBusy"
                    :aria-invalid="Boolean(errors.status?.length)" aria-describedby="admin-status-error">
                    <option value="all">Todos</option>
                    <option value="active">Activos</option>
                    <option value="inactive">Desactivados</option>
                </select>
                <p id="admin-status-error" class="text-danger small mb-0">{{ errors.status?.[0] }}</p>
            </div>
            <div class="col-md-3"><button class="btn btn-primary" :disabled="isUserListBusy"><span class="button-label">Buscar</span></button></div>
        </form>
        <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
        <div v-if="error" class="alert alert-danger" role="alert">
            {{ error }}
            <button v-if="loadFailed" type="button" class="btn btn-outline-secondary ms-2"
                :disabled="isUserListBusy" @click="load(requestedPage)"><span class="button-label">Reintentar</span></button>
        </div>
        <p v-if="loading" role="status">Cargando usuarios...</p>
        <template v-else-if="!loadFailed">
            <p role="status">{{ total }} {{ total === 1 ? 'usuario encontrado' : 'usuarios encontrados' }}.</p>
            <p v-if="!users.length">No hay usuarios que coincidan con la búsqueda.</p>
            <div v-else class="table-responsive">
                <table id="admin-users-table" class="table align-middle">
                    <caption class="visually-hidden">Usuarios registrados en Circuteca</caption>
                    <thead><tr>
                        <th scope="col">Nombre</th>
                        <th scope="col">
                            <span class="email-column-heading">
                                Correo
                                <button type="button" class="email-visibility-toggle"
                                    :aria-label="emailsVisible ? 'Ocultar correos electrónicos' : 'Mostrar correos electrónicos'"
                                    :title="emailsVisible ? 'Ocultar correos electrónicos' : 'Mostrar correos electrónicos'"
                                    :aria-pressed="emailsVisible" aria-controls="admin-users-table"
                                    @click="emailsVisible = !emailsVisible">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <template v-if="emailsVisible">
                                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
                                            <circle cx="12" cy="12" r="3" />
                                        </template>
                                        <path v-else d="m3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a18 18 0 0 1-3.1 4.1M6.1 6.1A20 20 0 0 0 2 12s3.5 7 10 7a12 12 0 0 0 5.1-1.1M9.9 9.9a3 3 0 0 0 4.2 4.2" />
                                    </svg>
                                </button>
                            </span>
                        </th>
                        <th scope="col">Ciudad</th>
                        <th scope="col">Rol</th><th scope="col">Estado</th><th scope="col">Acciones</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="user in users" :key="user.id">
                            <th scope="row">{{ user.name }}</th>
                            <td>
                                <span v-if="emailsVisible">{{ user.email }}</span>
                                <span v-else><span aria-hidden="true">••••••••</span><span class="visually-hidden">Correo oculto</span></span>
                            </td><td>{{ user.location || 'Sin indicar' }}</td>
                            <td>{{ user.is_admin ? (user.is_subscriber ? 'Administrador · Suscriptor' : 'Administrador') : (user.is_subscriber ? 'Suscriptor' : 'Usuario') }}</td>
                            <td>{{ user.is_active ? 'Activo' : 'Desactivado' }}</td>
                            <td><div class="d-flex flex-wrap gap-2">
                                <RouterLink :to="{ name: 'admin-user-edit', params: { userId: user.id } }"
                                    class="btn btn-outline-secondary btn-sm" :aria-disabled="isUserListBusy"
                                    @click="isUserListBusy && $event.preventDefault()"><span class="button-label">Editar</span></RouterLink>
                                <button type="button" class="btn btn-outline-secondary btn-sm"
                                    :disabled="isUserListBusy || user.id === currentUserId" @click="toggle(user)">
                                    <span class="button-label">{{ user.is_active ? 'Desactivar' : 'Reactivar' }}</span>
                                </button>
                            </div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationControls :page="page" :last-page="lastPage" :disabled="isUserListBusy"
                label="Páginas de usuarios" @page-change="load" />
        </template>
    </section>
</template>

<style scoped>
.table { --bs-table-bg: transparent; --bs-table-color: #30352A; --bs-table-border-color: #D8D3C9; }
td, th { overflow-wrap: anywhere; min-width: 110px; }
.email-column-heading { display: inline-flex; align-items: center; gap: 8px; }
.email-visibility-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    padding: 6px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--circuteca-green, #4A5E2D);
    cursor: pointer;
}
.email-visibility-toggle:hover { background: #F0ECE3; }
.email-visibility-toggle:focus-visible { outline: 2px solid #4A5E2D; outline-offset: 2px; }
</style>
