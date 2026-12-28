<script setup>
/*
 * A page of the Legal & Compliance Center: its title, whose filings it reads, and its content.
 *
 * `entity`, `period` and `follows` offer the choices the center remembers from page to page. A page
 * that asks for an entity draws its content only once there is one, so it never has to decide what
 * to show for nobody. One whose list can be read over every company at once says `several`; any other
 * goes on showing one. The way back from a record stands above its title without being asked for. See
 * `README.md` beside this file.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EntityPicker from './EntityPicker.vue';
import LegalTrail from './LegalTrail.vue';
import PeriodPicker from './PeriodPicker.vue';
import ViewPicker from './ViewPicker.vue';
import PageBody from '../PageBody.vue';
import PageHeader from '../PageHeader.vue';
import StateBlock from '../StateBlock.vue';
import WhatItNeeds from './WhatItNeeds.vue';
import { legalModuleAt, NEEDS_NOTHING } from '../../lib/legalModules.js';
import { scopeSummary } from '../../composables/companyChips.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { useEveryEntity, useLegalEntity } from '../../composables/useLegalScope.js';
import { EVERY, followedOver } from '../../lib/everyCompany.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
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
});

const { t } = useI18n();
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
    <LegalTrail :whose="owner" :within="within" />
    <PageHeader :title="title" :subtitle="subtitle" :show-scope="!entity || isNarrowed">
      <template #actions><slot name="actions" /></template>
    </PageHeader>

    <StateBlock
      v-if="waiting"
      :state="waiting"
      :title="waiting === 'empty' ? t('legal.frame.noEntity') : null"
      :body="waiting === 'empty' ? t('legal.frame.noEntityBody') : null"
      :rows="4"
      @retry="directory.load()"
    />

    <template v-else>
      <div v-if="entity || period || narrows.length > 0 || $slots.choices" class="choices">
        <EntityPicker v-if="entity" :several="several" />
        <PeriodPicker v-if="period" />
        <ViewPicker v-if="narrows.length > 0" :follows="narrows" />
        <slot name="choices" />
      </div>

      <StateBlock v-if="isOff" state="off" :body="t('states.offBody')" />
      <template v-else>
        <slot />
        <WhatItNeeds v-if="saysWhatItNeeds" :part="part.key" />
      </template>
    </template>
  </PageBody>
</template>

<style scoped>
.choices {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-4);
}
.choices:not(:has(*)) { display: none; }
</style>
