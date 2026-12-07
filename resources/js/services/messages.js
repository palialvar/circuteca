import { api } from '../api';

export function getConversations(page = 1) {
    return api('/conversations?' + new URLSearchParams({ page: String(page) }));
}

export function markConversationRead(conversationId, messageId) {
    return api('/conversations/' + encodeURIComponent(conversationId) + '/read', 'POST', { message_id: messageId });
}

export function startConversation(userId) {
    return api('/conversations', 'POST', { user_id: userId });
}

export function startSupportConversation() {
    return api('/conversations/support', 'POST');
}

export function getMessages(conversationId, parameters = {}) {
    const query = new URLSearchParams(parameters);
    return api('/conversations/' + encodeURIComponent(conversationId) + '/messages?' + query);
}

export function sendMessage(conversationId, body, clientId, image = null) {
    if (image) {
        const data = new FormData();
        data.append('body', body);
        data.append('client_id', clientId);
        data.append('image', image);
        return api('/conversations/' + encodeURIComponent(conversationId) + '/messages', 'POST', data);
    }
    return api('/conversations/' + encodeURIComponent(conversationId) + '/messages', 'POST', {
        body,
        client_id: clientId,
    });
}

export function searchMessageUsers(query, page = 1) {
    return api('/users/search?' + new URLSearchParams({ q: query, page: String(page) }));
}
