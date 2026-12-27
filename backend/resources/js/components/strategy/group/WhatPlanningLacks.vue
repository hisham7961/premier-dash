<script setup>
/* What is still missing before anybody can plan with a company: open for one that is only planned, folded for the others. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import GapsNote from '../GapsNote.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { callsBy, pageOf } from '../../../lib/strategy/group.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ companies: { type: Array, required: true }, scope: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.planning.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const lacking = computed(() => props.companies.filter(({ planning }) => planning && planning.state !== 'ready' && planning.gaps.length > 0));
const planned = computed(() => props.companies.filter((one) => one.is_planned));
const others = computed(() => lacking.value.filter((one) => !one.is_planned));
</script>

<template>
  <PageSection v-if="planned.length > 0 || others.length > 0" :title="word('title')" :subtitle="word('note')">
    <div class="lacks">
      <article v-for="one in planned" :key="one.id">
        <h3><bdi>{{ called(one.id) }}</bdi> <small>{{ t('strategy.group.lines.isPlanned') }}</small></h3>
        <GapsNote v-if="one.planning?.gaps.length > 0" :gaps="one.planning.gaps" />
        <p v-else>{{ word('ready') }}</p>
        <OpenableLink class="lacks__way" :to="pageOf('/strategy/onboarding', one.id)">{{ word('fill') }}</OpenableLink>
      </article>
      <FoldedPart v-for="one in others" :key="one.id" :label="asWritten(called(one.id))">
        <GapsNote :gaps="one.planning.gaps" />
        <OpenableLink class="lacks__way" :to="pageOf('/strategy/onboarding', one.id)">{{ word('fill') }}</OpenableLink>
      </FoldedPart>
    </div>
  </PageSection>
</template>

<style scoped>
.lacks { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.lacks article { padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.lacks h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.lacks h3 small { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.lacks p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.lacks__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
