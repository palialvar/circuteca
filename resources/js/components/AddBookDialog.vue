<script>
export default {
    name: 'AddBookDialog',

    props: {
        modelValue: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
    },

    emits: ['update:modelValue'],

    data() {
        return {
            isMobile: false,
            mediaQuery: null,
            panelTarget: null,
            previousFocus: null,
            previousOverflow: null,
            disposing: false,
        };
    },

    watch: {
        modelValue() {
            this.$nextTick(this.syncDialog);
        },
    },

    mounted() {
        this.mediaQuery = window.matchMedia('(max-width: 991px)');
        this.mediaQuery.addEventListener('change', this.changeMode);
        document.addEventListener('keydown', this.handleEscape, true);
        this.changeMode();
    },

    beforeUnmount() {
        this.disposing = true;
        this.mediaQuery?.removeEventListener('change', this.changeMode);
        document.removeEventListener('keydown', this.handleEscape, true);
        this.$refs.dialog?.close();
        this.unlockScroll();
    },

    methods: {
        async changeMode() {
            this.isMobile = this.mediaQuery.matches;
            this.panelTarget = this.isMobile
                ? this.$refs.mobilePanel
                : this.$refs.desktopPanel;

            if (!this.isMobile && this.modelValue) {
                this.$emit('update:modelValue', false);
            }

            await this.$nextTick();

            if (!this.disposing) {
                this.syncDialog();
            }
        },

        syncDialog() {
            if (this.disposing) return;

            const dialog = this.$refs.dialog;

            if (this.isMobile && this.modelValue) {
                if (!dialog.open) {
                    this.previousFocus = document.activeElement;
                    this.previousOverflow = document.body.style.overflow;
                    document.body.style.overflow = 'hidden';
                    dialog.showModal();
                    dialog.querySelector('input:not(:disabled)')?.focus();
                }
            } else {
                if (dialog.open) {
                    dialog.close();
                }

                this.unlockScroll();
            }
        },

        requestClose() {
            if (!this.busy) {
                this.$emit('update:modelValue', false);
            }
        },

        handleEscape(event) {
            if (event.key !== 'Escape' || !this.isMobile || !this.$refs.dialog?.open) return;
            // El escáner puede abrir otro diálogo sobre el de agregar un libro.
            if (event.target.closest?.('dialog') !== this.$refs.dialog) return;

            event.preventDefault();
            event.stopPropagation();
            this.requestClose();
        },

        closeFromBackdrop(event) {
            if (event.target !== this.$refs.dialog) return;

            const bounds = this.$refs.dialog.getBoundingClientRect();
            const outside = event.clientX < bounds.left
                || event.clientX > bounds.right
                || event.clientY < bounds.top
                || event.clientY > bounds.bottom;

            if (outside) this.requestClose();
        },

        onNativeClose() {
            if (this.$refs.dialog?.open) return;

            this.unlockScroll();

            if (this.disposing) return;

            // A close event can arrive after switching to the desktop panel.
            if (this.isMobile && !this.$refs.dialog.open && this.modelValue) {
                this.$emit('update:modelValue', false);
            }

            if (this.isMobile && this.previousFocus?.isConnected) {
                this.previousFocus.focus();
            }

            this.previousFocus = null;
        },

        unlockScroll() {
            if (this.previousOverflow !== null) {
                document.body.style.overflow = this.previousOverflow;
                this.previousOverflow = null;
            }
        },
    },
};
</script>

<template>
    <aside
        v-show="!isMobile"
        class="add-book-sidebar"
        aria-label="Agregar un libro"
    >
        <div ref="desktopPanel"></div>
    </aside>

    <Teleport to="body">
        <dialog
            id="add-book-dialog"
            ref="dialog"
            class="add-book-dialog"
            :closedby="busy ? 'none' : 'closerequest'"
            aria-labelledby="add-book-title"
            @cancel.prevent="requestClose"
            @close="onNativeClose"
            @click="closeFromBackdrop"
        >
            <button
                type="button"
                class="dialog-close"
                aria-label="Cerrar agregar un libro"
                :disabled="busy"
                @click="requestClose"
            >
                <span aria-hidden="true">&times;</span>
            </button>

            <div ref="mobilePanel"></div>
        </dialog>
    </Teleport>

    <Teleport :to="panelTarget || 'body'" :disabled="!panelTarget">
        <slot />
    </Teleport>
</template>

<style scoped>
.add-book-sidebar {
    position: relative;
    min-width: 0;
    padding-top: 6px;
}

.add-book-dialog {
    width: min(500px, calc(100% - 32px));
    max-width: none;
    max-height: calc(100dvh - 32px);
    margin: auto;
    padding: 48px 22px 32px;
    border: 1px solid var(--circuteca-green);
    border-radius: 12px;
    background: var(--circuteca-paper);
    color: var(--circuteca-text);
    overflow-y: auto;
    overscroll-behavior: contain;
}

.add-book-dialog::backdrop {
    background: rgb(48 53 42 / 45%);
}

.dialog-close {
    position: absolute;
    top: 8px;
    right: 8px;
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--circuteca-green);
    font-size: 2rem;
    line-height: 1;
    cursor: pointer;
}

.dialog-close:focus-visible {
    outline: 3px solid var(--circuteca-green);
    outline-offset: 2px;
}

.dialog-close:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

@media (max-width: 991px) {
    .add-book-sidebar {
        display: none;
    }
}
</style>
