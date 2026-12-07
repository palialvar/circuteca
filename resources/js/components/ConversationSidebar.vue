<script>
import PersonAvatar from './PersonAvatar.vue';
import PaginationControls from './PaginationControls.vue';
import { searchMessageUsers } from '../services/messages';

export default {
    name: 'ConversationSidebar',
    components: { PersonAvatar, PaginationControls },
    props: {
        conversations: { type: Array, default: () => [] },
        selectedId: { type: Number, default: null },
        loading: { type: Boolean, default: false },
        starting: { type: Boolean, default: false },
        page: { type: Number, default: 1 },
        lastPage: { type: Number, default: 1 },
        error: { type: String, default: '' },
    },
    emits: ['select', 'start', 'page-change', 'retry'],
    data() {
        return { query: '', people: [], searching: false, searched: false, searchError: '', searchPage: 1, searchLastPage: 1, searchVersion: 0 };
    },
    beforeUnmount() { this.searchVersion += 1; },
    methods: {
        async search(page = 1) {
            const version = ++this.searchVersion;
            this.searchError = '';
            if (this.query.trim().length < 2 || this.query.trim().length > 100) {
                this.searchError = this.query.trim().length < 2
                    ? 'Ingresá al menos 2 caracteres del nombre.' : 'La búsqueda no puede superar los 100 caracteres.';
                this.searching = false;
                this.people = [];
                this.searched = false;
                return;
            }
            this.searching = true;
            try {
                const result = await searchMessageUsers(this.query.trim(), page);
                if (version !== this.searchVersion) return;
                this.people = result.items;
                this.searchPage = result.page;
                this.searchLastPage = result.last_page;
                this.searched = true;
            } catch (error) {
                if (version === this.searchVersion) this.searchError = error.errors?.q?.[0] ?? error.message;
            } finally {
                if (version === this.searchVersion) this.searching = false;
            }
        },
        clearSearch() {
            this.searchVersion += 1;
            this.query = '';
            this.people = [];
            this.searched = false;
            this.searching = false;
            this.searchError = '';
        },
    },
};
</script>

<template>
    <aside class="conversation-sidebar" aria-labelledby="chat-list-title">
        <h2 id="chat-list-title">Tus chats</h2>
        <form novalidate class="chat-search" @submit.prevent="search(1)">
            <label for="message-person-search" class="form-label">Iniciar una conversación</label>
            <div class="search-row">
                <input id="message-person-search" v-model="query" class="form-control" type="search" placeholder="Buscar por nombre" :aria-invalid="Boolean(searchError)" :aria-describedby="searchError ? 'message-search-error' : undefined">
                <button type="submit" class="btn btn-outline-primary" :disabled="searching">Buscar</button>
            </div>
            <p v-if="searchError" id="message-search-error" class="invalid-feedback d-block" role="alert">{{ searchError }}</p>
        </form>
        <div class="sidebar-scroll">
            <section v-if="searched || searching" class="people-results" aria-labelledby="message-search-title">
                <div class="search-heading">
                    <h3 id="message-search-title">Resultados</h3>
                    <button type="button" class="btn btn-outline-secondary" @click="clearSearch">Limpiar</button>
                </div>
                <p v-if="searching" role="status">Buscando…</p>
                <p v-else-if="!people.length">No encontramos personas con ese nombre.</p>
                <ul v-else class="chat-list">
                    <li v-for="person in people" :key="person.id">
                        <button type="button" class="chat-option" :disabled="starting" :aria-label="'Conversar con ' + person.name" @click="$emit('start', person)">
                            <PersonAvatar :photo-url="person.photo_url" class="chat-avatar" />
                            <span class="chat-person-name">{{ person.name }}</span>
                        </button>
                    </li>
                </ul>
                <PaginationControls :page="searchPage" :last-page="searchLastPage" :disabled="searching" label="Resultados de personas" @page-change="search" />
            </section>
            <div v-if="error" class="alert alert-danger" role="alert">
                {{ error }}
                <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="$emit('retry')">Reintentar</button>
            </div>
            <p v-if="loading && !conversations.length" role="status">Cargando chats…</p>
            <p v-else-if="!conversations.length && !error">Todavía no tenés conversaciones. Buscá una persona para empezar.</p>
            <ul v-if="conversations.length" class="chat-list" aria-label="Conversaciones recientes">
                <li v-for="chat in conversations" :key="chat.id">
                    <button type="button" class="chat-option" :class="{ 'is-selected': selectedId === chat.id }" :aria-current="selectedId === chat.id ? 'true' : undefined" @click="$emit('select', chat)">
                        <PersonAvatar :photo-url="chat.person.photo_url" class="chat-avatar" />
                        <span class="chat-preview">
                            <span class="chat-person-name">{{ chat.person.name }}</span>
                            <span v-if="!chat.person.is_active" class="preview-text">Cuenta desactivada</span>
                            <span v-else class="preview-text">{{ chat.last_message ? (chat.last_message.body || (chat.last_message.image_url ? 'Imagen adjunta' : '')) : 'Sin mensajes todavía' }}</span>
                        </span>
                    </button>
                </li>
            </ul>
            <PaginationControls :page="page" :last-page="lastPage" :disabled="loading" label="Conversaciones" @page-change="$emit('page-change', $event)" />
        </div>
    </aside>
</template>

<style scoped>
.conversation-sidebar { display: flex; flex-direction: column; min-width: 0; min-height: 0; height: 100%; padding: 20px; border-radius: 14px; background: var(--circuteca-surface); }
h2 { margin: 0 0 20px; font-size: 24px; font-weight: 700; }
h3 { margin: 0; font-size: 18px; }
.chat-search { margin-bottom: 20px; }
.search-row { display: flex; gap: 8px; }
.search-row input { min-width: 0; }
.sidebar-scroll { min-height: 0; overflow-y: auto; scrollbar-width: thin; scrollbar-color: var(--circuteca-green) transparent; }
.chat-list { margin: 0; padding: 0; list-style: none; display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; }
.chat-option { display: flex; align-items: center; gap: 12px; width: 100%; padding: 12px; border: 1px solid transparent; border-radius: 10px; background: var(--circuteca-paper); color: var(--circuteca-text); text-align: left; }
.chat-option:hover, .chat-option.is-selected { border-color: var(--circuteca-green); }
.chat-option:focus-visible { outline: 2px solid var(--circuteca-green); outline-offset: -3px; }
.chat-avatar { width: 40px; height: 40px; }
.chat-preview { flex: 1; min-width: 0; }
.chat-person-name { display: block; font-weight: 700; overflow-wrap: anywhere; }
.preview-text { display: block; margin-top: 4px; font-size: 14px; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.people-results { padding-bottom: 20px; margin-bottom: 20px; border-bottom: 1px solid var(--circuteca-border); }
.search-heading { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 12px; }
@media (max-width: 575px) { .conversation-sidebar { padding: 14px; } }
</style>
