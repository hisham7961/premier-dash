<script setup>
/* Title, the scope and date pills, and whatever the page wants beside them. */
import { onBeforeUnmount, watchEffect } from 'vue';
import DateRangePill from './DateRangePill.vue';
import ScopePill from './ScopePill.vue';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    showRange: { type: Boolean, default: false },
    /** False on a page whose companies are its own, like a group's, and not the ones chosen here. */
    showScope: { type: Boolean, default: true },
});
defineEmits(['open-filters']);

const { t, locale } = useI18n();

/* The window is called after its page: with one name for all of them nobody finds a page again among open windows or in the history. */
watchEffect(() => {
    if (typeof document !== 'undefined') document.title = [props.title, t('app.name')].join(locale.value === 'ar' ? '، ' : ', ');
});
onBeforeUnmount(() => {
    document.title = t('app.name');
});
</script>

<template>
    <header class="head">
        <div class="head__text">
            <!--
                <bdi> in both: a record screen puts a document number in the title and the party's
                own name underneath, and a Latin name inside an Arabic page otherwise has its
                trailing punctuation moved to the other end — "AlNahda Trading Co." was being shown
                as ".AlNahda Trading Co". The words take their direction from themselves, and the
                line stays on the side the page begins on.
            -->
            <h1 class="t-h1 head__title"><bdi>{{ title }}</bdi></h1>
            <p v-if="subtitle" class="t-body-sm head__subtitle"><bdi>{{ subtitle }}</bdi></p>
        </div>
        <div class="head__side">
            <slot name="actions" />
            <!--
                The scope pill is not behind `showRange`, and that is the point of note 1: the
                owner asked for the company selector to be changeable "from anywhere, not only
                on the home page", and a record list — invoices, orders, deliveries — has no
                period to filter and therefore no `showRange`, while its rows are exactly the
                ones whose company he cannot tell. It carries its own sheet for that reason;
                see `ScopePill.vue`. It draws nothing at all for a reader granted one company,
                so a single-company installation sees no change here.

                Before the date pill, because it answers the first half of the question: which
                companies these figures are for, and then over what period.
            -->
            <ScopePill v-if="showScope" />
            <DateRangePill v-if="showRange" @open="$emit('open-filters')" />
        </div>
    </header>
</template>

<style scoped>
.head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.head__title { margin: 0; }
.head__subtitle { margin: 4px 0 0; color: var(--text-muted); }
.head__side {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
</style>
