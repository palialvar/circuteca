<script>
export default {
    name: 'CommunityPostForm',
    props: { busy: Boolean, error: { type: String, default: '' }, errors: { type: Object, default: () => ({}) }, resetKey: { type: Number, default: 0 } },
    emits: ['publish'],
    data() { return { body: '', image: null, previewUrl: '', imageError: '' }; },
    watch: { resetKey() { this.body = ''; this.clearImage(); } },
    beforeUnmount() { this.releasePreview(); },
    methods: {
        releasePreview() { if (this.previewUrl) URL.revokeObjectURL(this.previewUrl); this.previewUrl = ''; },
        clearImage() { this.image = null; this.imageError = ''; this.releasePreview(); if (this.$refs.file) this.$refs.file.value = ''; },
        chooseImage(event) {
            const file = event.target.files?.[0];
            this.clearImage();
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
                this.imageError = 'Elegí una imagen JPG, PNG o WebP de hasta 8 MB.'; return;
            }
            this.image = file; this.previewUrl = URL.createObjectURL(file);
        },
    },
};
</script>

<template>
    <section aria-labelledby="community-compose-title">
        <h2 id="community-compose-title">Compartí con la comunidad</h2>
    <form novalidate class="post-form" aria-labelledby="community-compose-title" @submit.prevent="$emit('publish', { body, image })">
        <p v-if="error" role="alert" class="alert alert-danger">{{ error }}</p>
        <label for="community-body" class="form-label">Tu publicación</label>
        <textarea id="community-body" v-model="body" class="form-control" rows="3" maxlength="5000" :disabled="busy" :aria-invalid="!!errors.body" aria-describedby="community-body-help community-body-error" placeholder="¿Qué estás leyendo?" />
        <small id="community-body-help">Hasta 5000 caracteres. Podés publicar texto, una imagen o ambos.</small>
        <p id="community-body-error" class="text-danger" aria-live="polite">{{ errors.body?.[0] }}</p>
        <label for="community-image" class="form-label">Imagen (opcional)</label>
        <input id="community-image" ref="file" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" :disabled="busy" :aria-invalid="!!(imageError || errors.image)" aria-describedby="community-image-help community-image-error" @change="chooseImage">
        <small id="community-image-help">JPG, PNG o WebP de hasta 8 MB y 24 megapíxeles. La reducimos automáticamente a un máximo de 1600 px y 500 KB.</small>
        <p id="community-image-error" class="text-danger" aria-live="polite">{{ imageError || errors.image?.[0] }}</p>
        <div v-if="previewUrl" class="preview">
            <img :src="previewUrl" alt="Vista previa de la imagen elegida">
            <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="clearImage">Quitar imagen</button>
        </div>
        <button type="submit" class="btn btn-primary" :disabled="busy || !!imageError"><span class="button-label">{{ busy ? 'Publicando…' : 'Publicar' }}</span></button>
    </form>
    </section>
</template>

<style scoped>
.post-form { padding: 24px; border-radius: 16px; background: #efece4; margin-bottom: 32px; }
.post-form small { display: block; margin-top: 6px; }
.preview { display: flex; align-items: center; gap: 16px; margin-bottom: 16px; }
.preview img { width: 100px; height: 100px; object-fit: contain; }
</style>
