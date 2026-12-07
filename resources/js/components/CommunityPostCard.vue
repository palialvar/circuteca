<script>
import PersonAvatar from './PersonAvatar.vue';
import CommunityComments from './CommunityComments.vue';
export default {
    name: 'CommunityPostCard',
    components: { PersonAvatar, CommunityComments },
    props: { post: { type: Object, required: true }, deleting: Boolean },
    emits: ['remove'],
    data() { return { showComments: false, commentsCount: this.post.comments_count, failedImage: false, confirmDelete: false }; },
    methods: { date(value) { return new Date(value).toLocaleString('es-AR'); } },
};
</script>

<template>
    <article class="community-post">
        <header class="post-header"><PersonAvatar :photo-url="post.author.photo_url" class="post-avatar" /><div><h3>{{ post.author.name }}</h3><time :datetime="post.created_at">{{ date(post.created_at) }}</time></div></header>
        <p v-if="post.body" class="post-body">{{ post.body }}</p>
        <img v-if="post.image_url && !failedImage" :src="post.image_url" class="post-image" alt="Imagen compartida en la publicación" loading="lazy" @error="failedImage = true">
        <p v-if="failedImage" role="status">No se pudo cargar la imagen. <button type="button" class="btn btn-outline-secondary" @click="failedImage = false">Reintentar imagen</button></p>
        <div class="post-actions">
            <button type="button" class="btn btn-outline-primary" :aria-expanded="showComments" :aria-controls="`post-comments-${post.id}`" @click="showComments = !showComments">{{ showComments ? 'Ocultar comentarios' : `Comentarios (${commentsCount})` }}</button>
            <button v-if="post.can_delete" type="button" class="btn btn-outline-danger" :disabled="deleting" @click="confirmDelete = true">Eliminar publicación</button>
        </div>
        <div v-if="confirmDelete" class="alert alert-warning mt-3" role="alert">¿Eliminar la publicación y sus comentarios?
            <button type="button" class="btn btn-outline-danger" :disabled="deleting" @click="$emit('remove', post.id)">Eliminar</button>
            <button type="button" class="btn btn-outline-secondary" :disabled="deleting" @click="confirmDelete = false">Cancelar</button>
        </div>
        <div v-show="showComments" :id="`post-comments-${post.id}`"><CommunityComments v-if="showComments" :post-id="post.id" @count-change="commentsCount = $event" /></div>
    </article>
</template>

<style scoped>
.community-post { background: #efece4; padding: 24px; border-radius: 16px; margin-bottom: 24px; min-width: 0; }
.post-header { display: flex; gap: 14px; align-items: center; margin-bottom: 20px; overflow-wrap: anywhere; }
.post-avatar { width: 48px; height: 48px; }
.post-header h3 { font-size: 20px; margin: 0 0 4px; }
.post-header time { font-size: 14px; }
.post-body { white-space: pre-wrap; overflow-wrap: anywhere; }
.post-image { display: block; max-width: 100%; max-height: 600px; width: auto; height: auto; object-fit: contain; border-radius: 10px; margin-bottom: 20px; }
.post-actions { display: flex; flex-wrap: wrap; gap: 12px; }
@media (max-width: 575px) { .community-post { padding: 18px; } }
</style>
