<script setup>
/*
 * What the center covers, on its first page: every area but this one, what it answers, and whether it is open.
 *
 * Every area is open on an ordinary day, and eight chips saying so were the loudest thing at the foot of the tower
 * while telling nobody anything. An area that is open is a name and a sentence; only one that is empty or closed says
 * a word for its state, which is then the only one on the page and can be seen at a glance. The rank is the same: an
 * area that cannot answer stands first, because that is the one the reader has to do something about.
 */
import { computed } from 'vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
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
/** `ready` is the usual state of an area and is said by the area answering, not by a word beside its name. */
const STATES = { ready: [null, null], empty: ['neutral', 'empty'], closed: ['neutral', 'locked'] };
const FIRST = ['closed', 'empty', 'ready'];

const rows = computed(() => props.areas.filter(({ key }) => key !== 'tower').map((one) => {
    const page = EVERY_PAGE.find(({ group, key }) => group === 'areas' && key === one.key);
    const [tone, word] = STATES[one.state] ?? STATES.closed;

    return {
        key: one.key, tone, state: word === null ? null : t(`enterprise.base.tower.${word}`),
        rank: Math.max(0, FIRST.indexOf(one.state)),
        name: sentenceOf(one.title, locale.value), about: sentenceOf(one.about, locale.value),
        to: page === undefined ? null : opens(page.to),
    };
}).sort((one, other) => one.rank - other.rank));
</script>

<template>
  <Sheet :title="t('enterprise.base.tower.areas')">
    <SheetPart flush>
      <ul class="areas">
        <li v-for="row in rows" :key="row.key" class="areas__one">
          <p class="areas__name">
            <router-link v-if="row.to" :to="row.to">{{ row.name }}</router-link><template v-else>{{ row.name }}</template>
            <StatusChip v-if="row.state" :tone="row.tone" :label="row.state" />
          </p>
          <p class="areas__about">{{ row.about }}</p>
        </li>
      </ul>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
/* The grid's own columns hold the areas apart, and the room between the rows of it; nothing is ruled (SYSTEM.md). */
.areas { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: var(--space-5) var(--space-6); }
.areas__one { min-width: 0; }
.areas__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.areas__name a { display: inline-flex; align-items: center; min-height: 36px; margin-block: calc(-1 * var(--space-2)); color: inherit; text-decoration-line: underline; }
.areas__about { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
