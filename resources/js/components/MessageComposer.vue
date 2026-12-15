<script>
export default {
    name: 'MessageComposer',
    props: {
        modelValue: { type: String, default: '' },
        sending: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        error: { type: String, default: '' },
        attachment: { type: Object, default: null },
    },
    emits: ['update:modelValue', 'send', 'attachment-change'],
    data() { return { previewUrl: '', attachmentError: '' }; },
    watch: {
        attachment: {
            immediate: true,
            handler(file) {
                if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = file ? URL.createObjectURL(file) : '';
                this.attachmentError = '';
            },
        },
    },
    beforeUnmount() { if (this.previewUrl) URL.revokeObjectURL(this.previewUrl); },
    methods: {
        selectImage(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
                this.attachmentError = 'Elegí una imagen JPG, PNG o WebP de hasta 8 MB.';
                return;
            }
            this.attachmentError = '';
            this.$emit('attachment-change', file);
        },
        focusInput() { this.$refs.messageInput?.focus(); },
        submit() {
            if (!this.disabled && !this.sending) this.$emit('send');
        },
        onEnter(event) {
            if (event.shiftKey || event.isComposing) return;
            event.preventDefault();
            this.submit();
        },
    },
};
</script>

<template>
    <form class="message-composer" novalidate @submit.prevent="submit">
        <label for="chat-message" class="form-label message-label">Tu mensaje</label>
        <div class="message-input">
            <textarea
                id="chat-message"
                ref="messageInput"
                class="form-control"
                :value="modelValue"
                :disabled="disabled || sending"
                :aria-invalid="Boolean(error)"
                :aria-describedby="error ? 'chat-message-error chat-message-help' : 'chat-message-help'"
                rows="2"
                placeholder="Escribí un mensaje…"
                @input="$emit('update:modelValue', $event.target.value)"
                @keydown.enter="onEnter"
            ></textarea>
            <p v-if="error" id="chat-message-error" class="invalid-feedback d-block" role="alert">{{ error }}</p>
            <small id="chat-message-help">Hasta 2000 caracteres. Enter envía; Shift + Enter agrega una línea.</small>
            <input ref="imageInput" type="file" accept="image/jpeg,image/png,image/webp" class="visually-hidden" tabindex="-1" aria-label="Seleccionar imagen para el mensaje" :disabled="disabled || sending" @change="selectImage">
            <div class="attachment-controls">
                <button type="button" class="btn btn-outline-primary attach-button" :disabled="disabled || sending"
                    aria-describedby="chat-attachment-help" @click="$refs.imageInput.click()">Adjuntar imagen</button>
                <small id="chat-attachment-help" class="attachment-help">Una imagen JPG, PNG o WebP de hasta 8 MB. Se reduce automáticamente.</small>
            </div>
            <p v-if="attachmentError" class="invalid-feedback d-block" role="alert">{{ attachmentError }}</p>
            <div v-if="attachment" class="attachment-preview">
                <img :src="previewUrl" alt="Vista previa de la imagen adjunta" width="80" height="64">
                <span>{{ attachment.name }}</span>
                <button type="button" class="btn btn-outline-danger" :disabled="sending" @click="$emit('attachment-change', null)">Quitar imagen</button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary" :disabled="disabled || sending">
            <span class="button-label">{{ sending ? 'Enviando…' : 'Enviar' }}</span>
        </button>
    </form>
</template>

<style scoped>
.message-composer { flex-shrink: 0; max-height: 55%; display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-rows: auto minmax(0, 1fr); align-items: start; gap: var(--circuteca-label-control-gap) 16px; padding: 20px; border-top: 1px solid var(--circuteca-border); }
.message-label { grid-column: 1; grid-row: 1; margin: 0; }
.message-input { grid-column: 1; grid-row: 2; min-width: 0; min-height: 0; max-height: 100%; overflow-y: auto; }
.message-composer > button[type="submit"] { grid-column: 2; grid-row: 2; align-self: start; margin-top: 0; }
textarea { resize: vertical; min-height: 72px; max-height: 180px; }
small { display: block; margin-top: 6px; font-size: 12px; }
.attach-button { margin-top: 8px; }
.attachment-preview { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
.attachment-preview img { object-fit: contain; border-radius: 6px; }
.attachment-preview span { overflow-wrap: anywhere; font-size: 12px; }
@media (max-width: 575px) {
    .message-composer { grid-template-columns: minmax(0, 1fr); grid-template-rows: auto minmax(0, 1fr) auto; gap: var(--circuteca-label-control-gap) 10px; padding: 14px; }
    .message-composer .btn { margin-left: auto; }
    .message-composer > button[type="submit"] { grid-column: 1; grid-row: 3; }
    .attachment-controls {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        gap: 8px;
        margin-top: 8px;
    }
    .attachment-controls .attach-button { margin: 0; }
    .attachment-controls .attachment-help { min-width: 0; margin: 0; line-height: 1.3; }
}
</style>
