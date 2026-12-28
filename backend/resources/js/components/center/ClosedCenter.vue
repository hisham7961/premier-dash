<script setup>
/*
 * Why no page of the center stands here: it is off, it is off for this company, the reader holds only
 * some of its books, no company is theirs, or a page of several companies waits for somebody to name them.
 */
import { computed, ref } from 'vue';
import OpenableLink from '../legal/OpenableLink.vue';
import SeveralCompanies from './SeveralCompanies.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    why: { type: String, required: true }, // off | offForOne | part | notPermitted | none | choose
    /** What is in view, a store of `centerInView.js`. */
    store: { type: Object, required: true },
    /** Where the center is turned on. */
    settings: { type: String, required: true },
    /** Whether this reader may turn it, where the center says so. Otherwise whoever can open the settings may. */
    turns: { type: Boolean, default: undefined },
    /** Keys of this center for what it says otherwise than every other, by the key that is replaced. */
    own: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const opens = useOpenable();
const choosing = ref(false);

const called = computed(() => ({ company: props.store.company === null ? '' : asWritten(inLocale(props.store.company, 'name', locale.value)) }));
const mayTurn = computed(() => (props.turns ?? true) && opens(props.settings) !== null);

const say = (key) => t(props.own[key] ?? `strategy.web.${key}`, called.value);

const said = computed(() => ({
    off: ['off', 'closed.offTitle', 'closed.offBody'],
    offForOne: ['off', 'closed.offForOneTitle', mayTurn.value ? 'closed.offForOneBody' : 'closed.offForOneAskBody'],
    part: ['forbidden', 'closed.partTitle', 'closed.partBody'],
    // Only where the center has words of its own for it.
    notPermitted: ['forbidden', 'closed.notPermittedTitle', 'closed.notPermittedBody'],
    none: ['empty', 'closed.noneTitle', 'closed.noneBody'],
    choose: ['empty', 'several.chooseTitle', 'several.chooseBody'],
}[props.why]));
</script>

<template>
  <StateBlock :state="said[0]" page :title="say(said[1])" :body="say(said[2])">
    <OpenableLink v-if="['off', 'offForOne'].includes(why) && mayTurn" class="closed__way" :to="settings">{{ t('strategy.web.closed.toSettings') }}</OpenableLink>
    <UiButton v-if="why === 'choose'" size="sm" variant="primary" @click="choosing = true">{{ t('strategy.web.several.choose') }}</UiButton>
    <SeveralCompanies v-if="choosing" :store="store" @close="choosing = false" />
  </StateBlock>
</template>

<style scoped>
.closed__way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
</style>
