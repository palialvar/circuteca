<script>
export default {
    name: 'LibraryScrollArea',

    props: {
        listSelector: { type: String, default: '.library-list' },
        label: { type: String, default: 'Ejemplares de Tu Biblioteca' },
        visibleItems: { type: Number, default: 4 },
        scrollOnMobile: { type: Boolean, default: false },
    },

    watch: {
        listSelector() {
            this.$nextTick(this.observeRows);
        },
        visibleItems() {
            this.$nextTick(this.observeRows);
        },
        scrollOnMobile() {
            this.$nextTick(this.measure);
        },
    },

    mounted() {
        this.resizeObserver = new ResizeObserver(() => this.scheduleMeasure());
        this.mutationObserver = new MutationObserver(() => this.observeRows());
        this.mutationObserver.observe(this.$refs.viewport, {
            childList: true,
            subtree: true,
        });
        this.observeRows();
    },

    beforeUnmount() {
        cancelAnimationFrame(this.measureFrame);
        this.resizeObserver.disconnect();
        this.mutationObserver.disconnect();
    },

    methods: {
        scheduleMeasure() {
            if (this.measureFrame) return;

            this.measureFrame = requestAnimationFrame(() => {
                this.measureFrame = null;
                this.measure();
            });
        },

        observeRows() {
            const viewport = this.$refs.viewport;
            this.resizeObserver.disconnect();
            this.resizeObserver.observe(viewport);

            const list = viewport.querySelector(this.listSelector);

            if (list) {
                this.resizeObserver.observe(list);
                Array.from(list.children).slice(0, this.visibleItems).forEach((row) => {
                    this.resizeObserver.observe(row);
                });
            }

            this.measure();
        },

        measure() {
            const viewport = this.$refs.viewport;
            const rows = viewport.querySelectorAll(`${this.listSelector} > li`);

            if (!rows.length || (!this.scrollOnMobile && window.matchMedia('(max-width: 991px)').matches)) {
                viewport.style.removeProperty('max-height');
                return;
            }

            const first = rows[0].getBoundingClientRect();
            const last = rows[Math.min(rows.length, this.visibleItems) - 1].getBoundingClientRect();
            const height = Math.ceil(last.bottom - first.top);
            const maxHeight = `min(${height}px, var(--scroll-area-height-limit, ${height}px))`;

            if (height > 0 && viewport.style.maxHeight !== maxHeight) {
                viewport.style.maxHeight = maxHeight;
            }
        },
    },
};
</script>

<template>
    <div
        ref="viewport"
        class="library-scroll-area"
        :class="{ 'scroll-on-mobile': scrollOnMobile }"
        role="region"
        :aria-label="label"
        tabindex="0"
    >
        <slot />
    </div>
</template>

<style scoped>
.library-scroll-area {
    position: relative;
    margin-right: -24px;
    padding-right: 14px;
    overflow-y: auto;
    overscroll-behavior-y: auto;
    scrollbar-gutter: stable;
    scrollbar-width: thin;
    scrollbar-color: var(--circuteca-green) transparent;
}

.library-scroll-area::-webkit-scrollbar {
    width: 10px;
}

.library-scroll-area::-webkit-scrollbar-track {
    background: transparent;
}

.library-scroll-area::-webkit-scrollbar-thumb {
    border-radius: 10px;
    background: var(--circuteca-green);
}

.library-scroll-area::-webkit-scrollbar-button {
    display: none;
    width: 0;
    height: 0;
}

@supports selector(::-webkit-scrollbar) {
    .library-scroll-area {
        scrollbar-width: auto;
        scrollbar-color: auto;
    }
}

.library-scroll-area:focus-visible {
    outline: 2px solid var(--circuteca-green);
    outline-offset: 4px;
}

.library-scroll-area :deep(.library-list),
.library-scroll-area :deep(.wishlist-list) {
    margin: 0;
}

@media (max-width: 991px) {
    .library-scroll-area {
        width: 100%;
        min-width: 0;
        max-width: 100%;
        margin-right: 0;
    }

    .library-scroll-area:not(.scroll-on-mobile) {
        padding-right: 0;
        overflow: visible;
        overscroll-behavior-y: auto;
        scrollbar-gutter: auto;
    }
}
</style>
