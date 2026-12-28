<script setup>
/*
 * The columns of a table, to put away and to bring back; it stands at the end of the filters of a register.
 *
 *     <ColumnsMenu :choice="useShownColumns('suppliers', columns, () => meta.value?.sort)" />
 *
 * How many are away stands on the button, so that a table with fewer columns never passes for the whole of it. On a phone a row is a card
 * and there are no columns to choose.
 */
import DropMenu from '../ui/DropMenu.vue';
import UiIcon from '../UiIcon.vue';
import { useNarrow } from '../../composables/useNarrow.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** What `useShownColumns` answers. */
    choice: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const isCard = useNarrow('row');
</script>

<template>
  <DropMenu v-if="!isCard" class="cols" :label="choice.hidden.value > 0 ? tn('records.columnsAway', choice.hidden.value) : null">
    <template #opener>
      <UiIcon name="sliders" :size="16" />{{ t('records.columns') }}
      <span v-if="choice.hidden.value > 0" class="cols__away num">{{ formatNumber(choice.hidden.value, { locale }) }}</span>
    </template>
    <button
      v-for="one in choice.choices.value" :key="one.key" type="button" role="switch" class="cols__one" :class="{ 'is-away': !one.isShown }"
      :aria-checked="one.isShown" :disabled="one.stays" @click="choice.turn(one.key)"
    ><span class="cols__mark"><UiIcon v-if="one.isShown" name="check" :size="14" /></span><span>{{ one.label }}</span></button>
    <button v-if="choice.hidden.value > 0" type="button" class="cols__all" @click="choice.all()">{{ t('records.everyColumn') }}</button>
  </DropMenu>
</template>

<style scoped>
.cols { border-radius: var(--corner-tile); background: var(--control-ground, var(--tile)); }
.cols :deep(.drop__opener) { gap: var(--space-2); min-height: 44px; }
.cols__away { min-width: 20px; padding-inline: var(--space-1); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-0); text-align: center; }
.cols__mark { display: grid; flex: none; place-items: center; inline-size: 20px; block-size: 20px; border-radius: var(--corner-mark); background: var(--bone); color: var(--on-bone); }
.is-away { color: var(--text-2); }
.is-away .cols__mark { background: none; box-shadow: inset 0 0 0 1.5px var(--text-3); }
.cols__one:disabled { cursor: default; }
.cols__one:disabled .cols__mark { background: var(--up); color: var(--text-2); }
.cols__all { color: var(--text-2); text-decoration: underline; text-underline-offset: 4px; }
</style>
