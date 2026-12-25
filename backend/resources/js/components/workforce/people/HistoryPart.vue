<script setup>
/* Everything that was done to an employee in this office: what, by whom, when and why, the latest first. */
import { ref, shallowRef, watch } from 'vue';
import EventLine from '../shared/EventLine.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const office = useWorkforceApi();
const { busy, run } = useAct();
const at = `/deployments/${props.one.id}/history`;
const read = useWorkforceResource((ask) => ask(at));
const events = shallowRef([]);
const more = ref(false);
watch(() => read.data.value, (answer) => { events.value = answer?.data ?? []; more.value = answer?.meta.more ?? false; }, { immediate: true });

const earlier = () => run(async () => {
    const { data, meta } = await office.get(at, { before: events.value.at(-1).seq });
    events.value = [...events.value, ...data];
    more.value = meta.more;
});
</script>

<template>
  <WorkforceRegion :title="word('history')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('historyNone')">
    <EventLine :events="events" :most="events.length" />
    <UiButton v-if="more" :loading="busy" @click="earlier">{{ word('earlier') }}</UiButton>
  </WorkforceRegion>
</template>
