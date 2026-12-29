<script setup>
/*
 * How a skill was used in this office lately: how often, and each use by who it was, when, and how long it took as a bar. That it ended well
 * is not said, anything else is. What a use found is not told here; it stands with the work it was for.
 */
import { computed } from 'vue';
import MoreRows from '../../MoreRows.vue';
import StateMark from '../shared/StateMark.vue';
import Stretch from '../../marks/Stretch.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useFirstFew } from '../../../composables/useFirstFew.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ of: 'yours'|'everybody', days, count, recent }` */
    uses: { type: Object, required: true },
    /** The version that holds now: only a use of another one says which it was. */
    version: { type: Number, default: null },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.uses.${key}`, values);
const longest = computed(() => Math.max(1, ...props.uses.recent.map(({ took_ms }) => took_ms ?? 0)));
const seconds = (ms) => word('seconds', { n: formatNumber(ms / 1000, { locale: locale.value, decimals: ms < 10_000 ? 1 : 0 }) });
const rows = computed(() => props.uses.recent.map((one, at) => ({
    id: at, name: one.employee ? inLocale(one.employee, 'name', locale.value) : word('byThemselves'), when: formatDateTime(one.used_at, locale.value),
    share: one.took_ms === null ? null : Math.max(4, (one.took_ms / longest.value) * 100), took: one.took_ms === null ? word('notKnown') : seconds(one.took_ms),
    state: one.state === 'done' && one.said === null ? null : one.state, said: one.said === null ? null : saidIn(one.said, locale.value),
    version: props.version === null || one.version === props.version ? null : t('workforce.skills.versions.version', { n: one.version }),
})));
const { shown, isLong, all, toggle } = useFirstFew(rows, 6);
</script>

<template>
  <p class="count">{{ uses.count === 0 ? word(`none.${uses.of}`, { days: uses.days }) : tn(`workforce.skills.uses.count.${uses.of}`, uses.count, { days: uses.days }) }}</p>
  <ul v-if="rows.length > 0" class="uses" :aria-label="word('title')">
    <li v-for="row in shown" :key="row.id">
      <bdi class="uses__who">{{ row.name }}</bdi><span class="uses__when">{{ row.when }}</span>
      <span class="uses__bar" aria-hidden="true"><Stretch v-if="row.share !== null" :round="6" :style="{ inlineSize: `${row.share}%`, blockSize: '12px' }" /><Stretch v-else look="unknown" :round="6" :style="{ inlineSize: '100%', blockSize: '12px' }" /></span>
      <span class="uses__took"><span class="sr-only">{{ word('took') }}: </span>{{ row.took }}</span>
      <span v-if="row.state || row.version" class="uses__end"><StateMark v-if="row.state" of="use" :state="row.state" :why="row.said" />{{ row.version }}</span>
    </li>
  </ul>
  <MoreRows v-if="isLong" :all="all" :count="rows.length" @toggle="toggle" />
</template>

<style scoped>
.count { margin: 0 0 var(--space-4); line-height: var(--leading-body); }
.uses { container-type: inline-size; display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; line-height: var(--leading-body); }
.uses li { display: grid; grid-template-columns: 110px 170px minmax(0, 1fr) 76px; gap: 0 var(--space-4); align-items: center; }
.uses__who { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.uses__when, .uses__took { font-size: var(--type-1); color: var(--text-2); }
.uses__took { text-align: end; }
.uses__end { grid-column: 3 / -1; font-size: var(--type-1); }
@container (max-width: 560px) { .uses li { grid-template-columns: minmax(0, 1fr) auto; } .uses__when { text-align: end; } .uses__end { grid-column: 1 / -1; } }
</style>
