import { api } from '../api';

export function getLibraryItem(libraryItemId) {
    return api('/library/' + encodeURIComponent(libraryItemId));
}

export function getCirculations(libraryItemId, page = 1) {
    const parameters = new URLSearchParams({
        page: String(page),
    });

    return api(
        '/library/'
        + encodeURIComponent(libraryItemId)
        + '/circulations?'
        + parameters.toString()
    );
}

export function startCirculation(libraryItemId, input) {
    return api(
        '/library/' + encodeURIComponent(libraryItemId) + '/circulations',
        'POST',
        input
    );
}

export function completeCirculation(circulationId, completedOn) {
    return api(
        '/circulations/' + encodeURIComponent(circulationId) + '/complete',
        'PATCH',
        { completed_on: completedOn }
    );
}

export function getCirculationRecipients(page = 1) {
    const parameters = new URLSearchParams({
        page: String(page),
    });

    return api('/circle?' + parameters.toString());
}
export function updateCirculationRecipient(circulationId, input) {
    return api('/circulations/' + encodeURIComponent(circulationId) + '/recipient', 'PATCH', input);
}
