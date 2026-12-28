<script setup>
/* Why it could be ours, its place in the order by its parts, and what is judged of every side. A side nobody spoke of is no nought. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import ScoreCard from '../ScoreCard.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { judgementOf, labelOf, saidTone } from '../../../lib/strategy/chances.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['ask']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.says.${key}`, values);
const tools = computed(() => ({ t, locale: locale.value }));
const offers = computed(() => formatList(props.one.offers.map((offer) => asWritten(inLocale(offer, 'name', locale.value))), locale.value));

/** Where it stood before, once two days can be compared, and otherwise why they cannot. */
const before = computed(() => {
    const { points = [], why_not_compared: why } = props.one.trend ?? {};
    const last = points.at(-2);
    if (!last) return null;

    return last.value !== null && !why ? word('before', { value: pointsOf(last.value, locale.value), day: formatDate(last.on, locale.value) }) : sentenceOf(why, locale.value);
});

const known = (its) => ['known', 'unknown'].includes(its.state);
const rows = computed(() => props.one.says.map((its) => ({
    key: its.field, its, name: sentenceOf(its.label, locale.value), tone: saidTone(its), state: its.state === 'known' && its.basis ? labelOf(its.basis, locale.value) : word(`states.${its.state}`), quote: its.text ?? null,
    about: [
        judgementOf(its, tools.value), known(its) || its.state === 'nobody_said' ? null : sentenceOf(its.why, locale.value),
        its.evidence_ids?.length > 0 ? word('rests') : null,
        known(its) && its.on ? word(its.by ? 'by' : 'on', { name: its.by ? asWritten(its.by) : null, day: formatDate(its.on, locale.value) }) : null,
    ],
})));
const levelOf = (level) => word(`risk.${level}`);
</script>

<template>
  <CenterRegion :title="word('why')">
    <SaidLines v-if="one.why_us.length > 0" :said="one.why_us" />
    <NothingYet v-else :text="word('noWhy')" />
    <p v-if="offers" class="note">{{ word('offers', { names: offers }) }}</p>
  </CenterRegion>

  <CenterRegion :title="t('strategy.chances.priority.title')" :subtitle="sentenceOf(one.score_about, locale)">
    <ScoreCard :title="t('strategy.chances.priority.now')" :score="one.score" :name-of="(key) => sentenceOf(one.score_parts[key], locale) ?? key" :confidence="one.confidence"><p v-if="before" class="note">{{ before }}</p></ScoreCard>
  </CenterRegion>

  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <RowList :rows="rows">
      <template #within="{ row }">
        <ul v-if="row.its.items?.length > 0" class="items">
          <li v-for="(item, at) in row.its.items" :key="at"><bdi>{{ item.what }}</bdi>{{ item.level ? ` (${levelOf(item.level)})` : '' }}<span v-if="item.answer ?? item.because" class="items__more"><bdi>{{ item.answer ?? item.because }}</bdi></span></li>
        </ul>
      </template>
      <template v-if="one.may.prepare" #acts="{ row }">
        <UiButton v-if="row.its.state !== 'withheld'" size="sm" :aria-label="word(known(row.its) ? 'changeOf' : 'judgeOf', { what: row.name })" @click="emit('ask', 'say', row.its, row.name)">{{ word(known(row.its) ? 'change' : 'judge') }}</UiButton>
      </template>
    </RowList>
  </CenterRegion>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.items { display: grid; gap: var(--space-1); margin: var(--space-1) 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.items__more { display: block; font-size: var(--type-1); color: var(--text-muted); }
</style>
