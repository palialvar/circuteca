<script>
export default {
    name: 'BookStatusSelect',

    props: {
        id: { type: String, required: true },
        value: { type: String, required: true },
        options: { type: Array, required: true },
        marker: { type: String, default: null },
        disabled: { type: Boolean, default: false },
        ariaLabel: { type: String, required: true },
        illustrated: { type: Boolean, default: false },
    },

    emits: ['change'],

    data() {
        return {
            selection: this.value,
            isOpen: false,
            activeIndex: -1,
            menuStyle: {},
        };
    },

    watch: {
        value(value) {
            this.selection = value;
        },
        disabled(value) {
            if (value) this.closeMenu();
        },
    },

    mounted() {
        if (!this.illustrated || typeof window === 'undefined') return;
        document.addEventListener('pointerdown', this.handleOutsidePointer);
        window.addEventListener('resize', this.closeMenu);
        window.addEventListener('scroll', this.handleScroll, true);
    },

    beforeUnmount() {
        if (!this.illustrated || typeof window === 'undefined') return;
        document.removeEventListener('pointerdown', this.handleOutsidePointer);
        window.removeEventListener('resize', this.closeMenu);
        window.removeEventListener('scroll', this.handleScroll, true);
    },

    computed: {
        selectedOptionLabel() {
            const selected = this.options.find((option) => option.value === this.value);

            return selected?.displayLabel ?? selected?.label ?? '';
        },
    },

    methods: {
        closeMenu() {
            this.isOpen = false;
        },

        handleOutsidePointer(event) {
            if (!this.$el.contains(event.target) && !this.$refs.menu?.contains(event.target)) {
                this.closeMenu();
            }
        },

        handleScroll(event) {
            if (!this.$refs.menu?.contains(event.target)) this.closeMenu();
        },

        openMenu() {
            if (this.disabled) return;
            const bounds = this.$el.getBoundingClientRect();
            const width = Math.min(Math.max(bounds.width, 270), window.innerWidth - 24);
            const below = window.innerHeight - bounds.bottom - 12;
            const above = bounds.top - 12;
            const opensAbove = below < 240 && above > below;
            this.menuStyle = {
                width: `${width}px`,
                left: `${Math.max(12, Math.min(bounds.left, window.innerWidth - width - 12))}px`,
                maxHeight: `${Math.min(360, Math.max(60, opensAbove ? above : below))}px`,
                ...(opensAbove
                    ? { bottom: `${window.innerHeight - bounds.top + 4}px` }
                    : { top: `${bounds.bottom + 4}px` }),
            };
            this.activeIndex = this.options.findIndex(option => option.value === this.value && !option.disabled);
            if (this.activeIndex < 0) this.activeIndex = this.options.findIndex(option => !option.disabled);
            this.isOpen = true;
            this.revealActiveOption();
        },

        revealActiveOption() {
            this.$nextTick(() => {
                this.$refs.menu?.querySelector(`[data-index="${this.activeIndex}"]`)?.scrollIntoView({ block: 'nearest' });
            });
        },

        chooseOption(option) {
            if (this.disabled || option.disabled) return;
            this.closeMenu();
            this.$refs.trigger?.focus();
            if (option.value !== this.value) this.$emit('change', { target: { value: option.value } });
        },

        handleKeydown(event) {
            if (this.disabled) return;
            if (event.key === 'Tab') { this.closeMenu(); return; }
            if (event.key === 'Escape') {
                event.preventDefault();
                this.closeMenu();
                return;
            }
            if (['Enter', ' '].includes(event.key)) {
                event.preventDefault();
                if (this.isOpen) {
                    const option = this.options[this.activeIndex];
                    if (option) this.chooseOption(option);
                } else this.openMenu();
                return;
            }
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            if (!this.isOpen) { this.openMenu(); return; }
            const enabled = this.options.map((option, index) => option.disabled ? -1 : index).filter(index => index >= 0);
            if (!enabled.length) return;
            const current = enabled.indexOf(this.activeIndex);
            this.activeIndex = event.key === 'Home' ? enabled[0]
                : event.key === 'End' ? enabled.at(-1)
                    : enabled[(current + (event.key === 'ArrowDown' ? 1 : -1) + enabled.length) % enabled.length];
            this.revealActiveOption();
        },

        change(event) {
            if (!this.disabled) {
                this.$emit('change', event);
            }

            // El padre confirma el valor al finalizar la operación.
            this.selection = this.value;
            event.target.value = this.value;
        },
    },
};
</script>

<template>
    <div
        class="wrapping-status-select"
        :class="{ 'is-disabled': disabled }"
        :style="{ backgroundImage: marker ? `url('${marker}')` : 'none' }"
    >
        <span class="selected-label" aria-hidden="true">{{ selectedOptionLabel }}</span>
        <select
            v-if="!illustrated"
            :id="id"
            v-model="selection"
            :disabled="disabled"
            :aria-label="ariaLabel"
            @change="change"
        >
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
                :disabled="option.disabled"
            >
                {{ option.label }}
            </option>
        </select>
        <button
            v-else
            :id="id"
            ref="trigger"
            type="button"
            class="status-trigger"
            role="combobox"
            aria-haspopup="listbox"
            :aria-expanded="isOpen"
            :aria-controls="id + '-options'"
            :aria-activedescendant="isOpen && activeIndex >= 0 ? id + '-option-' + activeIndex : undefined"
            :aria-label="ariaLabel + ': ' + selectedOptionLabel"
            :disabled="disabled"
            @click="isOpen ? closeMenu() : openMenu()"
            @keydown="handleKeydown"
        ></button>
        <Teleport v-if="illustrated && isOpen" to="body">
            <ul
                :id="id + '-options'"
                ref="menu"
                class="status-options"
                role="listbox"
                :aria-label="ariaLabel"
                :style="menuStyle"
            >
                <li
                    v-for="(option, index) in options"
                    :id="id + '-option-' + index"
                    :key="option.value"
                    role="option"
                    :data-index="index"
                    :aria-selected="option.value === value"
                    :aria-disabled="Boolean(option.disabled)"
                    :class="{ 'is-highlighted': activeIndex === index, 'is-unavailable': option.disabled }"
                    @pointerdown.prevent
                    @pointermove="!option.disabled && (activeIndex = index)"
                    @click="chooseOption(option)"
                >
                    <span>{{ option.label }}</span>
                    <img v-if="option.marker" :src="option.marker" alt="" width="24" height="30">
                </li>
            </ul>
        </Teleport>
    </div>
</template>

<style scoped>
.wrapping-status-select {
    position: relative;
    width: 100%;
    min-height: 40px;
    padding: 8px 38px 8px 10px;
    border: 1px solid var(--circuteca-green);
    border-radius: 10px;
    background-color: transparent;
    background-repeat: no-repeat;
    background-position: right 7px top 5px;
    background-size: 23px 27px;
    color: var(--circuteca-text);
    font-size: 0.95rem;
    line-height: 1.4;
}

.selected-label {
    display: block;
    white-space: normal;
    overflow-wrap: anywhere;
}

/* The native control keeps its keyboard and mobile picker behavior.
   The visible label determines the height and can wrap freely. */
select {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
    font: inherit;
}

.wrapping-status-select:focus-within {
    outline: 3px solid var(--circuteca-green);
    outline-offset: 3px;
}

.is-disabled select {
    cursor: not-allowed;
}

.status-trigger {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border: 0;
    border-radius: inherit;
    background: transparent;
    cursor: pointer;
}

.status-trigger:disabled { cursor: not-allowed; }

.status-options {
    position: fixed;
    z-index: 1100;
    overflow-y: auto;
    overscroll-behavior: contain;
    margin: 0;
    padding: 5px;
    list-style: none;
    border: 1px solid var(--circuteca-green);
    border-radius: 10px;
    background: #faf7f0;
    color: var(--circuteca-text);
    box-shadow: 0 4px 12px #0002;
    font-size: 16px;
    line-height: 1.4;
}

.status-options li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 44px;
    padding: 7px 9px;
    border-radius: 5px;
    cursor: pointer;
}

.status-options li span { min-width: 0; overflow-wrap: anywhere; }
.status-options img { flex-shrink: 0; object-fit: contain; }
.status-options .is-highlighted { background: #e5e8da; }
.status-options [aria-selected="true"] { font-weight: 700; }
.status-options .is-unavailable { opacity: 0.45; cursor: not-allowed; }
</style>
