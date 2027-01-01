<script setup>
/*
 * The head of a page: its name, whose figures and which days in the command bar, and what the page is for behind a mark at the end of the
 * row of its pages. Under the bar stands one line at most: the way back (`way`), what is told of a record and what can be done on it. A page that tells
 * nothing there has what can be done at the end of the row of its pages, in the same place on every page and in reach all the way down.
 */
import { eachItsWay } from '../lib/bilingual.js';
import NoteLine from './ui/NoteLine.vue';
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DateRangePill from './DateRangePill.vue';
import InBar from './frame/InBar.vue';
import PageAbout from './frame/PageAbout.vue';
import ScopePill from './ScopePill.vue';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What is told of a record under its name: its kind, its days, whose it is. It is read every time and stays in sight. */
    subtitle: { type: [String, Array], default: null },
    /** What a page is there for, the same on every visit: behind the mark. A `subtitle` alone on a page of no record is taken for it. */
    purpose: { type: [String, Array], default: null },
    /** The subtitle is about what is on the page now and not about the page: it stays in sight. Of a record it always does. */
    subtitleStays: { type: Boolean, default: false },
    showRange: { type: Boolean, default: false },
    /** False on a page whose companies are its own, like a group's, and not the ones chosen here. */
    showScope: { type: Boolean, default: true },
});
defineEmits(['open-filters']);

const { t } = useI18n();
const route = useRoute();
const stays = computed(() => props.subtitleStays || Boolean(props.purpose) || Object.keys(route?.params ?? {}).length > 0);

const about = computed(() => props.purpose ?? (stays.value ? null : props.subtitle));
const isUntold = computed(() => !(props.subtitle && stays.value));

/* A record's own name says little among open windows, so what it is follows it. */
useWindowName(() => [tabShown.value, props.title, route?.meta?.label && Object.keys(route.params).length > 0 ? t(route.meta.label) : null]);
</script>

<template>
    <header class="head">
        <!--
            <bdi> in both: a record screen puts a document number in the title and the party's
            own name underneath, and a Latin name inside an Arabic page otherwise has its
            trailing punctuation moved to the other end — "AlNahda Trading Co." was being shown
            as ".AlNahda Trading Co". The words take their direction from themselves, and the
            line stays on the side the page begins on.
        -->
        <InBar place="name"><h1 class="t-h1 head__title" :title="title"><bdi>{{ eachItsWay(title) }}</bdi></h1></InBar>
        <PageAbout v-if="about" :says="about" />
        <!-- The way back to where a record belongs, on the line of what is told of it. -->
        <slot name="way" />
        <NoteLine v-if="subtitle && stays" class="head__subtitle" :class="{ 'head__subtitle--brief': [subtitle].flat().join(' ').length < 30 }" :notes="[subtitle].flat()"><template #default="{ note }"><bdi>{{ note }}</bdi></template></NoteLine>
        <div class="head__side">
            <!--
                The scope is not behind `showRange`: a record list has no period to filter, and its rows
                are exactly the ones whose company the reader cannot tell. `ScopePill` draws nothing where
                there is nothing to choose or the choice has no effect.
            -->
            <InBar place="scope">
                <ScopePill v-if="showScope" />
                <DateRangePill v-if="showRange" @open="$emit('open-filters')" />
            </InBar>
            <InBar v-if="isUntold" place="acts" begins><slot name="actions" /></InBar>
            <slot v-else name="actions" />
        </div>
    </header>
</template>

<style scoped>
.head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
    flex-wrap: wrap;
}
.head__title { margin: 0; }
.head__subtitle { flex: 1 1 320px; }
/* On a phone a few words about a record share the row of the way back. A sentence takes a row of its own. */
@media (max-width: 640px) { .head:has(.trail) .head__subtitle { flex-basis: auto; min-inline-size: 0; }
    /* So does the act that stands out with the menu of the others (`DecisionBar`, `menu`). */
    .head:has(.trail) .head__side:has(> .decide--menu) { order: 1; flex-wrap: nowrap; }
    .head:has(.trail):has(.head__side > .decide--menu) .head__subtitle:not(.head__subtitle--brief) { order: 2; flex-basis: 100%; }
    .head:has(.trail):has(.head__side > :is(.decide--menu, .drop:only-child)) .head__subtitle--brief { flex: 1 1 0; }
    /* One menu alone shares that row as well, and what is told of the record has the next one whole, unless it is a few words. */
    .head:has(.trail) .head__side:has(> .drop:only-child) { order: 1; }
    .head:has(.trail):has(.head__side > .drop:only-child) .head__subtitle:not(.head__subtitle--brief) { order: 2; flex-basis: 100%; }
}
.head__side {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}
/* A link beside the acts has no ground that keeps it apart from the next. */
.head__side > :deep(a:not(.btn)) { margin-inline-end: var(--space-3); }
/* A page that says no more than its name has no head beneath the bar. */
.head__side:not(:has(:not(.acts))), .head:not(:has(.trail, .head__subtitle, .head__side :not(.acts))) { display: none; }
</style>
