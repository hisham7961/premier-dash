<script setup>
/*
 * Whether a file somebody holds is one of the copies that left this room, and through whose link.
 *
 * The file stays on this computer. What is sent is its digest, which this browser works out, or
 * which can be typed where the browser does not.
 */
import { computed, ref } from 'vue';
import FactList from '../FactList.vue';
import FileField from '../FileField.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { digestOf } from '../../../lib/dataRoom.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `(sha256) => Promise`: the proof of this room. */
    ask: { type: Function, required: true },
});

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const file = ref(null);
const typed = ref('');
const answer = ref(null);
/** This browser could not read the file's digest, so it has to be typed. */
const byHand = ref(false);

async function chosen(picked) {
    file.value = picked;
    answer.value = null;
    const digest = await digestOf(picked);
    byHand.value = digest === null;
    if (digest === null) return;

    typed.value = digest;
    await look();
}

const look = () => run(async () => {
    const digest = typed.value.trim().toLowerCase();
    if (!/^[0-9a-f]{64}$/.test(digest)) throw Object.assign(new Error(), { payload: { message: t('legal.room.proof.notADigest'), message_ar: t('legal.room.proof.notADigest') } });

    answer.value = await props.ask(digest);
});

const said = computed(() => answer.value?.data.asked_about ?? null);
const facts = computed(() => [
    { key: 'through', label: t('legal.room.proof.through'), value: said.value.through },
    { key: 'at', label: t('legal.room.proof.at'), value: said.value.at && formatDateTime(said.value.at, locale.value) },
    { key: 'how', label: t('legal.room.proof.how'), value: said.value.at && t(said.value.taken_away ? 'legal.room.proof.saved' : 'legal.room.proof.read'), sentence: true },
    {
        key: 'paper',
        label: t('legal.room.proof.paper'),
        value: said.value.document && t('legal.room.proof.version', { title: titleOf(said.value.document, locale.value) ?? t('legal.document.nameWithheld'), version: formatNumber(said.value.document.version, { locale: locale.value }) }),
        sentence: true,
    },
]);
</script>

<template>
  <div class="proof">
    <p class="proof__note">{{ t('legal.room.proof.body') }}</p>
    <FileField id="room-proof-file" :model-value="file" @update:model-value="chosen" />
    <p v-if="byHand" class="proof__note">{{ t('legal.room.proof.byHand') }}</p>
    <form class="proof__form" @submit.prevent="look">
      <UiField :label="t('legal.room.proof.digest')" for-id="room-proof-digest" class="proof__digest">
        <UiInput id="room-proof-digest" v-model="typed" dir="ltr" autocomplete="off" spellcheck="false" maxlength="64" />
      </UiField>
      <UiButton type="submit" variant="secondary" :loading="busy" :disabled="typed.trim() === ''">{{ t('legal.room.proof.look') }}</UiButton>
    </form>
    <RefusalNote :reasons="refusals" />
    <div v-if="said" class="proof__answer" role="status">
      <p :class="`proof__says--${said.says.key}`">{{ inLocale(said.says, 'text', locale) }}</p>
      <FactList v-if="said.document" :facts="facts" />
    </div>
  </div>
</template>

<style scoped>
.proof {
    display: grid;
    gap: var(--space-3);
    padding: var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.proof__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.proof__form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-2); }
.proof__digest { flex: 1 1 18rem; min-width: 0; }
.proof__answer { padding-block-start: var(--space-3); border-block-start: 1px solid var(--border); }
.proof__answer > p { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); }
.proof__answer > .proof__says--left_by { color: var(--warning-text); }
</style>
