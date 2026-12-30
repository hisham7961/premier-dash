<script setup>
/*
 * One possible partner: what it is taken for and why, how far it would do, and ten points somebody settles
 * one by one. What only a paper can prove is open until there is one, and is open again once it has run out.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BroughtPapers from '../../../components/strategy/know/BroughtPapers.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ConfidenceNote from '../../../components/strategy/ConfidenceNote.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScoreCard from '../../../components/strategy/ScoreCard.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, STATE_TONES, webAddress } from '../../../lib/strategy/markets.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { shortAddress } from '../../../lib/strategy/know.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const id = computed((before) => route.params.party ?? before);
const partner = useStrategyResource((ask) => ask(`/partners/${id.value}`), { also: () => id.value });
const dialog = useDialog(() => partner.load());

const word = (key, values) => t(`strategy.markets.partner.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const one = computed(() => partner.data.value?.data ?? null);
const name = computed(() => (one.value ? inLocale(one.value, 'name', locale.value) : null));
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));
const areReady = computed(() => choices.resource.data.value !== null);
const roles = computed(() => one.value.roles.filter(({ value }) => value !== 'competitor'));
const written = (list) => (list.length > 0 ? formatList(list.map(asWritten), locale.value) : null);

const facts = computed(() => [
    { key: 'other', label: word('otherName'), lang: locale.value === 'ar' ? 'en' : 'ar', value: locale.value === 'ar' ? (one.value.name_ar ? one.value.name : null) : one.value.name_ar },
    { key: 'places', label: t('strategy.markets.form.worksIn'), value: one.value.markets.length > 0 ? formatList(one.value.markets.map((place) => inLocale(place, 'name', locale.value)), locale.value) : t('strategy.parts.notKnown'), sentence: true },
    { key: 'handles', label: t('strategy.markets.form.handles'), value: written(one.value.handles) ?? t('strategy.parts.notKnown'), sentence: true },
    { key: 'channels', label: t('strategy.markets.form.channels'), value: written(one.value.channels), sentence: true },
    { key: 'capacity', label: t('strategy.markets.form.capacity'), value: one.value.capacity },
    { key: 'note', label: t('strategy.markets.form.note'), value: one.value.note },
    ...(one.value.also_said ?? []).filter((other) => other.note || other.contact || other.capacity).map((other, at) => ({
        key: `alsoSaid${at}`, label: word('alsoWritten'), value: other.note ?? other.contact?.value ?? other.capacity,
        note: word('answeredBy', { name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value) }),
    })),
    { key: 'decided', label: t('strategy.markets.gap.decided'), value: one.value.decided_by ? formatFacts([asWritten(one.value.decided_by), formatDateTime(one.value.decided_at, locale.value)], locale.value) : null, note: one.value.decided_because, sentence: true },
]);
/** A yes whose paper has run out is no longer one, and is not shown as one. */
const checks = computed(() => one.value.checks.map((check) => ({
    key: check.point, check, name: labelOf(check, locale.value), quote: check.note,
    state: check.has_run_out ? word('ranOut') : labelOf(check.answer, locale.value), tone: check.has_run_out ? 'warning' : STATE_TONES[check.answer.value],
    about: [
        check.needs_a_paper && check.answer.value !== 'yes' ? word('takesPaper') : null,
        check.paper ? word('restsOn', { what: asWritten(sentenceOf(check.paper.said, locale.value) ?? word('aPaper')) }) : null,
        check.valid_until ? word(check.has_run_out ? 'wasValid' : 'isValid', { day: formatDate(check.valid_until, locale.value) }) : null,
        check.answered_by ? word('answeredBy', { name: asWritten(check.answered_by), day: formatDate(check.answered_at, locale.value) }) : null,
        // What was answered of one who turned out to be the same.
        ...(check.also_said ?? []).map((other) => word('alsoSaid', { what: labelOf(other.answer, locale.value), name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value), why: other.note ? asWritten(other.note) : '' }).trim()),
    ],
})));
const settled = computed(() => one.value.checks.filter((check) => check.answer.value !== 'unknown' && !check.has_run_out).length);

const acts = computed(() => (!mayJudge.value ? [] : [
    ...(one.value.state.value !== 'confirmed' ? [{ key: 'confirm', label: word('confirm'), title: word('confirmTitle', { name: name.value }), body: word('confirmBody'), main: true, said: word('isConfirmed') }] : []),
    ...(one.value.state.value !== 'rejected' ? [{ key: 'reject', label: word('reject'), title: word('rejectTitle', { name: name.value }), reason: true, said: word('isRejected') }] : []),
    ...(one.value.state.value !== 'excluded' ? [{ key: 'exclude', label: word('exclude'), title: word('excludeTitle', { name: name.value }), body: word('excludeBody'), reason: true, danger: true, said: word('isExcluded') }] : []),
]));
const act = (key, { reason }) => center.post(`/partners/${id.value}/decision`, { decision: key, ...(reason ? { because: reason } : {}) });
const describe = () => dialog.ask(forms.describePartner(one.value, (body) => center.patch(`/partners/${id.value}`, body)));
const settle = (check) => dialog.ask(forms.answerCheck(check, (body) => center.put(`/partners/${id.value}/checks/${check.point}`, body)));
</script>

<template>
  <RecordState page :resource="partner" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="name" :subtitle="formatList(roles.map((role) => labelOf(role, locale)), locale)">
      <template v-if="mayJudge" #actions><UiButton :disabled="!areReady" @click="describe">{{ word('describe') }}</UiButton></template>
      <section class="stands">
        <StatusChip :tone="STATE_TONES[one.state.value]" :label="labelOf(one.state, locale)" />
        <StatusChip v-if="one.is_a_competitor_too" tone="warning" :label="t('strategy.markets.partners.competitorToo')" />
        <ConfidenceNote v-if="one.confidence" :confidence="one.confidence" />
        <DecisionBar :acts="acts" :act="act" @done="partner.load()" />
      </section>

      <div class="beside">
        <CenterRegion :title="word('fit')" :subtitle="word('fitNote')"><ScoreCard v-if="one.fit" :title="name" :score="one.fit" :name-of="(key) => word(`parts.${key}`)" /></CenterRegion>
        <CenterRegion :title="word('found')">
          <SaidLines v-for="role in roles" :key="role.value" :title="labelOf(role, locale)" :said="role.why" />
          <SaidLines class="risks" :said="one.risks" :title="t('strategy.markets.form.risks')" tone="danger" />
          <p v-if="one.risks.length === 0" class="note">{{ word('noRisks') }}</p>
        </CenterRegion>
      </div>

      <CenterRegion :title="word('checks')" :subtitle="isolateFigures(word('checksNote', { n: count(settled), of: count(one.checks.length) }))">
        <RowList :rows="checks"><template v-if="mayJudge" #acts="{ row }"><UiButton size="sm" variant="ghost" :disabled="!areReady" :aria-label="`${word('settle')}: ${row.name}`" @click="settle(row.check)">{{ word('settle') }}</UiButton></template></RowList>
      </CenterRegion>
      <BroughtPapers v-if="mayJudge" :note="word('papers')" :opens="false" />

      <CenterRegion :title="word('contact')" :subtitle="word('contactNote')">
        <dl v-if="one.contact || one.address" class="contact">
          <div v-if="one.address"><dt>{{ t('strategy.markets.form.site') }}</dt><dd><a v-if="webAddress(one.address)" :href="one.address" target="_blank" rel="noopener noreferrer nofollow"><bdi>{{ shortAddress(one.address) }}</bdi></a><bdi v-else>{{ one.address }}</bdi></dd></div>
          <div v-if="one.contact"><dt>{{ labelOf(one.contact.kind, locale) }}</dt><dd><bdi>{{ webAddress(one.contact.value) ? shortAddress(one.contact.value) : one.contact.value }}</bdi><small>{{ isolateFigures(word('contactSeen', { page: asWritten(shortAddress(one.contact.page)), day: formatDate(one.contact.seen_on, locale) })) }}</small></dd></div>
        </dl>
        <p v-else class="note">{{ word('noContact') }}</p>
      </CenterRegion>
      <CenterRegion :title="word('about')"><FactList :facts="facts" /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.risks { margin-block-start: var(--space-3); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.contact { display: grid; gap: var(--space-3); margin: 0; }
.contact div { display: grid; gap: var(--space-1); }
.contact dt { font-size: var(--type-1); color: var(--text-3); }
.contact dd { display: grid; justify-items: start; gap: var(--space-1); margin: 0; font-size: var(--type-2); overflow-wrap: anywhere; }
.contact small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.contact a { color: var(--text); text-decoration-line: underline; }
@media (min-width: 960px) { .beside { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
