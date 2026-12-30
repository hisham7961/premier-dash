<script setup>
/*
 * One contradiction: the two records face to face with only what they differ in, the question with its answers beside them, and the figures
 * that rest on it behind a line. Neither record is ever overwritten.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BothRecords from '../../../components/enterprise/trust/BothRecords.vue';
import ConflictAnswer from '../../../components/enterprise/trust/ConflictAnswer.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import { formatDate } from '../../../lib/format.js';
import { amidLine, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const id = useRoute().params.conflict;
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask(`/trust/conflicts/${id}`));
const its = computed(() => answer.data.value?.data ?? null);
const mayDecide = computed(() => Boolean(answer.data.value?.meta?.may_decide));
const title = computed(() => (its.value ? word('of', { what: say(its.value.dataset_title), key: its.value.key }) : word('pages.conflict')));
const told = computed(() => (its.value ? inOneLine([say(its.value.kind_title), its.value.day && amidLine(word('onDay', { day: formatDate(its.value.day, locale.value) }))], locale.value) : null));
/** Answered to what was read: where that changed meanwhile the page is read again, and what was typed stays. */
async function decide(body) {
    try {
        return await api.post(`/trust/conflicts/${id}/decide`, { ...body, lock: its.value.lock });
    } catch (error) {
        if (error.status === 409) answer.load();
        throw error;
    }
}
</script>

<template>
  <EnterprisePage :title="title" :subtitle="told">
    <ResourceState :resource="answer" :rows="6" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[320]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="8" :rows="[its.ways.length > 0 && mayDecide ? 300 : 160, 72]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('bothSay')" :wide="12" :grips="grips"><BothRecords :conflict="its" /></Tile></template>
        <template #beside="{ grips }"><ConflictAnswer :conflict="its" :may-decide="mayDecide" :send="decide" :grips="grips" @done="answer.load" /></template>
        <Tile :title="word('touches')" :wide="12">
          <p v-if="its.is_material || its.touches.length > 0" class="weight">{{ say(its.weight) }}</p>
          <p v-if="its.touches.length === 0" class="weight">{{ word('noFigure') }}</p>
          <FoldedPart v-else :label="tn('enterprise.trust.restOnIt', its.touches.length)">
            <ul class="figures"><li v-for="one in its.touches" :key="one.en">{{ saidIn(one, locale) }}</li></ul>
          </FoldedPart>
          <p class="found">{{ word('foundOn', { day: formatDate(its.found_at, locale) }) }}</p>
        </Tile>
      </Gripping>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.weight { margin: var(--space-3) 0 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.found { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.figures { display: grid; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
