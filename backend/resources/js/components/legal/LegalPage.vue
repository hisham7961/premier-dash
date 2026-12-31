<script setup>
/*
 * A page of the Legal & Compliance Center: its title, whose filings it reads, and its content.
 *
 * `entity`, `period` and `follows` offer the choices the center remembers from page to page. A page
 * that asks for an entity draws its content only once there is one, so it never has to decide what
 * to show for nobody. One whose list can be read over every company at once says `several`; any other
 * goes on showing one. The way back from a record stands above its title without being asked for. See
 * `README.md` beside this file.
 *
 * A list, a room and a step put their name into the command bar, and under it stands one line at most. A record says
 * what kind of record it is (`record`) and is named where it is read: its name large, whose it is (`under`), the one
 * figure or day that decides beside it (`figure`), and where it stands with what may be done about it.
 */
import { computed, provide, reactive, ref, useSlots, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EntityPicker from './EntityPicker.vue';
import LegalTrail from './LegalTrail.vue';
import PeriodPicker from './PeriodPicker.vue';
import ViewPicker from './ViewPicker.vue';
import PageBody from '../PageBody.vue';
import InBar from '../frame/InBar.vue';
import NoteLine from '../ui/NoteLine.vue';
import PageHeader from '../PageHeader.vue';
import RecordHead from '../layout/RecordHead.vue';
import ScopePill from '../ScopePill.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import WhatItNeeds from './WhatItNeeds.vue';
import { legalModuleAt, NEEDS_NOTHING } from '../../lib/legalModules.js';
import { scopeSummary } from '../../composables/companyChips.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { useEveryEntity, useLegalEntity } from '../../composables/useLegalScope.js';
import { EVERY, followedOver } from '../../lib/everyCompany.js';
import { keepPageLine } from '../../composables/usePageLine.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { tabShown, useWindowName } from '../../composables/useWindowName.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** What the page is there for, where it is a page of one record: behind the mark, as a `subtitle` is elsewhere. */
    purpose: { type: String, default: null },
    /** The page answers for one legal entity. */
    entity: { type: Boolean, default: false },
    /** Its list can be read over every company the reader may open. `useLegalList` is told the same. */
    several: { type: Boolean, default: false },
    /** The page answers for one filing period. */
    period: { type: Boolean, default: false },
    /** What else narrows the page's answer: `place`, `activity`, `day`, `form`. The page sends `useLegalView` of the same. */
    follows: { type: Array, default: () => [] },
    /** Whose record is open, beside the way back from it: the chosen entity, or a name. */
    whose: { type: [Boolean, String], default: false },
    /** What only the record knows of the list it belongs to: what it is called (`label`), and what narrows it (`query`). */
    within: { type: Object, default: null },
    /** The row of parts under the bar names the list this record belongs to, and leads back to it: it is not named over it as well. */
    parted: { type: Boolean, default: false },
    /** The page is one record, and this is the word for its kind: a case, a risk, a letter. */
    record: { type: String, default: null },
    /** Under a record's name: whose it is, or where it belongs. One line. */
    under: { type: String, default: null },
    /** What the figure beside a record's name is. */
    figureLabel: { type: String, default: null },
    /** Two or three things said of a record in its head: `[{ key, label, value }]`. */
    told: { type: Array, default: () => [] },
    /** The colour of the corner that says where a record stands: `signal` where somebody has to act on it. */
    standsIn: { type: String, default: null },
    /** How tall that corner is on a wide page at the least. */
    stands: { type: Number, default: 134 },
});

const { t } = useI18n();
const { now, usual } = keepPageLine(() => (props.record ? [] : [props.purpose ?? props.subtitle]));
/* A record keeps its own name out of the bar, which goes on naming the list it is in, and gives it to the window. */
if (props.record) useWindowName(() => [tabShown.value, props.title, props.record]);
/* A record read for one answer has its name on the piece that answers (`RecordLead`), which takes the head over while it stands. */
const slots = useSlots();
const heads = ref(0);
/** There is no such record here: nothing is said of its figures either. */
const isNone = ref(false);
provide('record.head', reactive({
    kind: computed(() => props.record),
    name: computed(() => props.title),
    under: computed(() => props.under),
    acts: computed(() => slots.actions ?? null),
    take() {
        heads.value += 1;

        return () => { heads.value -= 1; };
    },
    none(is) { isNone.value = is; },
}));
const directory = useLegalEntityStore();
const route = useRoute();

const auth = useAuthStore();
const filters = useFilterStore();
/** The entity is the choice of whose page this is. The companies are a second one only where they leave some entities out. */
const isNarrowed = computed(() => scopeSummary(auth.companies, filters.companies).kind !== 'all');

if (props.entity) useLegalEntity();
const over = useEveryEntity();
const ofEvery = computed(() => props.several && over.every.value);

// The address says whose the list is, so that a link to it and the way back from a record open the same.
const router = useRouter();
const here = route.path;
watch(ofEvery, (all) => {
    if (all && route.path === here && route.query.entity !== EVERY) router.replace({ query: { ...route.query, entity: EVERY }, hash: route.hash });
}, { immediate: true });

const owner = computed(() => {
    if (props.whose !== true) return props.whose || null;

    return directory.entity && (directory.entity.display_name || directory.entity.name);
});

const waiting = computed(() => {
    if (!props.entity || ofEvery.value || directory.entity !== null) return null;
    if (directory.state === 'ready') return 'empty';

    return directory.state === 'idle' ? 'loading' : directory.state;
});

const opens = useOpenable();
/** Where the first legal entity is recorded, for whoever may do that. */
const records = computed(() => (auth.can('legal.manage_entities') ? opens('/legal/onboarding') : null));

/** The part of the center this page is, which can be turned off for one entity and on for the next. */
const part = legalModuleAt(route.path);
const isOff = computed(() => props.entity && !ofEvery.value && (directory.entity?.parts_off ?? []).includes(part?.key));
const isFromOutside = useAuthStore().isFromOutside;
// Told to whoever can do something about it, which an adviser cannot.
const saysWhatItNeeds = part !== null && route.path === part.to && !NEEDS_NOTHING.includes(part.key) && !isFromOutside;
/** An adviser reads one entity on a day of their choosing. The places and activities to narrow it by are not theirs to list. */
const narrows = computed(() => followedOver(isFromOutside ? props.follows.filter((one) => one === 'day') : props.follows, !props.entity || ofEvery.value));
</script>

<template>
  <PageBody>
    <LegalTrail v-if="record" :whose="owner" :within="within" :parted="parted" />
    <InBar v-if="record" place="scope"><ScopePill v-if="!entity || isNarrowed" /></InBar>
    <RecordHead v-if="record && heads === 0" :kind="record === title ? null : record" :name="title" :under="under" :figure-label="figureLabel" :told="told" :stands-in="standsIn" :stands="stands">
      <template v-if="$slots.figure" #figure><slot name="figure" /></template>
      <template v-if="$slots.says" #says><slot name="says" /></template>
      <template v-if="$slots.course" #course><slot name="course" /></template>
      <template v-if="$slots.standing" #standing><slot name="standing" /></template>
      <template v-if="$slots.actions" #acts><slot name="actions" /></template>
    </RecordHead>
    <div v-else-if="!record" class="named">
      <NoteLine v-if="now.length > 0" class="named__line" :notes="now" />
      <PageHeader :title="title" :purpose="purpose ? usual : null" :subtitle="!purpose && usual.length ? usual : null" :show-scope="!entity || isNarrowed">
        <template #way><LegalTrail :whose="owner" :within="within" :parted="parted" /><slot name="way" /></template>
        <template #actions><slot name="actions" /></template>
      </PageHeader>
    </div>

    <!-- They have their place in the bar while the company is on its way, or the page would go down a row under whoever reads it. -->
    <div v-if="(!waiting || waiting === 'loading') && (entity || period || narrows.length > 0 || $slots.choices)" class="choices">
      <EntityPicker v-if="entity" :several="several" :coming="waiting === 'loading'" />
      <PeriodPicker v-if="period" />
      <ViewPicker v-if="narrows.length > 0" :follows="narrows" />
      <slot v-if="!waiting" name="choices" />
    </div>

    <StateBlock
      v-if="waiting"
      :state="waiting"
      :title="waiting === 'empty' ? t('legal.frame.noEntity') : null"
      :body="waiting === 'empty' ? t(records ? 'legal.frame.noEntityBody' : 'legal.frame.noEntityAsk') : null"
      :rows="4"
      @retry="directory.load()"
    >
      <UiButton v-if="waiting === 'empty' && records" variant="primary" icon="plus" @click="router.push(records)">{{ t('legal.entities.add') }}</UiButton>
    </StateBlock>

    <template v-else>
      <StateBlock v-if="isOff" state="off" :body="t('states.offBody')" />
      <template v-else>
        <slot />
        <!-- A record has no line under its name, so whose books its figures come from stands under them. -->
        <NoteLine v-if="record && !isNone && now.length + usual.length > 0" :notes="[...now, ...usual]" />
        <WhatItNeeds v-if="saysWhatItNeeds" :part="part.key" />
      </template>
    </template>
  </PageBody>
</template>

<style scoped>
/* The sentence belongs to the name above it, and the act of the page stands at the end of its line. */
.named { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.named:has(.named__line, .head__subtitle) { margin-block-start: calc(-1 * var(--space-2)); }
.named > :deep(.head) { flex: 1 1 100%; }
.named:not(:has(.trail, .named__line, .head__subtitle, .head__side :not(.acts))) { display: none; }
.named__line { flex: 1 1 320px; }
.choices {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: var(--space-2) var(--space-4);
}
.choices:not(:has(*)) { display: none; }
</style>
