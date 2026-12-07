<script>
import GiftCatalogPanel from '../components/GiftCatalogPanel.vue';

export default {
    name: 'GiftCatalogPage',
    components: { GiftCatalogPanel },
    beforeRouteLeave() {
        return !this.$refs.catalog?.isBusy;
    },
    beforeRouteUpdate() {
        return !this.$refs.catalog?.isBusy;
    },
};
</script>

<template>
    <section class="gift-catalog" aria-labelledby="gift-catalog-title">
        <header class="catalog-header">
            <div class="catalog-title-group">
                <h1 id="gift-catalog-title">Libros para regalar</h1>
                <img src="/regalo.png" class="catalog-title-icon" alt="" width="49" height="63">
            </div>

            <p class="mb-0">
                Descubrí libros que están buscando un nuevo estante.
            </p>
        </header>
        <GiftCatalogPanel ref="catalog" />
    </section>
</template>

<style scoped>
.catalog-header {
    margin-bottom: 32px;
}

.catalog-title-group {
    display: flex;
    align-items: center;
    gap: 28px;
    margin-bottom: 16px;
}

.catalog-title-group h1 {
    min-width: 0;
    margin: 0;
    font-size: 2.5rem;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.catalog-title-icon {
    flex-shrink: 0;
    width: auto;
    height: 63px;
    object-fit: contain;
}

@media (max-width: 991px) {
    .catalog-title-group { gap: 16px; }
    .catalog-title-group h1 { font-size: clamp(1.75rem, 8vw, 2.5rem); }
    .catalog-title-icon { height: 60px; }
}
</style>
