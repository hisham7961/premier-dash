<script setup>
/*
 * What the reader lets the assistant see and use, and what each of it is for: a thread runs from every permission to the skills
 * that need it, whole where it is ticked and broken where it is not. What a change does stands beside the button before it is saved.
 */
import { computed, ref, watch } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import Threads from '../../Threads.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The permissions as the server offers them: `{ permission, name, says, opens, allowed, open_work }`. */
    offered: { type: Array, required: true },
    allowedAt: { type: String, default: null },
    /** Takes the whole list of what is ticked. */
    send: { type: Function, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.assistant.${key}`, values);

const held = computed(() => props.offered.filter(({ allowed }) => allowed).map(({ permission }) => permission));
const ticked = ref([]);
watch(held, (now) => { ticked.value = [...now]; }, { immediate: true });
const isTicked = ({ permission }) => ticked.value.includes(permission);
const tick = (one, on) => { ticked.value = on ? [...ticked.value, one.permission] : ticked.value.filter((its) => its !== one.permission); };

const called = (one) => asWritten(inLocale(one, 'name', locale.value));
const usedFor = (one) => word('usedFor', { skills: formatList(one.opens.map((its) => saidIn(its, locale.value)), locale.value) });
const skills = computed(() => [...new Map(props.offered.flatMap(({ opens }) => opens).map((its) => [its.en, its])).values()].map((its) => ({
    key: its.en, name: saidIn(its, locale.value), isWhole: props.offered.filter(({ opens }) => opens.some(({ en }) => en === its.en)).every(isTicked),
})));
const links = computed(() => props.offered.flatMap((one) => one.opens.map(({ en }) => ({ from: one.permission, to: `skill:${en}`, isDone: isTicked(one) }))));

const given = computed(() => props.offered.filter((one) => !one.allowed && isTicked(one)));
const taken = computed(() => props.offered.filter((one) => one.allowed && !isTicked(one)));
const isChanged = computed(() => given.value.length + taken.value.length > 0);
/** A piece of work that stands on two of them is cancelled once, so the numbers are told one by one and not added up. */
const cancels = computed(() => taken.value.filter(({ open_work: open }) => open > 0).map((one) => tn('workforce.talk.assistant.cancels', one.open_work, { name: called(one) })));
const saves = useAct();
const save = () => saves.run(() => props.send(ticked.value));
</script>

<template>
  <Tile :title="word('allows')">
    <p v-if="offered.length === 0" class="sees__none">{{ word('nothingToAllow') }}</p>
    <form v-else class="sees" @submit.prevent="save">
      <p class="sees__note">{{ word('allowsNote') }}</p>
      <Threads v-slot="{ isWide }" :links="links" :columns="3" :least="240" :label="word('allows')">
        <div class="sees__both" :class="{ 'sees__both--drawn': isWide && skills.length > 0 }">
          <fieldset>
            <legend class="sr-only">{{ word('legend') }}</legend>
            <label v-for="one in offered" :key="one.permission" class="sees__one" :data-node="one.permission">
              <input type="checkbox" :checked="isTicked(one)" @change="tick(one, $event.target.checked)" />
              <span class="sees__name" data-mark="from">{{ called(one) }}</span>
              <span class="sees__says">{{ inLocale(one, 'says', locale) }} <span :class="{ 'sr-only': isWide && one.opens.length > 0 }">{{ one.opens.length > 0 ? usedFor(one) : word('readsOnly') }}</span></span>
            </label>
          </fieldset>
          <div v-if="isWide && skills.length > 0" class="sees__skills" aria-hidden="true">
            <p>{{ word('skills') }}</p>
            <ul><li v-for="its in skills" :key="its.key" :data-node="`skill:${its.key}`" :class="{ 'is-whole': its.isWhole }">{{ its.name }}</li></ul>
          </div>
        </div>
      </Threads>
      <RefusalNote :reasons="saves.refusals.value" />
      <div class="sees__do" :class="{ 'is-changed': isChanged }">
        <div v-if="isChanged" class="sees__change" role="status">
          <p v-if="given.length > 0">{{ word('gives', { names: formatList(given.map(called), locale) }) }}</p>
          <p v-if="taken.length > 0">{{ word('takes', { names: formatList(taken.map(called), locale) }) }}</p>
          <p v-for="line in cancels" :key="line" class="sees__cancels">{{ isolateFigures(line) }}</p>
        </div>
        <p v-else-if="allowedAt" class="sees__since">{{ isolateFigures(word('since', { when: formatDateTime(allowedAt, locale) })) }}</p>
        <div v-if="isChanged" class="sees__acts">
          <UiButton variant="ghost" @click="ticked = [...held]">{{ word('undo') }}</UiButton>
          <UiButton type="submit" variant="primary" :loading="saves.busy.value">{{ word('save') }}</UiButton>
        </div>
      </div>
    </form>
  </Tile>
</template>

<style scoped>
.sees, .sees fieldset { display: grid; grid-template-columns: minmax(0, 1fr); min-inline-size: 0; margin: 0; padding: 0; border: 0; }
.sees { gap: var(--space-4); }
.sees p { margin: 0; overflow-wrap: anywhere; }
.sees__note, .sees__since, .sees__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.sees__none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.sees fieldset { gap: var(--space-1); }
.sees__one { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0 var(--space-3); padding-block: var(--space-3); cursor: pointer; }
.sees__one input { inline-size: 22px; block-size: 22px; margin: 0; align-self: center; accent-color: var(--bone); }
.sees__name { justify-self: start; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.sees__says { grid-column: 2; max-inline-size: 68ch; margin-block-start: var(--space-1); }
.sees__both--drawn { display: grid; grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); gap: calc(var(--space-8) * 2); }
.sees__both--drawn .sees__one { padding-inline-end: var(--space-4); }
.sees__skills { display: grid; grid-template-rows: auto minmax(0, 1fr); }
.sees__skills p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); inline-size: 100%; }
.sees__skills ul { display: grid; align-content: space-evenly; gap: var(--space-3); inline-size: 100%; margin: 0; padding: 0; list-style: none; }
.sees__skills li { display: flex; align-items: center; min-height: 48px; padding: var(--space-2) var(--space-4); border: 1.5px dashed var(--text-3); border-radius: var(--corner-inner); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-2); transition: background-color var(--time-quick), color var(--time-quick); }
.sees__skills .is-whole { border: 1.5px solid var(--teal-hue); background: var(--teal-hue); color: var(--teal-on); }
.sees__do { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-5); }
.is-changed { position: sticky; inset-block-end: var(--space-3); padding: var(--space-4); border-radius: var(--corner-inner); background: var(--up); z-index: 1; }
.sees__change { flex: 1 1 20rem; display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.sees__cancels { font-weight: var(--weight-name); color: var(--coral-ink); }
.sees__acts { display: flex; gap: var(--space-2); }
</style>
