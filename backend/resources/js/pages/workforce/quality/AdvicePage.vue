<script setup>
/*
 * What could be changed about the AI staff of an office: the advice that weighs most leads, drawn with what speaks for it and the way to the form where
 * it is decided; the others and what several offices could share stand under it, and beside it what was already done. Nothing here changes anything.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AdviceDrawn from '../../../components/workforce/quality/AdviceDrawn.vue';
import AdviceFollowed from '../../../components/workforce/quality/AdviceFollowed.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDateTime } from '../../../lib/format.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { markOf } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.advice.${key}`, values);
const opens = useOpenable();
/** In a hand what waits for a decision comes before what is done. */
const isNarrow = useNarrow();
const offices = useWorkforceStore();
const advice = useWorkforceResource((ask) => ask('/quality/advice'));
const may = computed(() => advice.data.value?.meta.may.includes('change_staff') === true);
/** What several offices could share is about all of them, and only for whoever may change their staff. */
const sharing = useWorkforceResource((ask) => ask('/advice/sharing'), { of: 'center', ready: () => may.value });
/** What was carried out, with what was advised then. The history of an employee leads to one of them by its number. */
const meant = Number(useRoute().query.done) || null;
const taken = useWorkforceResource((ask) => ask('/quality/advice/carried-out', meant ? { done: meant } : {}));

/** What cannot wait stands first: who should rest, then work that lies on one desk while another is free. */
const WEIGHS = ['hold', 'move_work'];
const weightOf = ({ kind }) => (WEIGHS.includes(kind.code) ? WEIGHS.indexOf(kind.code) : WEIGHS.length);
/** The form it means, filled in by the server. Where that page is not open here, the employee's own. */
const wayOf = (one) => (one.form ? [one.form, one.who?.to].find((to) => to && opens(to)) ?? null : null);
const joinsOf = (one) => (one.with ? (one.kind.code === 'move_work' ? 'to' : 'with') : null);
const facesOf = (one) => [one.who, one.with].filter(Boolean).map((who) => ({ who, at: null }));
const officeName = (id) => inLocale(offices.offices?.find((one) => one.id === id), 'name', locale.value) ?? word('anOffice');
const here = computed(() => [...(advice.data.value?.data ?? [])].sort((one, other) => weightOf(one) - weightOf(other)).map((one) => {
    const to = wayOf(one);

    return { key: one.key, kind: one.kind, faces: facesOf(one), joins: joinsOf(one), because: one.because, to, label: to && word(`ways.${to === one.who?.to ? 'employee' : one.kind.code}`), isShared: false };
}));
const between = computed(() => (sharing.data.value?.data ?? []).map((one) => ({
    key: one.key, kind: one.kind, faces: one.staff.map((its) => ({ who: its.who, at: officeName(its.office_id) })), joins: null, because: [{ key: 'offices_with_little_work', count: one.orders, of: null, en: one.en, ar: one.ar }],
    to: one.form ? opens(one.form) : null, label: word('ways.share'), isShared: true,
})));
const all = computed(() => [...here.value, ...between.value]);
/** The one a history leads to stands where it is seen first, and what is advised now comes under it. */
const done = computed(() => taken.data.value?.data ?? []);
const asked = computed(() => done.value.find(({ id }) => id === meant) ?? null);
const first = computed(() => (asked.value ? null : all.value[0] ?? null));
const others = computed(() => (first.value ? all.value.slice(1) : all.value));
const earlier = computed(() => done.value.filter((one) => one !== asked.value));
const hasFollowed = computed(() => earlier.value.length > 0 || taken.data.value === null);
const isPending = (one) => one.data.value === null && one.state.value === 'loading';
/** Nothing is drawn before it is known what leads. */
const isComing = computed(() => isPending(taken) || (here.value.length === 0 && may.value && isPending(sharing)));
const isBare = computed(() => all.value.length === 0 && done.value.length === 0 && taken.data.value !== null && (!may.value || sharing.data.value !== null));
/** Over which days it is counted, and where nothing was ever done about one, that too. */
/** Whoever may see all offices is told as well that none of them holds a role twice. */
const isNoneBetween = computed(() => may.value && sharing.data.value !== null && between.value.length === 0);
const days = computed(() => isolateFigures([tn('workforce.quality.advice.how', advice.data.value.meta.days), ...(isNoneBetween.value ? [word('noneBetween')] : []), ...(hasFollowed.value || asked.value ? [] : [word('nothingCarriedOut')])].join(' ')));
</script>

<template>
  <WorkforcePage parted :title="t('workforce.quality.pages.advice')" :subtitle="word('subtitle')">
    <QualityTabs of="performance" />
    <ResourceState :resource="advice" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" @retry="again" /></template>
      <PageComing v-if="isComing" state="loading" form="step" />
      <NothingYet v-else-if="isBare" shape="reading" :text="word('none')" :means="`${days} ${word('noneMeans')}`" />
      <div v-else class="parts">
        <Gripping form="step" :rows="first || asked ? undefined : [200, 60]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word(asked ? 'carriedOut' : first?.isShared ? 'between' : 'here')" :grips="grips">
              <div class="first">
                <template v-if="asked">
                  <p class="first__what">{{ isolateFigures(saidIn(asked.did, locale)) }}</p>
                  <p class="first__when">{{ saidIn(asked.kind, locale) }}<span>{{ isolateFigures(word('doneBy', { when: formatDateTime(asked.at, locale), who: asWritten(inLocale(asked.by, 'name', locale)) })) }}</span></p>
                  <AdviceDrawn large :faces="facesOf(asked)" :joins="joinsOf(asked)" :because="asked.because" />
                  <OpenableLink v-if="asked.to" class="way" :to="asked.to">{{ word('toWhatCame') }}</OpenableLink>
                </template>
                <template v-else-if="first">
                  <p class="first__what">{{ saidIn(first.kind, locale) }}</p>
                  <AdviceDrawn large :faces="first.faces" :joins="first.joins" :because="first.because" />
                  <div class="first__foot"><UiButton v-if="first.to" variant="signal" :to="first.to">{{ first.label }}</UiButton><p class="note">{{ first.isShared ? word('betweenHow') : days }}</p></div>
                </template>
                <template v-else><p class="first__what">{{ word('none') }}</p><p class="note">{{ days }}</p></template>
              </div>
            </Tile>
          </template>
          <template v-if="hasFollowed && !isNarrow" #beside="{ grips }">
            <Tile hue="teal" :title="word(asked ? 'alsoDone' : 'carriedOut')" :grips="grips">
              <ResourceState :resource="taken" :rows="2"><AdviceFollowed :rows="earlier" /></ResourceState>
            </Tile>
          </template>
        </Gripping>
        <TileGrid v-if="others.length > 0">
          <Tile v-for="(one, n) in others" :key="one.key" :title="one.isShared ? word('between') : saidIn(one.kind, locale)" :icon="one.isShared ? null : markOf('advice', one.kind).icon" :wide="n === others.length - 1 && n % 2 === 0 ? 12 : 6">
            <div class="other">
              <p v-if="one.isShared" class="note">{{ word('betweenHow') }}</p>
              <AdviceDrawn :faces="one.faces" :joins="one.joins" :because="one.because" />
              <OpenableLink v-if="one.to" class="way" :to="one.to">{{ one.label }}</OpenableLink>
            </div>
          </Tile>
        </TileGrid>
        <Tile v-if="hasFollowed && isNarrow" hue="teal" :title="word(asked ? 'alsoDone' : 'carriedOut')"><ResourceState :resource="taken" :rows="2"><AdviceFollowed :rows="earlier" /></ResourceState></Tile>
        <Tile v-if="may && ['error', 'forbidden', 'offline'].includes(sharing.state.value)" :title="word('between')" :wide="12"><ResourceState :resource="sharing" :rows="2" /></Tile>
      </div>
    </ResourceState>
    <!-- What was done about earlier advice is asked for by itself, and stands where the advice of now does not answer. -->
    <Tile v-if="advice.data.value === null && advice.error.value" hue="teal" :title="word('carriedOut')">
      <ResourceState :resource="taken" :rows="2"><AdviceFollowed v-if="done.length > 0" :rows="done" /><p v-else class="note">{{ word('nothingCarriedOut') }}</p></ResourceState>
    </Tile>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: flex; flex-direction: column; gap: var(--space-4); }
div.first { display: flex; flex-direction: column; gap: var(--space-5); flex: 1 1 auto; min-inline-size: 0; }
div.other { display: flex; flex-direction: column; gap: var(--space-3); flex: 1 1 auto; min-inline-size: 0; }
.parts p { margin: 0; }
.first__what { max-inline-size: 18ch; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.first__when { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.first__when span { color: var(--text-3); }
.first__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-5); margin-block-start: auto; }
.note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.way { display: inline-flex; align-self: flex-start; align-items: center; min-block-size: 44px; margin-block-start: auto; font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; }
@media (max-width: 640px) { .first__what { font-size: var(--type-5); line-height: var(--leading-head); } }
</style>
