<script setup>
/* The ways to search and to read, and which of them do not work now and why. */
import { computed } from 'vue';
import FoldedPart from '../legal/FoldedPart.vue';
import OpenableLink from '../legal/OpenableLink.vue';
import RowList from '../legal/RowList.vue';
import { formatDateTime, formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    ways: { type: Array, required: true },
    /** The page says already how many of them work: the fold is named for what lies in it. */
    counted: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const TONES = { ready: 'positive', off: 'neutral', not_ready: 'warning', held: 'warning' };
const works = (one) => one.state === 'ready' && !one.is_held;
const rows = computed(() => props.ways.map((one) => ({
    key: one.key, name: one.provider ?? t(`strategy.fetch.ways.${one.key}.name`), state: t(`strategy.fetch.ways.states.${one.is_held ? 'held' : one.state}`), tone: TONES[one.is_held ? 'held' : one.state],
    about: [
        t(`strategy.look.ways.does.${one.does}`),
        works(one) ? null : { text: said(one.reason, locale.value), tone: null },
        one.last_success_at ? t('strategy.look.ways.lastSuccess', { when: formatDateTime(one.last_success_at, locale.value) }) : null,
    ].filter((line) => line && (typeof line === 'string' || line.text)),
})));
const searching = computed(() => props.ways.filter(({ does }) => does === 'search'));
const some = computed(() => searching.value.filter(works).length);
const label = computed(() => (some.value === 0
    ? t('strategy.look.ways.none')
    : props.counted ? t('strategy.look.ways.each')
    : t('strategy.look.ways.some', { n: formatNumber(some.value, { locale: locale.value }), all: formatNumber(searching.value.length, { locale: locale.value }) })));
</script>

<template>
  <FoldedPart :label="label">
    <RowList bare :rows="rows" />
    <OpenableLink class="ways__more" to="/strategy/sources">{{ t('strategy.look.ways.more') }}</OpenableLink>
  </FoldedPart>
</template>

<style scoped>
.ways__more { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
