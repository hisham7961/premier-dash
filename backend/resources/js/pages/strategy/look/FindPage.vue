<script setup>
/*
 * One thing that was found. How well it fits leads, part by part with what is missing for saying more, and the answer a person gives stands beside
 * it. Then what speaks for it and against it, who it may be the same as, what its pages say with both sides where they disagree, and what all
 * of that rests on.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import EvidenceList from '../../../components/strategy/EvidenceList.vue';
import FoundClaims from '../../../components/strategy/look/FoundClaims.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import ScoreRose from '../../../components/strategy/ScoreRose.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WatchedRows from '../../../components/strategy/look/WatchedRows.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pointsOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { said } from '../../../lib/legalDuty.js';
import { saysSomething, webAddress } from '../../../lib/strategy/look.js';
import { strategy } from '../../../api/strategy.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute } from 'vue-router';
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
    title: word('sameTitle', { name: name.value }), about: other.name, body: word('sameWith', { name: other.name }), action: word('join'), said: word('isSame'),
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
/** Nothing was worked out yet, or too little is known for it: said where the points would stand. */
const noFit = computed(() => (score.value.value === null && !score.value.why_none ? t('strategy.look.finds.noFit') : null));
/** The day the fit was worked out: what was seen since is not in it. */
const workedOn = computed(() => (one.value.score?.worked_on ? `${t('strategy.parts.fresh.asOf', { day: day(one.value.score.worked_on) })}.` : null));
/** Where it stood before, once there are two that can be compared. */
const before = computed(() => {
    const points = one.value.trend?.points ?? [];
    const last = points.at(-2);

    return points.length > 1 && last.value !== null ? word('before', { value: pointsOf(last.value, locale.value), day: day(last.on) }) : null;
});
const facts = computed(() => [
    { key: 'closeness', label: t('strategy.look.finds.closeness'), value: said(one.value.closeness, locale.value) },
    { key: 'places', label: word('places'), value: one.value.places.length > 0 ? formatList(one.value.places.map((code) => countryName(code, locale.value)), locale.value) : word('placesUnknown') },
    { key: 'found', label: word('foundOn'), value: day(one.value.found_on) },
    { key: 'seen', label: word('seenOn'), value: one.value.seen_on === one.value.found_on ? null : day(one.value.seen_on) },
    { key: 'group', label: word('ofTheGroup'), value: one.value.is_company_of_the_group ? inLocale(one.value.is_company_of_the_group, 'name', locale.value) : null },
].filter(({ value }) => value));
const isWaiting = computed(() => one.value.decision.code === 'suggested');
const claims = computed(() => one.value.claims.filter(saysSomething));
const hasSides = computed(() => one.value.why.length + one.value.against.length > 0);
const same = computed(() => one.value.may_be_the_same.map((other) => ({ key: other.party_id, other, name: other.name, about: sentencesOf(other.why, locale.value) })));
</script>

<template>
  <RecordState page :resource="find" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[190, 176]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="name" :subtitle="said(one.kind, locale)">
      <Gripping form="step" :rows="[190, 176]" :wide="hasSides ? 7 : 8">
        <template #lead="{ grips }">
          <ScoreRose :title="word('fit')" :period="said(one.strength, locale)" :score="score" :none="t('strategy.look.finds.noFit')" :name-of="nameOfPart" :confidence="one.confidence" :notes="[noFit, word('fitSubtitle'), workedOn, before].filter(Boolean)" :grips="grips"><p v-if="one.strength.code === 'weak'" class="note">{{ t('strategy.look.finds.weak') }}</p><p v-if="one.is_exploratory" class="note">{{ t('strategy.look.exploratory') }}</p></ScoreRose>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="isWaiting && mayDecide ? 'signal' : null" :title="word('answer')" :wide="12" :grips="grips">
            <div class="decided">
              <p class="answer__state">{{ said(one.decision, locale) }}</p>
              <p v-if="one.decided_by">{{ isolateFigures(word('decidedBy', { name: one.decided_by.name, day: day(one.decided_at) })) }}</p>
              <p v-if="one.decided_because"><bdi dir="auto"><q>{{ one.decided_because }}</q></bdi></p>
              <DecisionBar :acts="acts" :act="act" @done="find.load()" />
            </div>
          </Tile>
        </template>
        <!-- What speaks for it and against it stand under the answer they are weighed for; what is known of it besides is then one quiet row. -->
        <template v-if="hasSides">
          <Tile v-if="one.why.length > 0" :title="t('strategy.parts.evidence.roles.supports')" hue="teal" :wide="12"><ul class="says"><li v-for="line in sentencesOf(one.why, locale)" :key="line">{{ isolateFigures(line) }}</li></ul></Tile>
          <Tile v-if="one.against.length > 0" :title="t('strategy.parts.evidence.roles.contradicts')" :wide="12"><ul class="says says--no"><li v-for="line in sentencesOf(one.against, locale)" :key="line">{{ isolateFigures(line) }}</li></ul></Tile>
        </template>
        <Tile v-else :title="word('about')" hue="sky" :wide="12">
          <dl class="about"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ isolateFigures(fact.value) }}</dd></div></dl>
          <template #foot><p class="ways"><a v-if="webAddress(one.address)" :href="one.address" target="_blank" rel="noopener noreferrer" :aria-label="t('strategy.parts.evidence.goOf', { what: one.host })"><bdi>{{ one.host }}</bdi></a><OpenableLink v-if="one.last_run_id !== null" :to="`/strategy/research/runs/${one.last_run_id}`">{{ word('runOf') }}</OpenableLink></p></template>
        </Tile>
      </Gripping>
      <section v-if="hasSides" class="besides" :aria-label="word('about')">
        <h2>{{ word('about') }}</h2>
        <dl class="about"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ isolateFigures(fact.value) }}</dd></div></dl>
        <p class="ways"><a v-if="webAddress(one.address)" :href="one.address" target="_blank" rel="noopener noreferrer" :aria-label="t('strategy.parts.evidence.goOf', { what: one.host })"><bdi>{{ one.host }}</bdi></a><OpenableLink v-if="one.last_run_id !== null" :to="`/strategy/research/runs/${one.last_run_id}`">{{ word('runOf') }}</OpenableLink></p>
      </section>

      <CenterRegion v-if="same.length > 0" :title="word('mayBeSame')" :subtitle="word('mayBeSameSubtitle')">
        <RowList :rows="same"><template v-if="mayDecide" #acts="{ row }"><UiButton size="sm" @click="joins(row.other)">{{ word('thisOne') }}</UiButton></template></RowList>
      </CenterRegion>

      <CenterRegion v-if="claims.length > 0" :title="word('claims')" :subtitle="word('claimsSubtitle')"><FoundClaims :claims="claims" /></CenterRegion>
      <!-- That its pages said nothing is a line, and takes the room of no panel. -->
      <p v-else class="calm"><b>{{ word('claims') }}</b> <span>{{ word('noClaims') }}</span></p>

      <CenterRegion :title="word('evidence')" :subtitle="word('evidenceSubtitle')">
        <EvidenceList :evidence="one.evidence">
          <template v-if="mayDecide" #acts="{ one: row }"><UiButton v-if="row.kind === 'public_observation' && !row.stale" size="sm" variant="ghost" @click="corrects(row)">{{ word('correct') }}</UiButton></template>
        </EvidenceList>
      </CenterRegion>

      <CenterRegion v-if="one.followed.length > 0" :title="word('followed')"><WatchedRows :items="one.followed" lists /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.decided { display: grid; gap: var(--space-2); align-content: start; }
.decided p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.decided .answer__state { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.about { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.about div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); }
.about dd { margin: 0; font-weight: var(--weight-figure); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.ways a { color: inherit; overflow-wrap: anywhere; }
.besides { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-6); padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.besides h2 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.besides .about { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-6); }
.besides .about div { justify-content: flex-start; }
.calm { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.calm b { font-weight: var(--weight-name); color: var(--text); }
.says { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.says li { display: grid; grid-template-columns: 14px minmax(0, 1fr); gap: var(--space-3); }
.says li::before { content: ''; inline-size: 12px; block-size: 12px; margin-block-start: .4em; border-radius: var(--corner-pill); background: currentColor; }
.says--no li::before { background: none; box-shadow: inset 0 0 0 2.5px var(--amber-hue); }
</style>
