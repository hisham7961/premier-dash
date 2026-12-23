<script setup>
/* Putting a paper of this entity in a room, and what the guest may do with it. */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ChoiceList from '../guardrails/ChoiceList.vue';
import PickField from '../PickField.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { plainNumber, UNCHOSEN } from '../../../lib/formFields.js';
import { useAct } from '../../../composables/useAct.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    entity: { type: Number, required: true },
    /** `meta` of the room: what may be allowed, how many copies at most, and which files can be shared. */
    meta: { type: Object, required: true },
    /** `(body) => Promise` */
    send: { type: Function, required: true },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();
const search = useChoices().paper(props.entity).search;
const asked = ref({});

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    asked.value = { document_id: '', allows: 'view', download_limit: '1' };
}, { immediate: true });

const uses = computed(() => props.meta.choices.allows.map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value), body: inLocale(one, 'means', locale.value) })));

async function put() {
    if (['', null, UNCHOSEN].includes(asked.value.document_id)) {
        refusals.value = [t('legal.form.needed', { fields: t('legal.room.paper.which') })];

        return;
    }

    let answer = null;
    const { download_limit: limit, ...body } = asked.value;
    if (!await run(async () => { answer = await props.send(body.allows === 'download' ? { ...body, download_limit: plainNumber(limit) } : body); })) return;

    emit('done', answer);
    emit('close');
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.room.paper.putIn')"
    :body="isolateFigures(t('legal.room.paper.putInBody', { kinds: formatList(meta.can_be_shared.map((kind) => kind.toUpperCase()), locale) }))"
    :action="t('legal.room.paper.putIn')"
    :busy="busy"
    :refusals="refusals"
    @close="emit('close')"
    @done="put"
  >
    <UiField :label="t('legal.room.paper.which')" for-id="room-paper" required :hint="t('legal.adviser.ask.whichHint')">
      <PickField id="room-paper" v-model="asked.document_id" :search="search" />
    </UiField>
    <ChoiceList v-model="asked.allows" :legend="t('legal.room.paper.allows')" :options="uses" />
    <UiField v-if="asked.allows === 'download'" :label="t('legal.room.paper.limit')" for-id="room-limit" required :hint="isolateFigures(t('legal.room.paper.limitHint', { most: formatNumber(meta.most_downloads, { locale }) }))">
      <UiInput id="room-limit" v-model="asked.download_limit" inputmode="numeric" numeric />
    </UiField>
  </ActDialog>
</template>
