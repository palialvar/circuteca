<script>
import BookStatusSelect from './BookStatusSelect.vue';

export default {
    name: 'BookRatingInput',

    components: { BookStatusSelect },

    props: {
        id: { type: String, required: true },
        value: { type: Number, default: null },
        disabled: { type: Boolean, default: false },
        bookTitle: { type: String, required: true },
    },

    emits: ['change'],

    computed: {
        selectedRatingValue() {
            return this.value === null ? '' : String(this.value);
        },

        ratingOptions() {
            return [
                { value: '', label: 'Sin puntaje', displayLabel: '–', marker: '/estrellas.png' },
                ...Array.from({ length: 11 }, (_, index) => {
                    const rating = index / 2;

                    return {
                        value: String(rating),
                        label: rating.toLocaleString('es-AR'),
                        marker: '/estrellas.png',
                    };
                }),
            ];
        },
    },

    methods: {
        change(event) {
            const value = event.target.value === ''
                ? null
                : Number(event.target.value);

            event.target.value = this.selectedRatingValue;

            if (this.disabled || value === this.value) return;

            this.$emit('change', value);
        },
    },
};
</script>

<template>
    <div class="book-rating-input">
        <label :for="id" class="visually-hidden">Puntaje de {{ bookTitle }}</label>
        <BookStatusSelect
            :id="id"
            class="rating-selector"
            :value="selectedRatingValue"
            :options="ratingOptions"
            illustrated
            marker="/estrellas.png"
            :disabled="disabled"
            :aria-label="'Puntaje de ' + bookTitle + ', de 0 a 5'"
            @change="change"
        />
    </div>
</template>

<style scoped>
.book-rating-input {
    position: relative;
    width: 74px;
    max-width: 100%;
    flex-shrink: 0;
}

.rating-selector {
    display: flex;
    align-items: center;
    min-height: 44px;
    background-size: 27px 26px;
    background-position: right 6px center;
}

.rating-selector :deep(.selected-label) {
    transform: translateY(3px);
}
</style>
