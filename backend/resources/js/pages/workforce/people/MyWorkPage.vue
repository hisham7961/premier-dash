<script setup>
/* What waits for the reader over all their offices, by what is asked of them: first the questions, last what stands still. */
import { computed, ref } from 'vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MineRow from '../../../components/workforce/people/MineRow.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkActs } from '../../../composables/useWorkActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.mine.${key}`, values);
const [FEW, ALL] = [20, 50];
const most = ref(FEW);
const read = useWorkforceResource((ask) => ask('/orders', { most: most.value }), { of: 'mine', also: () => [most.value] });
const groups = computed(() => read.data.value?.data.groups ?? []);
const { dialog, act, offered } = useWorkActs(() => read.load());

/** Until the reader chooses, the first group that has something in it. */
const chosen = ref(null);
const group = computed(() => groups.value.find(({ what }) => what === chosen.value) ?? groups.value.find(({ total }) => total > 0) ?? groups.value[0]);
const tabs = computed(() => groups.value.map((one) => ({ value: one.what, label: `${inLocale(one, 'label', locale.value)} ${formatNumber(one.total)}` })));
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.myWork')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="t('workforce.people.pages.myWork')" quiet :resource="read" :rows="5">
      <div class="mine">
        <SegmentedTabs :model-value="group.what" :options="tabs" :aria-label="t('workforce.people.pages.myWork')" @update:model-value="(what) => { chosen = what; }" />
        <ul v-if="group.orders.length > 0" class="mine__rows"><MineRow v-for="order in group.orders" :key="order.id" :order="order" :own="group.what === 'yours'" :leads="group.what === 'to_review' ? 'to_review' : null" :acts="offered(order)" :busy="dialog.opening.value" @act="(which) => act(which, order)" /></ul>
        <p v-else class="mine__none">{{ word(`group.${group.what}`) }}</p>
        <div v-if="group.total > group.orders.length" class="mine__more">
          <p>{{ isolateFigures(word('of', { n: formatNumber(group.orders.length), of: formatNumber(group.total) })) }}</p>
          <UiButton v-if="most < ALL" size="sm" @click="most = ALL">{{ isolateFigures(word('more', { n: formatNumber(Math.min(group.total, ALL)) })) }}</UiButton>
        </div>
      </div>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.mine { display: grid; gap: var(--space-4); }
.mine__rows { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.mine__none { margin: 0; padding: var(--space-6) var(--space-4); border: 1px dashed var(--border-strong); border-radius: var(--radius-md); text-align: center; font-size: var(--type-1); color: var(--text-muted); }
.mine__more { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.mine__more p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
