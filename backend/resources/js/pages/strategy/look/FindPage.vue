<script setup>
/*
 * One thing that was found: how well it fits and what is missing for saying more, what its pages say with
 * both sides where they disagree, what that rests on, and the answer a person gives.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import EvidenceList from '../../../components/strategy/EvidenceList.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoundClaims from '../../../components/strategy/look/FoundClaims.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScoreCard from '../../../components/strategy/ScoreCard.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import WatchedRows from '../../../components/strategy/look/WatchedRows.vue';
import { countryName } from '../../../lib/countries.js';
import { DECISION_TONES, saysSomething, STRENGTH_TONES, webAddress } from '../../../lib/strategy/look.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { pointsOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { said } from '../../../lib/legalDuty.js';
import { strategy } from '../../../api/strategy.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { scope } = useStrategyView();
const route = useRoute();
const id = computed((before) => route.params.find ?? before);
const find = useStrategyResource((ask) => ask(`/finds/${id.value}`), { also: () => id.value });
const one = computed(() => find.data.value?.data ?? null);
const dialog = useDialog(() => find.load());

const word = (key, values) => t(`strategy.look.find.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const name = computed(() => inLocale(one.value, 'name', locale.value));
const mayDecide = computed(() => auth.can('strategy.evaluate_sources'));
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));

/** Anybody else in the book: found by name among what was found. */
const others = async (words) => (await strategy.get(scope.value, '/finds', { search: words, per_page: 20 })).data
    .filter((other) => other.party_id !== null && other.party_id !== one.value.party_id)
    .map((other) => ({ value: other.party_id, label: inLocale(other, 'name', locale.value), note: other.host }));

const acts = computed(() => {
    const now = one.value.decision.code;

    return [
        ...(mayDecide.value && now !== 'confirmed' ? [{ key: 'confirm', label: word('confirm'), main: true, said: word('confirmed') }] : []),
        ...(mayWatch.value && one.value.address && one.value.followed.length === 0 ? [{ key: 'watch', label: word('follow'), said: word('isFollowed') }] : []),
        ...(mayDecide.value && one.value.party_id !== null ? [{
            key: 'same-as', label: word('same'), title: word('sameTitle', { name: name.value }), body: word('sameNote'), reason: true, said: word('isSame'),
            fields: [{ key: 'party_id', type: 'pick', label: word('sameWho'), hint: word('sameHint'), required: true, search: others, wide: true }],
        }] : []),
        ...(mayDecide.value && now !== 'excluded' ? [{ key: 'exclude', label: word('exclude'), title: word('excludeTitle', { name: name.value }), body: word('excludeNote'), reason: true, danger: true, said: word('excluded') }] : []),
        ...(mayDecide.value && now !== 'rejected' ? [{ key: 'reject', label: word('reject'), title: word('rejectTitle', { name: name.value }), body: word('rejectNote'), reason: true, danger: true, said: word('rejected') }] : []),
    ];
});
const act = (key, { reason, ...body }) => center.post(`/finds/${id.value}/${key}`, { ...body, ...(reason ? { because: reason } : {}) });

/** It is one of these: the row was read already, so only the reason is asked for. */
const joins = (other) => dialog.ask({
    title: word('sameTitle', { name: name.value }), body: word('sameWith', { name: other.name }), action: word('join'), said: word('isSame'),
    fields: [{ key: 'because', type: 'long', label: t('strategy.parts.decision.reason'), required: true }],
    send: (body) => center.post(`/finds/${id.value}/same-as`, { ...body, party_id: other.party_id }),
});
const corrects = (evidence) => dialog.ask({
    title: word('correctTitle'), body: word('correctNote'), action: word('correct'), said: word('corrected'),
    fields: [
        { key: 'right', type: 'text', label: word('right'), hint: word('rightHint'), wide: true },
        { key: 'because', type: 'long', label: t('strategy.parts.decision.reason'), required: true },
    ],
    send: (body) => center.post(`/finds/${id.value}/corrections`, { ...body, evidence_id: evidence.id }),
});

const score = computed(() => one.value.score ?? { value: one.value.relevance, coverage: one.value.coverage, parts: [], blockers: [] });
const nameOfPart = (key) => sentenceOf(score.value.parts.find((part) => part.key === key)?.title, locale.value) ?? key;
/** Where it stood before, once there are two that can be compared. */
const before = computed(() => {
    const points = one.value.trend?.points ?? [];
    const last = points.at(-2);

    return points.length > 1 && last.value !== null ? word('before', { value: pointsOf(last.value, locale.value), day: day(last.on) }) : null;
});
const facts = computed(() => [
    { key: 'kind', label: t('strategy.look.kind'), value: said(one.value.kind, locale.value), sentence: true },
    { key: 'closeness', label: t('strategy.look.finds.closeness'), value: said(one.value.closeness, locale.value), sentence: true },
    { key: 'places', label: word('places'), value: one.value.places.length > 0 ? formatList(one.value.places.map((code) => countryName(code, locale.value)), locale.value) : word('placesUnknown'), sentence: true },
    { key: 'found', label: word('foundOn'), value: day(one.value.found_on), sentence: true },
    { key: 'seen', label: word('seenOn'), value: day(one.value.seen_on), sentence: true },
    { key: 'run', label: word('run'), value: one.value.last_run_id === null ? null : word('runOf'), to: `/strategy/research/runs/${one.value.last_run_id}` },
    { key: 'group', label: word('ofTheGroup'), value: one.value.is_company_of_the_group ? inLocale(one.value.is_company_of_the_group, 'name', locale.value) : null },
]);
const claims = computed(() => one.value.claims.filter(saysSomething));
const same = computed(() => one.value.may_be_the_same.map((other) => ({ key: other.party_id, other, name: other.name, about: sentencesOf(other.why, locale.value) })));
</script>

<template>
  <RecordState page :resource="find" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="name" :subtitle="said(one.kind, locale)">
      <section class="stands">
        <StatusChip :tone="STRENGTH_TONES[one.strength.code]" :label="said(one.strength, locale)" />
        <StatusChip :tone="DECISION_TONES[one.decision.code]" :label="said(one.decision, locale)" />
        <a v-if="webAddress(one.address)" class="way" :href="one.address" target="_blank" rel="noopener noreferrer" :aria-label="t('strategy.parts.evidence.goOf', { what: one.host })"><bdi>{{ one.host }}</bdi></a>
        <p v-if="one.decided_by">{{ word('decidedBy', { name: one.decided_by.name, day: day(one.decided_at) }) }}</p>
        <p v-if="one.decided_because"><bdi>{{ one.decided_because }}</bdi></p>
      </section>
      <p v-if="one.strength.code === 'weak'" class="note">{{ t('strategy.look.finds.weak') }}</p>
      <p v-if="one.is_exploratory" class="note">{{ t('strategy.look.exploratory') }}</p>
      <DecisionBar :acts="acts" :act="act" @done="find.load()" />

      <CenterRegion :title="word('fit')" :subtitle="word('fitSubtitle')">
        <ScoreCard :title="word('fitIs')" :score="score" :name-of="nameOfPart" :confidence="one.confidence" :as-of="one.score?.worked_on ?? null"><p v-if="before" class="note">{{ before }}</p></ScoreCard>
        <div class="sides">
          <SaidLines v-if="one.why.length > 0" :said="one.why" :title="t('strategy.parts.evidence.roles.supports')" />
          <SaidLines v-if="one.against.length > 0" :said="one.against" :title="t('strategy.parts.evidence.roles.contradicts')" />
        </div>
      </CenterRegion>

      <CenterRegion v-if="same.length > 0" :title="word('mayBeSame')" :subtitle="word('mayBeSameSubtitle')">
        <RowList :rows="same"><template v-if="mayDecide" #acts="{ row }"><UiButton size="sm" @click="joins(row.other)">{{ word('thisOne') }}</UiButton></template></RowList>
      </CenterRegion>

      <CenterRegion framed :title="word('claims')" :subtitle="word('claimsSubtitle')" :is-empty="() => claims.length === 0" :empty="word('noClaims')"><div class="inside"><FoundClaims :claims="claims" /></div></CenterRegion>

      <CenterRegion framed :title="word('evidence')" :subtitle="word('evidenceSubtitle')">
        <EvidenceList class="inside" :evidence="one.evidence">
          <template v-if="mayDecide" #acts="{ one: row }"><UiButton v-if="row.kind === 'public_observation' && !row.stale" size="sm" variant="ghost" @click="corrects(row)">{{ word('correct') }}</UiButton></template>
        </EvidenceList>
      </CenterRegion>

      <CenterRegion v-if="one.followed.length > 0" :title="word('followed')"><WatchedRows :items="one.followed" lists /></CenterRegion>
      <CenterRegion :title="word('about')"><FactList :facts="facts" /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.inside { padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .inside { padding: 0; } }
.sides { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); gap: var(--space-3) var(--space-5); margin-block-start: var(--space-4); }
</style>
