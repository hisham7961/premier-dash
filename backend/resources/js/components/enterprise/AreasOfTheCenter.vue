<script setup>
/* What the center covers, on its first page: every area but this one, what it answers, and whether it is open. */
import { computed } from 'vue';
import PageSection from '../PageSection.vue';
import StatusChip from '../StatusChip.vue';
import { EVERY_PAGE } from '../../lib/enterprise/center.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** As the server told them. */
    areas: { type: Array, required: true },
});

const { t, locale } = useI18n();
const opens = useOpenable();
const STATES = { ready: ['positive', 'ready'], empty: ['neutral', 'empty'], closed: ['neutral', 'locked'] };

const rows = computed(() => props.areas.filter(({ key }) => key !== 'tower').map((one) => {
    const page = EVERY_PAGE.find(({ group, key }) => group === 'areas' && key === one.key);
    const [tone, word] = STATES[one.state] ?? STATES.closed;

    return {
        key: one.key, tone, state: t(`enterprise.base.tower.${word}`), name: sentenceOf(one.title, locale.value), about: sentenceOf(one.about, locale.value),
        to: page === undefined ? null : opens(page.to),
    };
}));
</script>

<template>
  <PageSection :title="t('enterprise.base.tower.areas')">
    <ul class="areas">
      <li v-for="row in rows" :key="row.key" class="areas__one">
        <p class="areas__name"><router-link v-if="row.to" :to="row.to">{{ row.name }}</router-link><template v-else>{{ row.name }}</template></p>
        <p class="areas__about">{{ row.about }}</p>
        <StatusChip :tone="row.tone" :label="row.state" />
      </li>
    </ul>
  </PageSection>
</template>

<style scoped>
.areas { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: 0 var(--space-6); }
.areas__one { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); align-items: start; padding: var(--space-3) 0; border-block-start: 1px solid var(--border); }
.areas__name { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.areas__name a { display: inline-flex; align-items: center; min-height: 40px; margin-block: calc(-1 * var(--space-2)); color: var(--brand-ink); text-decoration-line: underline; }
.areas__about { grid-column: 1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.areas__one :deep(.chip) { grid-column: 2; grid-row: 1; }
</style>
