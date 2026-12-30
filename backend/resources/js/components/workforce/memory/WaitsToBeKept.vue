<script setup>
/* What somebody said and nobody is told of yet: the words of the one that waits longest, whole, with the act where this reader may decide. The others under it by name. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { calledOf, wordOf } from '../../../lib/workforce/memory.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Items that wait, the newest first, as the list of the server gives them. */
    waiting: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['act']);

const { t, locale } = useI18n();
const first = computed(() => props.waiting.findLast(({ may }) => may.includes('approve')) ?? props.waiting.at(-1));
const isTheirs = computed(() => first.value.may.includes('approve'));
const others = computed(() => props.waiting.filter((one) => one !== first.value).reverse());
const by = computed(() => t('workforce.memory.item.said', { when: formatDateTime(first.value.said_at, locale.value), name: asWritten(inLocale(first.value.said_by, 'name', locale.value) ?? t('workforce.memory.item.nobody')) }));
</script>

<template>
  <Tile v-bind="onSignal(isTheirs)" :title="t('workforce.memory.list.stands.waiting')" :grips="grips">
    <div class="keep">
      <p class="keep__name"><OpenableName :to="`/workforce/memory/${first.id}`"><bdi>{{ calledOf(first, t) }}</bdi></OpenableName></p>
      <p class="keep__words"><bdi>{{ first.withheld ? t(`workforce.memory.withheld.${first.withheld}`) : first.text }}</bdi></p>
      <p v-if="first.flags.length > 0 && !first.withheld">{{ t('workforce.memory.flagged') }}</p>
      <p>{{ isolateFigures(inOneLine([wordOf(t, 'kind', first.kind), first.confidence && `${t('workforce.memory.item.confidence')}: ${t(`workforce.memory.confidence.${first.confidence}`)}`], locale)) }}</p>
      <p>{{ isolateFigures(by) }}</p>
      <div v-if="isTheirs" class="keep__acts">
        <UiButton variant="primary" @click="emit('act', 'approve', first)">{{ t('workforce.memory.act.approve') }}</UiButton>
        <UiButton v-if="first.may.includes('refuse')" variant="ghost" @click="emit('act', 'refuse', first)">{{ t('workforce.memory.act.refuse') }}</UiButton>
      </div>
      <ul v-if="others.length > 0"><li v-for="one in others.slice(0, 3)" :key="one.id"><OpenableName :to="`/workforce/memory/${one.id}`"><bdi>{{ calledOf(one, t) }}</bdi></OpenableName></li></ul>
    </div>
  </Tile>
</template>

<style scoped>
.keep { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-2); }
.keep p, .keep ul { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.keep .keep__name { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.keep .keep__words { font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.keep__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: var(--space-2); }
.keep ul { inline-size: 100%; margin-block-start: auto; padding-block-start: var(--space-3); border-block-start: 1px solid currentcolor; font-weight: var(--weight-name); }
</style>
