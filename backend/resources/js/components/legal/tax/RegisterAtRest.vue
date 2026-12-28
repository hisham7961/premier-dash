<script setup>
/*
 * That a register of this entity is turned off: since when, by whom and why, and every time it was
 * turned off or on.
 *
 * What is recorded in it is read below as before, and is owed as before. A page that only said "off"
 * would be read as "nothing is due", so this says it. Nothing is asked for while the register is on.
 * One record answers for its own register, because it may be another entity's than the one on show.
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { taxLedger as api } from '../../../api/endpoints.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useResting } from '../../../composables/useResting.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The part of the center it is: `taxLedger`, `taxRegistrations` or `filings`. */
    register: { type: String, required: true },
    /** What can still be written on the page it stands on: `nothing`, `liability` or `filed`. */
    still: { type: String, default: 'nothing' },
    /** How its register stands, where a record came with it. */
    of: { type: Object, default: null },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`legal.atRest.${key}`, params);

const resting = useResting(props.register);
const auth = useAuthStore();
/** It is read from the tax figures of the whole entity. */
const rests = computed(() => resting.value && auth.opensWhole('tax_position'));
const answer = useEntityResource(async (entity, signal) => (rests.value && !props.of ? api.registers(entity, signal) : null), () => `${props.register} ${rests.value}`);
const state = computed(() => props.of ?? (answer.data.value?.data ?? []).find(({ key, on }) => key === props.register && !on) ?? null);

const day = (on) => formatDate(on, locale.value);
const since = computed(() => word(state.value.by ? 'sinceBy' : 'since', { on: day(state.value.since), name: asWritten(state.value.by) }));
const history = computed(() => (state.value?.history ?? []).map((one, at) => ({
    key: at,
    line: word('line', { act: inLocale(one.act, 'name', locale.value), whom: asWritten(inLocale(one.decided_for.place ?? one.decided_for, 'name', locale.value)) }),
    when: word(one.by ? 'whenBy' : 'when', { on: day(one.at), name: asWritten(one.by) }),
    reason: one.reason,
})));
</script>

<template>
  <section v-if="state" class="rest" role="status">
    <p class="rest__head"><StatusChip tone="warning" :label="word('off')" /><strong>{{ word('title', { register: asWritten(inLocale(state, 'name', locale)) }) }}</strong></p>
    <p v-if="state.since">{{ isolateFigures(since) }}</p>
    <blockquote v-if="state.reason" dir="auto">{{ state.reason }}</blockquote>
    <p>{{ isolateFigures(inLocale(state.note, 'text', locale)) }} {{ word(`still.${still}`) }}</p>
    <details v-if="history.length > 1">
      <summary>{{ word('history') }}</summary>
      <ol>
        <li v-for="one in history" :key="one.key">
          {{ isolateFigures(one.line) }}
          <span class="rest__when">{{ isolateFigures(one.when) }}</span>
          <bdi v-if="one.reason" class="rest__reason">{{ one.reason }}</bdi>
        </li>
      </ol>
    </details>
  </section>
</template>

<style scoped>
.rest {
    padding: var(--space-4) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
    background: var(--surface);
    border-inline-start: 3px solid var(--warning);
    border-radius: var(--radius-md);
}
.rest > * { max-width: 62ch; margin: 0 0 var(--space-2); }
.rest > :last-child { margin-block-end: 0; }
.rest__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); color: var(--text); }
.rest blockquote { padding-inline-start: var(--space-3); color: var(--text); overflow-wrap: anywhere; border-inline-start: 2px solid var(--border-strong); }
.rest summary { padding-block: var(--space-1); font-weight: 500; cursor: pointer; }
.rest summary:hover { color: var(--text); }
.rest ol { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); }
.rest__when { display: block; font-size: var(--type-0); }
.rest__reason { display: block; color: var(--text); overflow-wrap: anywhere; }
</style>
