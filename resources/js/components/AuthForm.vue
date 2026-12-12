<script>
import { focusFirstInvalid } from '../services/formFeedback';
import TermsDialog from './TermsDialog.vue';
export default {
    name: 'AuthForm',
    components: { TermsDialog },
    props: {
        mode: { type: String, default: 'login' },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['submit'],
    data() {
        return {
            form: { name: '', email: '', password: '', password_confirmation: '' },
            visiblePasswords: { password: false, password_confirmation: false },
            acceptedTerms: false,
        };
    },
    computed: {
        authenticationFields() {
            return [
                ...(this.mode === 'register'
                    ? [{ name: 'name', label: 'Nombre de usuario', type: 'text', autocomplete: 'username', max: 100 }]
                    : []),
                { name: 'email', label: 'Email', type: 'email', autocomplete: 'email', max: 255 },
                { name: 'password', label: 'Contraseña', type: 'password',
                    autocomplete: this.mode === 'register' ? 'new-password' : 'current-password' },
                ...(this.mode === 'register'
                    ? [{ name: 'password_confirmation', label: 'Repetir contraseña',
                        type: 'password', autocomplete: 'new-password' }]
                    : []),
            ];
        },
    },
    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },
    methods: {
        submit() {
            if (this.busy || (this.mode === 'register' && !this.acceptedTerms)) return;
            this.$emit('submit', this.mode === 'register'
                ? { ...this.form, terms_accepted: this.acceptedTerms }
                : { email: this.form.email, password: this.form.password });
        },
    },
};
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <fieldset :disabled="busy">
            <div v-for="field in authenticationFields" :key="field.name" class="mb-3">
                <label :for="field.name" class="form-label">{{ field.label }}</label>
                <div :class="{ 'password-field': field.type === 'password' }">
                <input :id="field.name" v-model="form[field.name]" class="form-control"
                    :type="field.type === 'password' && visiblePasswords[field.name] ? 'text' : field.type" :autocomplete="field.autocomplete" :maxlength="field.max"
                    :minlength="mode === 'register' && field.type === 'password' ? 8 : undefined"
                    :aria-invalid="Boolean(errors[field.name]?.length)"
                    :aria-describedby="field.name + '-error' + (mode === 'register' && field.name === 'password' ? ' password-help' : '')" required>
                <button v-if="field.type === 'password'" type="button" class="password-toggle"
                    :aria-label="visiblePasswords[field.name] ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                    :aria-pressed="visiblePasswords[field.name]" :aria-controls="field.name"
                    @click="visiblePasswords[field.name] = !visiblePasswords[field.name]">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <template v-if="visiblePasswords[field.name]">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
                            <circle cx="12" cy="12" r="3" />
                        </template>
                        <template v-else>
                            <path d="m3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a18 18 0 0 1-3.1 4.1M6.1 6.1A20 20 0 0 0 2 12s3.5 7 10 7a12 12 0 0 0 5.1-1.1M9.9 9.9a3 3 0 0 0 4.2 4.2" />
                        </template>
                    </svg>
                </button>
                </div>
                <div v-if="mode === 'register' && field.name === 'password'" id="password-help" class="form-text">
                    <p class="mb-1">La contraseña debe tener:</p>
                    <ul class="mb-0 ps-3">
                        <li>Al menos 8 caracteres.</li>
                        <li>Al menos 1 número.</li>
                    </ul>
                </div>
                <p :id="field.name + '-error'" class="text-danger small mb-0">
                    {{ errors[field.name]?.[0] }}
                </p>
            </div>
            <div v-if="mode === 'register'" class="mb-3">
                <button type="button" class="terms-link mb-3" aria-haspopup="dialog" @click="$refs.termsDialog.open()">Términos y Condiciones</button>
                <div class="form-check">
                    <input id="terms-accepted" v-model="acceptedTerms" name="terms_accepted" type="checkbox" class="form-check-input"
                        required :aria-invalid="Boolean(errors.terms_accepted?.length)" aria-describedby="terms-accepted-error">
                    <label for="terms-accepted" class="form-check-label">Leí y estoy conforme con los Términos y Condiciones</label>
                </div>
                <p id="terms-accepted-error" class="text-danger small mb-0" role="alert">{{ errors.terms_accepted?.[0] }}</p>
            </div>
            <button type="submit" class="btn btn-primary" :disabled="busy || (mode === 'register' && !acceptedTerms)">
                <span class="button-label">{{ busy ? 'Procesando...' : mode === 'login' ? 'Ingresar' : 'Crear cuenta' }}</span>
            </button>
        </fieldset>
        <TermsDialog v-if="mode === 'register'" ref="termsDialog" />
    </form>
</template>

<style scoped>
.terms-link { padding: 0; border: 0; background: transparent; color: var(--circuteca-green); text-decoration: underline; font: inherit; cursor: pointer; text-align: left; }
.password-field { position: relative; }
.password-field .form-control { padding-inline-end: 3rem; }
.password-toggle {
    position: absolute;
    inset-inline-end: 1px;
    top: 1px;
    bottom: 1px;
    width: 44px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 5px;
    background: transparent;
    color: #4a5e2d;
    cursor: pointer;
}
.password-toggle:hover { color: #d96c4f; }
.password-toggle:focus-visible { outline: 2px solid #4a5e2d; outline-offset: -4px; }
.password-toggle:disabled { opacity: .6; cursor: wait; }
</style>
