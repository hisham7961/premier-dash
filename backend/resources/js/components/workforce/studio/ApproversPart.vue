<script setup>
/* Who approves employees whose field weighs most: law, audit, finance. Until somebody is named, whoever governs the office does. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.approvers.${key}`, values);
const office = useWorkforceApi();
const resource = useWorkforceResource((ask) => ask('/studio/approvers'));
const now = computed(() => resource.data.value?.data ?? null);
const own = (row) => inLocale(row, 'name', locale.value);
const dialog = useDialog(() => resource.load());

const name = (field) => dialog.ask(async () => {
    const { data } = await office.get('/studio/approvers/candidates');

    return {
        title: word('nameTitle', { field: own(field) }), body: word('nameBody'), action: word('name'), said: word('isNamed'),
        fields: [
            { key: 'user_id', type: 'choice', label: word('who'), options: data.map((one) => ({ value: String(one.id), label: one.name })), required: true, wide: true },
            { key: 'because', type: 'long', label: word('because'), required: true },
        ],
        send: ({ user_id: who, because }) => office.post('/studio/approvers', { field: field.key, user_id: Number(who), because }),
    };
}, `name ${field.key}`);
const end = (one, field) => dialog.ask({ title: word('endTitle', { name: asWritten(own(one.person)), field: own(field) }), body: word('endBody'), action: word('end'), said: word('isEnded'), danger: true, send: () => office.post(`/studio/approvers/${one.id}/end`) }, `end ${one.id}`);
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="word('note')" :resource="resource" :rows="3">
    <ul class="fields">
      <li v-for="field in now.fields" :key="field.key">
        <h3>{{ own(field) }}</h3>
        <div v-for="one in field.people" :key="one.id" class="fields__one">
          <WhoLine :who="{ ...one.person, being: 'human', id: `u${one.person.id}` }" :size="36" />
          <UiButton v-if="one.may.includes('end')" size="sm" variant="ghost" :aria-label="`${word('end')}: ${own(one.person)}`" @click="end(one, field)">{{ word('end') }}</UiButton>
          <p v-if="!one.can" class="fields__cannot">{{ word('cannot') }}</p>
          <p><bdi>{{ one.because }}</bdi> <small>{{ isolateFigures(word('by', { name: own(one.named_by) ?? '', when: formatDate(one.named_at, locale) })) }}</small></p>
        </div>
        <p v-if="field.people.length === 0" class="fields__none"><span aria-hidden="true" />{{ word('nobody') }}</p>
        <UiButton v-if="now.may.includes('name')" size="sm" :loading="dialog.opening.value === `name ${field.key}`" :aria-label="`${word('name')}: ${own(field)}`" @click="name(field)">{{ word('name') }}</UiButton>
      </li>
    </ul>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.fields { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap: var(--space-4) var(--space-5); }
.fields > li { display: grid; align-content: start; justify-items: start; gap: var(--space-3); min-width: 0; }
.fields :is(h3, p) { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.fields h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.fields__none { display: flex; align-items: center; gap: var(--space-3); font-size: var(--type-1); color: var(--text-3); }
/* The chair nobody sits on yet. */
.fields__none span { inline-size: 36px; block-size: 36px; border-radius: var(--corner-pill); background: repeating-linear-gradient(135deg, var(--hatch) 0 3px, transparent 3px 7px); }
.fields__one { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-2); inline-size: 100%; font-size: var(--type-1); }
.fields__one p { grid-column: 1 / -1; }
.fields__one small { display: block; font-size: var(--type-0); color: var(--text-3); }
.fields__one .fields__cannot { color: var(--warning-text); }
</style>
