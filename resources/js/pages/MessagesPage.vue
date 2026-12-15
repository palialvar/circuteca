<script>
import ConversationSidebar from '../components/ConversationSidebar.vue';
import ConversationThread from '../components/ConversationThread.vue';
import { getAuthState } from '../services/auth';
import { getConversations, startConversation, startSupportConversation, getMessages, sendMessage, markConversationRead } from '../services/messages';
import { messagesRead } from '../services/messageNotifications';

export default {
    name: 'MessagesPage',
    components: { ConversationSidebar, ConversationThread },
    data() {
        return {
            userId: getAuthState().user.id,
            conversations: [], selectedConversation: null, messages: [],
            page: 1, lastPage: 1, listLoading: false, listError: '',
            loading: false, historyLoaded: false, loadingOlder: false, hasOlder: false, historyError: '',
            starting: false, sending: false, sendError: '', startError: '',
            drafts: {}, attachments: {}, pendingSends: {}, mobileThreadOpen: false,
            selectionVersion: 0, listVersion: 0, disposed: false,
            pollTimer: null, polling: false, lastListRefresh: 0,
            lastReadIds: {},
        };
    },
    computed: {
        activeAttachment() { return this.attachments[this.selectedConversation?.id] ?? null; },
        activeDraft: {
            get() { return this.drafts[this.selectedConversation?.id] ?? ''; },
            set(value) {
                if (this.selectedConversation) this.drafts[this.selectedConversation.id] = value;
                this.sendError = '';
            },
        },
    },
    watch: {
        '$route.fullPath'() {
            this.openRequestedChat();
        },
    },
    async mounted() {
        await this.loadConversations();
        if (this.disposed) return;
        await this.openRequestedChat();
        if (this.disposed) return;
        document.addEventListener('visibilitychange', this.refreshOnFocus);
        window.addEventListener('focus', this.refreshOnFocus);
        this.schedulePoll();
    },
    beforeUnmount() {
        this.disposed = true;
        this.selectionVersion += 1;
        this.listVersion += 1;
        window.clearTimeout(this.pollTimer);
        document.removeEventListener('visibilitychange', this.refreshOnFocus);
        window.removeEventListener('focus', this.refreshOnFocus);
    },
    methods: {
        async openRequestedChat() {
            const value = this.$route.query.user;
            if (typeof value !== 'string' || !/^[1-9]\d*$/.test(value)) return;
            const userId = Number(value);
            if (!Number.isSafeInteger(userId) || userId === this.userId) return;
            const book = this.$route.query.book;
            const initialMessage = typeof book === 'string' && book.trim()
                ? 'Hola! Te escribo porque me interesa el libro ' + book.trim()
                : '';
            await this.startChat({ id: userId }, initialMessage);
        },
        async reportProblem() {
            if (this.starting) return;
            this.starting = true;
            this.startError = '';
            try {
                const result = await startSupportConversation();
                if (this.disposed) return;
                await this.openConversation(result.conversation);
                await this.loadConversations(1);
                await this.$nextTick();
                this.$refs.thread?.focusComposer();
            } catch (error) {
                if (!this.disposed) this.startError = error.message;
            } finally {
                this.starting = false;
            }
        },
        async confirmRead() {
            if (this.disposed || document.visibilityState === 'hidden' || !this.mobileThreadOpen || !this.messages.length) return;
            const conversationId = this.selectedConversation.id;
            const messageId = this.messages.at(-1).id;
            if ((this.lastReadIds[conversationId] ?? 0) >= messageId) return;
            try {
                await markConversationRead(conversationId, messageId);
                if (this.disposed) return;
                this.lastReadIds[conversationId] = Math.max(this.lastReadIds[conversationId] ?? 0, messageId);
                await messagesRead();
            } catch { /* Se reintenta en la próxima actualización sin interrumpir el chat. */ }
        },
        async loadConversations(page = this.page) {
            const version = ++this.listVersion;
            this.listLoading = true;
            try {
                const result = await getConversations(page);
                if (this.disposed || version !== this.listVersion) return;
                this.conversations = result.items;
                this.page = result.page;
                this.lastPage = result.last_page;
                this.listError = '';
                this.lastListRefresh = Date.now();
            } catch (error) {
                if (!this.disposed && version === this.listVersion) this.listError = error.message;
            } finally {
                if (version === this.listVersion) this.listLoading = false;
            }
        },
        async openConversation(conversation) {
            const version = ++this.selectionVersion;
            this.selectedConversation = conversation;
            this.mobileThreadOpen = true;
            this.messages = [];
            this.historyLoaded = false;
            this.hasOlder = false;
            this.loadingOlder = false;
            this.historyError = '';
            this.sendError = '';
            this.loading = true;
            try {
                const result = await getMessages(conversation.id);
                if (this.disposed || version !== this.selectionVersion) return;
                this.messages = result.items;
                this.hasOlder = result.has_more;
                this.selectedConversation = result.conversation;
                this.historyLoaded = true;
                await this.confirmRead();
            } catch (error) {
                if (!this.disposed && version === this.selectionVersion) this.historyError = error.message;
            } finally {
                if (version === this.selectionVersion) {
                    this.loading = false;
                    await this.$nextTick();
                    this.$refs.thread?.scrollToLatest();
                }
            }
        },
        async startChat(person, initialMessage = '') {
            if (this.starting) return;
            this.starting = true;
            this.startError = '';
            try {
                const result = await startConversation(person.id);
                if (this.disposed) return;
                await this.openConversation(result.conversation);
                if (this.disposed) return;
                if (initialMessage && !this.drafts[result.conversation.id]?.trim()) {
                    this.drafts[result.conversation.id] = initialMessage;
                }
                await this.loadConversations(1);
                await this.$nextTick();
                this.$refs.thread?.focusComposer();
            } catch (error) {
                if (!this.disposed) this.startError = error.errors?.user_id?.[0] ?? error.message;
            } finally {
                this.starting = false;
            }
        },
        mergeMessages(items) {
            const merged = new Map(this.messages.map(message => [message.id, message]));
            items.forEach(message => merged.set(message.id, message));
            this.messages = [...merged.values()].sort((first, second) => first.id - second.id);
        },
        async loadOlder() {
            if (this.loadingOlder || !this.hasOlder || !this.messages.length) return;
            const version = this.selectionVersion;
            const conversationId = this.selectedConversation.id;
            const position = this.$refs.thread?.scrollPosition();
            this.loadingOlder = true;
            try {
                const result = await getMessages(conversationId, { before_id: this.messages[0].id });
                if (this.disposed || version !== this.selectionVersion) return;
                this.mergeMessages(result.items);
                this.hasOlder = result.has_more;
                this.historyError = '';
                await this.$nextTick();
                this.$refs.thread?.restorePosition(position);
            } catch (error) {
                if (!this.disposed && version === this.selectionVersion) this.historyError = error.message;
            } finally {
                if (version === this.selectionVersion) this.loadingOlder = false;
            }
        },
        setAttachment(file) {
            if (this.selectedConversation && !this.sending) {
                this.attachments[this.selectedConversation.id] = file;
                this.sendError = '';
            }
        },
        async submitMessage() {
            if (this.sending || !this.historyLoaded || !this.selectedConversation?.person.is_active) return;
            const body = this.activeDraft.trim();
            const image = this.activeAttachment;
            if ((!body && !image) || [...body].length > 2000) {
                this.sendError = body ? 'El mensaje no puede superar los 2000 caracteres.' : 'Escribí un mensaje o adjuntá una imagen antes de enviarlo.';
                return;
            }
            const conversationId = this.selectedConversation.id;
            if (!this.pendingSends[conversationId] || this.pendingSends[conversationId].body !== body || this.pendingSends[conversationId].image !== image) {
                this.pendingSends[conversationId] = { body, image, clientId: crypto.randomUUID() };
            }
            this.sending = true;
            this.sendError = '';
            try {
                const result = await sendMessage(conversationId, body, this.pendingSends[conversationId].clientId, image);
                if (this.disposed) return;
                this.drafts[conversationId] = '';
                delete this.attachments[conversationId];
                delete this.pendingSends[conversationId];
                if (this.selectedConversation?.id === conversationId) {
                    this.mergeMessages([result.message]);
                    await this.$nextTick();
                    this.$refs.thread?.scrollToLatest();
                }
                await this.loadConversations(1);
            } catch (error) {
                if (!this.disposed && this.selectedConversation?.id === conversationId) {
                    this.sendError = error.errors?.image?.[0] ?? error.errors?.body?.[0] ?? error.message;
                }
            } finally {
                this.sending = false;
                await this.$nextTick();
                if (this.selectedConversation?.id === conversationId) this.$refs.thread?.focusComposer();
            }
        },
        schedulePoll() {
            if (this.disposed) return;
            this.pollTimer = window.setTimeout(async () => {
                await this.poll();
                this.schedulePoll();
            }, 8000);
        },
        refreshOnFocus() {
            if (document.visibilityState === 'visible') this.poll();
        },
        async poll() {
            if (this.disposed || this.polling || document.visibilityState === 'hidden' || !navigator.onLine) return;
            this.polling = true;
            const version = this.selectionVersion;
            try {
                if (this.selectedConversation && this.historyLoaded && !this.loading && !this.loadingOlder && this.mobileThreadOpen) {
                    const nearBottom = this.$refs.thread?.isNearBottom();
                    const result = await getMessages(this.selectedConversation.id, { after_id: this.messages.at(-1)?.id ?? 0 });
                    if (this.disposed) return;
                    if (version === this.selectionVersion) {
                        this.mergeMessages(result.items);
                        this.selectedConversation = result.conversation;
                        this.historyError = '';
                        await this.confirmRead();
                        await this.$nextTick();
                        if (nearBottom) this.$refs.thread?.scrollToLatest();
                    }
                }
                if (Date.now() - this.lastListRefresh > 30000 && !this.listLoading) await this.loadConversations();
            } catch (error) {
                if (!this.disposed && version === this.selectionVersion) this.historyError = error.message;
            } finally {
                this.polling = false;
            }
        },
    },
};
</script>

<template>
    <section class="messages-page" aria-labelledby="messages-title">
        <header class="messages-heading">
            <div>
                <h1 id="messages-title">
                    Mensajes
                    <img src="/mensajes.png" class="messages-title-icon" alt="" width="113" height="102">
                </h1>
                <p>Conversá con otros lectores de Circuteca.</p>
            </div>
            <button type="button" class="btn btn-outline-primary" :disabled="starting" @click="reportProblem">
                <span class="button-label">{{ starting ? 'Abriendo chat…' : 'Reportar Problema' }}</span>
            </button>
        </header>
        <div v-if="startError" class="alert alert-danger" role="alert">{{ startError }}</div>
        <div class="messages-layout" :class="{ 'thread-open': mobileThreadOpen }">
            <ConversationSidebar
                class="messages-sidebar"
                :conversations="conversations"
                :selected-id="selectedConversation?.id ?? null"
                :loading="listLoading"
                :starting="starting"
                :page="page"
                :last-page="lastPage"
                :error="listError"
                @select="openConversation"
                @start="startChat"
                @page-change="loadConversations"
                @retry="loadConversations()"
            />
            <ConversationThread
                ref="thread"
                class="messages-thread"
                :conversation="selectedConversation"
                :messages="messages"
                :user-id="userId"
                :loading="loading"
                :ready="historyLoaded"
                :loading-older="loadingOlder"
                :has-older="hasOlder"
                :sending="sending"
                :draft="activeDraft"
                :attachment="activeAttachment"
                @attachment-change="setAttachment"
                :error="historyError"
                :send-error="sendError"
                @update:draft="activeDraft = $event"
                @send="submitMessage"
                @older="loadOlder"
                @retry="openConversation(selectedConversation)"
                @back="mobileThreadOpen = false"
            />
        </div>
    </section>
</template>

<style scoped>
.messages-page { min-width: 0; padding-bottom: 48px; }
.messages-heading { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; }
.messages-heading p { margin-bottom: 0; }
.messages-heading > .btn { margin-left: auto; }
h1 { display: flex; align-items: center; gap: 24px; margin: 16px 0 20px; font-size: clamp(32px, 3vw, 48px); font-weight: 800; }
.messages-title-icon { width: auto; height: 72px; object-fit: contain; flex-shrink: 0; }
.messages-layout { display: grid; grid-template-columns: minmax(280px, 32%) minmax(0, 1fr); grid-template-rows: minmax(0, 1fr); gap: 24px; height: min(720px, 78dvh); min-height: 480px; margin-top: 28px; }
@media (max-width: 767px) {
    h1 { gap: 16px; }
    .messages-title-icon { height: 60px; }
    .messages-layout { grid-template-columns: minmax(0, 1fr); height: 70dvh; min-height: 440px; }
    .messages-thread { display: none; }
    .thread-open .messages-sidebar { display: none; }
    .thread-open .messages-thread { display: flex; }
}
</style>
