<script>
import { focusFirstInvalid } from '../../services/formFeedback';
export default {
    name: 'AdminUserForm',

    props: {
        user: { type: Object, default: null },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
        isSelf: { type: Boolean, default: false },
    },

    emits: ['save'],

    data() {
        return {
            name: this.user?.name ?? '',
            email: this.user?.email ?? '',
            location: this.user?.location ?? '',
            isAdmin: this.user?.is_admin ?? false,
            isSubscriber: this.user?.is_subscriber ?? false,
            password: '',
            passwordConfirmation: '',
        };
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    methods: {
        submit() {
            if (this.busy) return;
            const input = {
                name: this.name,
                email: this.email,
                location: this.location,
                is_admin: this.isAdmin,
                is_subscriber: this.isSubscriber,
            };
            if (!this.user) {
                input.password = this.password;
                input.password_confirmation = this.passwordConfirmation;
            }
            this.$emit('save', input);
        },
    },
};
</script>

<template>
    <form novalidate @submit.prevent="submit" :aria-busy="busy">
        <fieldset :disabled="busy">
            <div class="mb-3">
                <label for="admin-user-name" class="form-label">Nombre de usuario</label>
                <input id="admin-user-name" v-model="name" type="text" class="form-control"
                    required maxlength="100" :aria-invalid="Boolean(errors.name)" aria-describedby="admin-name-error">
                <p id="admin-name-error" class="text-danger small">{{ errors.name?.[0] }}</p>
            </div>
            <div class="mb-3">
                <label for="admin-user-email" class="form-label">Correo electrónico</label>
                <input id="admin-user-email" v-model="email" type="email" class="form-control"
                    required maxlength="255" autocomplete="off" :aria-invalid="Boolean(errors.email)"
                    aria-describedby="admin-email-error">
                <p id="admin-email-error" class="text-danger small">{{ errors.email?.[0] }}</p>
            </div>
            <div class="mb-3">
                <label for="admin-user-location" class="form-label">Ciudad</label>
                <input id="admin-user-location" v-model="location" type="text" class="form-control"
                    maxlength="120" :aria-invalid="Boolean(errors.location)" aria-describedby="admin-location-error">
                <p id="admin-location-error" class="text-danger small">{{ errors.location?.[0] }}</p>
            </div>
            <template v-if="!user">
                <div class="mb-3">
                    <label for="admin-user-password" class="form-label">Contraseña inicial</label>
                    <input id="admin-user-password" v-model="password" type="password" class="form-control"
                        required minlength="8" maxlength="255" autocomplete="new-password"
                        :aria-invalid="Boolean(errors.password)" aria-describedby="admin-password-help admin-password-error">
                    <div id="admin-password-help" class="form-text">
                        <p class="mb-1">La contraseña debe tener:</p>
                        <ul class="mb-0 ps-3">
                            <li>Al menos 8 caracteres.</li>
                            <li>Al menos 1 número.</li>
                        </ul>
                    </div>
                    <p id="admin-password-error" class="text-danger small">{{ errors.password?.[0] }}</p>
                </div>
                <div class="mb-3">
                    <label for="admin-user-confirmation" class="form-label">Repetir contraseña</label>
                    <input id="admin-user-confirmation" v-model="passwordConfirmation" type="password"
                        class="form-control" required minlength="8" maxlength="255" autocomplete="new-password">
                </div>
            </template>
            <div class="form-check mb-4">
                <input id="admin-user-role" v-model="isAdmin" class="form-check-input" type="checkbox"
                    :disabled="isSelf" :aria-invalid="Boolean(errors.is_admin)" aria-describedby="admin-role-help">
                <label for="admin-user-role" class="form-check-label">Acceso de administrador</label>
                <p id="admin-role-help" class="form-text">
                    {{ isSelf ? 'Tu propia cuenta debe conservar el acceso de administrador.'
                        : 'Permite gestionar usuarios y consultar las estadísticas de la aplicación.' }}
                </p>
                <p class="text-danger small">{{ errors.is_admin?.[0] }}</p>
            </div>
            <div class="form-check mb-4">
                <input id="admin-user-subscriber" v-model="isSubscriber" class="form-check-input" type="checkbox"
                    :aria-invalid="Boolean(errors.is_subscriber)" aria-describedby="admin-subscriber-help admin-subscriber-error">
                <label for="admin-user-subscriber" class="form-check-label">Suscriptor</label>
                <p id="admin-subscriber-help" class="form-text">Habilita el acceso a Comunidad. Esta opción no realiza cobros.</p>
                <p id="admin-subscriber-error" class="text-danger small">{{ errors.is_subscriber?.[0] }}</p>
            </div>
            <button type="submit" class="btn btn-primary"><span class="button-label">{{ busy ? 'Guardando...' : 'Guardar usuario' }}</span></button>
        </fieldset>
    </form>
</template>
