<script setup>
/* One count under the matter that leads beside it: how many more there are of what it is one of, a dot each; with `of` they stand among all of them. Nothing stands here where nothing is counted. */
import DotCount from '../../layout/DotCount.vue';
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    title: { type: String, required: true },
    count: { type: Number, required: true },
    of: { type: Number, default: null },
    hue: { type: String, required: true },
    /** The count as a sentence, for whoever hears it. */
    says: { type: String, default: null },
});
const { locale } = useI18n();
</script>

<template>
  <Tile :title="title" :hue="hue" :wide="12"><div class="count"><p class="num" :aria-label="says">{{ formatNumber(count, { locale }) }}</p><DotCount :count="count" :of="of" :lines="3" :most="48" large /></div></Tile>
</template>

<style scoped>
.count { display: flex; align-items: center; gap: var(--space-5); margin-block-start: auto; }
.count p { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count > :last-child { flex: 1; min-inline-size: 0; }
</style>
