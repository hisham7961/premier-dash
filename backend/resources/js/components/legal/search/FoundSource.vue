<script setup>
/*
 * A page that was found and that nobody entered: the day its text takes effect with the sentence that says so, beside it the one
 * decision there is, to take it up as a source or to set it aside, and on the sheet its words and how it was found. Once it is a
 * source, its own page leads and what the text says of its days stands on a sheet below.
 *
 * Published, changed, taking effect and read here are four days. One the text does not give is said to be
 * missing, and never filled in with another.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import Gripping from '../../layout/Gripping.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import QuoteText from '../QuoteText.vue';
import RefusalNote from '../RefusalNote.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import SourceFacts from '../source/SourceFacts.vue';
import Tile from '../../layout/Tile.vue';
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
    { key: 'published', label: words('published'), value: day(seen.value.published_on) },
    { key: 'modified', label: words('modified'), value: day(seen.value.modified_on) },
    { key: 'effective', label: words('effective'), value: !seen.value.effective_on && seen.value.effective_doubt ? words('notSettled') : day(seen.value.effective_on), note: seen.value.effective_doubt && said(seen.value.effective_doubt, locale.value) },
    { key: 'read', label: words('read'), value: seen.value.read_at ? when(seen.value.read_at) : words('notRead'), note: seen.value.not_read && said(seen.value.not_read, locale.value) },
]);

const effective = computed(() => days.value.find(({ key }) => key === 'effective'));
const others = computed(() => days.value.filter(({ key }) => key !== 'effective'));
/** Nobody has made a source of it, so this is the page of what was found. */
const isLeading = computed(() => isObserved.value || Boolean(seen.value.set_aside));

const how = computed(() => [
    { key: 'place', label: t('legal.source.place'), value: inLocale(seen.value.jurisdiction, 'name', locale.value) },
    { key: 'authority', label: t('legal.source.authority'), value: inLocale(seen.value.authority, 'name', locale.value) },
    { key: 'publisher', label: words('publisher'), value: said(seen.value.publisher_known_by, locale.value) },
    { key: 'topic', label: t('legal.place.subject'), value: seen.value.topic_name && said(seen.value.topic_name, locale.value) },
    { key: 'came', label: words('came'), value: said(seen.value.how, locale.value) },
    { key: 'at', label: words('foundAt'), value: when(seen.value.found_at) },
    { key: 'next', label: words('next'), value: seen.value.next_look_at && formatDate(seen.value.next_look_at, locale.value) },
    { key: 'language', label: t('legal.source.language'), value: languageName(seen.value.original_language, locale.value), note: seen.value.language_was_said ? null : words('languageGuessed') },
    { key: 'versions', label: words('versionsLabel'), value: tn('legal.lawSearch.one.versions', seen.value.versions.length) },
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
  <Gripping v-if="isLeading" form="step" :wide="7">
    <template #lead="{ grips }">
      <Tile rank="lead" class="days" :title="words('effective')" :wide="12" :grips="grips">
        <p class="days__one">{{ effective.value }}</p>
        <p v-if="effective.note" class="days__note">{{ effective.note }}</p>
        <div v-if="seen.effective_quote" class="days__from"><p>{{ words(seen.effective_on ? 'quoted' : 'quotedDoubt') }}</p><QuoteText :passage="{ quote: seen.effective_quote }" /></div>
        <dl class="days__others" :aria-label="words('days')">
          <div v-for="one in others" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ one.value }}<span v-if="one.note">{{ one.note }}</span></dd></div>
        </dl>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile :rank="isObserved && found.meta.may_decide ? 'signal' : undefined" class="stands" :title="isObserved ? t('legal.lawSearch.found.states.observed') : t('legal.lawSearch.found.states.set_aside')" :grips="grips">
        <p v-if="isObserved" class="stands__word">{{ said(seen.standing, locale) }}</p>
        <template v-else><p class="stands__word">{{ seen.set_aside.why }}</p><p class="stands__by">{{ decided }}</p></template>
        <RefusalNote :reasons="refusals" />
        <div v-if="found.meta.may_decide" class="stands__acts">
          <template v-if="isObserved">
            <UiButton variant="primary" :loading="busy" :disabled="place === null" @click="takeUp">{{ words('takeUp') }}</UiButton>
            <UiButton variant="ghost" @click="doing = 'aside'">{{ words('setAside') }}</UiButton>
          </template>
          <UiButton v-else variant="secondary" :loading="busy" @click="putBack">{{ words('putBack') }}</UiButton>
        </div>
      </Tile>
    </template>
  </Gripping>

  <Sheet>
    <SheetPart v-if="isLeading" :title="words('words')" beside>
      <div v-if="seen.words" class="text" dir="auto" tabindex="0" role="region" :aria-label="words('words')">{{ seen.words }}</div>
      <NothingYet v-else :text="words('noWords')" />
      <p v-if="seen.words_are_cut" class="cut">{{ words('cut') }}</p>
    </SheetPart>
    <SheetPart v-else :title="words('days')" beside>
      <SourceFacts :facts="days" />
      <div v-if="seen.effective_quote" class="days__from"><p>{{ words(seen.effective_on ? 'quoted' : 'quotedDoubt') }}</p><QuoteText :passage="{ quote: seen.effective_quote }" /></div>
    </SheetPart>
    <SheetPart :title="words('how')" beside>
      <p v-if="!isLeading && decided" class="cut">{{ decided }}</p>
      <SourceFacts :facts="how" :url="seen.url" />
      <p class="onward">
        <OpenableLink v-for="walk in seen.walks" :key="walk.id" :to="{ name: 'legal.jurisdiction', params: { place: walk.jurisdiction_id }, query: { walk: walk.id } }">{{ words('walk', { when: when(walk.asked_at) }) }}</OpenableLink>
        <OpenableLink v-if="seen.page_id" :to="{ name: 'strategy.readPage', params: { page: seen.page_id } }">{{ words('toPage') }}</OpenableLink>
      </p>
    </SheetPart>
    <slot />
  </Sheet>

  <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
</template>

<style scoped>
.days :deep(.tile__body), .stands :deep(.tile__body) { display: flex; flex-direction: column; }
p { margin: 0; }
.days__one { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.days__note { max-inline-size: 46ch; margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.days__from { margin-block-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.days__from > p { margin-block-end: var(--space-1); color: var(--text-2); }
.days__others { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: auto 0 0; padding-block-start: var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); }
.days__others dt { color: var(--text-2); }
.days__others dd { margin: 0; font-weight: var(--weight-name); }
.days__others span { display: block; max-inline-size: 30ch; font-weight: var(--weight-text); color: var(--text-2); }
.stands__word { max-inline-size: 34ch; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.stands__by { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.stands__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-5); }
.text { max-block-size: 28rem; overflow: auto; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-wrap; unicode-bidi: plaintext; text-align: start; overflow-wrap: anywhere; }
.cut { margin-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.onward { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.onward:empty { display: none; }
.onward a { font-weight: var(--weight-word); color: inherit; text-decoration-line: underline; text-underline-offset: 4px; }
</style>
