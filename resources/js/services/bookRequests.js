import { api } from '../api';

export function getBookRequests(direction, page = 1) {
    return api('/book-requests?' + new URLSearchParams({ direction, page: String(page) }));
}

export function requestBook(itemId, type) {
    return api('/library/' + encodeURIComponent(itemId) + '/requests', 'POST', { type });
}

export function respondToBookRequest(id, action) {
    return api('/book-requests/' + encodeURIComponent(id), 'PATCH', { action });
}

export function deliverBookRequest(id, startedOn) {
    return api('/book-requests/' + encodeURIComponent(id) + '/deliver', 'POST', { started_on: startedOn });
}
