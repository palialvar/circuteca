import { api } from '../api';
import { getDevicePushEndpoint, clearPushDevice } from './pushDevice';

let state = {
    user: null,
    loading: true,
    busy: false,
    error: '',
    errors: {},
};

let sessionLoaded = false;
let sessionRequest = null;
const observers = new Set();

export function getAuthState() {
    return structuredClone(state);
}

function notify(callback) {
    try {
        callback(getAuthState());
    } catch (error) {
        console.error('Error al notificar un cambio de autenticacion.', error);
    }
}

function publish(changes) {
    state = { ...state, ...changes };
    observers.forEach(notify);
}

export function subscribeToAuthChanges(callback) {
    observers.add(callback);
    notify(callback);

    return () => {
        observers.delete(callback);
    };
}

export function clearErrors() {
    publish({ error: '', errors: {} });
}

export function updateUser(profile) {
    if (!state.user || profile?.id !== state.user.id) return;

    publish({
        user: {
            ...state.user,
            name: profile.name,
            email: profile.email,
            photo_url: profile.photo_url,
        },
    });
}

export async function loadSession() {
    publish({ loading: true, error: '', errors: {} });

    try {
        const data = await api('/me');
        sessionLoaded = true;
        publish({ user: data.user });
    } catch (problem) {
        publish({ error: problem.message });
    } finally {
        publish({ loading: false });
    }
}

export async function ensureSession() {
    if (sessionLoaded) return;

    if (!sessionRequest) {
        sessionRequest = loadSession().finally(() => {
            sessionRequest = null;
        });
    }

    await sessionRequest;
}

async function send(path, input = null) {
    if (state.busy) return false;

    publish({ busy: true, error: '', errors: {} });

    try {
        const data = await api(path, 'POST', input);
        sessionLoaded = true;
        publish({ user: data.user ?? null, loading: false });
        return true;
    } catch (problem) {
        publish({ error: problem.message, errors: problem.errors ?? {} });
        return false;
    } finally {
        publish({ busy: false });
    }
}

export function login(input) {
    return send('/login', input);
}

export function register(input) {
    return send('/register', input);
}

export async function logout() {
    const endpoint = await getDevicePushEndpoint().catch(() => null);
    const result = await send('/logout', endpoint ? { push_endpoint: endpoint } : null);
    if (result) await clearPushDevice().catch(() => {});
    return result;
}
