<script setup>
/* One contradiction: what each of the two says, which figures rest on it, and the answer. Neither is ever overwritten. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const id = useRoute().params.conflict;
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const moment = (value) => (value ? formatDateTime(value, { locale: locale.value }) : null);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask(`/trust/conflicts/${id}`));
const its = computed(() => answer.data.value?.data ?? null);
const mayDecide = computed(() => Boolean(answer.data.value?.meta?.may_decide));
const title = computed(() => (its.value ? word('of', { what: say(its.value.dataset_title), key: its.value.key }) : t('enterprise.trust.pages.conflict')));
const sides = computed(() => (its.value.other_source === null
    ? [{ key: 'source', label: word('source'), value: its.value.source }, { key: 'seen', label: word('seenAt'), value: moment(its.value.seen_at) }]
    : [{ key: 'counts', label: word('counts'), value: its.value.source, note: moment(its.value.seen_at) }, { key: 'other', label: word('other'), value: its.value.other_source, note: moment(its.value.other_seen_at) }, { key: 'number', label: word('number'), value: its.value.other_key, mono: true }]).filter(({ value }) => value));
const settled = computed(() => [
    { key: 'answer', label: word('answered'), value: say(its.value.believed_title), sentence: true }, { key: 'why', label: word('why'), value: its.value.why }, { key: 'by', label: word('by'), value: its.value.decided_by }, { key: 'on', label: word('on'), value: moment(its.value.ended_at) },
].filter(({ value }) => value));

const dialog = useDialog(answer.load);
const decide = () => dialog.ask(dialog.verdict('answer', {
    title: word('answerTitle'), action: word('keepAnswer'), body: word('answerMeans'), said: word('kept'),
    fields: [
        { key: 'believed', type: 'choice', label: word('which'), required: true, wide: true, options: its.value.ways.map((way) => ({ value: way.key, label: say(way.title) })) },
        { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
    ],
    send: (body) => api.post(`/trust/conflicts/${id}/decide`, { ...body, lock: its.value.lock }),
}, answer.load));
</script>

<template>
  <EnterprisePage :title="title" :subtitle="its ? say(its.kind_title) : null">
    <ResourceState :resource="answer" :rows="6" page>
      <div class="stands">
        <StatusChip :label="say(its.state_title)" :tone="its.state === 'open' && its.is_material ? 'warning' : 'neutral'" />
        <span>{{ say(its.weight) }}</span>
        <UiButton v-if="mayDecide && its.ways.length > 0" @click="decide">{{ word('answer') }}</UiButton>
      </div>
      <p v-if="!mayDecide && its.state === 'open'" class="quiet">{{ word('mayNot') }}</p>
      <PageSection v-if="settled.length > 0" :title="word('answered')"><FactList :facts="settled" /></PageSection>
      <PageSection :title="word('bothSay')">
        <div class="scrolls" tabindex="0" role="group" :aria-label="word('bothSay')">
          <table>
            <thead><tr><th scope="col">{{ word('field') }}</th><th scope="col">{{ word('counts') }}</th><th scope="col">{{ word('other') }}</th></tr></thead>
            <tbody>
              <tr v-for="one in its.fields" :key="one.field">
                <th scope="row">{{ one.title[locale] ?? one.title.en ?? say(one.title) }}</th>
                <template v-if="one.is_shown"><td><bdi>{{ say(one.counts) ?? word('nothing') }}</bdi></td><td><bdi>{{ say(one.other) ?? word('nothing') }}</bdi></td></template>
                <td v-else colspan="2">{{ word('notShown') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </PageSection>
      <PageSection v-if="mayDecide && its.ways.length > 0" :title="word('which')"><FactList :facts="its.ways.map((way) => ({ key: way.key, label: say(way.title), value: say(way.says), sentence: true }))" /></PageSection>
      <div class="beside">
        <PageSection :title="word('whoSays')"><FactList :facts="[...sides, ...(its.day ? [{ key: 'day', label: word('on'), value: formatDate(its.day, { locale }) }] : []), { key: 'found', label: word('found'), value: moment(its.found_at) }]" /></PageSection>
        <PageSection :title="word('touches')">
          <ul v-if="its.touches.length > 0" class="figures"><li v-for="one in its.touches" :key="one.en">{{ one[locale] ?? one.en }}</li></ul>
          <p v-else class="quiet">{{ word('noFigure') }}</p>
        </PageSection>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin-bottom: 20px; }
.beside { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 0 32px; }
.scrolls { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th, td { padding: 10px 0; padding-inline-end: 16px; text-align: start; vertical-align: top; border-bottom: 1px solid var(--border); font-weight: 500; font-variant-numeric: tabular-nums; }
thead th { font-size: 13px; color: var(--text-muted); }
.figures { margin: 0; padding-inline-start: 18px; line-height: 1.9; }
.quiet { margin: 0 0 16px; color: var(--text-muted); line-height: 1.7; }
</style>
