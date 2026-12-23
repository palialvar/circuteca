import { api } from '../api';
import { getAuthState, subscribeToAuthChanges } from './auth';

import { supportsPush, registration, bindPushAccount } from './pushDevice';

let initialized = false;
export function initializePushNotifications() {
    if (initialized || !import.meta.env.PROD || !supportsPush()) return;
    initialized = true;
    let account;
    subscribeToAuthChanges(state => {
        if (state.loading) return;
        const userId = state.user?.id ?? null;
        if (account === userId) return;
        account = userId;
        bindPushAccount(userId).catch(() => {});
    });
}

export async function getPushState() {
    if (!supportsPush()) return { status: 'unsupported' };
    if (!import.meta.env.PROD) return { status: 'development' };
    const configuration = await api('/push/config');
    if (!configuration.enabled) return { status: 'unavailable' };
    if (Notification.permission === 'denied') return { status: 'blocked' };
    const worker = await registration();
    const subscription = await worker.pushManager.getSubscription();
    const result = subscription ? await api('/push/subscriptions/status', 'POST', { endpoint: subscription.endpoint }) : null;
    return { status: result?.subscribed ? 'active' : 'inactive', publicKey: configuration.public_key };
}

function applicationServerKey(value) {
    const decoded = atob(value.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - value.length % 4) % 4));
    return Uint8Array.from(decoded, character => character.charCodeAt(0));
}

export async function enablePush(publicKey) {
    const userId = getAuthState().user?.id;
    if (!userId || !supportsPush()) throw new Error('Ingresá a tu cuenta desde un navegador compatible.');
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return false;
    const worker = await registration();
    let subscription = await worker.pushManager.getSubscription();
    let created = false;
    try {
        if (!subscription) {
            subscription = await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: applicationServerKey(publicKey) });
            created = true;
        }
        if (getAuthState().user?.id !== userId) throw new Error('Tu sesión cambió. Volvé a ingresar.');
        await bindPushAccount(userId);
        await api('/push/subscriptions', 'POST', subscription.toJSON());
        return true;
    } catch (error) {
        if (created) await subscription?.unsubscribe().catch(() => {});
        throw error;
    }
}

export async function disablePush() {
    const worker = await registration();
    const subscription = await worker.pushManager.getSubscription();
    if (subscription) {
        await api('/push/subscriptions', 'DELETE', { endpoint: subscription.endpoint });
        await subscription.unsubscribe();
    }
    await bindPushAccount(null);
}
