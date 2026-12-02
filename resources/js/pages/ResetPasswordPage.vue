<script>
import { RouterLink } from 'vue-router';
import { api } from '../api';
import { focusFirstInvalid } from '../services/formFeedback';

export default {
    name: 'ResetPasswordPage',

    components: { RouterLink },

    data() {
        return {
            email: '',
            token: '',
            password: '',
            password_confirmation: '',
            busy: false,
            error: '',
            errors: {},
            notice: '',
            completed: false,
        };
    },

    computed: {
        isResetLinkValid() {
            return Boolean(this.token && this.email);
        },
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
        '$route.query': {
            immediate: true,
            handler(query) {
                this.token = typeof query.token === 'string'
                    ? query.token
                    : '';

                this.email = typeof query.email === 'string'
                    ? query.email
                    : '';

                this.password = '';
                this.password_confirmation = '';
                this.error = '';
                this.errors = {};
                this.notice = '';
                this.completed = false;
            },
        },
    },

    beforeRouteLeave() {
        return !this.busy;
    },

    beforeRouteUpdate() {
        return !this.busy;
    },

    methods: {
        async submit() {
            if (this.busy || !this.isResetLinkValid || this.completed) return;

            this.error = '';
            this.errors = {};

            if (this.password !== this.password_confirmation) {
                this.errors = {
                    password_confirmation: ['Las contraseñas no coinciden.'],
                };
                return;
            }

            this.busy = true;

            try {
                const response = await api('/reset-password', 'POST', {
                    token: this.token,
                    email: this.email,
                    password: this.password,
                    password_confirmation: this.password_confirmation,
                });

                this.notice = response.message;
                this.completed = true;
                this.password = '';
                this.password_confirmation = '';
            } catch (problem) {
                this.error = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<template>
    <section class="auth-page" aria-labelledby="reset-title">
        <h1 id="reset-title" class="h3 mb-4">
            Nueva contraseña
        </h1>
        <div class="auth-form-content mx-auto">

        <div v-if="completed" class="alert alert-success" role="status">
            {{ notice }}
        </div>

        <div v-else-if="!isResetLinkValid" class="alert alert-danger" role="alert">
            El enlace está incompleto. Solicitá uno nuevo.
        </div>

        <template v-else>
            <div v-if="error" class="alert alert-danger" role="alert">
                {{ error }}
            </div>

            <form novalidate @submit.prevent="submit">
                <fieldset :disabled="busy">
                    <div class="mb-3">
                        <label for="reset-email" class="form-label">
                            Email
                        </label>
                        <input
                            id="reset-email"
                            :value="email"
                            type="email"
                            class="form-control"
                            readonly
                            :aria-invalid="Boolean(errors.email?.length)"
                            aria-describedby="reset-email-error"
                        >
                        <p
                            id="reset-email-error"
                            class="text-danger small mb-0"
                        >
                            {{ errors.email?.[0] }}
                        </p>
                    </div>

                    <div class="mb-3">
                        <label for="reset-password" class="form-label">
                            Nueva contraseña
                        </label>
                        <input
                            id="reset-password"
                            v-model="password"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            minlength="8"
                            required
                            :aria-invalid="Boolean(errors.password?.length)"
                            aria-describedby="reset-password-help reset-password-error"
                        >
                        <div id="reset-password-help" class="form-text">
                            <p class="mb-1">La contraseña debe tener:</p>
                            <ul class="mb-0 ps-3">
                                <li>Al menos 8 caracteres.</li>
                                <li>Al menos 1 número.</li>
                            </ul>
                        </div>
                        <p
                            id="reset-password-error"
                            class="text-danger small mb-0"
                        >
                            {{ errors.password?.[0] }}
                        </p>
                    </div>

                    <div class="mb-3">
                        <label for="reset-confirmation" class="form-label">
                            Repetir contraseña
                        </label>
                        <input
                            id="reset-confirmation"
                            v-model="password_confirmation"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            minlength="8"
                            required
                            :aria-invalid="Boolean(errors.password_confirmation?.length)"
                            aria-describedby="reset-confirmation-error"
                        >
                        <p id="reset-confirmation-error" class="text-danger small mb-0">
                            {{ errors.password_confirmation?.[0] }}
                        </p>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <span class="button-label">{{ busy ? 'Guardando...' : 'Actualizar contraseña' }}</span>
                    </button>
                </fieldset>
            </form>
        </template>

        <div class="d-flex flex-wrap gap-3 mt-3">
            <RouterLink
                :to="{ name: 'login' }"
                :aria-disabled="busy"
                @click="busy && $event.preventDefault()"
            >
                Volver a ingresar
            </RouterLink>

            <RouterLink
                v-if="!completed"
                :to="{ name: 'forgot-password' }"
                :aria-disabled="busy"
                @click="busy && $event.preventDefault()"
            >
                Solicitar otro enlace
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
