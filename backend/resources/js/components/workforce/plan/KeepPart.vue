<script setup>
/* Asking for the work a plan describes. It becomes a project, and nothing of it begins before somebody who may says yes. */
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import FoldedPart from '../../legal/FoldedPart.vue';
import FormFields from '../../legal/FormFields.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { PRIORITIES } from '../../../lib/workforce/plans.js';
import { refusedFields } from '../../../lib/refusals.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    request: { type: String, required: true },
    known: { type: Object, required: true },
    /** The request is no longer the one the plan was made of. */
    held: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.chief.keep.${key}`);
const office = useWorkforceApi();
const router = useRouter();
const { busy, refusals, error, run } = useAct();
const people = ref([]);

const fields = computed(() => [
    { key: 'title', type: 'text', label: word('name'), wide: true },
    { key: 'due_on', type: 'date', label: word('due') }, { key: 'look_on', type: 'date', label: word('look'), hint: word('lookHint') },
    { key: 'expected_outcome', type: 'long', label: word('expected') },
    ...(people.value.length > 0 ? [{ key: 'responsible', type: 'choice', label: word('responsible'), hint: word('responsibleHint'), options: people.value }] : []),
    { key: 'priority', type: 'choice', label: word('priority'), options: PRIORITIES.map((value) => ({ value, label: t(`workforce.work.priority.${value}`) })) },
    { key: 'begins', type: 'yes_no', label: word('begins'), wide: true },
]);
const values = ref(reactive(openWith(fields.value)));
const refused = computed(() => (error.value ? refusedFields(error.value, fields.value, locale.value) : { fields: {}, rest: [] }));
/** What stands under its box is not said again at the foot. */
const others = computed(() => (Object.keys(refused.value.fields).length > 0 ? refused.value.rest : refusals.value));

onMounted(async () => {
    // Without the names the box is not there, and whoever asks answers for it.
    const answer = await office.get('/whom').catch(() => null);
    people.value = (answer?.data ?? []).filter(({ being }) => being === 'human').map((one) => ({ value: one.id, label: asWritten(inLocale(one, 'name', locale.value)) }));
    if (people.value.length > 0) values.value = { responsible: '', ...values.value };
});

async function keep() {
    let answer = null;
    if (!await run(async () => { answer = await office.post('/projects', { request: props.request, known: props.known, ...sendable(fields.value, values.value) }); })) return;

    useUiStore().toast(word(answer.meta?.stood_there ? 'stoodThere' : 'kept'), answer.meta?.stood_there ? 'info' : 'success');
    router.push(answer.data.to);
}
</script>

<template>
  <form class="keep" @submit.prevent="keep">
    <FoldedPart :label="word('more')" :says="word('moreSays')"><FormFields v-model="values" :fields="fields" :errors="refused.fields" /></FoldedPart>
    <RefusalNote :reasons="others" />
    <div class="keep__foot">
      <UiButton type="submit" variant="primary" :loading="busy" :disabled="held">{{ word('send') }}</UiButton>
      <p>{{ held ? t('workforce.chief.ask.changed') : word('says') }}</p>
    </div>
  </form>
</template>

<style scoped>
.keep { --table-inset: 0px; --table-ground: transparent; display: grid; gap: var(--space-3); max-width: 46rem; }
.keep__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.keep__foot p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
