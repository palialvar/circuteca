import { api } from '../api';

export const getCommunityPosts = (page = 1) => api(`/community/posts?page=${page}`);
export function createCommunityPost(body, image) {
    const data = new FormData();
    data.append('body', body);
    if (image) data.append('image', image);
    return api('/community/posts', 'POST', data);
}
export const deleteCommunityPost = (id) => api(`/community/posts/${id}`, 'DELETE');
export const getCommunityComments = (id, page = 1) => api(`/community/posts/${id}/comments?page=${page}`);
export const createCommunityComment = (id, body) => api(`/community/posts/${id}/comments`, 'POST', { body });
export const deleteCommunityComment = (id) => api(`/community/comments/${id}`, 'DELETE');
