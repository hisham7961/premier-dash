<script setup>
/*
 * Beneath a list of tasks of the law or the strategy: which of them an AI employee has in hand, with the ways to the
 * employee, to the work and to its result. A task has no page of its own there, and what is worked on it stands in the
 * workforce. Where nobody of the workforce has any of them, or it is closed to this reader, there is nothing here.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from './StateMark.vue';
import WhoLine from './WhoLine.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The tasks of the list, each at least `{ id, title }`. */
    tasks: { type: Array, required: true },
});
const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key) => t(`workforce.parts.worksOn.${key}`);
const ids = computed(() => props.tasks.map(({ id }) => Number(id)).filter(Boolean).slice(0, 100));
const isOpen = computed(() => auth.pageOf('workforce.employee') !== null && ids.value.length > 0);
const read = useWorkforceResource((ask) => ask('/work-behind', { tasks: ids.value }), { of: 'mine', ready: () => isOpen.value, also: () => ids.value.join() });
const at = (to, office) => `${String(to).split('?')[0]}?office=${office}`;
const found = computed(() => (isOpen.value ? read.data.value?.data ?? [] : []).map((one) => ({
    ...one, who: { ...one.who, to: at(one.who.to, one.office_id) }, to: at(one.work.to, one.office_id), result: one.work.result ? at(one.work.result, one.office_id) : null,
    title: inLocale(one.work, 'title', locale.value) ?? props.tasks.find(({ id }) => Number(id) === one.task)?.title,
})));
</script>

<template>
  <section v-if="found.length > 0" class="behind" :aria-label="word('inHand')">
    <h3>{{ word('inHand') }}</h3>
    <ul>
      <li v-for="one in found" :key="one.task">
        <WhoLine :who="one.who" :size="32" />
        <div class="behind__work"><OpenableName :to="one.to"><bdi>{{ one.title ?? word('openWork') }}</bdi></OpenableName> <StateMark of="order" :state="one.work.stage" /> <OpenableLink v-if="one.result" :to="one.result">{{ word('openResult') }}</OpenableLink></div>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.behind { margin-block-start: var(--space-3); }
.behind h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.behind ul { margin: 0; padding: 0; list-style: none; }
.behind li { display: grid; grid-template-columns: minmax(10rem, 1fr) minmax(0, 2fr); align-items: center; gap: var(--space-1) var(--space-4); min-height: 44px; padding: var(--space-2) 0; border-block-end: 1px solid var(--border); }
.behind li:last-child { border-block-end: 0; }
.behind__work { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); min-width: 0; font-size: var(--type-1); overflow-wrap: anywhere; }
.behind__work a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
@media (max-width: 640px) { .behind li { grid-template-columns: minmax(0, 1fr); } }
</style>
