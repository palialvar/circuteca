import { api } from '../api';

let activeUserId = null;
let hasUnreadMessages = false;
let inFlight = null;
let version = 0;
const observers = new Set();

function publish(value) {
    hasUnreadMessages = value;
    observers.forEach(observer => observer(value));
}

export function subscribeToMessageNotifications(observer) {
    observers.add(observer);
    observer(hasUnreadMessages);
    return () => observers.delete(observer);
}

export function refreshMessageNotifications(userId = activeUserId, { force = false } = {}) {
    if ((userId ?? null) !== activeUserId) {
        activeUserId = userId ?? null;
        version++;
        inFlight = null;
        publish(false);
    } else if (force) {
        version++;
        inFlight = null;
    }
    if (activeUserId === null) return Promise.resolve(false);
    if (inFlight) return inFlight;
    const requestVersion = version;
    const request = api('/conversations/unread-summary').then(result => {
        if (requestVersion === version) publish(result.has_unread_messages === true);
        return hasUnreadMessages;
    }).catch(problem => {
        if (requestVersion === version && [401, 419].includes(problem.status)) publish(false);
        return hasUnreadMessages;
    }).finally(() => {
        if (inFlight === request) inFlight = null;
    });
    inFlight = request;
    return request;
}

export function messagesRead() {
    return refreshMessageNotifications(activeUserId, { force: true });
}
