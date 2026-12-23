<script>
import { getArgentinaLocalities, searchLocalities } from '../services/localities';

export default {
    name: 'LocalitySelect',
    props: {
        id: { type: String, required: true },
        modelValue: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
        invalid: { type: Boolean, default: false },
        describedby: { type: String, default: '' },
    },
    emits: ['update:modelValue'],
    data() {
        return { query: this.modelValue, entries: [], loading: false, loadError: '', selectionError: '', open: false, activeIndex: -1, opensAbove: false, menuHeight: 280 };
    },
    computed: {
        matches() { return searchLocalities(this.entries, this.query); },
        visibleOptions() { return this.matches.slice(0, 30); },
        activeId() { return this.open && this.visibleOptions[this.activeIndex] ? `${this.id}-option-${this.activeIndex}` : undefined; },
        descriptionIds() { return [this.describedby, `${this.id}-help`, `${this.id}-selection-error`].filter(Boolean).join(' '); },
    },
    watch: {
        modelValue(value) { this.query = value; this.selectionError = ''; },
        disabled(value) { if (value) this.open = false; },
    },
    mounted() {
        document.addEventListener('pointerdown', this.outside);
        window.addEventListener('scroll', this.positionMenu, true);
        window.addEventListener('resize', this.positionMenu);
        window.visualViewport?.addEventListener('resize', this.positionMenu);
    },
    beforeUnmount() {
        document.removeEventListener('pointerdown', this.outside);
        window.removeEventListener('scroll', this.positionMenu, true);
        window.removeEventListener('resize', this.positionMenu);
        window.visualViewport?.removeEventListener('resize', this.positionMenu);
    },
    methods: {
        positionMenu() {
            if (!this.open) return;
            const bounds = this.$el.getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop ?? 0;
            const bottom = top + (viewport?.height ?? window.innerHeight);
            const navigation = document.querySelector('.mobile-navigation')?.getBoundingClientRect();
            const availableBottom = navigation?.height ? Math.min(bottom, navigation.top) : bottom;
            const above = bounds.top - top - 8;
            const below = availableBottom - bounds.bottom - 8;
            this.opensAbove = below < 260 && above > below;
            this.menuHeight = Math.max(100, Math.min(300, this.opensAbove ? above : below));
        },
        async showOptions() {
            if (this.disabled) return;
            this.open = true;
            this.$nextTick(this.positionMenu);
            if (this.entries.length || this.loading) return;
            this.loading = true;
            this.loadError = '';
            try { this.entries = await getArgentinaLocalities(); }
            catch { this.loadError = 'No pudimos cargar las localidades. Volvé a intentar.'; }
            finally { this.loading = false; }
        },
        input(event) {
            this.query = event.target.value;
            this.selectionError = '';
            this.activeIndex = 0;
            this.showOptions();
            if (!this.query.trim()) this.$emit('update:modelValue', '');
        },
        choose(entry) {
            if (this.disabled) return;
            this.query = entry.label;
            this.selectionError = '';
            this.open = false;
            this.activeIndex = -1;
            this.$emit('update:modelValue', entry.label);
        },
        clear() {
            if (this.disabled) return;
            this.query = '';
            this.selectionError = '';
            this.$emit('update:modelValue', '');
            this.$refs.input.focus();
            this.showOptions();
        },
        validate() {
            // Los textos anteriores se pueden conservar sin obligar a reemplazarlos.
            if (this.query === this.modelValue) return true;
            const exact = this.entries.find(entry => entry.label === this.query.trim());
            if (exact) { this.choose(exact); return true; }
            this.selectionError = 'Elegí una localidad de la lista o borrá el campo para dejarlo sin especificar.';
            this.$refs.input.focus();
            this.showOptions();
            return false;
        },
        outside(event) { if (!this.$el.contains(event.target)) this.open = false; },
        keydown(event) {
            if (this.disabled) return;
            if (event.key === 'Tab') { this.open = false; return; }
            if (event.key === 'Escape') {
                event.preventDefault();
                this.query = this.modelValue;
                this.selectionError = '';
                this.open = false;
                return;
            }
            if (event.key === 'Enter' && this.open && this.visibleOptions[this.activeIndex]) {
                event.preventDefault();
                this.choose(this.visibleOptions[this.activeIndex]);
                return;
            }
            if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            this.showOptions();
            const count = this.visibleOptions.length;
            if (!count) return;
            this.activeIndex = this.activeIndex < 0 ? (event.key === 'ArrowDown' ? 0 : count - 1)
                : (this.activeIndex + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
            this.$nextTick(() => this.$refs.options?.querySelector(`#${this.activeId}`)?.scrollIntoView({ block: 'nearest' }));
        },
    },
};
</script>

<template>
    <div class="locality-select">
        <div class="locality-control">
            <input :id="id" ref="input" :value="query" class="form-control" type="text" maxlength="100"
                role="combobox" autocomplete="off" aria-autocomplete="list" aria-haspopup="listbox"
                :aria-expanded="open" :aria-controls="id + '-options'" :aria-activedescendant="activeId"
                :aria-describedby="descriptionIds" :aria-invalid="invalid || Boolean(selectionError)"
                :disabled="disabled" placeholder="Buscá tu ciudad o localidad"
                @input="input" @focus="showOptions" @click="showOptions" @keydown="keydown">
            <button v-if="query" type="button" class="locality-clear" :disabled="disabled"
                aria-label="Quitar ciudad o localidad" @click="clear"><span aria-hidden="true">×</span></button>
        </div>
        <p :id="id + '-help'" class="locality-help small">Escribí el nombre y elegí una localidad y su provincia.</p>
        <p v-if="selectionError" :id="id + '-selection-error'" class="text-danger small" role="alert">{{ selectionError }}</p>
        <div v-if="open" class="locality-menu" :class="{ 'opens-above': opensAbove }" :style="{ maxHeight: menuHeight + 'px' }">
            <p v-if="loading" class="locality-status" role="status">Cargando localidades…</p>
            <div v-else-if="loadError" class="locality-status">
                <p role="alert">{{ loadError }}</p>
                <button type="button" class="btn btn-outline-primary btn-sm" @click="showOptions">Reintentar</button>
            </div>
            <template v-else>
                <p v-if="!matches.length" class="locality-status" role="status">No encontramos localidades con ese nombre. Probá con otro nombre o provincia.</p>
                <ul :id="id + '-options'" ref="options" class="locality-options component-scrollbar" role="listbox" aria-label="Localidades de Argentina">
                    <li v-for="(entry, index) in visibleOptions" :id="`${id}-option-${index}`" :key="entry.id"
                        role="option" :aria-selected="entry.label === modelValue" :class="{ active: index === activeIndex }"
                        @mousedown.prevent @click="choose(entry)">{{ entry.label }}</li>
                </ul>
                <p v-if="matches.length > visibleOptions.length" class="locality-status small" role="status">
                    Mostrando {{ visibleOptions.length }} de {{ matches.length }} localidades. Escribí más para precisar la búsqueda.
                </p>
            </template>
        </div>
    </div>
</template>

<style scoped>
.locality-select { position: relative; min-width: 0; }
.locality-control { position: relative; }
.form-control { min-width: 0; padding-right: 40px; border-color: var(--circuteca-green); border-radius: 10px; background: var(--circuteca-paper); }
.locality-clear { position: absolute; inset: 0 0 0 auto; width: 38px; border: 0; background: transparent; color: var(--circuteca-green); box-shadow: none; }
.locality-clear:hover, .locality-clear:focus { box-shadow: none; }
.locality-clear:focus-visible { outline: 2px solid var(--circuteca-green); outline-offset: -4px; }
.locality-help { margin: 6px 0 0; }
.locality-menu { position: absolute; top: calc(100% + 4px); left: 0; right: 0; z-index: 20; display: flex; flex-direction: column; border: 1px solid var(--circuteca-green); border-radius: 10px; background: var(--circuteca-paper); box-shadow: var(--circuteca-control-shadow); overflow: hidden; }
.locality-menu.opens-above { top: auto; bottom: calc(100% + 4px); }
.locality-options { list-style: none; padding: 4px; margin: 0; min-height: 0; max-height: 240px; overflow-y: auto; overscroll-behavior: contain; }
.locality-options li { padding: 10px 12px; border-radius: 6px; cursor: pointer; overflow-wrap: anywhere; }
.locality-options li:hover, .locality-options li.active, .locality-options li[aria-selected='true'] { background: var(--circuteca-surface); color: var(--circuteca-green); }
.locality-status { flex-shrink: 0; margin: 0; padding: 10px 12px; }
</style>
