<script>
import BookDetails from '../components/BookDetails.vue';
import { api } from '../api';

export default {
    name: 'CircleBookPage',
    components: { BookDetails },
    props: {
        userId: { type: String, required: true },
        libraryItemId: { type: String, required: true },
    },
    data() { return { item: null, person: null, loading: false, error: '', loadVersion: 0 }; },
    watch: {
        '$route.fullPath': { immediate: true, handler() { this.load(); } },
    },
    beforeUnmount() { this.loadVersion++; },
    methods: {
        async load() {
            const version = ++this.loadVersion;
            this.item = null;
            this.person = null;
            this.error = '';
            this.loading = true;
            try {
                const response = await api('/circle/' + encodeURIComponent(this.userId) + '/books/' + encodeURIComponent(this.libraryItemId));
                if (version !== this.loadVersion) return;
                this.item = response.item;
                this.person = response.person;
            } catch (problem) {
                if (version !== this.loadVersion) return;
                this.error = [403, 404].includes(problem.status)
                    ? 'Este ejemplar no está disponible para consultar en tu círculo.' : problem.message;
            } finally {
                if (version === this.loadVersion) this.loading = false;
            }
        },
    },
};
</script>

<template>
    <section class="circle-book-page" aria-labelledby="circle-book-title">
        <h1 id="circle-book-title" class="h3 mb-4 text-break">{{ item?.book.title ?? 'Ejemplar' }}</h1>
        <RouterLink :to="{ name: 'circle-books', params: { userId } }" class="d-inline-block mb-4">
            {{ person ? 'Volver a la Biblioteca de ' + person.name : 'Volver a la biblioteca' }}
        </RouterLink>
        <p v-if="loading" role="status">Cargando ejemplar…</p>
        <div v-if="error" class="alert alert-danger" role="alert">
            <p>{{ error }}</p>
            <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load"><span class="button-label">Reintentar</span></button>
        </div>
        <BookDetails v-if="item" :book="item.book" />
    </section>
</template>

<style scoped>
.circle-book-page {
    padding-bottom: 48px;
}
</style>
