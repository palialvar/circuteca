<script>
import { RouterLink } from 'vue-router';
import { api } from '../api';
import { focusFirstInvalid } from '../services/formFeedback';

export default {
    name: 'ForgotPasswordPage',

    components: { RouterLink },

    data() {
        return {
            email: '',
            busy: false,
            error: '',
            errors: {},
            notice: '',
        };
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    beforeRouteLeave() {
        return !this.busy;
    },

    methods: {
        async submit() {
            if (this.busy) return;

            this.busy = true;
            this.error = '';
            this.errors = {};
            this.notice = '';

            try {
                const response = await api('/forgot-password', 'POST', {
                    email: this.email,
                });

                this.notice = response.message;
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
    <section class="auth-page" aria-labelledby="forgot-title">
        <h1 id="forgot-title" class="h3 mb-4">
            Recuperar contraseña
        </h1>
        <div class="auth-form-content mx-auto">

        <div v-if="error" class="alert alert-danger" role="alert">
            {{ error }}
        </div>

        <div v-if="notice" class="alert alert-success" role="status">
            {{ notice }}
        </div>

        <form novalidate @submit.prevent="submit">
            <fieldset :disabled="busy">
                <div class="mb-3">
                    <label for="recovery-email" class="form-label">
                        Email
                    </label>
                    <input
                        id="recovery-email"
                        v-model="email"
                        type="email"
                        class="form-control"
                        autocomplete="email"
                        maxlength="255"
                        required
                        :aria-invalid="Boolean(errors.email?.length)"
                        aria-describedby="recovery-email-error"
                    >
                    <p
                        id="recovery-email-error"
                        class="text-danger small mb-0"
                    >
                        {{ errors.email?.[0] }}
                    </p>
                </div>

                <button type="submit" class="btn btn-primary">
                    <span class="button-label">{{ busy ? 'Procesando...' : 'Enviar enlace' }}</span>
                </button>
            </fieldset>
        </form>

        <RouterLink
            :to="{ name: 'login' }"
            class="d-inline-block mt-3"
            :aria-disabled="busy"
            @click="busy && $event.preventDefault()"
        >
            Volver a ingresar
        </RouterLink>
        </div>
    </section>
</template>

<style scoped>
.auth-page {
    width: 100%;
}
</style>
