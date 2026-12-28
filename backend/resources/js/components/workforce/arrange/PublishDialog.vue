<script setup>
/*
 * Before a draft becomes the house: who gets another desk, who finds none, what the office will do besides, and whether
 * somebody else has arranged it since. Nothing of that is known while it cannot be built.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import FirstFew from '../../FirstFew.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** `useOfficeDraft`'s last answer. */
    draft: { type: Object, required: true },
    /** Who sits at the desk, before and after: `(key) => string | null`. */
    send: { type: Function, required: true },
    /** The version of somebody else that has to be looked at first, or null. */
    since: { type: Object, default: null },
    sinceSays: { type: String, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.publish.${key}`, values);
const { busy, refusals, run, forget } = useAct();
const note = ref('');
watch(() => props.open, (open) => { if (open) { note.value = ''; forget(); } });
const would = computed(() => props.draft.would);
const count = (key, list) => isolateFigures(tn(`workforce.arrange.publish.${key}`, list.length, { n: formatNumber(list.length) }));
const lists = computed(() => [['move', would.value?.move ?? []], ['without', would.value?.without_a_desk ?? []]].filter(([, list]) => list.length > 0));

async function done() {
    if (await run(() => props.send(note.value))) emit('done');
}
</script>

<template>
  <ActDialog :open="open" :title="word('title')" :action="word(since ? 'mine' : 'action')" :body="word('body')" :disabled="would === null" :busy="busy" :refusals="refusals" :holds="note !== ''" @close="emit('close')" @done="done">
    <p v-if="would === null" class="tells tells--warn">{{ word('cannot') }}</p>
    <template v-else>
      <p v-if="since" class="tells tells--warn" role="note">{{ sinceSays }} {{ word('theirsGoes') }} <router-link :to="{ path: '/workforce/rooms/versions', query: { older: draft.from, newer: since.number } }">{{ word('look') }}</router-link></p>
      <p v-if="lists.length === 0" class="tells">{{ word('nobodyMoves') }}</p>
      <section v-for="[key, list] in lists" :key="key" class="who">
        <h3>{{ count(key, list) }}</h3>
        <FirstFew v-slot="{ rows }" :rows="list" :most="6"><ul><li v-for="one in rows" :key="one.key"><WhoLine v-if="one.who" :who="whoOf(one.who)" :size="32" plain /></li></ul></FirstFew>
      </section>
      <ul v-if="would.told.length > 0" class="besides"><li v-for="(one, n) in would.told" :key="n">{{ isolateFigures(inLocale(one, 'text', locale)) }}</li></ul>
    </template>
    <UiField :label="word('note')" :hint="word('noteHint')" for-id="publish-note"><UiInput id="publish-note" v-model="note" dir="auto" maxlength="200" /></UiField>
  </ActDialog>
</template>

<style scoped>
.tells { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.tells--warn { padding: var(--space-2) var(--space-3); border-inline-start: 3px solid var(--warning); background: var(--warning-tint); }
.who { margin-block-end: var(--space-3); }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-figure); }
.who ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr)); gap: var(--space-2) var(--space-4); margin: 0; padding: 0; list-style: none; }
.besides { margin: 0 0 var(--space-3); padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
