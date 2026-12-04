import { api } from '../../api';

export function loadDashboard(period = '30') {
    return api('/admin/dashboard?' + new URLSearchParams({ period }));
}

export function loadUsers({ q = '', status = 'all', page = 1 } = {}) {
    const parameters = new URLSearchParams({ q, status, page: String(page) });
    return api('/admin/users?' + parameters);
}

export function loadUser(id) {
    return api('/admin/users/' + encodeURIComponent(id));
}

export function saveUser(id, input) {
    return id
        ? api('/admin/users/' + encodeURIComponent(id), 'PATCH', input)
        : api('/admin/users', 'POST', input);
}

export function changeUserStatus(id, isActive) {
    return api('/admin/users/' + encodeURIComponent(id) + '/status', 'PATCH', {
        is_active: isActive,
    });
}
