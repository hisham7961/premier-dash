<script setup>
/* The texts of one kind, drafts or templates, on a paper of their own, with the way to those that ended and what is said when there are none. */
import { computed } from 'vue';
import ContractRows from './ContractRows.vue';
import HiddenByOpening from '../HiddenByOpening.vue';
import NothingYet from '../NothingYet.vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ kind, list, over }`: draft or template, its `useLegalList`, and whether those that ended are shown. */
    of: { type: Object, required: true },
    nothing: { type: String, required: true },
    /** What the list leaves out until it is asked for, in words. */
    opensWith: { type: String, required: true },
});

const { t } = useI18n();
const { kind, list } = props.of;
const over = computed(() => props.of.over.value);
const rows = computed(() => list.rows.value);
const hidden = computed(() => list.hidden.value);
const meta = computed(() => list.meta.value);
const isBare = computed(() => list.resource.isReady.value && rows.value.length === 0 && hidden.value === 0);
</script>

<template>
  <Paper
    :title="t(`legal.contractText.list.${kind}`)"
    :subtitle="t(`legal.contractText.list.${kind}About`)"
    :slim="isBare"
  >
    <template #actions>
      <router-link :to="list.address({ over: over ? undefined : '1' })" class="over">{{ t(`legal.contractText.list.${over ? 'hideOver' : 'showOver'}`) }}</router-link>
    </template>
    <ResourceState :resource="list.resource" :rows="kind === 'draft' ? 5 : 3">
      <HiddenByOpening v-if="hidden > 0" :list="list" :opens-with="opensWith" />
      <NothingYet v-else-if="rows.length === 0" :text="nothing" />
      <ContractRows v-else :rows="rows" />
    </ResourceState>
    <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
  </Paper>
</template>

<style scoped>
.over { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
</style>
