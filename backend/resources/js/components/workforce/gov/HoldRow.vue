<script setup>
/* Something that was put to rest: what, whether it was asked for or has come to rest, what still runs and what is held for it, why, by whom, and how it was let go on. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { heldAs, hereOf, nameOf } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/workforce/cost.js';

const props = defineProps({
    hold: { type: Object, required: true },
    /** On a block of colour: the name and the act, and what is told of it opens. */
    short: Boolean,
    /** Who lifts it stands once under all of them. */
    lifterSaid: Boolean,
});
defineEmits(['lift']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.hold.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);
const called = computed(() => nameOf(props.hold.about, locale.value) ?? (props.hold.about ? word('number', { n: String(props.hold.about.id) }) : null));
/** What still runs or is still held while it comes to rest is told openly, on a block of colour as well: it is not at rest yet. */
const goesOn = computed(() => {
    const one = props.hold;

    return [
        one.still_running > 0 ? tn('workforce.gov.hold.still', one.still_running, { n: formatNumber(one.still_running, { locale: locale.value }) }) : null,
        Number(one.in_flight?.amount ?? 0) > 0 ? word('inFlight', { amount: written(one.in_flight.amount, one.in_flight.currency, locale.value) }) : null,
    ].filter(Boolean);
});
const lines = computed(() => {
    const one = props.hold;
    const said = (key, who, at) => (at ? word(who ? key : `${key}Nobody`, { name: asWritten(who?.name), when: when(at) }) : null);

    return [
        said('askedBy', one.asked_by, one.asked_at),
        ...(props.short ? [] : goesOn.value),
        one.confirmed_at ? word('confirmed', { when: when(one.confirmed_at) }) : null,
        said('liftedBy', one.lifted_by, one.lifted_at),
    ].filter(Boolean);
});
</script>

<template>
  <li class="hold" :class="{ 'hold--short': short }">
    <div class="hold__words">
      <p class="hold__name">
        <OpenableName v-if="called && hold.about.to" class="hold__called" :to="hereOf(hold.about.to)"><bdi>{{ called }}</bdi></OpenableName><bdi v-else-if="called" class="hold__called">{{ called }}</bdi>
        <span :class="{ hold__called: !called }">{{ nameOf(hold.scope, locale) }}</span>
      </p>
      <p class="hold__state"><span>{{ nameOf(hold.kind, locale) }}</span> <StateMark of="hold" :state="hold.state" :class="{ 'sr-only': short && hold.state === 'rests' }" /></p>
      <p v-if="hold.why"><bdi>{{ hold.why }}</bdi></p>
      <template v-if="short"><p v-for="one in goesOn" :key="one">{{ isolateFigures(one) }}</p></template>
      <details v-if="short && lines.length > 0"><summary>{{ word('details') }}</summary><p v-for="one in lines" :key="one">{{ isolateFigures(one) }}</p></details>
      <template v-else><p v-for="one in lines" :key="one" class="hold__quiet">{{ isolateFigures(one) }}</p></template>
      <p v-if="hold.lifted_why" class="hold__quiet"><bdi>{{ hold.lifted_why }}</bdi></p>
      <p v-if="hold.state !== 'lifted' && hold.may.length === 0 && !lifterSaid" class="hold__quiet">{{ word(hold.office_id === null ? 'liftedElsewhere' : hold.lifting_takes_a_reason ? 'liftedByWhoGoverns' : 'liftedByOthers') }}</p>
    </div>
    <UiButton v-if="hold.may.includes('lift')" size="sm" :aria-label="`${word('lift')}: ${heldAs(hold, locale)}`" @click="$emit('lift')">{{ word('lift') }}</UiButton>
  </li>
</template>

<style scoped>
.hold { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; }
.hold__words { flex: 1 1 260px; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.hold p { margin: 0; overflow-wrap: anywhere; }
.hold__name, .hold__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.hold__called { font-weight: var(--weight-name); }
.hold .hold__quiet { font-size: var(--type-1); color: var(--text-muted); }
.hold--short + .hold--short { border-block-start: 1px solid currentColor; }
.hold--short .hold__name { font-size: var(--type-2); }
.hold--short .hold__quiet { color: inherit; }
.hold summary { display: inline-flex; align-items: center; min-block-size: 32px; }
</style>
