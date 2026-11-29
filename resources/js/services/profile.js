import { api } from '../api';
import { updateUser } from './auth';

export function getProfile() {
    return api('/profile');
}

export function getProfileActivities(page = 1) {
    const parameters = new URLSearchParams({
        page: String(page),
    });

    return api('/profile/activities?' + parameters.toString());
}

export async function updateProfile(input) {
    const form = new FormData();

    form.append('name', input.name);
    form.append('email', input.email);
    form.append('location', input.location ?? '');
    form.append('remove_photo', input.remove_photo ? '1' : '0');

    if (input.current_password) {
        form.append('current_password', input.current_password);
    }

    if (input.photo) {
        form.append('photo', input.photo);
    }

    const response = await api('/profile', 'POST', form);

    updateUser(response.user);

    return response;
}