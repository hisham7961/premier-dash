<script setup>
/*
 * A section of this page that its reader may not open, in its place and by its name, with what it
 * needs. The page itself is theirs, and without this line the section would look forgotten.
 *
 * Draws nothing where the section is open. It is not asked for in order to be refused either: every
 * refusal stands in the audit trail, so the page asks `auth.closedPartOf` before it asks the server.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { asWritten, saidIn } from '../lib/bilingual.js';
import { formatList } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { useAuthStore } from '../stores/auth.js';

const props = defineProps({
    /** The section, by its name in the table of pages. */
    part: { type: String, required: true },
    /** The page, where it is not the one being read. */
    page: { type: String, default: null },
});

const { tn, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
// Following a link changes the route before this page is gone.
const here = props.page ?? route.name;

const closed = computed(() => auth.closedPartOf(here, props.part));
const names = computed(() => formatList(closed.value.needs.map((one) => asWritten(saidIn(one.name, locale.value))), locale.value));
</script>

<template>
    <section v-if="closed" class="closed">
        <h2 class="closed__name">{{ saidIn(closed.name, locale) }}</h2>
        <p class="closed__why">{{ tn('states.partNeeds', closed.needs.length, { names }) }}</p>
    </section>
</template>

<style scoped>
.closed {
    padding: var(--space-4) var(--space-4);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.closed__name {
    margin: 0;
    font-size: var(--type-2);
    font-weight: var(--weight-word);
    color: var(--text);
}
.closed__why {
    margin: var(--space-1) 0 0;
    max-width: 70ch;
    font-size: var(--type-1);
    color: var(--text-muted);
}
</style>
