<script setup>
/* How and when this reader wants to be told, who stands in for them, and which ways are there at all. */
import { computed } from 'vue';
import BriefRhythms from './BriefRhythms.vue';
import CenterRegion from '../CenterRegion.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PlainForm from '../../legal/PlainForm.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.office.settings.${key}`, values);
const read = useStrategyResource(async (ask) => {
    const [settings, people] = await Promise.all([ask('/office/settings'), ask('/office/people')]);

    return { data: { settings: settings.data, people: people.data } };
});
const answer = computed(() => read.data.value?.data ?? null);
const settings = computed(() => answer.value.settings);
const PLACES = ['first', 'second', 'third'];

/** What is kept is answered whole, so the page shows what the server took and not what was pressed. */
async function keep(body) {
    const kept = await center.put('/office/settings', body);
    read.data.value = { data: { ...answer.value, settings: { ...settings.value, ...kept.data } } };

    return kept;
}

const choicesOf = (group, keys) => keys.map((value) => ({ value, label: word(`${group}.${value}`) }));
const people = computed(() => answer.value.people.map(({ id, name }) => ({ value: id, label: name })));
const fields = computed(() => [
    ...PLACES.map((key) => ({ key, type: 'choice', label: word(key), placeholder: word('asWritten'), options: settings.value.sections.map((one) => ({ value: one.key, label: sentenceOf(one.name, locale.value) })) })),
    { key: 'language', type: 'choice', label: word('language'), placeholder: word('languages.none'), options: choicesOf('languages', ['ar', 'en']) },
    { key: 'tells_from', type: 'choice', label: word('tellsFrom'), required: true, options: choicesOf('tells', ['critical', 'high', 'none']) },
    { key: 'paused_until', type: 'date', label: word('paused'), hint: word('pausedHint') },
    { key: 'stand_in_id', type: 'choice', label: word('standIn'), placeholder: word('nobody'), options: people.value },
    { key: 'answer_within_hours', type: 'number', label: word('within'), hint: word('withinHint') },
]);
const held = computed(() => {
    const { puts_first: first, stand_in: standIn, language, tells_from: from, paused_until: paused, answer_within_hours: within } = settings.value;

    return {
        ...Object.fromEntries(PLACES.map((key, at) => [key, first[at] ?? null])), language, tells_from: from, paused_until: paused, answer_within_hours: within,
        stand_in_id: standIn?.may_still_see_it ? standIn.id : null,
    };
});
/** An order of three names at the most. The same one named twice is named once. */
const send = ({ first, second, third, ...body }) => keep({
    ...body, puts_first: [...new Set([first, second, third].filter(Boolean))], stand_in_id: body.stand_in_id ? Number(body.stand_in_id) : null,
});
const gone = computed(() => (settings.value.stand_in && !settings.value.stand_in.may_still_see_it ? word('standInGone', { name: asWritten(settings.value.stand_in.name) }) : null));
const ways = computed(() => settings.value.channels.map((one) => ({
    key: one.key, name: inLocale(one, 'name', locale.value), state: word(one.available ? 'ready' : 'notReady'), tone: one.available ? 'positive' : 'neutral',
    about: [inLocale(one, 'reason', locale.value)].filter(Boolean),
})));
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="answer" class="settings">
      <CenterRegion :title="word('rhythms')" :subtitle="word('rhythmsNote', { zone: settings.zone })"><BriefRhythms :settings="settings" :keep="keep" /></CenterRegion>
      <div class="settings__beside">
      <CenterRegion :title="word('mine')">
        <SaidLines v-if="gone" :said="gone" tone="danger" />
        <PlainForm :action="word('save')" :fields="fields" :held="held" :send="send" :said="word('saved')" />
      </CenterRegion>
      <CenterRegion :title="word('channels')" :subtitle="word('channelsNote')">
        <template #actions><OpenableLink class="settings__way" to="/notifications">{{ word('toNotifications') }}</OpenableLink></template>
        <RowList :rows="ways" />
      </CenterRegion>
      </div>
    </div>
  </ResourceState>
</template>

<style scoped>
.settings, .settings__beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; }
@media (min-width: 1100px) { .settings { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
.settings__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
