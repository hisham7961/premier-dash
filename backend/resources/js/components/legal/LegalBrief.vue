<script setup>
/*
 * How the companies stand with the law in a few lines, on a dashboard that is about something else.
 *
 * It says and it opens. Whatever has to be done about any of it is done in the Legal Center.
 */
import { computed } from 'vue';
import FigureValue from '../FigureValue.vue';
import ResourceState from '../ResourceState.vue';
import { isolateFigures } from '../figureText.js';
import { legal as api } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { said } from '../../lib/legalDuty.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';

const props = defineProps({
    /** The companies the dashboard is about, as the server held them against this reader. */
    companies: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const brief = useResource((signal) => api.controlTowerBrief({ companies: props.companies }, signal), { immediate: true });
const answer = computed(() => brief.data.value?.data ?? {});
const known = computed(() => isAvailable(answer.value.met));
</script>

<template>
  <ResourceState :resource="brief" :rows="3">
    <div class="brief">
      <p v-if="answer.companies === 0" class="brief__quiet">{{ t('legal.tower.emptyBody') }}</p>
      <template v-else>
        <p v-if="answer.confirmed" class="brief__wrong">
          <router-link :to="answer.link">{{ isolateFigures(said(answer.confirmed, locale)) }}</router-link>
        </p>
        <ul v-if="answer.rows?.length > 0" class="brief__rows">
          <li v-for="row in answer.rows" :key="row.key" :class="{ 'brief__late': row.pressing === 'late' }">
            <router-link v-if="row.link" :to="row.link">{{ isolateFigures(said(row.said, locale)) }}</router-link>
            <template v-else>{{ isolateFigures(said(row.said, locale)) }}</template>
          </li>
        </ul>
        <p v-if="answer.more > 0" class="brief__quiet">{{ isolateFigures(tn('legal.tower.more', answer.more)) }}</p>
        <p v-if="answer.none" class="brief__quiet">{{ said(answer.none, locale) }}</p>
        <p class="brief__met">
          <span>{{ t('legal.tower.scoreLabel') }}</span>
          <FigureValue v-if="known" :metric="answer.met" kind="percent" />
          <strong v-else>{{ t('legal.tower.scoreUnknown') }}</strong>
        </p>
        <p v-if="!known" class="brief__quiet">{{ isolateFigures(unavailableText(answer.met, t, locale)) }}</p>
      </template>
    </div>
  </ResourceState>
</template>

<style scoped>
.brief { display: grid; gap: var(--space-2); width: 100%; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.brief p { margin: 0; overflow-wrap: anywhere; }
.brief__wrong { font-weight: 500; }
.brief__wrong a { color: var(--danger-text); }
.brief__rows { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.brief__rows a { color: inherit; }
.brief__late { font-weight: 500; }
.brief__quiet { color: var(--text-muted); font-size: var(--type-0); }
.brief__met { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); padding-block-start: var(--space-2); border-block-start: 1px solid var(--border); }
.brief__met > span:first-child { color: var(--text-muted); }
</style>
