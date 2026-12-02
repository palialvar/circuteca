<script>
export default {
    name: 'PaginationControls',

    props: {
        page: { type: Number, required: true },
        lastPage: { type: Number, required: true },
        disabled: { type: Boolean, default: false },
        label: { type: String, required: true },
    },

    emits: ['page-change'],

    methods: {
        changePage(page) {
            if (this.disabled || page < 1 || page > this.lastPage) return;
            this.$emit('page-change', page);
        },
    },
};
</script>

<template>
    <nav
        v-if="lastPage > 1"
        class="d-flex flex-wrap align-items-center gap-2 mt-3"
        :aria-label="label"
    >
        <button
            type="button"
            class="btn btn-outline-secondary"
            :disabled="disabled || page <= 1"
            @click="changePage(page - 1)"
        ><span class="button-label">Anterior</span></button>
        <span class="small">{{ page }} de {{ lastPage }}</span>
        <button
            type="button"
            class="btn btn-outline-secondary"
            :disabled="disabled || page >= lastPage"
            @click="changePage(page + 1)"
        ><span class="button-label">Siguiente</span></button>
    </nav>
</template>
