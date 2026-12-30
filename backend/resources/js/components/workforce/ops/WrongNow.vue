<script setup>
/* What is wrong in an office at this moment, on the hue of what is late; in order it is one line. While the clock of the server stands, that is said before any number. */
import CountLinks from './CountLinks.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** Of `wrongIn` */
    wrong: { type: Array, required: true },
    /** That the clock stands, in a sentence, or null. */
    stands: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
</script>

<template>
  <Tile v-if="wrong.length > 0 || stands" :title="t('workforce.ops.tower.wrong')" hue="coral" :grips="grips">
    <p v-if="stands" class="stands" role="alert"><UiIcon name="alert" :size="18" />{{ isolateFigures(stands) }}</p>
    <CountLinks v-if="wrong.length > 0" :counts="wrong" dotted />
  </Tile>
  <Tile v-else :title="t('workforce.ops.tower.wrong')" :grips="grips"><p class="none"><UiIcon name="done" :size="18" />{{ t('workforce.ops.tower.nothingWrong') }}</p></Tile>
</template>

<style scoped>
.stands, .none { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.stands { margin-block-end: var(--space-2); font-weight: var(--weight-name); }
.none { font-size: var(--type-2); color: var(--text-2); }
</style>
