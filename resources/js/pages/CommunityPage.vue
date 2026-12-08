<script>
import CommunityBenefits from '../components/CommunityBenefits.vue';
import CommunityPostForm from '../components/CommunityPostForm.vue';
import CommunityPostCard from '../components/CommunityPostCard.vue';
import PaginationControls from '../components/PaginationControls.vue';
import { getCommunityPosts, createCommunityPost, deleteCommunityPost } from '../services/community';

export default {
    name: 'CommunityPage',
    components: { CommunityBenefits, CommunityPostForm, CommunityPostCard, PaginationControls },
    data() { return { posts: [], page: 1, lastPage: 1, total: 0, loading: false, saving: false, error: '', publishError: '', errors: {}, resetKey: 0, deletingId: null, notice: '', accessDenied: false }; },
    mounted() { document.title = 'Comunidad · Circuteca'; this.load(); },
    methods: {
        async load(page = this.page) {
            this.loading = true; this.error = '';
            try { const data = await getCommunityPosts(page); this.posts = data.items; this.page = data.page; this.lastPage = data.last_page; this.total = data.total; }
            catch (error) { this.handleAccess(error); this.error = error.message; }
            finally { this.loading = false; }
        },
        handleAccess(error) {
            if ([401, 403, 419].includes(error.status)) { this.accessDenied = true; this.posts = []; this.error = 'Necesitás una cuenta activa con acceso a Comunidad. Volvé a ingresar para actualizar tus permisos.'; }
        },
        async publish({ body, image }) {
            if (this.saving) return;
            this.publishError = ''; this.errors = {}; this.notice = '';
            if (!body.trim() && !image) { this.errors = { body: ['Escribí una publicación o adjuntá una imagen.'] }; return; }
            this.saving = true;
            try { await createCommunityPost(body, image); this.resetKey++; this.notice = 'Publicaste en Comunidad.'; await this.load(1); }
            catch (error) { this.handleAccess(error); this.publishError = error.message; this.errors = error.errors || {}; }
            finally { this.saving = false; }
        },
        async remove(id) {
            if (this.deletingId) return;
            this.deletingId = id; this.error = ''; this.notice = '';
            try { await deleteCommunityPost(id); this.notice = 'Eliminaste la publicación.'; await this.load(this.posts.length === 1 && this.page > 1 ? this.page - 1 : this.page); }
            catch (error) { this.handleAccess(error); this.error = error.message; }
            finally { this.deletingId = null; }
        },
    },
};
</script>

<template>
    <section class="community-page" aria-labelledby="community-title">
        <h1 id="community-title">
            Comunidad
            <img src="/comunidad.png" class="community-title-icon" alt="">
        </h1>
        <p>Un espacio exclusivo para compartir lecturas entre suscriptores de Circuteca.</p>
        <div v-if="accessDenied" class="alert alert-danger" role="alert">Necesitás una cuenta activa con acceso a Comunidad. Volvé a ingresar para actualizar tus permisos.</div>
        <div v-else class="community-layout">
            <CommunityBenefits class="community-benefits" />
            <div class="community-content">
            <CommunityPostForm :busy="saving" :error="publishError" :errors="errors" :reset-key="resetKey" @publish="publish" />
            <section ref="feed" aria-labelledby="community-feed-title" :aria-busy="loading">
                <div class="feed-heading"><h2 id="community-feed-title">Publicaciones de la comunidad</h2><button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load()">Actualizar</button></div>
                <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
                <p v-if="error" class="alert alert-danger" role="alert">{{ error }} <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load()">Reintentar</button></p>
                <p v-if="loading" role="status">Cargando publicaciones…</p>
                <template v-else>
                    <p v-if="!posts.length && !error" class="alert alert-info">Todavía no hay publicaciones. ¡Compartí la primera lectura!</p>
                    <CommunityPostCard v-for="post in posts" :key="post.id" :post="post" :deleting="deletingId !== null" @remove="remove" />
                    <PaginationControls :page="page" :last-page="lastPage" :disabled="loading" label="Páginas de publicaciones" @page-change="load" />
                </template>
            </section>
            </div>
        </div>
    </section>
</template>

<style scoped>
.community-page { padding-bottom: 64px; min-width: 0; }
.community-page h1 { display: flex; align-items: center; gap: 24px; font-weight: 800; margin-bottom: 24px; }
.community-title-icon { width: auto; height: 72px; object-fit: contain; flex-shrink: 0; }
@media (max-width: 767px) {
    .community-page h1 { gap: 16px; }
    .community-title-icon { height: 60px; }
}
.community-page > p { margin-bottom: 36px; }
.community-layout { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-areas: 'feed benefits'; align-items: start; gap: 36px; }
.community-content { grid-area: feed; min-width: 0; }
.community-benefits { grid-area: benefits; }
.feed-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 24px; }
.feed-heading h2 { margin: 0; }
@media (max-width: 991px) {
    .community-layout { grid-template-columns: minmax(0, 1fr); grid-template-areas: 'benefits' 'feed'; gap: 24px; }
}
</style>
