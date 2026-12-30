<script setup>
/* An offer of ours and an item of theirs: whether they are the same, what speaks for and against it, and who looked at it. A person decides, and what they said is not taken back by the reckoning. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ matches: { type: Array, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.rivals.match.${key}`, values);

const rows = computed(() => props.matches.map((one) => ({
    key: one.id, one, name: word('pair', { ours: one.offer_name, theirs: one.item.name }), to: `/strategy/competitors/${one.item.party_id}?tab=items&item=${one.item.id}`,
    // The two often bear the same name, so each is said with whose it is.
    two: inOneLine([`${word('ourSide')}: ${one.offer_name}`, `${asWritten(one.item.party)}: ${one.item.name}`], locale.value),
    about: [
        sentencesOf(one.basis, locale.value).join(' '),
        one.against.length > 0 ? word('against', { why: sentencesOf(one.against, locale.value).join(' ') }) : null,
        one.decided_by ? word('decided', { name: asWritten(one.decided_by), day: formatDate(one.decided_at, locale.value) }) : null,
        // What was decided of one who turned out to be the same, where that was another answer or another person's.
        ...(one.also_said ?? []).map((other) => word('alsoSaid', { what: labelOf(other, locale.value), name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value), why: other.because ? asWritten(other.because) : '' }).trim()),
    ].filter(Boolean),
    verdict: [labelOf(one.verdict, locale.value), labelOf(one.state, locale.value), one.state.value === 'suggested' ? t('strategy.parts.confidence.says', { level: t(`strategy.parts.confidence.${one.confidence.level}`) }) : null].filter(Boolean).join('. '),
    quote: one.decided_because,
})));
const actsOn = (one) => (!auth.can('strategy.evaluate_sources') ? [] : [
    one.verdict.value === 'exact' && one.state.value === 'confirmed' && !one.look_again ? null : { key: 'exact', label: word('exact'), main: one.state.value === 'suggested' && one.verdict.value === 'exact' },
    one.verdict.value === 'substitute' && one.state.value === 'confirmed' && !one.look_again ? null : { key: 'substitute', label: word('substitute'), main: one.state.value === 'suggested' && one.verdict.value === 'substitute' },
    one.state.value === 'refused' ? null : { key: 'refused', label: word('refuse'), title: word('refuseTitle'), body: word('refuseNote'), reason: true, danger: true },
].filter(Boolean));
const act = (one) => (verdict, { reason }) => center.put('/rival-matches', { offer: one.offer_key, item: one.item.id, verdict, ...(reason ? { because: reason } : {}) });
</script>

<template>
  <ul class="matches">
    <li v-for="row in rows" :key="row.key" class="match" :class="{ 'is-waiting': row.one.state.value === 'suggested' || row.one.look_again }">
      <div class="match__two">
        <p class="match__side match__side--ours"><small>{{ word('ourSide') }}</small><b><bdi>{{ row.one.offer_name }}</bdi></b></p>
        <span class="match__sign" :class="{ 'is-same': row.one.verdict.value === 'exact', 'is-not': row.one.verdict.value === 'refused' }" aria-hidden="true">{{ { exact: '=', substitute: '≈' }[row.one.verdict.value] ?? '≠' }}</span>
        <p class="match__side"><small><bdi>{{ row.one.item.party }}</bdi></small><OpenableLink :to="row.to" :aria-label="row.name"><bdi>{{ row.one.item.name }}</bdi></OpenableLink></p>
      </div>
      <div class="match__says">
        <p class="match__verdict">{{ row.verdict }}</p>
        <p v-if="row.one.look_again" class="match__again">{{ sentenceOf(row.one.look_again, locale) }}</p>
        <p v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</p>
        <blockquote v-if="row.quote"><bdi dir="auto">{{ row.quote }}</bdi></blockquote>
      </div>
      <DecisionBar class="match__acts" :acts="actsOn(row.one)" :act="act(row.one)" :about="row.two" @done="emit('done')" />
    </li>
  </ul>
</template>

<style scoped>
.matches { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.match { display: grid; gap: var(--space-3) var(--space-5); align-items: center; padding: var(--space-3) var(--space-4); }
/* What nobody has looked at stands on ground of its own; what was decided is a line. */
.match.is-waiting { padding-block: var(--space-4); border-radius: var(--corner-inner); background: var(--up); }
.match:not(.is-waiting) + .match:not(.is-waiting) { border-block-start: 1px solid var(--line); }
.match__two { display: grid; grid-template-columns: minmax(0, 1fr) 40px minmax(0, 1fr); align-items: center; gap: var(--space-3); }
.match__side { display: grid; gap: 0; margin: 0; line-height: var(--leading-head); }
.match__side b, .match__side a { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; overflow-wrap: anywhere; }
.match__side a:hover { text-decoration: underline; }
.match__side small { font-size: var(--type-1); color: var(--text-3); }
.match__sign { display: grid; place-items: center; inline-size: 40px; block-size: 40px; border-radius: 50%; background: var(--amber-hue); color: var(--amber-on); font-size: var(--type-3); font-weight: var(--weight-lead); }
.match__sign.is-same { background: var(--teal-hue); color: var(--teal-on); }
.match__sign.is-not { background: var(--rest-lit); color: var(--text); }
.match__says { display: grid; gap: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.match__says p { margin: 0; }
.match__says .match__verdict { color: var(--text); font-weight: var(--weight-word); }
.match__says .match__again { color: var(--warning); }
.match__says blockquote { margin: var(--space-1) 0 0; color: var(--text-2); }
.match__says blockquote bdi::before { content: open-quote; } .match__says blockquote bdi::after { content: close-quote; }
.match__says blockquote bdi:dir(ltr) { quotes: '“' '”'; } .match__says blockquote bdi:dir(rtl) { quotes: '«' '»'; }
@media (min-width: 1000px) { .match { grid-template-columns: minmax(0, 6fr) minmax(0, 4fr) 16.5rem; } .match__acts { justify-self: end; } }
</style>
