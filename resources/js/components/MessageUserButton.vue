<script>
import { RouterLink } from 'vue-router';

export default {
    name: 'MessageUserButton',
    components: { RouterLink },
    props: {
        userId: { type: Number, required: true },
        disabled: { type: Boolean, default: false },
    },
};
</script>

<template>
    <RouterLink
        :to="{ name: 'messages', query: { user: String(userId) } }"
        class="btn btn-outline-primary"
        :aria-disabled="disabled ? 'true' : undefined"
        @click="disabled && $event.preventDefault()"
    ><span class="button-label">Enviar mensaje</span></RouterLink>
</template>
