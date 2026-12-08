<script>
import { RouterLink } from 'vue-router';
import PersonAvatar from './PersonAvatar.vue';

export default {
    name: 'CirclePeopleList',

    components: { RouterLink, PersonAvatar },

    props: {
        people: { type: Array, required: true },
        mode: { type: String, default: 'search' },
        busy: { type: Boolean, default: false },
    },

    emits: ['request', 'accept', 'reject'],

    data() {
        return { memberScrollPosition: 0, membersOverflow: false, resizeObserver: null };
    },

    mounted() {
        if (this.mode !== 'members') return;
        this.resizeObserver = new ResizeObserver(this.updateMembersScroll);
        this.resizeObserver.observe(this.$refs.peopleList);
        this.updateMembersScroll();
    },

    updated() {
        if (this.mode === 'members') this.updateMembersScroll();
    },

    beforeUnmount() {
        this.resizeObserver?.disconnect();
    },

    methods: {
        updateMembersScroll() {
            const list = this.$refs.peopleList;
            if (!list) return;
            const available = list.scrollWidth - list.clientWidth;
            this.membersOverflow = available > 1;
            this.memberScrollPosition = available > 0 ? list.scrollLeft / available * 100 : 0;
        },

        scrollMembers(event) {
            const list = this.$refs.peopleList;
            list.scrollLeft = (list.scrollWidth - list.clientWidth) * Number(event.target.value) / 100;
        },

        canViewProfile(person) {
            return this.mode === 'members'
                || person.friendship?.status === 'accepted';
        },
    },
};
</script>

<template>
    <ul
        ref="peopleList"
        class="people-list list-unstyled mb-0"
        :class="{ 'people-list-members': mode === 'members' }"
        :tabindex="mode === 'members' ? 0 : undefined"
        :aria-label="mode === 'members' ? 'Personas de Tu Círculo' : undefined"
        @scroll="mode === 'members' && updateMembersScroll()"
    >
        <li
            v-for="person in people"
            :key="person.id"
            class="person-row"
            :class="{ 'person-row-compact': mode !== 'members' }"
        >
            <div class="person-identity">
                <PersonAvatar :photo-url="person.photo_url ?? null" />
                <div class="person-info">
                <h3 class="h6 mb-1">
                    <RouterLink
                        v-if="canViewProfile(person)"
                        :to="{
                            name: 'user-profile',
                            params: { userId: person.id },
                        }"
                        :aria-label="'Ver perfil de ' + person.name"
                        :aria-disabled="busy"
                        @click="busy && $event.preventDefault()"
                    >
                        {{ person.name }}
                    </RouterLink>

                    <template v-else>
                        {{ person.name }}
                    </template>
                </h3>
                </div>
            </div>

            <div class="person-actions">
                <RouterLink
                    v-if="canViewProfile(person)"
                    :to="{
                        name: 'circle-books',
                        params: { userId: person.id },
                    }"
                    class="btn btn-outline-primary"
                    :aria-disabled="busy"
                    @click="busy && $event.preventDefault()"
                >
                    <span class="button-label available-books-label">Ver Biblioteca</span>
                </RouterLink>

                <template v-else-if="person.friendship?.status === 'pending'">
                    <template v-if="person.friendship.direction === 'incoming'">
                        <span class="small">Solicitud recibida</span>

                        <button
                            type="button"
                            class="btn btn-primary"
                            :disabled="busy"
                            :aria-label="'Aceptar solicitud de ' + person.name"
                            @click="$emit('accept', person)"
                        ><span class="button-label">Aceptar</span></button>

                        <button
                            type="button"
                            class="btn btn-outline-danger"
                            :disabled="busy"
                            :aria-label="'Rechazar solicitud de ' + person.name"
                            @click="$emit('reject', person)"
                        ><span class="button-label">Rechazar</span></button>
                    </template>

                    <span v-else class="small" role="status">
                        Solicitud enviada · Pendiente
                    </span>
                </template>

                <template v-else>
                    <span
                        v-if="person.friendship?.status === 'rejected'"
                        class="small"
                    >
                        Solicitud anterior rechazada
                    </span>

                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="busy"
                        :aria-label="'Enviar solicitud a ' + person.name"
                        @click="$emit('request', person)"
                    >
                        <span class="button-label">{{ person.friendship?.status === 'rejected'
                            ? 'Volver a solicitar'
                            : 'Agregar a Tu Círculo' }}</span>
                    </button>
                </template>
            </div>
        </li>
    </ul>
    <div v-if="mode === 'members'" class="members-scrollbar">
        <input
            v-if="membersOverflow"
            type="range"
            min="0"
            max="100"
            step="any"
            :value="memberScrollPosition"
            :disabled="busy"
            aria-label="Desplazar personas de Tu Círculo"
            @input="scrollMembers"
        >
    </div>
</template>

<style scoped>
.available-books-label {
    white-space: nowrap;
    overflow-wrap: normal;
}

@media (max-width: 991px) {
    .available-books-label > span {
        display: block;
    }
}

.members-scrollbar {
    display: none;
}

@media (max-width: 991px) {
    .members-scrollbar {
        display: flex;
        justify-content: center;
        height: 39px;
        padding-top: 24px;
    }

    .members-scrollbar input {
        appearance: none;
        width: 172px;
        max-width: 100%;
        height: var(--circuteca-scrollbar-size);
        margin: 0;
        border-radius: 50px;
        background: var(--circuteca-surface);
        cursor: pointer;
    }

    .members-scrollbar input::-webkit-slider-thumb {
        appearance: none;
        width: 37px;
        height: var(--circuteca-scrollbar-size);
        border: 0;
        border-radius: 50px;
        background: var(--circuteca-green);
    }

    .members-scrollbar input::-moz-range-thumb {
        width: 37px;
        height: var(--circuteca-scrollbar-size);
        border: 0;
        border-radius: 50px;
        background: var(--circuteca-green);
    }

    .members-scrollbar input:focus-visible {
        outline: 2px solid var(--circuteca-green);
        outline-offset: 4px;
    }
}

.people-list {
    display: grid;
    gap: 16px;
}

.person-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    min-width: 0;
    padding: 20px;
    border-radius: 10px;
    background: var(--circuteca-surface);
    color: var(--circuteca-text);
}

.person-info h3 {
    font-size: 1.125rem;
    font-weight: 600;
}

.person-identity {
    display: flex;
    flex: 1 1 180px;
    align-items: center;
    gap: 28px;
    min-width: 0;
}

.person-row {
    min-height: 111px;
    padding: 24px 28px;
    flex-wrap: wrap;
}

.person-row-compact {
    min-height: 78px;
    padding: 16px;
}

.person-row-compact :deep(.person-avatar) {
    width: 47px;
    height: 45px;
}

.person-row-compact .person-identity {
    gap: 24px;
}

.person-actions {
    margin-left: auto;
}

.person-info a {
    color: var(--circuteca-green);
    text-decoration: none;
}

.person-info a:hover {
    text-decoration: underline;
}

.person-info {
    min-width: 0;
    overflow-wrap: anywhere;
}

.person-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
}

.person-actions .btn {
    white-space: normal;
    overflow-wrap: anywhere;
    border-radius: 10px;
}

@media (max-width: 575px) {
    .person-row {
        padding: 16px;
    }

    .person-identity {
        flex-basis: auto;
        gap: 16px;
    }

    .person-row {
        align-items: flex-start;
        flex-direction: column;
    }

    .person-actions {
        width: 100%;
        justify-content: flex-start;
    }
}
</style>
