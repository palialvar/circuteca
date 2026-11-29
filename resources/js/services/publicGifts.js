import { api } from '../api';

export function getPublicGifts(query = '', page = 1) {
    const parameters = new URLSearchParams({
        q: query,
        page: String(page),
    });

    return api('/public/gifts?' + parameters.toString());
}

export function getPublicGift(libraryItemId) {
    return api(
        '/public/gifts/' + encodeURIComponent(libraryItemId)
    );
}