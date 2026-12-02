<script>
import CirclePeopleSection from '../components/CirclePeopleSection.vue';
import PeopleSearchPanel from '../components/PeopleSearchPanel.vue';
import { api } from '../api';
import BookRequestsSection from '../components/BookRequestsSection.vue';
import { getBookRequests, respondToBookRequest, deliverBookRequest } from '../services/bookRequests';
import { circleRequestsChanged } from '../services/circleRequests';

function listState() {
    return {
        items: [],
        page: 1,
        lastPage: 1,
        loading: false,
        loaded: false,
        error: '',
    };
}

const endpoints = {
    members: '/circle',
    incoming: '/friendships?direction=incoming',
    outgoing: '/friendships?direction=outgoing',
};

export default {
    name: 'CirclePage',

    components: {
        CirclePeopleSection,
        PeopleSearchPanel,
        BookRequestsSection,
    },

    data() {
        return {
            query: '',
            activeQuery: '',
            targetUserId: null,
            saving: false,
            actionError: '',
            notice: '',
            bookRequests: { incoming: listState(), outgoing: listState() },
            bookRequestErrors: {},

            search: {
                ...listState(),
                searched: false,
                errors: {},
            },

            lists: {
                members: listState(),
                incoming: {
                    ...listState(),
                    status: 'pending',
                },
                outgoing: {
                    ...listState(),
                    status: 'pending',
                },
            },

            sections: [
                {
                    key: 'members',
                    title: 'Personas de Tu Círculo',
                    mode: 'members',
                    empty: 'Todavía no hay personas en tu círculo.',
                },
                {
                    key: 'incoming',
                    title: 'Solicitudes recibidas',
                    mode: 'requests',
                    empty: 'No tenés solicitudes pendientes de responder.',
                },
                {
                    key: 'outgoing',
                    title: 'Solicitudes enviadas',
                    mode: 'requests',
                    empty: 'No tenés solicitudes enviadas pendientes.',
                },
            ],
        };
    },

    computed: {
        isCircleBusy() {
            return this.saving
                || this.search.loading
                || Object.values(this.bookRequests).some((list) => list.loading)
                || Object.values(this.lists).some((list) => list.loading);
        },
    },

    watch: {
        '$route.query.person': {
            immediate: true,
            handler(value) {
                if (typeof value !== 'string' || !/^[1-9]\d*$/.test(value)) return;

                this.targetUserId = value;
                this.query = '';
                this.activeQuery = '';
                this.loadSearch(1);
            },
        },
    },

    mounted() {
        this.loadLists();
        this.loadBookRequests('incoming');
        this.loadBookRequests('outgoing');
    },

    beforeRouteLeave() {
        return !this.isCircleBusy;
    },

    beforeRouteUpdate() {
        return !this.isCircleBusy;
    },

    methods: {
        async loadBookRequests(direction, page = 1) {
            const state = this.bookRequests[direction];
            if (state.loading) return;
            state.loading = true;
            state.error = '';
            try {
                const response = await getBookRequests(direction, page);
                state.items = response.items;
                state.page = response.page;
                state.lastPage = response.last_page;
                state.timezone = response.timezone;
                state.loaded = true;
            } catch (problem) {
                state.error = problem.message;
            } finally {
                state.loading = false;
            }
        },

        respondToRequest(item, action) {
            return this.changeBookRequest(() => respondToBookRequest(item.id, action));
        },

        deliverRequest(item, date) {
            return this.changeBookRequest(() => deliverBookRequest(item.id, date));
        },

        async changeBookRequest(operation) {
            if (this.isCircleBusy) return;
            this.saving = true;
            this.actionError = '';
            this.notice = '';
            this.bookRequestErrors = {};
            let refresh = false;
            try {
                const response = await operation();
                this.notice = response.message;
                refresh = true;
            } catch (problem) {
                this.actionError = problem.message;
                this.bookRequestErrors = problem.errors ?? {};
                refresh = [403, 404, 409].includes(problem.status);
            } finally {
                this.saving = false;
            }
            if (refresh) {
                circleRequestsChanged();
                await Promise.all(['incoming', 'outgoing'].map((direction) =>
                    this.loadBookRequests(direction, this.bookRequests[direction].page)
                ));
            }
        },

        loadLists() {
            return Promise.all(
                Object.keys(this.lists).map((name) =>
                    this.loadList(name, this.lists[name].page)
                )
            );
        },

        changeRequestStatus(name, status) {
            if (this.isCircleBusy) return;
            if (!['incoming', 'outgoing'].includes(name)) return;
            if (!['pending', 'rejected'].includes(status)) return;

            this.lists[name].status = status;

            return this.loadList(name, 1);
        },

        async loadList(name, page = 1) {
            const state = this.lists[name];

            if (state.loading) return;

            state.loading = true;
            state.loaded = false;
            state.error = '';
            state.items = [];
            state.page = page;

            const separator = endpoints[name].includes('?') ? '&' : '?';
            const parameters = new URLSearchParams({
                page: String(page),
            });

            if (name !== 'members') {
                parameters.set('status', state.status);
            }

            try {
                const response = await api(
                    endpoints[name] + separator + parameters.toString()
                );

                state.items = name === 'members'
                    ? response.items
                    : response.items.map((request) => ({
                        ...request.person,
                        friendship: {
                            id: request.id,
                            status: request.status,
                            direction: request.direction,
                        },
                    }));

                state.page = response.page;
                state.lastPage = response.last_page;
                state.loaded = true;
            } catch (problem) {
                state.error = problem.message;
            } finally {
                state.loading = false;
            }
        },

        searchPeople() {
            if (this.isCircleBusy) return;

            this.targetUserId = null;
            this.activeQuery = this.query.trim();
            this.actionError = '';
            this.notice = '';

            return this.loadSearch(1);
        },

        async loadSearch(page = 1) {
            if (this.search.loading) return;

            this.search.loading = true;
            this.search.error = '';
            this.search.errors = {};
            this.search.searched = false;

            try {
                const parameters = new URLSearchParams({
                    page: String(page),
                });

                if (this.targetUserId) {
                    parameters.set('user_id', this.targetUserId);
                } else {
                    parameters.set('q', this.activeQuery);
                }

                const response = await api(
                    '/users/search?' + parameters.toString()
                );

                this.search.items = response.items;
                this.search.page = response.page;
                this.search.lastPage = response.last_page;
                this.search.searched = true;
                if (this.targetUserId) {
                    this.query = response.items[0]?.name ?? '';
                }
            } catch (problem) {
                this.search.error = problem.message;
                this.search.errors = problem.errors ?? {};
            } finally {
                this.search.loading = false;
            }
        },

        clearSearch() {
            if (this.isCircleBusy) return;

            this.targetUserId = null;
            this.query = '';
            this.activeQuery = '';

            Object.assign(this.search, {
                ...listState(),
                searched: false,
                errors: {},
            });

            this.focusSearch();
        },

        focusSearch() {
            this.$refs.peopleSearch?.focusInput();
        },

        async refreshRelationships() {
            const refreshSearch = this.search.searched;

            circleRequestsChanged();
            await this.loadLists();

            if (refreshSearch) {
                await this.loadSearch(this.search.page);
            }
        },

        sendRequest(person) {
            return this.changeRelationship(
                '/friendships',
                'POST',
                { user_id: person.id }
            );
        },

        acceptRequest(person) {
            return this.changeRelationship(
                '/friendships/' + person.friendship.id + '/accept',
                'PATCH'
            );
        },

        rejectRequest(person) {
            return this.changeRelationship(
                '/friendships/' + person.friendship.id + '/reject',
                'PATCH'
            );
        },

        async changeRelationship(path, method, input = null) {
            if (this.isCircleBusy) return;

            this.saving = true;
            this.actionError = '';
            this.notice = '';

            try {
                const response = await api(path, method, input);

                this.notice = response.message;

                await this.refreshRelationships();
            } catch (problem) {
                this.actionError = problem.message;

                if ([403, 404, 409].includes(problem.status)) {
                    await this.refreshRelationships();
                }
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>

<template>
    <section class="circle-page" aria-labelledby="circle-title">
        <header class="circle-heading">
            <h1 id="circle-title">Tu Círculo</h1>
            <img
                src="/circulo.png"
                alt=""
                class="circle-heading-icon"
                width="79"
                height="63"
                aria-hidden="true"
            >
        </header>

        <div v-if="actionError || notice || saving" class="circle-feedback">
            <div v-if="actionError" class="alert alert-danger" role="alert">
                {{ actionError }}
            </div>
            <div v-if="notice" class="alert alert-success" role="status">
                {{ notice }}
            </div>
            <p v-if="saving" role="status">Actualizando tu círculo...</p>
        </div>

        <div class="circle-layout">
            <PeopleSearchPanel
                ref="peopleSearch"
                mobile-title="Buscar persona"
                v-model="query"
                class="circle-search"
                :state="search"
                :busy="isCircleBusy"
                @search="searchPeople"
                @clear="clearSearch"
                @retry="loadSearch(search.page)"
                @page-change="loadSearch"
                @request="sendRequest"
                @accept="acceptRequest"
                @reject="rejectRequest"
            />

            <CirclePeopleSection
                class="circle-members"
                :section="sections[0]"
                :state="lists.members"
                :busy="isCircleBusy"
                @page-change="loadList('members', $event)"
                @retry="loadList('members', lists.members.page)"
                @focus-search="focusSearch"
            />
        </div>

        <div class="circle-requests-grid">
            <CirclePeopleSection
                v-for="section in sections.slice(1)"
                :key="section.key"
                :section="section"
                :state="lists[section.key]"
                :busy="isCircleBusy"
                @status-change="changeRequestStatus(section.key, $event)"
                @page-change="loadList(section.key, $event)"
                @retry="loadList(section.key, lists[section.key].page)"
                @focus-search="focusSearch"
                @request="sendRequest"
                @accept="acceptRequest"
                @reject="rejectRequest"
            />
        </div>

        <div class="circle-history">
            <BookRequestsSection
                v-for="direction in ['incoming', 'outgoing']"
                :key="'books-' + direction"
                :direction="direction"
                :state="bookRequests[direction]"
                :busy="isCircleBusy"
                :errors="bookRequestErrors"
                @retry="loadBookRequests(direction, bookRequests[direction].page)"
                @page-change="loadBookRequests(direction, $event)"
                @respond="respondToRequest"
                @deliver="deliverRequest"
            />
        </div>
    </section>
</template>

<style scoped>
.circle-heading {
    display: flex;
    align-items: center;
    gap: 28px;
    margin-bottom: 32px;
}

.circle-heading h1 {
    margin: 0;
    color: var(--circuteca-text);
    font-size: 2.5rem;
    font-weight: 800;
}

.circle-heading-icon {
    display: block;
    flex-shrink: 0;
    width: auto;
    height: 63px;
    object-fit: contain;
}

.circle-feedback {
    display: grid;
    gap: 12px;
    margin-bottom: 24px;
}

.circle-feedback > * {
    margin: 0;
}

.circle-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 30%);
    align-items: start;
    gap: 56px;
    margin-bottom: 32px;
    grid-template-areas: "members search";
}

.circle-members {
    grid-area: members;
}

.circle-search {
    grid-area: search;
    padding-top: 0;
}

.circle-members :deep(h2) {
    margin-top: 0;
    margin-bottom: 24px;
    font-size: 1.75rem;
    font-weight: 600;
}

.circle-requests-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 32px;
    margin-bottom: 32px;
}

.circle-history {
    display: grid;
    gap: 32px;
    min-width: 0;
    width: calc((100% - 56px) * 0.7);
}

@media (max-width: 991px) {
    .circle-heading {
        gap: 16px;
        margin-bottom: 28px;
    }

    .circle-heading h1 {
        font-size: clamp(1.75rem, 8vw, 2.5rem);
    }

    .circle-heading-icon {
        height: 60px;
    }

    .circle-layout,
    .circle-requests-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 32px;
    }

    .circle-history {
        width: 100%;
    }

    .circle-members :deep(h2) {
        font-size: 1.5rem;
    }

}

/* La variante mobile sigue el orden de lectura del frame de Tu C?rculo. */
@media (max-width: 991px) {
    .circle-page {
        padding-bottom: 24px;
    }

    .circle-heading {
        gap: 14px;
        margin: 0 0 30px 12px;
        height: 63px;
    }

    .circle-heading h1 {
        font-size: clamp(32px, 9.7vw, 40px);
        font-weight: 700;
        line-height: 58px;
    }

    .circle-heading-icon {
        width: 79px;
        height: 63px;
    }

    .circle-layout {
        grid-template-areas: "search" "members";
        gap: 49px;
        margin-bottom: 69px;
    }

    .circle-search :deep(.panel-title) {
        margin: 0 0 17px;
        font-size: 30px;
        line-height: 41px;
        text-align: center;
    }

    .circle-search :deep(.form-label) {
        margin-bottom: 5px;
        font-size: 20px;
        line-height: 27px;
    }

    .circle-search :deep(.search-controls) {
        min-height: 42px;
    }

    .circle-members :deep(h2) {
        margin-bottom: 24px;
        font-size: 30px;
        font-weight: 700;
        line-height: 50px;
    }

    .circle-members :deep(.people-list-members) {
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: calc((100% - 38px) / 2);
        grid-template-columns: none;
        gap: 38px;
        padding-bottom: 0;
        overflow-x: auto;
        scroll-snap-type: x mandatory;
        overscroll-behavior-x: contain;
        scrollbar-width: none;
    }

    .circle-members :deep(.people-list-members:focus-visible) {
        outline: 2px solid var(--circuteca-green);
        outline-offset: 4px;
    }

    .circle-members :deep(.people-list-members::-webkit-scrollbar) {
        display: none;
    }

    .circle-members :deep(.person-row) {
        min-height: 224px;
        padding: 29px 12px 12px;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        gap: 8px;
        scroll-snap-align: start;
    }

    .circle-members :deep(.person-identity) {
        flex: none;
        flex-direction: column;
        gap: 8px;
        text-align: center;
    }

    .circle-members :deep(.person-avatar) {
        width: 59px;
        height: 56px;
    }

    .circle-members :deep(.person-info h3) {
        margin: 0 !important;
        font-size: 20px;
        line-height: 35px;
    }

    .circle-members :deep(.person-actions) {
        width: 100%;
        margin: 0;
        justify-content: center;
    }

    .circle-members :deep(.person-actions .btn) {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        max-width: 100%;
        min-height: var(--circuteca-button-height);
        padding: 10px 8px;
        font-size: 18px;
        line-height: 24px;
        text-align: left;
    }

    .circle-members :deep(.person-actions .button-label) {
        flex: 0 0 auto;
        width: max-content;
        max-width: 100%;
        text-wrap: wrap;
    }

    .circle-requests-grid {
        gap: 71px;
        margin-bottom: 90px;
    }

    .circle-requests-grid :deep(h2) {
        margin-bottom: 2px;
        font-size: 30px;
        font-weight: 700;
        line-height: 50px;
    }

    .circle-requests-grid :deep(.request-status-filter) {
        max-width: 248px;
        margin-bottom: 35px !important;
    }

    .circle-requests-grid :deep(.request-status-filter .form-label) {
        display: block;
        margin-bottom: 2px;
        font-size: 20px;
        line-height: 50px;
    }

    .circle-requests-grid :deep(.request-status-filter .form-select) {
        min-height: 41px;
        padding: 6px 32px 6px 9px;
        font-size: 20px;
        line-height: 27px;
        background-image: url('/library/chevron.svg');
        background-size: 18px 8.74741px;
    }

    .circle-requests-grid :deep(#request-status-outgoing) {
        background-image: url('/circle/chevron-outgoing.svg');
    }

    .circle-requests-grid :deep(.request-empty) {
        min-height: 119px;
        padding: 20px 13px;
        margin-bottom: 0;
        font-size: 20px;
        line-height: 27px;
    }

    .circle-requests-grid :deep(.person-row-compact) {
        min-height: 184px;
        padding: 32px 20px 24px;
        align-items: center;
        flex-direction: column;
        justify-content: center;
        gap: 20px;
    }

    .circle-requests-grid :deep(.person-identity) {
        flex: none;
        gap: 12px;
    }

    .circle-requests-grid :deep(.person-avatar) {
        width: 60px;
        height: 57px;
    }

    .circle-requests-grid :deep(.person-info h3) {
        font-size: 25px;
        line-height: 34px;
    }

    .circle-requests-grid :deep(.person-actions) {
        width: 100%;
        margin: 0;
        justify-content: center;
    }

    .circle-requests-grid :deep(.person-actions .small) {
        font-size: 18px;
        line-height: 25px;
        text-align: center;
    }

    .circle-history {
        gap: 43px;
    }

    .circle-history :deep(h2) {
        font-size: 30px;
        font-weight: 700;
        line-height: 41px;
    }

    .circle-history :deep(.request-card) {
        grid-template-columns: 72px minmax(0, 1fr);
        gap: 16px 30px;
        padding: 22px 25px;
        min-height: 159px;
    }

    .circle-history :deep(.request-cover) {
        width: 72px;
        height: 111px;
        background: transparent;
    }

    .circle-history :deep(.request-title) {
        font-size: 18px;
        line-height: 25px;
    }

    .circle-history :deep(.request-person),
    .circle-history :deep(.request-status) {
        font-size: 15px;
        line-height: 20px;
    }

    .circle-history :deep(.request-detail-link) {
        font-size: 15px;
        font-weight: 600;
    }

    .circle-history :deep(.incoming-requests .request-card-completed) {
        min-height: 200px;
        row-gap: 6px;
    }

    .circle-history :deep(.incoming-requests .request-card-completed .request-content),
    .circle-history :deep(.incoming-requests .request-card-completed .request-actions) {
        display: contents !important;
    }

    .circle-history :deep(.incoming-requests .request-card-completed .request-cover) {
        grid-column: 1;
        grid-row: 1 / 4;
    }

    .circle-history :deep(.incoming-requests .request-card-completed .request-title),
    .circle-history :deep(.incoming-requests .request-card-completed .request-person),
    .circle-history :deep(.incoming-requests .request-card-completed .request-status) {
        grid-column: 2;
        margin: 0 !important;
    }

    .circle-history :deep(.incoming-requests .request-card-completed .request-detail-link) {
        grid-column: 1 / -1;
        margin-top: 6px;
    }

}

@media (max-width: 389px) {
    .circle-heading {
        margin-left: 0;
    }

    .circle-members :deep(.people-list-members) {
        grid-auto-columns: calc((100% - 20px) / 2);
        gap: 20px;
    }

    .circle-members :deep(.person-row) {
        padding-inline: 8px;
    }

    .circle-members :deep(.person-actions .btn) {
        font-size: 16px;
    }

    .circle-requests-grid :deep(h2), .circle-history :deep(h2), .circle-members :deep(h2) {
        font-size: 27px;
    }

    .circle-history :deep(.request-card) {
        padding-inline: 16px;
        column-gap: 18px;
    }

}
</style>
