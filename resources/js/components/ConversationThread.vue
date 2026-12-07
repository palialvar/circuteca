<script>
import PersonAvatar from './PersonAvatar.vue';
import MessageComposer from './MessageComposer.vue';
import ChatImage from './ChatImage.vue';

export default {
    name: 'ConversationThread',
    components: { PersonAvatar, MessageComposer, ChatImage },
    props: {
        conversation: { type: Object, default: null },
        messages: { type: Array, default: () => [] },
        userId: { type: Number, required: true },
        loading: { type: Boolean, default: false },
        ready: { type: Boolean, default: false },
        loadingOlder: { type: Boolean, default: false },
        hasOlder: { type: Boolean, default: false },
        sending: { type: Boolean, default: false },
        draft: { type: String, default: '' },
        error: { type: String, default: '' },
        sendError: { type: String, default: '' },
        attachment: { type: Object, default: null },
    },
    emits: ['back', 'older', 'retry', 'send', 'update:draft', 'attachment-change'],
    methods: {
        focusComposer() { this.$refs.composer?.focusInput(); },
        formatDate(value) {
            return new Intl.DateTimeFormat('es-AR', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value));
        },
        isNearBottom() {
            const element = this.$refs.history;
            return !element || element.scrollHeight - element.scrollTop - element.clientHeight < 90;
        },
        scrollToLatest() {
            const element = this.$refs.history;
            if (element) element.scrollTop = element.scrollHeight;
        },
        scrollPosition() {
            const element = this.$refs.history;
            return element ? { height: element.scrollHeight, top: element.scrollTop } : null;
        },
        restorePosition(position) {
            const element = this.$refs.history;
            if (element && position) element.scrollTop = position.top + element.scrollHeight - position.height;
        },
    },
};
</script>

<template>
    <section class="conversation-thread" aria-labelledby="conversation-heading">
        <template v-if="conversation">
            <header class="conversation-header">
                <button type="button" class="btn btn-outline-primary back-button" @click="$emit('back')">Volver a chats</button>
                <PersonAvatar :photo-url="conversation.person.photo_url" class="chat-avatar" />
                <h2 id="conversation-heading">
                    <RouterLink v-if="conversation.person.in_circle" :to="{ name: 'user-profile', params: { userId: conversation.person.id } }">{{ conversation.person.name }}</RouterLink>
                    <span v-else>{{ conversation.person.name }}</span>
                </h2>
            </header>
            <div v-if="error" class="alert alert-danger m-3" role="alert">
                {{ error }}
                <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="$emit('retry')">Reintentar</button>
            </div>
            <div ref="history" class="message-history" role="region" aria-label="Historial de mensajes" tabindex="0" :aria-busy="loading || loadingOlder">
                <p v-if="loading" role="status">Cargando mensajes…</p>
                <template v-else>
                    <button v-if="hasOlder" type="button" class="btn btn-outline-primary older-button" :disabled="loadingOlder" @click="$emit('older')">
                        {{ loadingOlder ? 'Cargando…' : 'Ver mensajes anteriores' }}
                    </button>
                    <p v-if="!messages.length && !error" class="empty-chat">Todavía no hay mensajes. ¡Iniciá la conversación!</p>
                    <ol class="message-list" aria-label="Mensajes de la conversación">
                        <li v-for="message in messages" :key="message.id" class="message-bubble" :class="{ 'is-own': message.sender_id === userId }">
                            <span class="visually-hidden">{{ message.sender_id === userId ? 'Vos' : conversation.person.name }}:</span>
                            <ChatImage v-if="message.image_url" :src="message.image_url" />
                            <p v-if="message.body">{{ message.body }}</p>
                            <time :datetime="message.created_at">{{ formatDate(message.created_at) }}</time>
                        </li>
                    </ol>
                </template>
            </div>
            <p v-if="!conversation.person.is_active" class="alert alert-warning m-3">Esta cuenta está desactivada. Podés consultar el historial, pero no enviar mensajes.</p>
            <MessageComposer
                ref="composer"
                :model-value="draft"
                :sending="sending"
                :disabled="!ready || !conversation.person.is_active"
                :error="sendError"
                :attachment="attachment"
                @attachment-change="$emit('attachment-change', $event)"
                @update:model-value="$emit('update:draft', $event)"
                @send="$emit('send')"
            />
        </template>
        <div v-else class="empty-thread">
            <h2 id="conversation-heading">Tus conversaciones</h2>
            <p>Elegí un chat o buscá una persona para enviarle un mensaje.</p>
        </div>
    </section>
</template>

<style scoped>
.conversation-thread { display: flex; flex-direction: column; min-width: 0; min-height: 0; height: 100%; overflow: hidden; border: 1px solid var(--circuteca-border); border-radius: 14px; background: var(--circuteca-paper); }
.conversation-header { display: flex; align-items: center; gap: 12px; padding: 16px 20px; background: var(--circuteca-surface); }
h2 { margin: 0; font-size: 22px; font-weight: 700; overflow-wrap: anywhere; }
h2 a { text-decoration: none; }
.chat-avatar { width: 40px; height: 40px; }
.message-history { flex: 1; min-height: 60px; padding: 20px; overflow-y: auto; scrollbar-width: thin; scrollbar-color: var(--circuteca-green) transparent; }
.message-history:focus-visible { outline: 2px solid var(--circuteca-green); outline-offset: -3px; }
.message-list { display: flex; flex-direction: column; gap: 14px; padding: 0; margin: 0; list-style: none; }
.message-bubble { position: relative; align-self: flex-start; max-width: 85%; padding: 12px 16px; border-radius: 12px 12px 12px 2px; background: var(--circuteca-surface); overflow-wrap: anywhere; }
.message-bubble.is-own { align-self: flex-end; border-radius: 12px 12px 2px 12px; background: rgb(74 94 45 / 13%); }
.message-bubble p { margin: 0 0 6px; white-space: pre-wrap; }
time { display: block; font-size: 12px; color: var(--circuteca-green); }
.empty-thread { margin: auto; padding: 24px; }
.empty-thread p { margin-top: 16px; }
.empty-chat { margin: 24px 0; }
.older-button { display: flex; margin: 0 auto 20px; }
.back-button { display: none; }
@media (max-width: 767px) {
    .conversation-header { flex-wrap: wrap; padding: 14px; }
    .back-button { display: inline-flex; flex-basis: 100%; width: fit-content; margin-bottom: 8px; }
    .message-history { padding: 14px; }
    .message-bubble { max-width: 93%; }
}
</style>
