<script setup>
/*
 * Rules of this place that a model may be asked to draft from its official texts, one subject at a
 * time, and what came of the last time somebody asked.
 *
 * A draft stands here with the words it was taken from. It is opened, answered for and approved where
 * every rule is, and until then it applies to nobody.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../ActForm.vue';
import BesideTheLaw from '../search/BesideTheLaw.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { lawSearch, legalPacks, legalPlaces as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { daysToSettle, DRAFTING_TONES, sureness, toCompare, VERSION_TONES } from '../../../lib/legalLaw.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useFollowing } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    /** `{ id, code }` */
    place: { type: Object, required: true },
    /** Whether this reader keeps the law of the place, and may write it by hand. */
    mayKeep: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const router = useRouter();
const words = (key, values) => t(`legal.drafting.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });

/** Every time somebody asked, and the one that is open: the newest until another is chosen. */
const chosen = ref(null);
const list = useCompanyResource((signal) => api.drafting(props.place.id, signal), () => props.place.id);
const runs = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const openId = computed(() => chosen.value ?? runs.value[0]?.id ?? null);
const opened = useCompanyResource(
    async (signal) => (openId.value === null ? null : (await api.draftsOf(props.place.id, openId.value, signal)).data),
    () => openId.value,
);
const run = computed(() => (openId.value === null ? null : opened.data.value));
useFollowing(opened, () => run.value?.is_under_way === true);
watch(() => run.value?.is_under_way, (now, before) => { if (before === true && now === false) emit('changed'); });

/** Each draft beside the approved rule it would replace. It changes neither. */
const isWritten = computed(() => run.value?.written?.length > 0);
const compared = useCompanyResource(
    async (signal) => (isWritten.value ? (await lawSearch.besideTheLaw(props.place.id, openId.value, signal)).data : null),
    () => [openId.value, isWritten.value].join(),
);
const lineOf = (draft) => compared.data.value?.find((one) => one.draft.version_id === draft.key) ?? null;

const mayAsk = computed(() => meta.value?.may_ask === true && meta.value.no_model === null && meta.value.texts.length > 0);
const earlier = computed(() => runs.value.filter(({ id }) => id !== openId.value));
const nameOf = (one) => inOneLine([said(one.topic_name, locale.value), formatDate(one.asked_at, locale.value)], locale.value);

/** Why a model cannot be asked here just now. Nothing where it can, or where it is not this reader's to ask. */
const why = computed(() => {
    if (meta.value === null || !props.mayKeep) return null;
    if (!meta.value.may_ask) return { text: words('notYours') };
    if (meta.value.texts.length === 0) return { text: words('noText'), to: { name: 'legal.sources', query: { jurisdiction_id: props.place.id } }, link: t('legal.place.toSources') };

    return meta.value.no_model === null ? null : { text: `${said(meta.value.no_model, locale.value)} ${words('byHand')}` };
});

const about = computed(() => [
    words(run.value.begun_by_officer ? 'byOfficer' : 'asked', { name: asWritten(run.value.asked_by ?? words('somebody')), when: formatDateTime(run.value.asked_at, locale.value) }),
    run.value.why && said(run.value.why, locale.value),
].filter(Boolean));

const all = ref(false);
const AT_FIRST = 5;
const drafts = computed(() => (run.value.written ?? []).map((one) => ({
    key: one.version_id,
    name: inLocale(one, 'title', locale.value),
    to: { name: 'legal.rule', params: { version: one.version_id } },
    about: [
        inOneLine([said(one.kind_name, locale.value), ...one.gives.slice(0, 2).map((give) => t('legal.law.pair', { label: said(give.label, locale.value), value: said(give.value, locale.value) }))], locale.value),
        one.provenance === 'ai_proposed'
            ? t('legal.law.byModel', { sure: sureness(one.confidence, locale.value) })
            : words('answered'),
        toCompare(one.stands_on, { t, locale: locale.value }),
        ...daysToSettle(one.stands_on, locale.value),
    ],
    quote: one.stands_on.passage,
    state: said(one.worded, locale.value),
    tone: VERSION_TONES[one.status] ?? 'neutral',
})));
const shown = computed(() => (all.value ? drafts.value : drafts.value.slice(0, AT_FIRST)));

/** How far it read and what it left out, which is the half of the answer a list of drafts does not give. */
const notes = computed(() => [
    isWritten.value && compared.error.value && t('legal.lawSearch.beside.failed'),
    ...(run.value.read ?? []).map((text) => words(text.letters_read < text.letters ? 'readPart' : 'readWhole', {
        name: asWritten(inOneLine([inLocale(text.source, 'name', locale.value), text.version_label], locale.value)),
        read: count(text.letters_read),
        of: count(text.letters),
    })),
    ...(run.value.read ?? []).filter((text) => text.held_back > 0).map((text) => tn('legal.drafting.heldBack', text.held_back, { n: count(text.held_back) })),
    ...run.value.not_written.map((one) => tn('legal.drafting.left', one.count, { why: said(one, locale.value), n: count(one.count) })),
].filter(Boolean));

/* ── Asking, and writing by hand ───────────────────────────────────────────────────────── */

const doing = ref(null);
const subjects = computed(() => meta.value.subjects.map((one) => ({ value: one.code, label: said(one, locale.value) })));
const named = (text) => inOneLine([inLocale(text.source, 'name', locale.value), text.version_label], locale.value);

const form = computed(() => doing.value && {
    ask: () => ({
        title: words('ask'),
        action: words('askIt'),
        body: words('askBody'),
        fields: [
            { key: 'topic', type: 'choice', label: t('legal.place.subject'), options: subjects.value, required: true, wide: true },
            ...(meta.value.texts.length > 1 ? [{
                key: 'source_version_ids', type: 'several', label: words('which'), hint: words('whichHint'),
                options: meta.value.texts.map((text) => ({ value: text.source_version_id, label: named(text) })),
            }] : []),
        ],
        send: (body) => api.askForDrafts(props.place.id, body),
    }),
    // It goes where the subject's versions are: a rule is written into one of them.
    write: () => ({
        title: t('legal.law.writeRule'),
        action: words('openSubject'),
        fields: [{ key: 'topic', type: 'choice', label: t('legal.place.subject'), options: subjects.value, required: true, wide: true }],
        send: async ({ topic }) => {
            const subject = meta.value.subjects.find(({ code }) => code === topic);

            return subject.pack_id ?? (await legalPacks.open({
                jurisdiction_id: props.place.id, topic, code: `${props.place.code}.${topic}`, title: subject.en, title_ar: subject.ar,
            })).data.id;
        },
    }),
}[doing.value]());

async function done(answer) {
    if (doing.value === 'write') {
        router.push({ name: 'legal.pack', params: { pack: answer } });

        return;
    }

    chosen.value = null;
    await list.load();
    opened.load();
    emit('changed');
}
</script>

<template>
  <SheetPart :level="2" beside v-if="mayKeep || runs.length > 0" :title="words('title')" :note="words('note')">
    <template v-if="mayKeep && meta" #acts>
      <UiButton size="sm" :variant="mayAsk ? 'ghost' : undefined" @click="doing = 'write'">{{ t('legal.law.writeRule') }}</UiButton>
      <UiButton v-if="mayAsk" size="sm" @click="doing = 'ask'">{{ words('ask') }}</UiButton>
    </template>

    <ResourceState :resource="list" :rows="3">
      <NothingYet v-if="why" :text="why.text"><OpenableLink v-if="why.to" :to="why.to" class="go">{{ why.link }}</OpenableLink></NothingYet>
      <NothingYet v-else-if="run === null && openId === null" :text="words('never')" />

      <ResourceState v-if="openId !== null" :resource="opened" :rows="3">
        <div v-if="run" class="run">
          <p class="run__name"><bdi>{{ nameOf(run) }}</bdi> <StatusChip :tone="DRAFTING_TONES[run.state.code] ?? 'neutral'" :label="said(run.state, locale)" /></p>
          <p v-for="line in about" :key="line" class="run__about">{{ isolateFigures(line) }}</p>
          <p v-if="run.is_under_way" class="run__about">{{ words('underWay') }}</p>
        </div>
        <template v-if="run && !run.is_under_way">
          <RowList bare v-if="drafts.length > 0" :rows="shown">
            <template #within="{ row }"><BesideTheLaw v-if="lineOf(row)" :line="lineOf(row)" /></template>
          </RowList>
          <NothingYet v-else :text="words('none')" />
          <UiButton v-if="drafts.length > AT_FIRST" size="sm" variant="ghost" class="more" @click="all = !all">{{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: count(drafts.length) }) }}</UiButton>
          <ListNotes :notes="notes" />
        </template>
      </ResourceState>

      <div v-if="earlier.length > 0" class="earlier">
        <h3 class="earlier__title">{{ words('others') }}</h3>
        <ul class="earlier__all">
          <li v-for="one in earlier" :key="one.id"><button type="button" @click="chosen = one.id; all = false"><bdi>{{ nameOf(one) }}</bdi></button></li>
        </ul>
      </div>
    </ResourceState>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="done" />
  </SheetPart>
</template>

<style scoped>
.run { margin: 0 0 var(--space-2); }
.run p { margin: 0; line-height: var(--leading-body); }
.run__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); font-weight: 500; }
.run__about { max-width: 46rem; font-size: var(--type-1); color: var(--text-muted); }
.more { margin-block-start: var(--space-2); }
.go { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.earlier { margin-block-start: var(--space-3); }
.earlier__title { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.earlier__all { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; padding: 0; list-style: none; }
.earlier__all button { min-height: 36px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.earlier__all button:hover { text-decoration: underline; }
</style>
