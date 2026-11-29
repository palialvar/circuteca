import { api } from '../api';

export function getCircleProfile(userId) {
    return api(
        '/circle/' + encodeURIComponent(userId) + '/profile'
    );
}

export function getCircleWishlist(userId, page = 1) {
    const parameters = new URLSearchParams({
        page: String(page),
    });

    return api(
        '/circle/'
        + encodeURIComponent(userId)
        + '/wishlist?'
        + parameters.toString()
    );
}