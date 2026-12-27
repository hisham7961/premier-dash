<script setup>
/*
 * A page that was found and that nobody entered: what it says of its days, how it was found, its words,
 * and the one decision there is about it, to take it up as a source or to set it aside.
 *
 * Published, changed, taking effect and read here are four days. One the text does not give is said to be
 * missing, and never filled in with another.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import AlertBanner from '../../AlertBanner.vue';
import FactList from '../FactList.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import QuoteText from '../QuoteText.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { legal, lawSearch as api } from '../../../api/endpoints.js';
import { said } from '../../../lib/legalDuty.js';
import { languageName, takeUpFields } from '../../../lib/legalSources.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer about it: `data` and `meta`. */
    found: { type: Object, required: true },
    /** The place it speaks for, with its level and country. */
    place: { type: Object, default: null },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`legal.lawSearch.one.${key}`, values);
const seen = computed(() => props.found.data);
const isObserved = computed(() => seen.value.review_state.code === 'observed');
const when = (moment) => formatDateTime(moment, locale.value);
const day = (value) => (value ? formatDate(value, locale.value) : words('notSaid'));

const days = computed(() => [
    { key: 'published', label: words('published'), value: day(seen.value.published_on), sentence: true },
    { key: 'modified', label: words('modified'), value: day(seen.value.modified_on), sentence: true },
    { key: 'effective', label: words('effective'), value: !seen.value.effective_on && seen.value.effective_doubt ? words('notSettled') : day(seen.value.effective_on), note: seen.value.effective_doubt && said(seen.value.effective_doubt, locale.value), sentence: true },
    { key: 'read', label: words('read'), value: seen.value.read_at ? when(seen.value.read_at) : words('notRead'), note: seen.value.not_read && said(seen.value.not_read, locale.value), sentence: true },
]);

const how = computed(() => [
    { key: 'place', label: t('legal.source.place'), value: inLocale(seen.value.jurisdiction, 'name', locale.value) },
    { key: 'authority', label: t('legal.source.authority'), value: inLocale(seen.value.authority, 'name', locale.value) },
    { key: 'publisher', label: words('publisher'), value: said(seen.value.publisher_known_by, locale.value), sentence: true },
    { key: 'topic', label: t('legal.place.subject'), value: seen.value.topic_name && said(seen.value.topic_name, locale.value) },
    { key: 'came', label: words('came'), value: said(seen.value.how, locale.value), sentence: true },
    { key: 'at', label: words('foundAt'), value: when(seen.value.found_at) },
    { key: 'next', label: words('next'), value: seen.value.next_look_at && formatDate(seen.value.next_look_at, locale.value) },
    { key: 'language', label: t('legal.source.language'), value: languageName(seen.value.original_language, locale.value), note: seen.value.language_was_said ? null : words('languageGuessed') },
    { key: 'versions', label: words('versionsLabel'), value: tn('legal.lawSearch.one.versions', seen.value.versions.length), sentence: true },
]);

const decided = computed(() => {
    const { set_aside: aside, taken_up_at: at, taken_up_by: by } = seen.value;
    const name = (one) => (one ? asWritten(one) : t('legal.source.somebody'));
    if (aside) return words('setAsideBy', { name: name(aside.by), when: when(aside.at) });

    return at ? words('takenUpBy', { name: name(by), when: when(at) }) : null;
});

/* ── Deciding ──────────────────────────────────────────────────────────────────────────── */

const { busy, refusals, run } = useAct();
const doing = ref(null);
const authorities = ref([]);

async function takeUp() {
    if (await run(async () => { authorities.value = (await legal.authorities()).data; })) doing.value = 'take';
}
async function putBack() {
    if (await run(() => api.decide(seen.value.id, 'put-back'))) emit('changed');
}

const form = computed(() => doing.value && {
    take: () => ({
        title: words('takeUp'),
        action: words('takeUp'),
        body: words('takeUpBody'),
        size: 'lg',
        fields: takeUpFields(props.found.meta, props.place, authorities.value, { t, locale: locale.value }),
        held: { name: seen.value.name, name_ar: seen.value.name_ar, kind: seen.value.kind?.code, original_language: seen.value.original_language, authority_id: String(seen.value.authority?.id ?? '') },
        said: words('takenUp'),
        send: ({ authority_id: of, ...body }) => api.decide(seen.value.id, 'take-up', { ...body, ...(of && { authority_id: Number(of) }) }),
    }),
    aside: () => ({
        title: words('setAside'),
        action: words('setAside'),
        body: words('setAsideBody'),
        fields: [{ key: 'why', type: 'long', label: words('why'), required: true }],
        send: (body) => api.decide(seen.value.id, 'set-aside', body),
    }),
}[doing.value]());
</script>

<template>
  <AlertBanner v-if="isObserved" tone="info" :title="t('legal.lawSearch.found.states.observed')" :body="said(seen.standing, locale)" />
  <AlertBanner v-else-if="seen.set_aside" tone="info" :title="decided" :body="seen.set_aside.why" />
  <RefusalNote :reasons="refusals" />
  <div v-if="found.meta.may_decide && (isObserved || seen.set_aside)" class="acts">
    <template v-if="isObserved">
      <UiButton variant="primary" :loading="busy" :disabled="place === null" @click="takeUp">{{ words('takeUp') }}</UiButton>
      <UiButton variant="ghost" @click="doing = 'aside'">{{ words('setAside') }}</UiButton>
    </template>
    <UiButton v-else variant="secondary" :loading="busy" @click="putBack">{{ words('putBack') }}</UiButton>
  </div>

  <PageSection :title="words('days')">
    <div class="boxed">
      <FactList :facts="days" />
      <div v-if="seen.effective_quote" class="from"><p>{{ words(seen.effective_on ? 'quoted' : 'quotedDoubt') }}</p><QuoteText :passage="{ quote: seen.effective_quote }" /></div>
    </div>
  </PageSection>

  <PageSection v-if="isObserved || seen.set_aside" :title="words('words')">
    <div v-if="seen.words" class="text" dir="auto" tabindex="0" role="region" :aria-label="words('words')">{{ seen.words }}</div>
    <NothingYet v-else :text="words('noWords')" />
    <p v-if="seen.words_are_cut" class="cut">{{ words('cut') }}</p>
  </PageSection>

  <PageSection :title="words('how')" :subtitle="isObserved || seen.set_aside ? null : decided">
    <div class="boxed">
      <FactList :facts="how" />
      <p class="address"><a :href="seen.url" target="_blank" rel="noopener noreferrer" dir="ltr">{{ seen.url }}</a></p>
      <p class="onward">
        <OpenableLink v-for="walk in seen.walks" :key="walk.id" :to="{ name: 'legal.jurisdiction', params: { place: walk.jurisdiction_id }, query: { walk: walk.id } }">{{ words('walk', { when: when(walk.asked_at) }) }}</OpenableLink>
        <OpenableLink v-if="seen.page_id" :to="{ name: 'strategy.readPage', params: { page: seen.page_id } }">{{ words('toPage') }}</OpenableLink>
      </p>
    </div>
  </PageSection>

  <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: var(--space-3) 0; }
.boxed { padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.from { padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.from > p, .cut { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.text { max-height: 28rem; overflow: auto; padding: var(--space-4) var(--space-4); font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-wrap; unicode-bidi: plaintext; text-align: start; overflow-wrap: anywhere; background: var(--surface); border-radius: var(--radius-lg); }
.cut { margin-block-start: var(--space-2); }
.address, .onward { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); border-block-start: 1px solid var(--border); }
.address a { color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.onward { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.onward:empty { display: none; }
.onward a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
