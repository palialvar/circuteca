<script>
export default {
    name: 'ChatImage',
    props: { src: { type: String, required: true } },
    emits: ['loaded'],
    data() { return { failed: false, retry: 0 }; },
    computed: { imageSource() { return this.src + (this.retry ? '?retry=' + this.retry : ''); } },
};
</script>

<template>
    <div class="chat-image">
        <a v-if="!failed" :href="src" target="_blank" rel="noopener" aria-label="Abrir imagen adjunta en tamaño completo">
            <img :src="imageSource" alt="Imagen adjunta al mensaje" loading="lazy" @error="failed = true" @load="$emit('loaded')">
        </a>
        <template v-else>
            <p>No pudimos cargar la imagen.</p>
            <button type="button" class="btn btn-outline-primary" @click="retry++; failed = false">Reintentar</button>
        </template>
    </div>
</template>

<style scoped>
.chat-image { margin-bottom: 8px; max-width: 100%; }
.chat-image img { display: block; width: 260px; max-width: 100%; height: 200px; object-fit: contain; border-radius: 8px; }
</style>
