import { api } from '../api';

export function updateLibraryMetadata(id, metadata) {
    return api('/library/' + encodeURIComponent(id) + '/metadata', 'PATCH', metadata);
}

export function updateLibrarySynopsis(id, synopsis) {
    return api('/library/' + encodeURIComponent(id) + '/synopsis', 'PATCH', { synopsis });
}

export function updateLibraryCover(id, cover = null) {
    const form = new FormData();
    if (cover) form.append('cover', cover);
    else form.append('remove_cover', '1');
    return api('/library/' + encodeURIComponent(id) + '/cover', 'POST', form);
}

function collectionPath(destination) {
    if (!['library', 'wishlist'].includes(destination)) {
        throw new Error('La coleccion seleccionada no es valida.');
    }

    return '/' + destination;
}

export function searchBooks(query, page = 0) {
    const parameters = new URLSearchParams({
        q: query,
        page: String(page),
    });

    return api('/books/search?' + parameters);
}

export function loadLibraryPage({
    page = 1,
    q = '',
    author = '',
    genre = '',
    withoutGenre = false,
} = {}) {
    const parameters = new URLSearchParams({
        page: String(page),
    });

    if (author !== '') {
        parameters.set('author', author);
    }

    if (q.trim() !== '') parameters.set('q', q.trim());

    if (withoutGenre) {
        parameters.set('without_genre', '1');
    } else if (genre !== '') {
        parameters.set('genre', genre);
    }

    return api('/library?' + parameters);
}

export async function loadBookCollections() {
    const [libraryPage, wishlist] = await Promise.all([
        loadLibraryPage(),
        api('/wishlist'),
    ]);

    return {
        library: libraryPage.items,
        wishlist,
        libraryPage,
    };
}

export function addBook(destination, input) {
    return api(collectionPath(destination), 'POST', input);
}

export function createManualBook(input) {
    const form = new FormData();

    form.append('title', input.title);
    form.append('reading_status', input.reading_status);

    for (const author of input.authors ?? []) {
        form.append('authors[]', author);
    }

    for (const genre of input.genres ?? []) {
        form.append('genres[]', genre);
    }

    for (const field of [
        'isbn',
        'publisher',
        'published_date',
        'description',
    ]) {
        const value = input[field];

        if (value !== undefined && value !== null && value !== '') {
            form.append(field, value);
        }
    }

    if (input.cover) {
        form.append('cover', input.cover);
    }

    if (input.confirm_duplicate) {
        form.append('confirm_duplicate', '1');
    }

    return api('/library/manual', 'POST', form);
}

export function removeBook(destination, id) {
    return api(
        collectionPath(destination) + '/' + encodeURIComponent(id),
        'DELETE'
    );
}

export function updateLibraryBook(id, input) {
    return api(
        '/library/' + encodeURIComponent(id),
        'PATCH',
        input
    );
}
