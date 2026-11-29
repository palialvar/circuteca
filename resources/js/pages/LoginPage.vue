<script>
import { RouterLink } from 'vue-router';
import AuthForm from '../components/AuthForm.vue';
import { clearErrors, getAuthState, login, subscribeToAuthChanges } from '../services/auth';
import { authenticatedDestination } from '../router/guards';

export default {
    name: 'LoginPage',

    components: { RouterLink, AuthForm },

    data() {
        return {
            session: getAuthState(),
            unsubscribeAuth: null,
        };
    },

    computed: {
        isAuthenticationBusy() {
            return this.session.busy;
        },
        sessionErrorMessage() {
            return this.session.error;
        },
        fieldErrors() {
            return this.session.errors;
        },
    },

    beforeRouteLeave() {
        return !this.isAuthenticationBusy;
    },

    beforeRouteUpdate() {
        return !this.isAuthenticationBusy;
    },

    mounted() {
        this.unsubscribeAuth = subscribeToAuthChanges((state) => {
            this.session = state;
        });
    },

    beforeUnmount() {
        this.unsubscribeAuth?.();
        clearErrors();
    },

    methods: {
        async submit(input) {
            if (this.isAuthenticationBusy) return;

            if (await login(input)) {
                await this.$router.replace(
                    authenticatedDestination(this.$route.query.redirect)
                );
            }
        },
    },
};
</script>

<template>
    <section class="auth-page" aria-labelledby="login-title">
        <h1 id="login-title" class="h3 mb-4">Ingresar</h1>

        <div class="auth-form-content mx-auto">

        <div v-if="sessionErrorMessage" class="alert alert-danger" role="alert">
            {{ sessionErrorMessage }}
        </div>

        <AuthForm
            mode="login"
            :busy="isAuthenticationBusy"
            :errors="fieldErrors"
            @submit="submit"
        />

        <div class="d-flex flex-wrap gap-3 mt-3">
            <RouterLink
                :to="{ name: 'register', query: $route.query }"
                :aria-disabled="isAuthenticationBusy"
                @click="isAuthenticationBusy && $event.preventDefault()"
            >
                Crear cuenta
            </RouterLink>

            <RouterLink
                :to="{ name: 'forgot-password' }"
                :aria-disabled="isAuthenticationBusy"
                @click="isAuthenticationBusy && $event.preventDefault()"
            >
                ¿Olvidaste tu contraseña?
            </RouterLink>
        </div>
        </div>
    </section>
</template>

<style scoped>
.auth-page {
    width: 100%;
}
</style>
