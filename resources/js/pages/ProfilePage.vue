<script>
import { RouterLink } from 'vue-router';
import CircleBookList from '../components/CircleBookList.vue';
import PaginationControls from '../components/PaginationControls.vue';
import ProfileActivityFeed from '../components/ProfileActivityFeed.vue';
import ProfileForm from '../components/ProfileForm.vue';
import ProfilePhotoForm from '../components/ProfilePhotoForm.vue';
import EditImageButton from '../components/EditImageButton.vue';
import ProfileStatistics from '../components/ProfileStatistics.vue';
import PushNotificationSettings from '../components/PushNotificationSettings.vue';
import { getAuthState } from '../services/auth';
import { getCircleProfile, getCircleWishlist } from '../services/circle';
import {
    getProfile,
    getProfileActivities,
    updateProfile,
} from '../services/profile';

function pagedState() {
    return {
        items: [],
        page: 1,
        requestedPage: 1,
        lastPage: 1,
        loading: false,
        loaded: false,
        error: '',
    };
}

export default {
    name: 'ProfilePage',

    components: {
        ProfilePhotoForm,
        EditImageButton,
        RouterLink,
        CircleBookList,
        PaginationControls,
        ProfileActivityFeed,
        ProfileForm,
        ProfileStatistics,
        PushNotificationSettings,
    },

    props: {
        userId: { type: String, default: null },
    },

    data() {
        return {
            viewerId: getAuthState().user?.id ?? null,
            profile: null,
            statistics: null,
            loading: false,
            loadingError: '',
            editing: false,
            saving: false,
            actionError: '',
            errors: {},
            notice: '',
            photoFailed: false,
            activity: pagedState(),
            wishlist: pagedState(),
        };
    },

    computed: {
        isOwnProfile() {
            return !this.userId || Number(this.userId) === this.viewerId;
        },

        isProfileBusy() {
            return this.loading
                || this.saving
                || this.activity.loading
                || this.wishlist.loading;
        },
    },

    watch: {
        userId: {
            immediate: true,
            handler() {
                this.loadProfile();
            },
        },
    },

    beforeRouteLeave() {
        return !this.isProfileBusy;
    },

    beforeRouteUpdate() {
        return !this.isProfileBusy;
    },

    methods: {
        async loadProfile() {
            if (this.isProfileBusy) return;

            this.loading = true;
            this.loadingError = '';
            this.profile = null;
            this.statistics = null;
            this.editing = false;
            this.photoFailed = false;
            this.activity = pagedState();
            this.wishlist = pagedState();
            this.clearFeedback();

            try {
                if (this.isOwnProfile) {
                    const response = await getProfile();

                    this.profile = response.user;
                    this.statistics = response.statistics;
                } else {
                    const response = await getCircleProfile(this.userId);
                    this.profile = response.person;
                }
            } catch (problem) {
                this.loadingError = problem.message;
            } finally {
                this.loading = false;
            }

            if (!this.profile) return;

            if (this.isOwnProfile) {
                await this.loadActivities(1);
            } else {
                await this.loadWishlist(1);
            }
        },

        async loadActivities(page = 1) {
            if (!this.isOwnProfile || !this.profile || this.activity.loading) {
                return;
            }

            this.activity.loading = true;
            this.activity.error = '';
            this.activity.requestedPage = page;

            try {
                const response = await getProfileActivities(page);

                this.activity.items = response.items;
                this.activity.page = response.page;
                this.activity.lastPage = response.last_page;
                this.activity.loaded = true;
            } catch (problem) {
                this.activity.error = problem.message;
            } finally {
                this.activity.loading = false;
            }
        },

        async loadWishlist(page = 1) {
            if (this.isOwnProfile || !this.profile || this.wishlist.loading) {
                return;
            }

            this.wishlist.loading = true;
            this.wishlist.loaded = false;
            this.wishlist.error = '';
            this.wishlist.items = [];
            this.wishlist.requestedPage = page;

            try {
                const response = await getCircleWishlist(this.userId, page);

                this.wishlist.items = response.items;
                this.wishlist.page = response.page;
                this.wishlist.lastPage = response.last_page;
                this.wishlist.loaded = true;
            } catch (problem) {
                if ([403, 404].includes(problem.status)) {
                    this.profile = null;
                    this.statistics = null;
                    this.loadingError = problem.message;
                } else {
                    this.wishlist.error = problem.message;
                }
            } finally {
                this.wishlist.loading = false;
            }
        },

        clearFeedback() {
            this.actionError = '';
            this.errors = {};
            this.notice = '';
        },

        startEditing() {
            if (!this.isOwnProfile || this.isProfileBusy || !this.profile) return;

            this.clearFeedback();
            this.editing = true;
        },

        cancelEditing() {
            if (this.saving) return;

            this.editing = false;
            this.clearFeedback();
        },

        saveProfilePhoto(input) {
            return this.saveProfile({ ...this.profile, ...input }, true);
        },

        async saveProfile(input, photoOnly = false) {
            if (!this.isOwnProfile || this.isProfileBusy) return;

            this.saving = true;
            this.clearFeedback();

            try {
                const response = await updateProfile(input);

                this.profile = {
                    ...this.profile,
                    ...response.user,
                };

                this.photoFailed = false;
                if (photoOnly) this.$refs.photoForm?.cancel();
                else this.editing = false;
                this.notice = response.message;

                await this.loadActivities(1);
            } catch (problem) {
                this.actionError = problem.message;
                this.errors = problem.errors ?? {};
            } finally {
                this.saving = false;
            }
        },

        formatDate(value) {
            const date = new Date(value);

            if (Number.isNaN(date.getTime())) {
                return 'Fecha no disponible';
            }

            return date.toLocaleDateString('es-AR', {
                dateStyle: 'long',
            });
        },
    },
};
</script>

<template>
    <section class="profile-page" aria-labelledby="profile-title">
        <div class="profile-heading">
            <div class="profile-title-group">
                <h1 id="profile-title">
                    {{ isOwnProfile ? 'Tu Perfil' : (profile?.name ?? 'Perfil') }}
                </h1>
                <img src="/usuario.png" class="profile-title-icon" alt="" width="63" height="60">
            </div>

            <button
                v-if="isOwnProfile && profile && !editing"
                type="button"
                class="btn btn-primary"
                :disabled="isProfileBusy"
                @click="startEditing"
            ><span class="button-label">Editar perfil</span></button>
        </div>

        <RouterLink
            v-if="!isOwnProfile"
            :to="{ name: 'circle' }"
            class="d-inline-block mb-3"
            :aria-disabled="isProfileBusy"
            @click="isProfileBusy && $event.preventDefault()"
        >
            Volver a Tu Círculo
        </RouterLink>

        <div v-if="loadingError" class="alert alert-danger" role="alert">
            <p class="mb-2">{{ loadingError }}</p>

            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="isProfileBusy"
                @click="loadProfile"
            ><span class="button-label">Reintentar</span></button>
        </div>

        <div v-if="actionError" class="alert alert-danger" role="alert">
            {{ actionError }}
        </div>

        <div v-if="notice" class="alert alert-success" role="status">
            {{ notice }}
        </div>

        <p v-if="loading" role="status">Cargando perfil...</p>

        <template v-if="profile">
            <div :class="{ 'member-profile-layout': !isOwnProfile }">
            <div class="profile-overview" :class="{ 'own-profile-overview': isOwnProfile }">
            <div class="profile-identity">
                <div class="profile-photo-wrapper">
                <img
                    v-if="profile.photo_url && !photoFailed"
                    :src="profile.photo_url"
                    :alt="'Foto de ' + profile.name"
                    class="profile-photo"
                    width="120"
                    height="120"
                    @error="photoFailed = true"
                >

                <span v-else class="profile-photo profile-photo-fallback">
                    Sin foto
                </span>
                <EditImageButton v-if="isOwnProfile" label="Cambiar foto de perfil" class="profile-photo-edit"
                    :disabled="isProfileBusy" @edit="$refs.photoForm?.edit()" />
                </div>

                <div class="profile-details">
                    <h2 v-if="isOwnProfile" class="h4 mb-2">
                        {{ profile.name }}
                    </h2>

                    <p v-if="profile.email" class="mb-1">
                        <a :href="'mailto:' + profile.email">{{ profile.email }}</a>
                    </p>

                    <p class="mb-1">
                        {{ profile.location || 'Ubicación sin especificar' }}
                    </p>

                    <p v-if="isOwnProfile" class="small mb-0">
                        Miembro desde {{ formatDate(profile.joined_at) }}
                    </p>
                    <RouterLink v-if="!isOwnProfile"
                        :to="{ name: 'circle-books', params: { userId: profile.id } }"
                        class="btn btn-primary profile-books-link mt-3"
                        :aria-disabled="isProfileBusy"
                        @click="isProfileBusy && $event.preventDefault()"
                    ><span class="button-label">Ver Biblioteca</span></RouterLink>
                </div>
            </div>
                <h2 v-if="isOwnProfile && statistics" id="profile-statistics-title" class="profile-statistics-heading">Estadísticas</h2>
                <ProfileStatistics v-if="isOwnProfile && statistics" class="profile-statistics-panel" :statistics="statistics" :show-heading="false" />
            </div>

            <template v-if="isOwnProfile">
                <ProfilePhotoForm ref="photoForm" :busy="isProfileBusy" :has-photo="Boolean(profile.photo_url)"
                    :errors="errors" @save="saveProfilePhoto" />
                <ProfileForm
                    v-if="editing"
                    class="profile-editor"
                    :user="profile"
                    :busy="saving"
                    :errors="errors"
                    @submit="saveProfile"
                    @cancel="cancelEditing"
                />

                <ProfileActivityFeed
                    class="profile-section profile-activity-column"
                    :activities="activity.items"
                    :loading="activity.loading"
                    :error="activity.error"
                    :page="activity.page"
                    :last-page="activity.lastPage"
                    :disabled="isProfileBusy || editing"
                    @retry="loadActivities(activity.requestedPage)"
                    @page-change="loadActivities"
                />
                <PushNotificationSettings />
            </template>

            <template v-else>
                <h2 id="profile-wishlist-title" class="member-wishlist-heading">Wishlist</h2>
                <section
                    class="profile-section profile-wishlist component-scrollbar"
                    aria-labelledby="profile-wishlist-title"
                    tabindex="0"
                >
                    <div
                        v-if="wishlist.error"
                        class="alert alert-danger"
                        role="alert"
                    >
                        <p class="mb-2">{{ wishlist.error }}</p>

                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            :disabled="isProfileBusy"
                            @click="loadWishlist(wishlist.requestedPage)"
                        ><span class="button-label">Reintentar</span></button>
                    </div>

                    <p v-if="wishlist.loading" role="status">
                        Cargando wishlist...
                    </p>

                    <template v-else-if="wishlist.loaded && !wishlist.error">
                        <p v-if="!wishlist.items.length" class="profile-empty" role="status">
                            Esta persona todavía no tiene libros en su wishlist.
                        </p>

                        <CircleBookList
                            v-else
                            :key="userId"
                            :items="wishlist.items"
                            :show-availability="false"
                            heading-tag="h3"
                        />

                        <PaginationControls
                            :page="wishlist.page"
                            :last-page="wishlist.lastPage"
                            :disabled="isProfileBusy"
                            label="Páginas de la wishlist"
                            @page-change="loadWishlist"
                        />
                    </template>
                </section>
            </template>
            </div>
        </template>
    </section>
</template>

<style scoped>
.profile-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 24px;
    margin-bottom: 32px;
}

.profile-title-group {
    display: flex;
    align-items: center;
    min-width: 0;
    gap: 28px;
}

.profile-title-group h1 {
    margin: 0;
    font-size: 2.5rem;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.profile-title-icon {
    flex-shrink: 0;
    width: auto;
    height: 63px;
    object-fit: contain;
}

.profile-page :deep(.btn) {
    border-radius: 10px;
}

.profile-identity {
    display: flex;
    align-items: center;
    gap: 28px;
    padding: 28px;
    margin-bottom: 24px;
    background: var(--circuteca-surface);
    border-radius: 10px;
}

.profile-overview {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: start;
    gap: 24px;
    margin-bottom: 24px;
}

.profile-overview .profile-identity {
    min-width: 0;
    margin-bottom: 0;
}

.profile-statistics-heading {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 700;
}

.member-profile-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: start;
    gap: 32px;
}

.member-profile-layout .profile-overview { margin-bottom: 0; }
.member-profile-layout .profile-wishlist {
    margin-top: 0;
    min-width: 0;
    overflow-y: auto;
    max-height: min(600px, 70dvh);
    padding-right: 10px;
}
.member-profile-layout .profile-wishlist :deep(.circle-book-list) { min-height: 100%; }
.member-profile-layout .profile-empty { margin-bottom: 0; min-height: 100%; }
.member-profile-layout .profile-books-link { justify-self: start; }
.member-wishlist-heading { margin: 0; font-size: 1.5rem; font-weight: 700; }

@media (min-width: 992px) {
    .member-profile-layout {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 32px;
    }
    .member-profile-layout .member-wishlist-heading { grid-column: 2; grid-row: 1; }
    .member-profile-layout .profile-overview { grid-column: 1; grid-row: 2; }
    .member-profile-layout .profile-wishlist {
        grid-column: 2;
        grid-row: 2;
        height: 0;
        min-height: 100%;
        max-height: none;
    }
    .own-profile-overview {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 32px;
        align-items: stretch;
    }

    .own-profile-overview .profile-statistics-heading { grid-column: 2; grid-row: 1; }
    .own-profile-overview .profile-identity { grid-column: 1; grid-row: 2; }
    .own-profile-overview .profile-statistics-panel { grid-column: 2; grid-row: 2; }

    .profile-activity-column {
        width: calc((100% - 32px) / 2);
    }
}

.profile-photo {
    width: 120px;
    height: 120px;
    flex-shrink: 0;
    object-fit: cover;
    border: 1px solid var(--circuteca-border);
    border-radius: 10px;
}

.profile-photo-wrapper {
    position: relative;
    flex-shrink: 0;
    width: 120px;
    height: 120px;
    border-radius: 10px;
}

.profile-photo-fallback {
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--circuteca-paper);
    color: var(--circuteca-green);
    font-size: 14px;
}

.profile-details {
    min-width: 0;
    overflow-wrap: anywhere;
}

.profile-details h2 {
    font-weight: 700;
}

.profile-section,
.profile-editor {
    margin-top: 32px;
}

.profile-editor {
    margin-bottom: 24px;
}

.profile-books-link {
    margin-bottom: 0;
}

.profile-wishlist h2 {
    margin: 0 0 20px;
    font-size: 1.5rem;
    font-weight: 700;
}

.profile-empty {
    padding: 20px;
    background: var(--circuteca-surface);
    border-radius: 10px;
}

@media (max-width: 991px) {
    .profile-title-group {
        gap: 16px;
    }

    .profile-title-group h1 {
        font-size: clamp(1.75rem, 8vw, 2.5rem);
    }

    .profile-title-icon {
        height: 60px;
    }
}

@media (max-width: 575px) {
    .profile-identity {
        align-items: flex-start;
        flex-direction: column;
        gap: 20px;
        padding: 20px;
    }

    .profile-heading {
        gap: 16px;
        margin-bottom: 24px;
    }

}
</style>
