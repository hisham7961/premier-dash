<script setup>
/* When a guardian looks again and what brings it to look, with the act that has it look now. One that is off says what turning it on costs, and the act is that. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useGuardAct } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    guardian: { type: Object, required: true },
    /** What it takes a day, in a sentence. */
    cost: { type: String, default: '' },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done', 'settings']);
const { t, locale } = useI18n();
const { center, mayPrepare, mayAdminister } = useGuardAct();
const word = (key, values) => t(`strategy.guard.guardian.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const one = computed(() => props.guardian);
const looks = computed(() => (mayPrepare.value && one.value.is_on && !one.value.is_waiting_to_look ? [{ key: 'look', label: word('look'), main: true, said: word('looks') }] : []));
const isLit = computed(() => looks.value.length > 0 || (!one.value.is_on && mayAdminister.value));
const lastWas = computed(() => [word('lastWas', { why: said(one.value.latest.because_said) }), one.value.latest.state === 'done' ? null : said(one.value.latest.state_said)].filter(Boolean).join(' '));
const leads = computed(() => {
    if (!one.value.is_on) return word('off');
    if (one.value.is_waiting_to_look) return t('strategy.guard.guardians.waiting');

    return one.value.next_look_at ? formatDate(one.value.next_look_at, locale.value) : t('strategy.parts.notKnown');
});
</script>

<template>
  <Tile v-bind="onSignal(isLit)" class="next" :title="word(one.is_on ? 'next' : 'state')" :wide="12" :grips="grips">
    <p class="next__leads">{{ leads }}<small v-if="one.is_on && !one.is_waiting_to_look && one.next_look_at">{{ formatTime(one.next_look_at, locale) }}</small></p>
    <p v-if="!one.is_on">{{ isolateFigures([word('offBody'), cost].filter(Boolean).join(' ')) }}</p>
    <template v-else>
      <p v-if="one.heard_since">{{ t('strategy.guard.guardians.heard') }}</p>
      <p v-if="one.is_late"><strong>{{ t('strategy.guard.guardians.lateOne') }}</strong> {{ t('strategy.guard.guardians.lateBody') }}</p>
      <p v-if="one.latest">{{ lastWas }}</p>
    </template>
    <div class="next__acts">
      <DecisionBar :acts="looks" :act="() => center.post(`/guard/guardians/${one.key}/look`)" :about="said(one.name)" @done="emit('done')" />
      <UiButton v-if="!one.is_on && mayAdminister" size="sm" variant="primary" @click="emit('settings')">{{ word('turnItOn') }}</UiButton>
      <OpenableLink class="next__way" :to="{ path: '/strategy/incidents', query: { guardian: one.key } }">{{ word('incidents') }}</OpenableLink>
    </div>
  </Tile>
</template>

<style scoped>
.next p { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.next .next__leads { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next__leads small { display: block; font-size: var(--type-3); font-weight: var(--weight-text); }
.next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: auto; }
.next__way { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
