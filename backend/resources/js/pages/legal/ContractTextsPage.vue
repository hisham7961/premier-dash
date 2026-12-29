<script setup>
/*
 * Contracts being written: the drafts, and the templates they are made from.
 *
 * The drafts stand by how far each is on its way, and the templates under them are a list. What was signed or put aside is over and is shown when
 * somebody asks for it.
 */
import { computed } from 'vue';
import ContractRows from '../../components/legal/contracts/ContractRows.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import HiddenByOpening from '../../components/legal/HiddenByOpening.vue';
import TextStages from '../../components/legal/contracts/TextStages.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import Paper from '../../components/legal/Paper.vue';
import ResourceState from '../../components/ResourceState.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { contractTexts as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useContractBeginning } from '../../composables/useContractBeginning.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const auth = useAuthStore();
const { entityId } = useLegalEntity();
const { dialog, draft, template } = useContractBeginning();
const mayWrite = computed(() => auth.can('legal.manage_documents'));

const listOf = (kind) => {
    const list = useLegalList((entity, { over, ...params }, signal) => api.list(entity, { ...params, kind, ...(over ? { include_ended: 1 } : {}) }, signal), ['over'], [], { under: kind, opens: { over: 1 } });

    return { kind, list, over: computed(() => Boolean(list.filters.value.over)) };
};
const lists = [listOf('draft'), listOf('template')];

/** Whether a draft has anything to begin from. Null while that is not known, or is nothing to this reader. */
const inUse = computed(() => lists[0].list.meta.value?.begin?.templates.length ?? null);
function nothing(kind) {
    const which = kind === 'draft' && inUse.value === 0 ? 'templateInUse' : kind;
    return t(`legal.contractText.none.${which}`);
}
</script>

<template>
  <LegalPage :title="t('legal.contractText.title')" :subtitle="t('legal.contractText.subtitle')" entity>
    <template v-if="mayWrite" #actions>
      <UiButton variant="primary" :loading="dialog.opening.value === 'draft'" @click="draft(entityId)">{{ t('legal.contractText.begin.draft') }}</UiButton>
      <UiButton variant="secondary" :loading="dialog.opening.value === 'template'" @click="template(entityId)">{{ t('legal.contractText.begin.template') }}</UiButton>
    </template>

    <Paper
      v-for="{ kind, list, over } in lists"
      :key="kind"
      :title="t(`legal.contractText.list.${kind}`)"
      :subtitle="t(`legal.contractText.list.${kind}About`)"
      :framed="kind === 'template' && list.rows.value.length > 0"
      :slim="list.resource.isReady.value && list.rows.value.length === 0 && list.hidden.value === 0"
      :class="{ way: kind === 'draft' && list.rows.value.length > 0 }"
    >
      <template #actions>
        <router-link :to="list.address({ over: over.value ? undefined : '1' })" class="over">{{ t(`legal.contractText.list.${over.value ? 'hideOver' : 'showOver'}`) }}</router-link>
      </template>
      <ResourceState :resource="list.resource" :rows="kind === 'draft' ? 5 : 3">
        <HiddenByOpening v-if="list.hidden.value > 0" :list="list" :opens-with="t('legal.view.notEnded')" />
        <NothingYet v-else-if="list.rows.value.length === 0" :text="nothing(kind)" />
        <TextStages v-else-if="kind === 'draft'" :rows="list.rows.value" />
        <ContractRows v-else :rows="list.rows.value" :kind="kind" />
      </ResourceState>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
    </Paper>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.over { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
</style>
