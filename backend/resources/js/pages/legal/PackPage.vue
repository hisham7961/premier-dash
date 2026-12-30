<script setup>
/*
 * One subject of one place's law: its versions, and one of them open beneath the drawing of them with the way
 * it still has to go, its rules, what it changes and what came of trying it out.
 *
 * Trying a version out changes nothing. Neither does approving it: it is published by a person
 * afterwards, and only then can it apply to anybody.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NextStep from '../../components/legal/law/NextStep.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import FormsTable from '../../components/legal/law/FormsTable.vue';
import PackChanges from '../../components/legal/law/PackChanges.vue';
import PackEffect from '../../components/legal/law/PackEffect.vue';
import PackInForce from '../../components/legal/law/PackInForce.vue';
import PackRules from '../../components/legal/law/PackRules.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RulePairs from '../../components/legal/law/RulePairs.vue';
import StateBlock from '../../components/StateBlock.vue';
import Stations from '../../components/marks/Stations.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import TriedOut from '../../components/legal/law/TriedOut.vue';
import UiButton from '../../components/UiButton.vue';
import VersionsAlong from '../../components/legal/law/VersionsAlong.vue';
import { legalPacks as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { markForm, stepsOf, versionFields, versionLine } from '../../lib/legalLaw.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useDownload } from '../../composables/useDownload.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const id = useRecordId('pack');
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));
const mayDecide = computed(() => auth.can('legal.approve_rules'));
const words = computed(() => ({ t, locale: locale.value }));

const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
const pack = computed(() => record.data.value?.data ?? null);
const nameOf = (one) => inLocale(one, 'title', locale.value) ?? inLocale(one, 'name', locale.value);
const title = computed(() => (pack.value ? nameOf(pack.value) : t('legal.trail.pack')));
const place = computed(() => pack.value?.jurisdiction);

/* ── The version that is open ──────────────────────────────────────────────────────────── */

const live = computed(() => pack.value?.versions.find(({ is_active: on }) => on) ?? null);
/** The one the address names. Otherwise the one being prepared, and without one the one in force. */
const shown = computed(() => {
    const versions = pack.value?.versions ?? [];

    return versions.find(({ id: one }) => String(one) === route.query.version) ?? versions.find(({ path }) => path?.next) ?? live.value ?? versions[0] ?? null;
});
const addressOf = (version) => ({ name: 'legal.pack', params: { pack: id.value }, query: { version: version.id } });

const next = computed(() => (auth.isFromOutside ? null : shown.value?.path?.next ?? null));
const isEmpty = computed(() => pack.value.versions.length === 0);
const mayChange = computed(() => mayKeep.value && Boolean(detail.value?.version.may_still_change));

const against = ref('');
/** How a version is made is the business's own work. An adviser reads the rules that apply. */
const open = auth.isFromOutside ? null : useCompanyResource(
    async (signal) => (shown.value ? api.version(id.value, shown.value.id, against.value ? { with: against.value } : {}, signal) : null),
    () => `${shown.value?.id ?? ''}|${against.value}`,
);
const detail = computed(() => open?.data.value?.data ?? null);
/** What it would change for the companies and the rules that may be one duty say a sentence and an act each: they share a row. */
const isPaired = computed(() => Boolean(next.value) && hasEffect.value && mayKeep.value && detail.value.rules.length > 1 && detail.value.forms_of_company.length === 0);
const hasEffect = computed(() => !pack.value.test_only && (detail.value?.rules.length ?? 0) > 0);
/** What it can be held against: any other version of the same pack. */
const others = computed(() => (pack.value?.versions ?? [])
    .filter(({ id: one }) => one !== shown.value?.id)
    .map((version) => ({ value: String(version.id), label: versionLine(version, words.value) })));
const compared = computed(() => against.value || String(detail.value?.compared_with?.id ?? ''));

function changed() {
    record.load();
    open?.load();
}

/* ── What can be done ──────────────────────────────────────────────────────────────────── */

const { busy, refusals, run } = useAct();
const { fetching, download } = useDownload();
const doing = ref(null);

/** What each step of the way asks for. One that has to be told something opens a form. */
const acts = computed(() => ({
    filled: { label: t('legal.law.writeRule'), to: { name: 'legal.rule.write', params: { pack: id.value }, query: { version: shown.value.id } } },
    dated: { label: t('legal.law.setDays') },
    tried_out: { label: t('legal.law.tryOut') },
    reviewed: { label: t('legal.law.markChecked') },
    asked: { label: t('legal.shared.askApproval') },
    approved: { label: t('legal.shared.openApprovals'), to: '/legal/approvals' },
    put_out: { label: t('legal.law.publish') },
}));

async function act(step) {
    const [of, version] = [id.value, shown.value.id];
    if (detail.value === null) return;
    if (step === 'dated') { doing.value = 'correct'; return; }

    const done = await run(() => ({
        tried_out: () => api.tryOut(of, version),
        reviewed: () => api.mark(of, version, { status: 'reviewed' }),
        asked: () => api.askToPublish(of, version),
        put_out: () => api.publish(of, version, detail.value.path.approval.id),
    }[step]()));
    if (done) changed();
}

/** The file as it was hashed, so that what is saved can be read back in elsewhere. */
const save = () => download(
    async () => new Response(JSON.stringify((await api.file(id.value, shown.value.id)).data, null, 2), { headers: { 'content-type': 'application/json' } }),
    `${pack.value.code}-${shown.value.version_label}.json`,
);

const form = computed(() => {
    const version = shown.value;
    const fields = versionFields(words.value);

    return doing.value && {
        begin: () => ({ title: t('legal.law.newVersion'), about: title.value, action: t('legal.law.newVersion'), size: 'lg', fields, send: (body) => api.begin(id.value, body) }),
        next: () => ({ title: t('legal.law.newFrom', { name: asWritten(version.version_label) }), about: title.value, action: t('legal.law.newVersion'), body: t('legal.law.newFromBody'), size: 'lg', fields, held: { summary: version.summary, summary_ar: version.summary_ar }, send: (body) => api.next(id.value, version.id, body) }),
        correct: () => ({ title: t('legal.source.correctOf', { name: asWritten(version.version_label) }), about: title.value, action: t('app.save'), size: 'lg', fields, held: version, send: (body) => api.correctVersion(id.value, version.id, body) }),
        mark: () => ({ ...markForm(version, detail.value.marks, words.value), about: title.value, send: (body) => api.mark(id.value, version.id, body) }),
        withdraw: () => ({
            title: t('legal.law.withdrawOf', { name: asWritten(version.version_label) }),
            about: title.value,
            action: t('legal.law.withdraw'),
            danger: true,
            body: t('legal.law.withdrawBody'),
            fields: [{ key: 'reason', type: 'long', label: t('legal.change.why'), required: true }],
            send: (body) => api.withdraw(id.value, version.id, body),
        }),
    }[doing.value]();
});

function done(answer) {
    const made = ['begin', 'next'].includes(doing.value) ? answer?.data?.id : null;
    changed();
    if (made) router.push(addressOf({ id: made }));
}
</script>

<template>
  <LegalPage :title="title" :whose="place && inLocale(place, 'name', locale)">
    <template v-if="mayKeep && pack && !isEmpty" #actions>
      <UiButton variant="secondary" @click="doing = 'next'">{{ t('legal.law.newVersion') }}</UiButton>
    </template>

    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.law.packNotHere')" :body="t('legal.place.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="8">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="record.load()" /></template>
      <LeadArea form="step" :label="said(pack.topic_name, locale) ?? t('legal.place.standing')" :statement="said(pack.standing, locale)" :rows="[180, 120]" class="law">
        <p v-if="pack.test_only" class="line"><b>{{ t('legal.law.invented') }}.</b> {{ t('legal.law.inventedMeans') }}</p>
        <VersionsAlong v-if="!isEmpty" :versions="pack.versions" :shown="shown.id" :address-of="open && addressOf" />
        <NothingYet v-else-if="!mayKeep" :text="t('legal.law.noVersions')" />
        <template v-if="next || (open && shown) || (isEmpty && mayKeep)" #beside="{ grips }">
          <Tile v-if="isEmpty" rank="signal" :title="t('legal.source.versions')" :grips="grips" :wide="12">
            <p class="line line--leads">{{ t('legal.law.noVersions') }}</p>
            <template #foot><UiButton variant="primary" @click="doing = 'begin'">{{ t('legal.law.newVersion') }}</UiButton></template>
          </Tile>
          <NextStep v-else-if="next" :path="shown.path" :acts="acts" :grips="grips" :busy="busy || !detail" :refusals="refusals" @act="act" />
          <TriedOut v-else-if="detail" :run="detail.tried_out" :look="{ grips, wide: 12 }" :may-try="mayChange && detail.rules.length > 0" :busy="busy" @again="act('tried_out')" />
          <Tile v-else :grips="grips" :title="t('legal.law.triedOut')" :wide="12" />
        </template>
      </LeadArea>

      <PackInForce v-if="!open" :pack="Number(id)" />
      <ResourceState v-else-if="shown" :resource="open" :rows="6">
        <TileGrid>
          <Tile :title="t('legal.law.pathOf', { name: asWritten(shown.version_label) })" :wide="12">
            <template #acts>
              <template v-if="mayChange">
                <UiButton variant="ghost" size="sm" @click="doing = 'correct'">{{ t('legal.source.correct') }}</UiButton>
                <UiButton variant="ghost" size="sm" @click="doing = 'mark'">{{ t('legal.law.mark') }}</UiButton>
              </template>
              <UiButton variant="ghost" size="sm" :loading="fetching !== null" @click="save">{{ t('legal.law.saveFile') }}</UiButton>
              <UiButton v-if="mayDecide && shown.is_active" variant="danger-quiet" size="sm" @click="doing = 'withdraw'">{{ t('legal.law.withdraw') }}</UiButton>
            </template>
            <p v-if="inLocale(detail.version, 'summary', locale)" class="line">{{ inLocale(detail.version, 'summary', locale) }}</p>
            <p v-if="detail.version.status_note" class="line">{{ said(detail.version.worded, locale) }}. <bdi>{{ detail.version.status_note }}</bdi></p>
            <p v-if="shown.withdrawn_at" class="line line--off">{{ t('legal.law.withdrawnOn', { date: formatDate(shown.withdrawn_at, locale) }) }} <bdi>{{ shown.withdrawal_reason }}</bdi></p>
            <Stations v-if="detail.path" :items="stepsOf(detail.path, words)" :label="t('legal.law.pathOf', { name: asWritten(shown.version_label) })" class="way" />
          </Tile>

          <PackRules :rules="detail.rules" :pack="Number(id)" :version="shown.id" :open="mayChange" :wide="next || hasEffect ? 7 : 12" />
          <TriedOut v-if="next" :run="detail.tried_out" :look="{ wide: 5 }" :may-try="mayChange && next.step !== 'tried_out' && detail.rules.length > 0" :busy="busy" @again="act('tried_out')" />
          <PackEffect v-else-if="hasEffect" :key="shown.id" :pack="Number(id)" :version="shown.id" :wide="5" />
          <PackChanges v-if="others.length > 0" :changes="detail.changes" :against="others" :chosen="compared" @choose="against = $event" />
          <PackEffect v-if="next && hasEffect" :key="shown.id" :pack="Number(id)" :version="shown.id" :wide="isPaired ? 6 : 12" />
          <Tile v-if="detail.forms_of_company.length > 0" :title="t('legal.place.form.title')" :wide="12" class="forms"><FormsTable :forms="detail.forms_of_company" :in-force="false" /></Tile>
          <RulePairs :pack="Number(id)" :rules="detail.rules" :wide="isPaired ? 6 : 12" @changed="changed" />
        </TileGrid>
      </ResourceState>

      <ExplainNotes :title="t('legal.law.howTitle')" :notes="(open ? ['howApproved', 'howTried', 'howBack'] : ['howApproved']).map((note) => t(`legal.law.${note}`))" />
    </ResourceState>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="done" />
  </LegalPage>
</template>

<style scoped>
.law :deep(.area__figure--words) { padding-block-start: var(--space-3); font-size: var(--type-6); line-height: var(--leading-head); }
.forms { --table-ground: transparent; --table-inset: 0px; }
.line { max-inline-size: 46rem; margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-read); }
.line--leads { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: pretty; }
.line--off { color: var(--coral-ink); }
.way { margin-block-start: var(--space-4); }
</style>
