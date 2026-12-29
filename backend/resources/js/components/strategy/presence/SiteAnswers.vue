<script setup>
/* How a site answers: the share of our visits that were answered and each visit on its day. Nothing is claimed of the hours between them. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import VisitDays from './VisitDays.vue';
import { dayOf, percentOf } from '../../../lib/strategy/presence.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

/** `GET /presence/sites/{place}`. */
const props = defineProps({ site: { type: Object, required: true }, grips: { type: Object, default: null } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.site.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const at = (value) => (value ? formatDateTime(value, locale.value) : null);
const answers = computed(() => props.site.availability);
const standing = computed(() => [
    { key: 'unknown', label: word('unknown'), value: answers.value.not_known > 0 ? count(answers.value.not_known) : null },
    { key: 'shut', label: word('shutOut'), value: answers.value.shut_out > 0 ? count(answers.value.shut_out) : null },
    { key: 'last', label: word('lastVisit'), value: at(props.site.tried_at), sentence: true },
    { key: 'certificate', label: word('certificate'), value: dayOf(props.site.certificate_until, locale.value) ?? t('strategy.presence.notKnown'), sentence: true },
    { key: 'walked', label: word('walked'), value: props.site.walked_at ? at(props.site.walked_at) : word('noPages'), sentence: true, note: props.site.walked_at ? tn(`strategy.presence.home.${props.site.is_walk_whole ? 'whole' : 'partly'}`, props.site.pages_read) : null },
]);
const failures = computed(() => (answers.value.last_failures ?? []).map((one) => ({ key: one.at, on: at(one.at), why: sentenceOf(one.reason, locale.value) })));
const saysOf = (day) => inOneLine([`${dayOf(day.on, locale.value)}: ${word('dayWas', { answered: count(day.answered), visits: count(day.visits) })}`, day.not_known > 0 ? `${word('unknown')}: ${count(day.not_known)}` : null], locale.value);
</script>

<template>
  <Tile rank="lead" :title="word('answers')" :wide="12" :grips="grips">
    <div class="answers">
      <p v-if="answers.percent !== null" class="answers__share"><b class="num">{{ percentOf(answers.percent, locale) }}</b><span>{{ word('answered') }}</span></p>
      <VisitDays v-if="answers.days?.length > 0" :days="answers.days" :label="word('days')" :height="210" />
      <SaidLines :said="answers.said" />
      <FactList :facts="standing" />
    </div>
    <template v-if="failures.length > 0 || answers.days?.length > 0" #foot>
      <ul v-if="failures.length > 0" class="answers__failed" :aria-label="word('failures')"><li v-for="one in failures" :key="one.key"><b>{{ isolateFigures(one.on) }}</b> {{ isolateFigures(one.why) }}</li></ul>
      <FoldedPart v-if="answers.days?.length > 0" :label="word('days')"><ul class="answers__days"><li v-for="day in [...answers.days].reverse()" :key="day.on">{{ isolateFigures(saysOf(day)) }}</li></ul></FoldedPart>
    </template>
  </Tile>
</template>

<style scoped>
.answers { display: grid; gap: var(--space-4); min-width: 0; }
.answers__share { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.answers__share b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.answers__failed, .answers__days { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.answers__failed b { font-weight: var(--weight-name); color: var(--coral-ink); }
</style>
