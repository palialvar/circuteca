<script>
export default {
    name: 'ProfilePhotoForm',
    props: {
        busy: { type: Boolean, default: false },
        hasPhoto: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['save'],
    data() { return { editing: false, photo: null }; },
    methods: {
        edit() {
            if (this.busy) return;
            this.editing = true;
            this.$nextTick(() => this.$refs.file?.focus());
        },
        cancel() { this.editing = false; this.photo = null; },
        save(remove = false) {
            if (!this.busy && (remove || this.photo)) this.$emit('save', { photo: remove ? null : this.photo, remove_photo: remove });
        },
    },
};
</script>

<template>
    <form v-if="editing" class="photo-editor mb-4" @submit.prevent="save()">
        <h2 class="h5 mb-3">Cambiar foto de perfil</h2>
        <label for="profile-photo" class="form-label">Nueva foto</label>
        <input id="profile-photo" ref="file" class="form-control" type="file" accept="image/jpeg,image/png,image/webp"
            :disabled="busy" :aria-invalid="Boolean(errors.photo?.length)" aria-describedby="profile-photo-error"
            @change="photo = $event.target.files?.[0] ?? null">
        <p id="profile-photo-error" class="text-danger small mt-2" role="alert">{{ errors.photo?.[0] || errors.remove_photo?.[0] }}</p>
        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary" :disabled="busy || !photo"><span class="button-label">{{ busy ? 'Guardando…' : 'Guardar foto' }}</span></button>
            <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="cancel"><span class="button-label">Cancelar</span></button>
            <button v-if="hasPhoto" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="save(true)"><span class="button-label">Quitar foto actual</span></button>
        </div>
    </form>
</template>

<style scoped>
.photo-editor { padding: 20px; max-width: 720px; border-radius: 10px; background: var(--circuteca-surface); }
</style>
