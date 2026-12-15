<script>
import PersonAvatar from './PersonAvatar.vue';
import PaginationControls from './PaginationControls.vue';
import { getCommunityComments, createCommunityComment, deleteCommunityComment } from '../services/community';

export default {
    name: 'CommunityComments',
    components: { PersonAvatar, PaginationControls },
    props: { postId: { type: Number, required: true } },
    emits: ['count-change'],
    data() { return { comments: [], page: 1, lastPage: 1, body: '', loading: false, saving: false, error: '', fieldError: '', deletingId: null, total: 0, pendingDelete: null }; },
    mounted() { this.load(); },
    methods: {
        date(value) { return new Date(value).toLocaleString('es-AR'); },
        async load(page = this.page) {
            this.loading = true; this.error = '';
            try { const data = await getCommunityComments(this.postId, page); this.comments = data.items; this.page = data.page; this.lastPage = data.last_page; this.total = data.total; this.$emit('count-change', data.total); }
            catch (error) { this.error = error.message; }
            finally { this.loading = false; }
        },
        async publish() {
            if (this.saving) return;
            this.fieldError = ''; this.error = '';
            if (!this.body.trim()) { this.fieldError = 'Escribí un comentario.'; return; }
            this.saving = true;
            try { await createCommunityComment(this.postId, this.body); this.body = ''; await this.load(1); }
            catch (error) { this.error = error.message; this.fieldError = error.errors?.body?.[0] || ''; }
            finally { this.saving = false; }
        },
        async remove() {
            const id = this.pendingDelete; this.pendingDelete = null; this.deletingId = id; this.error = '';
            try { await deleteCommunityComment(id); await this.load(this.comments.length === 1 && this.page > 1 ? this.page - 1 : this.page); }
            catch (error) { this.error = error.message; }
            finally { this.deletingId = null; }
        },
    },
};
</script>

<template>
    <section class="comments" :aria-label="`Comentarios de la publicación ${postId}`">
        <p v-if="error" role="alert" class="alert alert-danger">{{ error }} <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load()">Reintentar carga</button></p>
        <p v-if="loading" role="status">Cargando comentarios…</p>
        <template v-else>
            <p v-if="!comments.length && !error">Todavía no hay comentarios. ¡Iniciá la conversación!</p>
            <article v-for="comment in comments" :key="comment.id" class="comment">
                <PersonAvatar :photo-url="comment.author.photo_url" class="comment-avatar" />
                <div class="comment-content"><strong>{{ comment.author.name }}</strong><p>{{ comment.body }}</p><time :datetime="comment.created_at">{{ date(comment.created_at) }}</time>
                    <button v-if="comment.can_delete" type="button" class="btn btn-outline-danger btn-sm ms-2" :disabled="deletingId !== null" @click="pendingDelete = comment.id">Eliminar comentario</button>
                </div>
            </article>
            <PaginationControls :page="page" :last-page="lastPage" :disabled="loading" label="Páginas de comentarios" @page-change="load" />
        </template>
        <div v-if="pendingDelete" class="alert alert-warning" role="alert">
            ¿Eliminar este comentario?
            <button type="button" class="btn btn-outline-danger" @click="remove">Eliminar</button>
            <button type="button" class="btn btn-outline-secondary" @click="pendingDelete = null">Cancelar</button>
        </div>
        <form novalidate class="mt-3" @submit.prevent="publish">
            <label :for="`comment-body-${postId}`" class="form-label">Tu comentario</label>
            <textarea :id="`comment-body-${postId}`" v-model="body" rows="2" maxlength="2000" class="form-control" :disabled="saving" :aria-invalid="!!fieldError" :aria-describedby="`comment-error-${postId}`" />
            <p :id="`comment-error-${postId}`" class="text-danger mb-0" aria-live="polite">{{ fieldError }}</p>
            <div class="d-flex justify-content-end mt-3">
                <button type="submit" class="btn btn-primary" :disabled="saving || loading"><span class="button-label">{{ saving ? 'Enviando…' : 'Comentar' }}</span></button>
            </div>
        </form>
    </section>
</template>

<style scoped>
.comments { border-top: 1px solid #b9bfab; padding-top: 20px; margin-top: 20px; }
.comment { display: flex; gap: 12px; margin-bottom: 18px; }
.comment-avatar { width: 36px; height: 36px; }
.comment-content { min-width: 0; flex: 1; overflow-wrap: anywhere; }
.comment-content p { white-space: pre-wrap; margin: 4px 0; }
.comment time { font-size: 13px; }
</style>
