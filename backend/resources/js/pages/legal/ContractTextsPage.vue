<script setup>
/*
 * Contracts being written: the drafts, and the templates they are made from.
 *
 * The drafts stand by how far each is on its way, and the templates under them are a list. What was signed or put aside is over and is shown when
 * somebody asks for it.
 */
import { computed } from 'vue';
import DraftLead from '../../components/legal/contracts/DraftLead.vue';
import TextList from '../../components/legal/contracts/TextList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { contractTexts as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useContractBeginning } from '../../composables/useContractBeginning.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { titleOf } from '../../lib/legalWords.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const { entityId } = useLegalEntity();
const { dialog, draft, template } = useContractBeginning();
const mayWrite = computed(() => auth.can('legal.manage_documents'));

const listOf = (kind) => {
    const list = useLegalList((entity, { over, ...params }, signal) => api.list(entity, { ...params, kind, ...(over ? { include_ended: 1 } : {}) }, signal), ['over'], [], { under: kind, opens: { over: 1 } });

    return { kind, list, over: computed(() => Boolean(list.filters.value.over)) };
};
const drafts = listOf('draft');
const templates = listOf('template');
const lists = [drafts, templates];
/** The drafts stand above the others as soon as there are any. Until then they are a paper as the templates are, with its own state. */
const papers = computed(() => (drafts.list.rows.value.length === 0 ? lists : waiting.value.length > 0 ? [] : [templates]));
/** What somebody has to approve, of either kind. */
const waiting = computed(() => lists.flatMap(({ list }) => list.rows.value).filter(({ state }) => state === 'awaiting_approval'));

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

    <!-- The drafts lead: each on its way, and who has to answer beside them. -->
    <ResourceState v-if="drafts.list.rows.value.length > 0" :resource="drafts.list.resource" :rows="5">
      <DraftLead v-if="waiting.length === 0" :of="drafts" />
      <Gripping v-else form="step" :rows="[110, 120]" :wide="8">
        <template #lead="{ grips }"><DraftLead :of="drafts" :grips="grips" /></template>
        <template #beside="{ grips }">
          <Tile rank="signal" :title="t('legal.folder.roomsWait')" :wide="12" :grips="grips">
            <ul class="waits">
              <li v-for="row in waiting" :key="row.id">
                <router-link :to="{ name: 'legal.contractText', params: { text: row.id }, query: { entity: row.legal_entity_id } }"><bdi>{{ titleOf(row, locale) ?? t('legal.document.nameWithheld') }}</bdi></router-link>
                <span>{{ t(`legal.contractText.column.${row.kind}`) }}</span>
              </li>
            </ul>
          </Tile>
        </template>
        <TextList :of="templates" :nothing="nothing('template')" :opens-with="t('legal.view.notEnded')" />
      </Gripping>
    </ResourceState>

    <TextList v-for="one in papers" :key="one.kind" :of="one" :nothing="nothing(one.kind)" :opens-with="t('legal.view.notEnded')" />

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.waits { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.waits a { display: block; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; }
</style>
