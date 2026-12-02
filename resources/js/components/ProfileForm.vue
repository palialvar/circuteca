<script>
import { focusFirstInvalid } from '../services/formFeedback';
export default {
    name: 'ProfileForm',

    props: {
        user: { type: Object, required: true },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },

    emits: ['submit', 'cancel'],

    data() {
        return {
            draft: {
                name: this.user.name,
                email: this.user.email,
                location: this.user.location ?? '',
                current_password: '',
            },
            photo: null,
            removePhoto: false,
        };
    },

    computed: {
        hasEmailChanged() {
            return this.draft.email.trim().toLowerCase() !== this.user.email;
        },

        profileFields() {
            const fields = [
                {
                    key: 'name',
                    label: 'Nombre de usuario',
                    type: 'text',
                    autocomplete: 'username',
                    max: 100,
                    required: true,
                },
                {
                    key: 'email',
                    label: 'Email',
                    type: 'email',
                    autocomplete: 'email',
                    max: 255,
                    required: true,
                },
                {
                    key: 'location',
                    label: 'Ciudad o localidad',
                    type: 'text',
                    autocomplete: 'address-level2',
                    max: 100,
                    required: false,
                },
            ];

            if (this.hasEmailChanged) {
                fields.push({
                    key: 'current_password',
                    label: 'Contraseña actual',
                    type: 'password',
                    autocomplete: 'current-password',
                    required: true,
                });
            }

            return fields;
        },
    },

    watch: {
        errors: {
            deep: true,
            handler() { this.$nextTick(() => focusFirstInvalid(this.$el)); },
        },
    },

    methods: {
        selectPhoto(event) {
            this.photo = event.target.files?.[0] ?? null;

            if (this.photo) {
                this.removePhoto = false;
            }
        },

        submit() {
            if (this.busy) return;

            this.$emit('submit', {
                ...this.draft,
                current_password: this.hasEmailChanged
                    ? this.draft.current_password
                    : '',
                photo: this.photo,
                remove_photo: this.removePhoto,
            });
        },
    },
};
</script>

<template>
    <form novalidate class="profile-form" @submit.prevent="submit">
        <fieldset :disabled="busy" class="border-0 p-0 m-0">
            <legend class="h5 mb-3">Editar perfil</legend>

            <div v-for="field in profileFields" :key="field.key" class="mb-3">
                <label :for="'profile-' + field.key" class="form-label">
                    {{ field.label }}
                </label>

                <input
                    :id="'profile-' + field.key"
                    v-model="draft[field.key]"
                    class="form-control"
                    :type="field.type"
                    :autocomplete="field.autocomplete"
                    :maxlength="field.max"
                    :required="field.required"
                    :aria-invalid="Boolean(errors[field.key]?.length)"
                    :aria-describedby="'profile-error-' + field.key"
                >

                <p :id="'profile-error-' + field.key" class="text-danger small">
                    {{ errors[field.key]?.[0] }}
                </p>
            </div>

            <div class="mb-3">
                <label for="profile-photo" class="form-label">Foto</label>

                <input
                    id="profile-photo"
                    class="form-control"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    :disabled="removePhoto"
                    :aria-invalid="Boolean(errors.photo?.length)"
                    aria-describedby="profile-photo-error"
                    @change="selectPhoto"
                >

                <p id="profile-photo-error" class="text-danger small">
                    {{ errors.photo?.[0] }}
                </p>
            </div>

            <div v-if="user.photo_url" class="mb-3">
                <div class="form-check">
                    <input
                        id="profile-remove-photo"
                        v-model="removePhoto"
                        class="form-check-input"
                        type="checkbox"
                        :disabled="Boolean(photo)"
                        :aria-invalid="Boolean(errors.remove_photo?.length)"
                        aria-describedby="profile-remove-photo-error"
                    >
                    <label for="profile-remove-photo" class="form-check-label">
                        Quitar foto actual
                    </label>
                </div>

                <p id="profile-remove-photo-error" class="text-danger small">
                    {{ errors.remove_photo?.[0] }}
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">
                    <span class="button-label">{{ busy ? 'Guardando...' : 'Guardar cambios' }}</span>
                </button>

                <button
                    type="button"
                    class="btn btn-outline-secondary"
                    @click="$emit('cancel')"
                ><span class="button-label">Cancelar</span></button>
            </div>
        </fieldset>
    </form>
</template>

<style scoped>
.profile-form {
    width: 100%;
    max-width: 720px;
    padding: 24px;
    background: var(--circuteca-surface);
    border-radius: 10px;
}

.profile-form fieldset {
    min-width: 0;
}

.profile-form legend {
    font-size: 1.5rem;
    font-weight: 700;
}

.profile-form .form-label {
    font-weight: 600;
}

.profile-form .form-control {
    min-width: 0;
    border-color: var(--circuteca-green);
    border-radius: 10px;
    background-color: var(--circuteca-paper);
}

.profile-form .text-danger:empty {
    display: none;
}

@media (max-width: 575px) {
    .profile-form {
        padding: 20px;
    }
}
</style>
