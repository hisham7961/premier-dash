<script setup>
/*
 * One country or place: how much of its law is held here, subject by subject, what each rests on and
 * when it was last read, the rules in force on the chosen day, and who applies them.
 *
 * A subject with nothing on record is said to have nothing on record. It is not said to ask nothing.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import Authorities from '../../components/legal/law/Authorities.vue';
import DraftsFromTexts from '../../components/legal/law/DraftsFromTexts.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import FormsOfPlace from '../../components/legal/law/FormsOfPlace.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PlaceWalks from '../../components/legal/search/PlaceWalks.vue';
import PublishedRates from '../../components/legal/law/PublishedRates.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import RulesOfPlace from '../../components/legal/law/RulesOfPlace.vue';
import SourcesLookedFor from '../../components/legal/law/SourcesLookedFor.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import SubjectTable from '../../components/legal/law/SubjectTable.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import UntouchedSubjects from '../../components/legal/law/UntouchedSubjects.vue';
import { legalPlaces as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { counted, inOneLine, said } from '../../lib/legalDuty.js';
import { howSwitchedOff, inTree, placeBody, placeFields, SUPPORT_TONES, yearOpens } from '../../lib/legalLaw.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView, useRecordId } from '../../composables/useLegalScope.js';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const id = useRecordId('place');
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));

const { view } = useLegalView(['day']);
const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
const law = useCompanyResource((signal) => api.law(id.value, view.value, signal), () => JSON.stringify([id.value, view.value]));

const place = computed(() => record.data.value?.data ?? null);
const held = computed(() => law.data.value?.data ?? null);
const nameOf = (one) => inLocale(one, 'name', locale.value);
const title = computed(() => (place.value ? nameOf(place.value) : t('legal.trail.place')));
const above = computed(() => place.value?.lineage.slice(1) ?? []);

const begun = computed(() => held.value.topics.filter((subject) => subject.standing.code !== 'nothing' || subject.waiting || subject.test_only));
const untouched = computed(() => held.value.topics.filter((subject) => !begun.value.includes(subject)));
/** Rules whose percentage is a share of something nobody here can read. */
const unread = computed(() => held.value.topics.flatMap((subject) => subject.unread_shares.map((rule) => ({
    key: rule.version_id,
    name: asWritten(inLocale(rule, 'title', locale.value)),
    to: { name: 'legal.rule', params: { version: rule.version_id } },
    about: [said(subject.name, locale.value), t('legal.place.takenOn', { words: asWritten(rule.words) })],
}))));
const scope = computed(() => [
    t('legal.place.ofSubjects', { n: formatNumber(held.value.summary.of, { locale: locale.value }) }),
    held.value.summary.in_preparation > 0 && tn('legal.place.inPreparation', held.value.summary.in_preparation),
    held.value.summary.invented > 0 && tn('legal.place.invented', held.value.summary.invented),
].filter(Boolean));

const facts = computed(() => [
    { key: 'level', label: t('legal.place.level'), value: inOneLine([said(place.value.level_name, locale.value), ...above.value.map(nameOf)], locale.value) },
    { key: 'code', label: t('legal.place.code'), value: place.value.code },
    { key: 'currency', label: t('legal.place.currency'), value: place.value.currency_code },
    { key: 'zone', label: t('legal.place.timezone'), value: place.value.timezone },
    { key: 'year', label: t('legal.place.yearOpens'), value: yearOpens(place.value, locale.value) },
    // Whether anything filed there was ever accepted. What was invented for trying the software says so.
    ...(held.value?.published ? [
        { key: 'forms', label: t('legal.place.itsForms'), value: said(held.value.published.forms, locale.value), sentence: true },
        { key: 'taxonomies', label: t('legal.place.itsTaxonomies'), value: said(held.value.published.taxonomies, locale.value), sentence: true },
    ] : []),
    { key: 'notes', label: t('legal.place.notes'), value: place.value.notes },
]);

/** Why nothing new comes from it, while it or a place around it is switched off. */
const off = computed(() => howSwitchedOff(place.value?.switched_off, { t, locale: locale.value }));

/* ── Keeping it ────────────────────────────────────────────────────────────────────────── */

/** What a place can be and lie in is asked for when somebody opens a form that needs it. */
const list = useResource((signal) => api.tree(signal));
const doing = ref(null);
const isFree = computed(() => record.data.value?.meta.dependents.records_total + record.data.value?.meta.dependents.knowledge_total + place.value?.children.length === 0);

async function begin(act) {
    if (!list.data.value) await list.load();
    if (list.data.value) doing.value = act;
}

function changed() {
    record.load();
    law.load();
    useLegalPlaceStore().load();
}

const form = computed(() => {
    const places = inTree(list.data.value?.data ?? [], locale.value).filter((one) => String(one.id) !== String(id.value));

    return doing.value && {
        correct: () => ({
            title: t('legal.source.correctOf', { name: asWritten(title.value) }),
            action: t('app.save'),
            size: 'lg',
            fields: placeFields(list.data.value.meta.levels, places, { t, locale: locale.value }),
            held: {
                ...place.value,
                parent_id: place.value.parent_id ? String(place.value.parent_id) : '',
                fiscal_year_start_month: String(place.value.fiscal_year_start_month ?? ''),
            },
            send: (body) => api.correct(id.value, placeBody(body, places)),
        }),
        off: () => ({
            title: t('legal.place.off.of', { name: asWritten(title.value) }),
            action: t('legal.place.off.act'),
            danger: true,
            body: t('legal.place.off.body'),
            fields: [{ key: 'switched_off_because', type: 'long', label: t('legal.place.off.why'), required: true }],
            send: (body) => api.correct(id.value, { is_active: false, ...body }),
        }),
        on: () => ({
            title: t('legal.place.on.of', { name: asWritten(title.value) }),
            action: t('legal.place.on.act'),
            body: t('legal.place.on.body'),
            send: () => api.correct(id.value, { is_active: true }),
        }),
        remove: () => ({
            title: t('legal.place.removeOf', { name: asWritten(title.value) }),
            action: t('legal.place.remove'),
            danger: true,
            body: t('legal.place.removeBody'),
            send: () => api.remove(id.value),
        }),
    }[doing.value]();
});

function done(answer) {
    if (doing.value === 'remove') {
        useLegalPlaceStore().load();
        router.push({ name: 'legal.jurisdictions' });

        return;
    }

    if (doing.value === 'on') {
        const asked = answer?.meta?.entities_asked_again ?? 0;

        useUiStore().toast(asked > 0 ? tn('legal.place.on.asked', asked) : t('legal.place.on.nobody'), 'success');
    }

    changed();
}
</script>

<template>
  <LegalPage :title="title" :follows="['day']">
    <template v-if="mayKeep && place" #actions>
      <UiButton variant="ghost" @click="begin('correct')">{{ t('legal.source.correct') }}</UiButton>
      <UiButton v-if="place.is_active" variant="ghost" @click="begin('off')">{{ t('legal.place.off.act') }}</UiButton>
      <UiButton v-else variant="secondary" @click="begin('on')">{{ t('legal.place.on.act') }}</UiButton>
      <UiButton v-if="isFree" variant="ghost" @click="begin('remove')">{{ t('legal.place.remove') }}</UiButton>
    </template>

    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.place.notHere')" :body="t('legal.place.notHereBody')" :retryable="false" />
    <template v-else>
      <AlertBanner v-if="off.length > 0" class="off" :title="t('legal.place.off.is')">
        <p v-for="line in off" :key="line" class="off__line">{{ isolateFigures(line) }}</p>
      </AlertBanner>
      <ResourceState :resource="law" :rows="8">
        <LeadFigure :label="t('legal.place.withRules')" :metric="counted(held.summary.in_force)" kind="count">
          <ul class="lines"><li v-for="line in scope" :key="line">{{ isolateFigures(line) }}</li></ul>
          <template #answer>
            <p class="support"><StatusChip :tone="SUPPORT_TONES[held.support.code] ?? 'neutral'" :label="said(held.support, locale)" /></p>
            <p class="means">{{ said(held.support.means, locale) }}</p>
          </template>
        </LeadFigure>

        <PageSection :title="t('legal.place.bySubject')" :framed="begun.length > 0">
          <SubjectTable v-if="begun.length > 0" :subjects="begun" />
          <NothingYet v-else :text="t('legal.place.nothingBegun')" />
        </PageSection>

        <PageSection v-if="unread.length > 0" :title="t('legal.place.unreadShares')" :subtitle="t('legal.place.unreadSharesNote')">
          <RowList :rows="unread" />
        </PageSection>

        <PageSection v-if="untouched.length > 0" :title="t('legal.place.untouched')" :subtitle="t('legal.place.untouchedNote')">
          <UntouchedSubjects v-if="place" :place="place" :subjects="untouched" :may-begin="mayKeep" />
        </PageSection>
      </ResourceState>

      <RulesOfPlace :place-id="id" :on="view.as_of ?? null" :above="above" />
      <!-- None of them is among what an engagement opens. -->
      <template v-if="!auth.isFromOutside">
        <FormsOfPlace :place-id="id" :on="view.as_of ?? null" />
        <DraftsFromTexts v-if="place" :place="place" :may-keep="mayKeep" @changed="law.load()" />
        <PlaceWalks v-if="place" :place="place" />
        <SourcesLookedFor v-if="place" :place="place" :kinds="record.data.value.meta.authority_kinds" :may-keep="mayKeep" @changed="record.load()" />
      </template>

      <ResourceState :resource="record" :rows="4">
        <PageSection v-if="place.children.length > 0" :title="t('legal.place.partsOfIt')">
          <p class="parts"><OpenableName v-for="part in place.children" :key="part.id" :to="{ name: 'legal.jurisdiction', params: { place: part.id } }"><bdi>{{ nameOf(part) }}</bdi></OpenableName></p>
        </PageSection>
        <Authorities :place="place" :kinds="record.data.value.meta.authority_kinds" :may-keep="mayKeep" @changed="record.load()" />
        <PublishedRates :place-id="id" :may-keep="mayKeep" :may-decide="auth.can('legal.approve_rules')" />
        <PageSection :title="t('legal.place.about')"><div class="boxed"><FactList :facts="facts" /></div></PageSection>
        <p class="onward">
          <OpenableLink :to="{ name: 'legal.sources', query: { jurisdiction_id: id } }">{{ t('legal.place.toSources') }}</OpenableLink>
          <OpenableLink :to="{ name: 'legal.calendar', query: { jurisdiction_id: id } }">{{ t('legal.place.toCalendar') }}</OpenableLink>
        </p>
      </ResourceState>

      <ExplainNotes :title="t('legal.place.howItWorks')" :notes="[t('legal.place.howWord'), t('legal.place.howInForce'), t('legal.place.howRead')]" />
    </template>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="done" />
  </LegalPage>
</template>

<style scoped>
.off { margin-block-end: var(--space-4); }
.off__line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.lines { margin: 0; padding: 0; list-style: none; }
.support { margin: var(--space-2) 0 0; }
.means { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.boxed { padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.parts, .onward { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-read); }
.parts a, .onward a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
