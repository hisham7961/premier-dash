<script setup>
/*
 * For a page of the assistant, the law or the strategy: which AI employees stand behind what it shows, each with a
 * way to their page. Where nobody does, where the workforce is off or closed to this reader, there is nothing here.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WhoLine from './WhoLine.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { inOffice } from '../../../lib/workforce/filters.js';

const props = defineProps({
    /** `specialist`, `officer`, `task`, or a record: `decision`, `plan`, `opportunity`, `study`, `law_search`. */
    kind: { type: String, required: true },
    /** Its key or number. */
    which: { type: [String, Number], default: null },
    /** The business the page is about, where it is about one. */
    entity: { type: [String, Number], default: null },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const isOpen = computed(() => auth.pageOf('workforce.employee') !== null && props.which !== null);
const query = () => ({ kind: props.kind, which: String(props.which), ...(props.entity ? { entity: props.entity } : {}) });
const read = useWorkforceResource((ask) => ask('/who-works-on', query()), { of: 'mine', ready: () => isOpen.value, also: query });
/** What cannot be told is left out: the page is about something else, and stands without it. */
const found = computed(() => (isOpen.value ? read.data.value?.data ?? [] : []).map((one) => ({ ...one, to: inOffice(one.to, one.office.id), work: one.work ? inOffice(one.work.to, one.office.id) : null })));
const offices = computed(() => new Set(found.value.map(({ office }) => office.id)).size);
</script>

<template>
  <section v-if="found.length > 0" class="works" :aria-label="t('workforce.parts.worksOn.title')">
    <h2>{{ t('workforce.parts.worksOn.title') }}</h2>
    <ul>
      <li v-for="one in found" :key="one.id"><WhoLine :who="one" :size="32" /><small v-if="offices > 1"><bdi>{{ inLocale(one.office, 'name', locale) }}</bdi></small><OpenableLink v-if="one.work" :to="one.work">{{ t('workforce.parts.worksOn.openWork') }}</OpenableLink></li>
    </ul>
  </section>
</template>

<style scoped>
.works { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.works h2 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.works ul { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; }
.works li { display: grid; grid-template-columns: auto auto; align-items: center; justify-content: start; gap: 0 var(--space-2); min-height: 40px; }
.works li a { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
/* Whose office it is stands under the name it belongs to. */
.works small { grid-column: 1; grid-row: 2; padding-inline-start: calc(var(--space-6) + var(--space-3)); font-size: var(--type-0); color: var(--text-muted); }
</style>
