<script setup>
/*
 * The head of a page: its name, whose figures and which days in the command bar, what the page is for behind a mark at the
 * end of the row of its pages, and under the bar one line at most, what is told of a record and what can be done here.
 */
import NoteLine from './ui/NoteLine.vue';
import { useRoute } from 'vue-router';
import DateRangePill from './DateRangePill.vue';
import InBar from './frame/InBar.vue';
import ScopePill from './ScopePill.vue';
import DropMenu from './ui/DropMenu.vue';
import UiIcon from './UiIcon.vue';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What is told of a record under its name: its kind, its days, whose it is. It is read every time and stays in sight. */
    subtitle: { type: String, default: null },
    /** What a page is there for, the same on every visit: behind one mark at the end of the row of its pages. */
    purpose: { type: String, default: null },
    showRange: { type: Boolean, default: false },
    /** False on a page whose companies are its own, like a group's, and not the ones chosen here. */
    showScope: { type: Boolean, default: true },
});
defineEmits(['open-filters']);

const { t } = useI18n();
const route = useRoute();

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
        <InBar place="name"><h1 class="t-h1 head__title" :title="title"><bdi>{{ title }}</bdi></h1></InBar>
        <InBar v-if="purpose" place="purpose">
            <DropMenu look="round" :label="t('nav.purpose')">
                <template #opener><UiIcon name="info" :size="18" /></template>
                <p class="head__purpose"><bdi>{{ purpose }}</bdi></p>
            </DropMenu>
        </InBar>
        <NoteLine v-if="subtitle" class="head__subtitle" :notes="[subtitle]"><bdi>{{ subtitle }}</bdi></NoteLine>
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
            <slot name="actions" />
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
.head__purpose { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); }
.head__subtitle { flex: 1 1 320px; }
.head__side {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}
/* A link beside the acts has no ground that keeps it apart from the next. */
.head__side > :deep(a:not(.btn)) { margin-inline-end: var(--space-3); }
/* A page that says no more than its name has no head beneath the bar. */
.head__side:not(:has(*)), .head:not(:has(.head__subtitle, .head__side *)) { display: none; }
</style>
