<script setup>
/*
 * The links between the owner's entities, and the step each is waiting for.
 *
 * A link opens two sets of books to somebody who may already open each. It takes two people to put
 * one in force and one person to take it back. They stand beside the parties, under those nobody has checked.
 */
import { computed } from 'vue';
import ApprovalStep from '../ApprovalStep.vue';
import FindingRows from '../FindingRows.vue';
import NothingYet from '../NothingYet.vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { LINK_TONES } from '../../../lib/crossBorder.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    acts: { type: Object, required: true },
    mayAsk: { type: Boolean, default: false },
    mayApprove: { type: Boolean, default: false },
    opening: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const rows = computed(() => (props.resource.data.value?.data ?? []).map((link) => {
    const [one, other] = link.entities.map((entity) => asWritten(inLocale(entity, 'name', locale.value)));

    return {
        key: link.id,
        link,
        name: t('legal.crossBorder.link.between', { one, other }),
        state: t(`legal.crossBorder.link.state.${link.state}`),
        tone: LINK_TONES[link.state],
        says: link.revoked_because ? t('legal.crossBorder.link.revokedBecause', { why: asWritten(link.revoked_because) }) : link.purpose,
    };
}));
</script>

<template>
  <Paper :title="t('legal.crossBorder.link.title')" :subtitle="inLocale(resource.data.value?.meta, 'note', locale)">
    <template #actions><UiButton v-if="mayAsk && rows.length > 0" size="sm" :loading="opening" @click="acts.askLink()">{{ t('legal.crossBorder.link.ask') }}</UiButton></template>
    <ResourceState :resource="resource" :rows="2">
      <FindingRows v-if="rows.length > 0" :rows="rows">
        <template #act="{ row }">
          <ApprovalStep v-if="row.link.state === 'requested'" :approval="row.link.approval" :may="mayApprove" :action="t('legal.crossBorder.link.approve')" @carry-out="acts.approveLink(row.link)" />
          <UiButton v-else-if="row.link.state === 'in_force' && mayApprove" size="sm" variant="ghost" @click="acts.revokeLink(row.link)">{{ t('legal.crossBorder.link.revoke') }}</UiButton>
        </template>
      </FindingRows>
      <NothingYet v-else :text="t('legal.crossBorder.link.none')">
        <UiButton v-if="mayAsk" size="sm" :loading="opening" @click="acts.askLink()">{{ t('legal.crossBorder.link.ask') }}</UiButton>
      </NothingYet>
    </ResourceState>
  </Paper>
</template>
