<script>
export default {
    name: 'PersonAvatar',

    props: {
        photoUrl: { type: String, default: null },
    },

    data() {
        return { failed: false };
    },

    watch: {
        photoUrl() {
            this.failed = false;
        },
    },
};
</script>

<template>
    <span class="person-avatar" aria-hidden="true">
        <img
            v-if="photoUrl && !failed"
            :src="photoUrl"
            alt=""
            class="person-photo"
            width="63"
            height="60"
            loading="lazy"
            @error="failed = true"
        >
        <img v-else src="/usuario.png" alt="" width="63" height="60">
    </span>
</template>

<style scoped>
.person-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 63px;
    height: 60px;
}

img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.person-photo {
    border-radius: 50%;
    object-fit: cover;
}
</style>
