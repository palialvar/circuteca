<script>
export default {
    name: 'RemoveBookDialog',

    props: {
        title: { type: String, required: true },
        collection: { type: String, required: true },
        busy: { type: Boolean, default: false },
    },

    emits: ['confirm', 'cancel'],

    mounted() {
        this.$refs.dialog.showModal();
    },

    beforeUnmount() {
        this.$refs.dialog?.close();
    },

    methods: {
        cancel() {
            if (!this.busy) this.$emit('cancel');
        },

        closeFromBackdrop(event) {
            if (event.target !== this.$refs.dialog) return;
            const bounds = this.$refs.dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right
                || event.clientY < bounds.top || event.clientY > bounds.bottom) this.cancel();
        },
    },
};
</script>

<template>
    <dialog
        ref="dialog"
        class="remove-book-dialog"
        aria-labelledby="remove-book-title"
        aria-describedby="remove-book-description"
        :aria-busy="busy"
        @cancel.prevent="cancel"
        @click="closeFromBackdrop"
    >
        <h2 id="remove-book-title">¿Querés quitar este libro?</h2>
        <p id="remove-book-description">
            Vas a quitar «{{ title }}» de {{ collection === 'library' ? 'Tu Biblioteca' : 'Tu Wishlist' }}.
        </p>
        <div class="remove-book-actions">
            <button type="button" class="btn btn-outline-secondary" :disabled="busy" autofocus @click="cancel">
                <span class="button-label">Cancelar</span>
            </button>
            <button type="button" class="btn btn-outline-danger" :disabled="busy" @click="!busy && $emit('confirm')">
                <span class="button-label">{{ busy ? 'Quitando…' : 'Quitar libro' }}</span>
            </button>
        </div>
    </dialog>
</template>

<style scoped>
.remove-book-dialog {
    width: min(480px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    padding: 28px;
    border: 1px solid var(--circuteca-green);
    border-radius: 18px;
    background: #faf7f0;
    color: var(--circuteca-text);
}

.remove-book-dialog::backdrop { background: rgb(48 53 42 / 45%); }
.remove-book-dialog h2 { margin: 0 0 16px; color: var(--circuteca-green); font-size: 1.5rem; }
.remove-book-dialog p { margin: 0 0 24px; overflow-wrap: anywhere; }
.remove-book-actions { display: flex; justify-content: center; flex-wrap: wrap; gap: 12px; }
</style>
