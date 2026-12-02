<script>
import UserForm from '../components/UserForm.vue';
import { loadUser, saveUser } from '../services/admin';
import { getAuthState, loadSession } from '../../services/auth';

export default {
    name: 'AdminUserFormPage',

    components: { UserForm },
    props: { userId: { type: String, default: '' } },

    data() {
        return { user: null, loading: false, loaded: false, saving: false, error: '', errors: {}, notice: '' };
    },

    computed: {
        isCurrentUser() { return Number(this.userId) === getAuthState().user?.id; },
    },

    mounted() { this.load(); },
    beforeRouteLeave() { return !this.saving; },

    methods: {
        async load() {
            this.loading = true;
            this.error = '';
            try {
                this.user = this.userId ? (await loadUser(this.userId)).user : null;
                this.loaded = true;
            } catch (problem) {
                this.error = problem.message;
            } finally {
                this.loading = false;
            }
        },

        async save(input) {
            if (this.saving) return;
            this.saving = true;
            this.error = '';
            this.errors = {};
            this.notice = '';
            let newId = null;
            try {
                const result = await saveUser(this.userId, input);
                if (this.isCurrentUser) await loadSession();
                if (!this.userId) newId = result.user.id;
                this.notice = 'Guardaste los datos del usuario.';
            } catch (problem) {
                this.error = problem.status === 422 ? 'Revisá los campos indicados.' : problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.saving = false;
            }
            if (newId) {
                await this.$router.replace({ name: 'admin-user-edit', params: { userId: newId } });
            }
        },
    },
};
</script>

<template>
    <section class="admin-user-form" aria-labelledby="admin-user-form-title">
        <h1 id="admin-user-form-title" class="h3 mb-4">{{ userId ? 'Editar usuario' : 'Crear usuario' }}</h1>
        <RouterLink :to="{ name: 'admin-users' }" :aria-disabled="saving"
            @click="saving && $event.preventDefault()">Volver a Usuarios</RouterLink>
        <p v-if="loading" role="status">Cargando usuario...</p>
        <div v-if="error" class="alert alert-danger" role="alert">
            {{ error }}
            <button v-if="!loaded" type="button" class="btn btn-outline-secondary ms-2"
                :disabled="loading" @click="load"><span class="button-label">Reintentar</span></button>
        </div>
        <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
        <UserForm v-if="loaded && !loading" :user="user" :busy="saving" :errors="errors" :is-self="isCurrentUser" @save="save" />
    </section>
</template>

<style scoped>
.admin-user-form { max-width: 680px; }
</style>
