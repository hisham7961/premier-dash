<script setup>
/* What the numbers beside a picture are counted in, written where its axis begins: on the left in either language, as the picture itself. */
import { computed } from 'vue';
import { nameOfUnit } from '../../lib/enterprise/figures.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** Any figure of the picture. */
    of: { type: Object, required: true },
});
const { t } = useI18n();
const unit = computed(() => nameOfUnit(props.of, t));
</script>

<template>
  <p v-if="unit" class="unit" dir="ltr">{{ unit }}</p>
</template>

<style scoped>
.unit { margin: 0 0 calc(-1 * var(--space-3)); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); text-align: start; }
</style>
