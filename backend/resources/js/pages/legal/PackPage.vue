<script setup>
/*
 * One subject of one place's law: its versions, and one of them open beneath the list with the way
 * it still has to go, its rules, what it changes and what came of trying it out.
 *
 * Trying a version out changes nothing. Neither does approving it: it is published by a person
 * afterwards, and only then can it apply to anybody.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import FormsTable from '../../components/legal/law/FormsTable.vue';
import PackChanges from '../../components/legal/law/PackChanges.vue';
import PackEffect from '../../components/legal/law/PackEffect.vue';
import PackInForce from '../../components/legal/law/PackInForce.vue';
import PackRules from '../../components/legal/law/PackRules.vue';
import PageSection from '../../components/PageSection.vue';
import PathSteps from '../../components/legal/law/PathSteps.vue';
import ResourceState from '../../components/ResourceState.vue';
import RulePairs from '../../components/legal/law/RulePairs.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TriedOut from '../../components/legal/law/TriedOut.vue';
import UiButton from '../../components/UiButton.vue';
import VersionList from '../../components/legal/law/VersionList.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalPacks as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { inOneLine, said } from '../../lib/legalDuty.js';
import { markForm, versionFields, versionLine } from '../../lib/legalLaw.js';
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

const against = ref('');
/** How a version is made is the business's own work. An adviser reads the rules that apply. */
const open = auth.isFromOutside ? null : useCompanyResource(
    async (signal) => (shown.value ? api.version(id.value, shown.value.id, against.value ? { with: against.value } : {}, signal) : null),
    () => `${shown.value?.id ?? ''}|${against.value}`,
);
const detail = computed(() => open?.data.value?.data ?? null);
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
        begin: () => ({ title: t('legal.law.newVersion'), action: t('legal.law.newVersion'), size: 'lg', fields, send: (body) => api.begin(id.value, body) }),
        next: () => ({ title: t('legal.law.newFrom', { name: asWritten(version.version_label) }), action: t('legal.law.newVersion'), body: t('legal.law.newFromBody'), size: 'lg', fields, held: { summary: version.summary, summary_ar: version.summary_ar }, send: (body) => api.next(id.value, version.id, body) }),
        correct: () => ({ title: t('legal.source.correctOf', { name: asWritten(version.version_label) }), action: t('app.save'), size: 'lg', fields, held: version, send: (body) => api.correctVersion(id.value, version.id, body) }),
        mark: () => ({ ...markForm(version, detail.value.marks, words.value), send: (body) => api.mark(id.value, version.id, body) }),
        withdraw: () => ({
            title: t('legal.law.withdrawOf', { name: asWritten(version.version_label) }),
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
    <template v-if="mayKeep && pack" #actions>
      <UiButton variant="secondary" @click="doing = shown ? 'next' : 'begin'">{{ t('legal.law.newVersion') }}</UiButton>
    </template>

    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.law.packNotHere')" :body="t('legal.place.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="8">
      <LeadFigure :label="t('legal.place.standing')" :statement="said(pack.standing, locale)">
        <p class="scope">
          {{ inOneLine([said(pack.topic_name, locale), inLocale(place, 'name', locale)], locale) }}<template v-if="live">. {{ isolateFigures(versionLine(live, words)) }}</template>
        </p>
        <template v-if="pack.test_only" #answer>
          <StatusChip tone="info" :label="t('legal.law.invented')" />
          <p class="means">{{ t('legal.law.inventedMeans') }}</p>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.source.versions')" :framed="pack.versions.length > 0">
        <VersionList v-if="pack.versions.length > 0" :versions="pack.versions" :shown="shown.id" :address-of="open && addressOf" />
        <NothingYet v-else :text="t('legal.law.noVersions')" />
      </PageSection>

      <PackInForce v-if="!open" :pack="Number(id)" />
      <ResourceState v-else-if="shown" :resource="open" :rows="6">
        <PageSection :title="t('legal.law.pathOf', { name: asWritten(shown.version_label) })">
          <template #actions>
            <template v-if="mayKeep && detail.version.may_still_change">
              <UiButton variant="ghost" size="sm" @click="doing = 'correct'">{{ t('legal.source.correct') }}</UiButton>
              <UiButton variant="ghost" size="sm" @click="doing = 'mark'">{{ t('legal.law.mark') }}</UiButton>
            </template>
            <UiButton variant="ghost" size="sm" :loading="fetching !== null" @click="save">{{ t('legal.law.saveFile') }}</UiButton>
            <UiButton v-if="mayDecide && shown.is_active" variant="danger-quiet" size="sm" @click="doing = 'withdraw'">{{ t('legal.law.withdraw') }}</UiButton>
          </template>
          <p v-if="inLocale(detail.version, 'summary', locale)" class="summary">{{ inLocale(detail.version, 'summary', locale) }}</p>
          <p v-if="detail.version.status_note" class="summary">{{ said(detail.version.worded, locale) }}. <bdi>{{ detail.version.status_note }}</bdi></p>
          <p v-if="shown.withdrawn_at" class="withdrawn">{{ t('legal.law.withdrawnOn', { date: formatDate(shown.withdrawn_at, locale) }) }} <bdi>{{ shown.withdrawal_reason }}</bdi></p>
          <PathSteps v-if="detail.path" :path="detail.path" :acts="acts" :busy="busy" :refusals="refusals" @act="act" />
        </PageSection>

        <PackRules :rules="detail.rules" :pack="Number(id)" :version="shown.id" :open="mayKeep && detail.version.may_still_change" />
        <PageSection v-if="detail.forms_of_company.length > 0" :title="t('legal.place.form.title')" framed>
          <FormsTable :forms="detail.forms_of_company" :in-force="false" />
        </PageSection>
        <PackChanges v-if="others.length > 0" :changes="detail.changes" :against="others" :chosen="compared" @choose="against = $event" />
        <TriedOut :run="detail.tried_out" :may-try="mayKeep && detail.version.may_still_change && detail.rules.length > 0" :busy="busy" @again="act('tried_out')" />
        <PackEffect v-if="!pack.test_only && detail.rules.length > 0" :key="shown.id" :pack="Number(id)" :version="shown.id" />
        <RulePairs :pack="Number(id)" :rules="detail.rules" @changed="changed" />
      </ResourceState>

      <ExplainNotes :title="t('legal.law.howTitle')" :notes="(open ? ['howApproved', 'howTried', 'howBack'] : ['howApproved']).map((note) => t(`legal.law.${note}`))" />
    </ResourceState>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="done" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; }
.means { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.summary, .withdrawn { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.withdrawn { color: var(--danger-text); }
</style>
