<script setup>
/*
 * What one part of the work cost since it began: a task with everything cut from it, an employee, a
 * department, a project or a run. A section of the page that thing has. It is asked for by itself and is
 * not there for whoever may not see costs. The amount leads, and what it is made of is drawn beside it.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import FigureText from '../../ui/FigureText.vue';
import LimitRows from '../cost/LimitRows.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PartsOfCost from '../cost/PartsOfCost.vue';
import UsedLine from '../cost/UsedLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { digitsOfSpent, inDollars } from '../../../lib/workforce/cost.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** `order`, `deployment`, `department`, `project` or `run`. */
    what: { type: String, required: true },
    /** Its number, or null while it is not known. */
    id: { type: Number, default: null },
});
const { t } = useI18n();
const auth = useAuthStore();
const say = (key) => t(`workforce.cost.of.${key}`);

const mayRead = computed(() => auth.can('workforce.view_costs'));
const cost = useWorkforceResource((ask) => ask(`/costs/of/${props.what}/${props.id}`), { ready: () => mayRead.value && props.id !== null, also: () => [props.what, props.id] });
const now = computed(() => cost.data.value?.data ?? null);
/** Told apart only where a part of it is not charged yet, or nobody knows it. */
const isInParts = computed(() => ['estimated', 'held'].some((part) => now.value?.spent[part] == null || Number(now.value.spent[part]) !== 0));
const nothing = computed(() => Number(now.value?.spent.total) === 0);
/** Limits nothing was taken from yet are looked up and not watched. */
const isUntouched = computed(() => nothing.value && now.value.used.calls === 0 && now.value.limits.every(({ taken }) => Number(taken ?? 0) === 0));
</script>

<template>
  <WorkforceRegion v-if="mayRead" :title="say('title')" :resource="cost">
    <div v-if="now" class="cost">
      <div class="cost__spent">
        <div>
          <p v-if="nothing" class="cost__none">{{ say('nothing') }}</p>
          <dl v-else class="cost__figure"><dt>{{ say('spent') }}</dt><dd class="big"><FigureText :metric="inDollars(now.spent.total, digitsOfSpent(now.spent))" /></dd></dl>
          <p v-if="now.with_what_is_under_it && !nothing" class="note">{{ say(what === 'project' ? 'underProject' : 'under') }}</p>
          <p v-if="!nothing && !isInParts" class="note">{{ say('allCharged') }}</p>
          <OpenableLink v-if="!nothing" class="see" :to="{ path: '/workforce/costs/lines', query: { [`of_${what}`]: String(id) } }">{{ say('see') }}</OpenableLink>
        </div>
        <div v-if="(!nothing && isInParts) || now.used.calls > 0" class="cost__of">
          <PartsOfCost v-if="!nothing && isInParts" :spent="now.spent" />
          <UsedLine v-if="now.used.calls > 0" :used="now.used" />
        </div>
      </div>
      <p v-if="now.limits.length === 0" class="note">{{ say('noLimit') }}</p>
      <FoldedPart v-else-if="isUntouched" :label="t('workforce.cost.limits.title')"><LimitRows :limits="now.limits" /></FoldedPart>
      <LimitRows v-else :limits="now.limits" />
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.cost { display: grid; gap: var(--space-3); }
.cost__spent { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-4) var(--space-7); }
.cost__spent > div { flex: 1 1 280px; min-inline-size: 0; }
.cost__of { display: grid; gap: var(--space-4); }
.cost__figure { margin: 0; }
.cost__figure dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.cost__figure dd { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); }
.cost__none { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.see { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
