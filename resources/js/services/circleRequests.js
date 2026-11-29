import { api } from '../api';

let activeUserId = null;
let hasPendingRequests = false;
let inFlight = null;
let version = 0;
const observers = new Set();

function publish(value) {
    hasPendingRequests = value;
    observers.forEach((observer) => observer(hasPendingRequests));
}

export function subscribeToCircleRequests(observer) {
    observers.add(observer);
    observer(hasPendingRequests);

    return () => observers.delete(observer);
}

export function refreshCircleRequests(userId = activeUserId, { force = false } = {}) {
    const nextUserId = userId ?? null;

    if (nextUserId !== activeUserId) {
        activeUserId = nextUserId;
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
    const request = api('/circle/requests-summary')
        .then((result) => {
            if (requestVersion === version) {
                publish(result.has_pending_requests === true);
            }

            return hasPendingRequests;
        })
        .catch((problem) => {
            if (requestVersion === version && [401, 419].includes(problem.status)) {
                publish(false);
            }

            return hasPendingRequests;
        })
        .finally(() => {
            if (inFlight === request) inFlight = null;
        });

    inFlight = request;

    return request;
}

export function circleRequestsChanged() {
    return refreshCircleRequests(activeUserId, { force: true });
}
