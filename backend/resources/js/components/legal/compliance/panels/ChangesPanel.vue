<script setup>
/*
 * Official texts that no longer read as they did when they were approved, and that wait for a person.
 *
 * On the page about changes these are every one there is. On another part of compliance they are the
 * texts its own rules quote, and that page says nothing of them while none has changed.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ChangeRows from '../../source/ChangeRows.vue';
import LeadFigure from '../../../LeadFigure.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import { isolateFigures } from '../../../figureText.js';
import { legalChanges as api } from '../../../../api/endpoints.js';
import { counted } from '../../../../lib/legalDuty.js';
import { isBuilt, isTool } from '../../../../lib/compliance.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';

const props = defineProps({
    entity: { type: Number, required: true },
    module: { type: Object, required: true },
});

const { t, tn } = useI18n();
const router = useRouter();

const changes = useEntityResource((entity, signal) => api.list({ state: 'open', module: props.module.key }, signal), () => props.module.key);
const rows = computed(() => changes.data.value?.data ?? []);
const meta = computed(() => changes.data.value.meta);

/** Read by somebody, and waiting for whoever may decide. */
const read = computed(() => meta.value.total - meta.value.unread);
const about = computed(() => isTool(props.module));
const drawn = computed(() => about.value || rows.value.length > 0 || !['idle', 'loading', 'ready'].includes(changes.state.value));
</script>

<template>
  <template v-if="about">
    <ResourceState :resource="changes" :rows="3">
      <LeadFigure :label="t('legal.compliance.change.waiting')" :metric="counted(meta.unread)" kind="count">
        <p v-if="read > 0" class="line">{{ isolateFigures(tn('legal.compliance.change.read', read)) }}</p>
        <p class="line">{{ t('legal.compliance.change.notAFinding') }}</p>
        <p v-if="isBuilt(router, '/legal/sources')" class="line"><router-link :to="{ path: '/legal/sources', query: { entity } }" class="link">{{ t('legal.compliance.change.review') }}</router-link></p>
      </LeadFigure>
      <PageSection v-if="rows.length > 0" :title="t('legal.compliance.change.list')" framed><ChangeRows :changes="rows" /></PageSection>
    </ResourceState>
  </template>
  <PageSection v-else-if="drawn" :title="t('legal.compliance.change.ofItsRules')" :subtitle="rows.length > 0 ? t('legal.compliance.change.notAFinding') : null" :framed="rows.length > 0">
    <ResourceState :resource="changes" :rows="2"><ChangeRows :changes="rows" /></ResourceState>
  </PageSection>
</template>

<style scoped>
.line { margin: 0; }
.link { color: var(--brand-ink); text-decoration-line: underline; }
</style>
