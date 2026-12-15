<script>
export default {
    name: 'EditImageButton',
    props: {
        label: { type: String, required: true },
        disabled: { type: Boolean, default: false },
    },
    emits: ['edit'],
};
</script>

<template>
    <button type="button" class="image-edit-control" :disabled="disabled" :aria-label="label" :title="label" @click="$emit('edit')">
        <span class="image-edit-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
                <path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25ZM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83Z" />
            </svg>
        </span>
    </button>
</template>

<style scoped>
.image-edit-control {
    position: absolute;
    inset: 0;
    padding: 0;
    border: 0;
    border-radius: inherit;
    background: transparent;
    cursor: pointer;
}
.image-edit-control:focus-visible { outline: 3px solid var(--circuteca-green); outline-offset: 3px; }
.image-edit-control:disabled { cursor: wait; }
.image-edit-icon {
    position: absolute;
    right: 4px;
    bottom: 4px;
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 1px solid var(--circuteca-green);
    border-radius: 50%;
    background: var(--circuteca-paper);
    color: var(--circuteca-green);
    box-shadow: var(--circuteca-control-shadow);
}
</style>
