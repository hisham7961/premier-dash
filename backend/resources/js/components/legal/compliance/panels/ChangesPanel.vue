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
import DotCount from '../../../layout/DotCount.vue';
import FigureText from '../../../ui/FigureText.vue';
import Gripping from '../../../layout/Gripping.vue';
import NoteLine from '../../../ui/NoteLine.vue';
import ResourceState from '../../../ResourceState.vue';
import Tile from '../../../layout/Tile.vue';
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
  <ResourceState v-if="about" :resource="changes" :rows="3">
    <Gripping form="step" :wide="5" :rows="[180, 120]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.compliance.change.waiting')" :wide="12" :grips="grips">
          <p class="figure"><FigureText :metric="counted(meta.unread)" kind="count" /></p>
          <DotCount v-if="meta.total > 0" class="dots" :count="meta.unread" :of="meta.total" hue="lime" />
          <p v-if="read > 0" class="line">{{ isolateFigures(tn('legal.compliance.change.read', read)) }}</p>
          <p class="line">{{ t('legal.compliance.change.notAFinding') }}</p>
          <p v-if="isBuilt(router, '/legal/sources')" class="line line--way"><router-link :to="{ path: '/legal/sources', query: { entity } }">{{ t('legal.compliance.change.review') }}</router-link></p>
        </Tile>
      </template>
      <template v-if="rows.length > 0" #beside="{ grips }"><Tile :title="t('legal.compliance.change.list')" :grips="grips"><ChangeRows :changes="rows" /></Tile></template>
    </Gripping>
  </ResourceState>
  <Tile v-else-if="drawn" :title="t('legal.compliance.change.ofItsRules')" :wide="12" icon="alert" tint="amber">
    <ResourceState :resource="changes" :rows="2"><ChangeRows :changes="rows" /></ResourceState>
    <NoteLine v-if="rows.length > 0" :notes="[t('legal.compliance.change.notAFinding')]" />
  </Tile>
</template>

<style scoped>
.figure { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.dots { margin-block: var(--space-3); }
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.line a { color: var(--text); text-decoration-line: underline; }
.line--way { margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
