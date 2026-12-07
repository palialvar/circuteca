<script>
import { markRaw } from 'vue';
import { createIsbnReader, validatedScannedIsbn } from '../services/isbnScanner';

export default {
    name: 'IsbnScannerDialog',
    emits: ['detected', 'closed'],
    data() {
        return {
            starting: false,
            scanning: false,
            error: '',
            hint: '',
            stream: null,
            controls: null,
            session: 0,
            hintTimer: null,
            previousFocus: null,
        };
    },
    mounted() {
        if (typeof document === 'undefined') return;
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        window.addEventListener('pagehide', this.close);
    },
    beforeUnmount() {
        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', this.onVisibilityChange);
            window.removeEventListener('pagehide', this.close);
        }
        this.stopCamera();
        this.$refs.dialog?.close?.();
    },
    methods: {
        open() {
            if (this.$refs.dialog.open) return;
            this.previousFocus = document.activeElement;
            this.error = '';
            this.$refs.dialog.showModal();
            this.startCamera();
        },
        async startCamera() {
            this.stopCamera();
            this.error = '';
            this.hint = '';
            if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                this.error = 'La cámara necesita una conexión HTTPS y un navegador compatible. Podés escribir el ISBN en el buscador.';
                return;
            }

            const session = this.session;
            this.starting = true;
            try {
                const reader = await createIsbnReader();
                if (session !== this.session) return;
                const stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                    },
                });
                if (session !== this.session) {
                    stream.getTracks().forEach(track => track.stop());
                    return;
                }
                this.stream = markRaw(stream);
                const controls = await reader.decodeFromStream(stream, this.$refs.video, result => {
                    if (session !== this.session || !result) return;
                    const isbn = validatedScannedIsbn(result.getText());
                    if (!isbn) {
                        this.hint = 'Ese código no es un ISBN de libro válido. Apuntá al código que empieza con 978 o 979.';
                        return;
                    }
                    this.close();
                    this.$emit('detected', isbn);
                });
                if (session !== this.session) {
                    controls.stop();
                    return;
                }
                this.controls = markRaw(controls);
                this.scanning = true;
                this.hintTimer = setTimeout(() => {
                    this.hint = 'Si no se detecta, mejorá la luz, alejá un poco el libro y mantené el código completo dentro de la cámara. También podés cerrar y escribir el ISBN.';
                }, 15000);
            } catch (problem) {
                if (session !== this.session) return;
                this.stopCamera();
                if (['NotAllowedError', 'SecurityError'].includes(problem.name)) {
                    this.error = 'No pudimos acceder a la cámara. Revisá el permiso del navegador o escribí el ISBN manualmente.';
                } else if (problem.name === 'NotFoundError') {
                    this.error = 'No encontramos una cámara en este dispositivo. Podés escribir el ISBN en el buscador.';
                } else {
                    this.error = 'No pudimos iniciar la cámara. Cerrá otras aplicaciones que la estén usando y volvé a intentar.';
                }
            } finally {
                if (session === this.session) this.starting = false;
            }
        },
        stopCamera() {
            this.session++;
            clearTimeout(this.hintTimer);
            this.controls?.stop();
            this.controls = null;
            this.stream?.getTracks().forEach(track => track.stop());
            this.stream = null;
            if (this.$refs.video) this.$refs.video.srcObject = null;
            this.starting = false;
            this.scanning = false;
        },
        close() {
            this.stopCamera();
            this.$refs.dialog?.close?.();
        },
        onClosed() {
            // El evento nativo puede llegar después de una reapertura rápida.
            if (this.$refs.dialog.open) return;
            this.stopCamera();
            if (this.previousFocus?.isConnected) this.previousFocus.focus();
            this.$emit('closed');
        },
        onVisibilityChange() {
            if (document.hidden && this.$refs.dialog.open) this.close();
        },
    },
};
</script>

<template>
    <dialog ref="dialog" class="isbn-scanner-dialog" aria-label="Escanear ISBN"
        @cancel.prevent="close" @close="onClosed" @keydown.esc.stop.prevent="close">
        <h2>Escanear ISBN</h2>
        <p>Apuntá al código de barras de la contratapa. Mantené el libro quieto y con buena luz.</p>
        <video ref="video" autoplay muted playsinline aria-label="Vista de la cámara para leer el ISBN"></video>
        <p v-if="starting" role="status">Abriendo la cámara...</p>
        <p v-else-if="scanning" role="status">Buscando el código de barras...</p>
        <p v-if="hint" class="alert" role="status">{{ hint }}</p>
        <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
        <div class="scanner-actions">
            <button v-if="error" type="button" class="btn btn-primary" @click="startCamera">Reintentar</button>
            <button type="button" class="btn btn-outline-secondary" autofocus @click="close">Cerrar cámara</button>
        </div>
    </dialog>
</template>

<style scoped>
.isbn-scanner-dialog {
    width: min(560px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    margin: auto;
    padding: 24px;
    overflow-y: auto;
    border: 1px solid var(--circuteca-green);
    border-radius: 16px;
    background: var(--circuteca-paper);
    color: var(--circuteca-text);
}
.isbn-scanner-dialog::backdrop { background: rgb(0 0 0 / 55%); }
h2 { font-size: 1.75rem; font-weight: 600; }
video {
    display: block;
    width: 100%;
    aspect-ratio: 4 / 3;
    max-height: 40dvh;
    margin-bottom: 16px;
    border-radius: 10px;
    background: #30352A;
    object-fit: cover;
}
.scanner-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
</style>
