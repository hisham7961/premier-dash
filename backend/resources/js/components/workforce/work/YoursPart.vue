<script setup>
/*
 * What waits for the reader's word in this office, all of it on the one lime of the page: by what is asked, how many of each and the first of
 * them with their act, the others in their place behind one press; the first act is the button. Where nothing waits that is one line and no lime.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import LineRows from '../shared/LineRows.vue';
import MoreOf from '../ops/MoreOf.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import WayTo from '../shared/WayTo.vue';
import WorkRow from './WorkRow.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Those of `yours` that ask something, `[{ what, label, label_ar, total, rows }]`, the most pressing first. */
    groups: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const act = (what) => t(`workforce.work.yours.act.${what}`);
/** Its heading says how all of them stand and why they wait. */
const SAID = { stage: true, why: true };
/** As many of each as leave the work beside them in the same window. */
const most = computed(() => (props.groups.length > 1 ? 2 : 4));
/** Where the server names fewer than there are, the way to all of them leads to the reader's own page and nothing opens here. */
const isCut = ({ rows, total }) => total > rows.length;
const here = (group) => (isCut(group) ? group.rows.slice(0, most.value) : group.rows);
const none = computed(() => t('workforce.work.yours.none'));
</script>

<template>
  <Tile class="yours" :title="t('workforce.work.yours.title')" :rank="groups.length > 0 ? 'signal' : null" :grips="grips">
    <p v-if="groups.length === 0" class="yours__none">{{ none }}</p>
    <div v-for="(group, at) in groups" :key="group.what" class="yours__of">
      <h3><strong class="num">{{ formatNumber(group.total, { locale }) }}</strong>{{ ' ' }}<span>{{ inLocale(group, 'label', locale) }}</span></h3>
      <FirstFew v-slot="{ rows }" :rows="here(group)" :most="most">
        <LineRows :label="inLocale(group, 'label', locale)"><WorkRow v-for="(row, n) in rows" :key="row.id" :row="row" :usual="SAID">
          <template #acts="{ order }">
            <WayTo v-if="order.to && at + n === 0" :to="order.to" :aria-label="`${act(group.what)}: ${order.title}`">{{ act(group.what) }}</WayTo>
            <OpenableLink v-else-if="order.to" class="yours__act" :to="order.to" :aria-label="`${act(group.what)}: ${order.title}`">{{ act(group.what) }}</OpenableLink>
          </template>
        </WorkRow></LineRows>
      </FirstFew>
      <MoreOf v-if="isCut(group)" :rows="here(group)" :count="group.total" :all="{ path: '/workforce/my-work', query: { of: group.what } }" />
    </div>
  </Tile>
</template>

<style scoped>
.yours__none { margin: 0; color: var(--text-2); }
.yours__of + .yours__of { margin-block-start: var(--space-3); }
.yours__of h3 { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.yours__of h3 strong { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.yours__act { display: inline-flex; align-items: center; min-height: 32px; color: inherit; font-size: var(--type-1); font-weight: var(--weight-name); text-decoration-line: underline; }
</style>
