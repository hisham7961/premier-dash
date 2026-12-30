<script setup>
/*
 * One scenario as it was kept. In its head stand the figure that decides, how far it may lie to both sides, and what came of it once its days
 * are over, on one drawing. Trying another from it is the act; the rest is quiet. It never changes: another try is another one.
 */
import { computed, ref, watch } from 'vue';
import CaseBlocks from './CaseBlocks.vue';
import CasesDrawn from './CasesDrawn.vue';
import FigureText from '../../ui/FigureText.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RecordHead from '../../layout/RecordHead.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { drawnOf } from '../../../lib/enterprise/whatif.js';
import { formatDateRange } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { unitOf } from '../../../lib/enterprise/figures.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';
import { whatIfModels as api } from '../../../api/whatIfModels.js';

const props = defineProps({ id: { type: Number, required: true }, companies: { type: String, required: true }, known: { type: Array, default: () => [] } });
const emit = defineEmits(['back', 'another', 'gone']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const answer = useResource((signal) => api.scenario(props.id, props.companies, signal));
const one = computed(() => answer.data.value?.data ?? null);
const isBusy = ref(false);
const isForgetting = ref(false);
watch(() => [props.id, props.companies], () => { answer.clear(); answer.load(); }, { immediate: true });
const dialog = useDialog(() => (isForgetting.value ? emit('gone') : answer.load()));

/** For which days it was asked, whose it is, and which one it goes on from. */
const whose = computed(() => inOneLine([
    formatDateRange(one.value.starts_on, one.value.ends_on, locale.value),
    one.value.is_mine ? word('mine') : word('of', { name: one.value.author ?? '' }),
    one.value.follows ? word('followsOn', { name: one.value.follows.name }) : null,
], locale.value));

const drawn = computed(() => (one.value?.is_open ? drawnOf(one.value.blocks, one.value.came) : null));
const came = computed(() => one.value.came.find(({ kind }) => kind === 'table') ?? null);
/** Until its days are over, a sentence says when what came will stand here. */
const waits = computed(() => one.value.came.filter(({ kind }) => kind === 'said').map(({ title, sentences }) => `${said(title)}: ${sentences.map((sentence) => said(sentence.said)).join(' ')}`).join(' '));
const told = computed(() => {
    const its = drawn.value;
    if (its === null) return [];
    const nameOf = (key) => said(came.value.columns.find((column) => column.key === key)?.title);

    return [
        ...(its.came ? [{ key: 'came', label: nameOf('came'), metric: its.came.came, kind: unitOf(its.came.came) }, { key: 'inside', label: nameOf('inside'), value: said(its.came.inside?.said) }] : []),
        ...['careful', 'hopeful'].map((key) => ({ key, label: word(key), metric: its[key], kind: unitOf(its[key]) })),
    ];
});
/** What came holds the three cases of every line already, and the sentence that waits for it stands in the head. */
const below = computed(() => (came.value ? [came.value, ...one.value.blocks.filter(({ key }) => key !== 'cases')] : one.value.blocks));

async function again() {
    isBusy.value = true;
    try {
        useUiStore().toast(said((await api.again(props.id, props.companies)).data.said));
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        isBusy.value = false;
    }
}
const boards = computed(() => props.known.filter(({ id }) => one.value.companies.includes(id)));
const ask = () => { isForgetting.value = false; dialog.ask({
    title: word('board'), body: word('boardHow'), action: word('board'), said: word('boardDone'), held: { company: boards.value[0]?.id ?? one.value.companies[0] },
    fields: boards.value.length > 1 ? [{ key: 'company', type: 'choice', label: word('boardOf'), options: boards.value.map((of) => ({ value: of.id, label: locale.value === 'ar' ? of.name_ar : of.name })), required: true }] : [],
    send: (body) => api.ask(props.id, props.companies, body.company ?? one.value.companies[0]),
}); };
const forget = () => { isForgetting.value = true; dialog.ask({ title: word('forget'), about: one.value.name, body: word('forgetHow'), action: word('forget'), said: word('forgotten'), danger: true, fields: [], send: () => api.forget(props.id, props.companies) }); };
</script>

<template>
  <div class="kept">
    <UiButton variant="ghost" size="sm" @click="emit('back')">{{ word('back') }}</UiButton>
    <ResourceState :resource="answer" :rows="8">
      <template v-if="one">
        <RecordHead :level="2" :hue="drawn?.middle.currency ? 'violet' : 'graphite'" :kind="said(one.question)" :name="one.name" :under="whose" :figure-label="drawn ? said(drawn.title) : null" :told="told">
          <template v-if="drawn" #figure><FigureText :metric="drawn.middle" :kind="unitOf(drawn.middle)" /></template>
          <template v-if="drawn && waits" #says>{{ waits }}</template>
          <template v-if="drawn" #course><CasesDrawn :drawn="drawn" /></template>
          <template v-if="one.is_open" #acts>
            <UiButton variant="primary" @click="emit('another', one)">{{ word('another') }}</UiButton>
            <OpenableLink v-for="decision in one.decisions" :key="decision.id" :to="decision.link">{{ word('decision') }}</OpenableLink>
            <UiButton v-if="one.decisions.length === 0 && auth.can('strategy.view')" variant="ghost" @click="ask">{{ word('board') }}</UiButton>
            <UiButton variant="ghost" :loading="isBusy" @click="again">{{ word('again') }}</UiButton>
            <UiButton v-if="one.is_mine" variant="ghost" @click="forget">{{ word('forget') }}</UiButton>
          </template>
        </RecordHead>
        <p v-if="one.description" class="kept__for"><bdi>{{ one.description }}</bdi></p>
        <NothingYet v-if="!one.is_open" :text="said(one.closed)" />
        <template v-else>
          <CaseBlocks is-tried :blocks="below" />
          <p class="kept__method">{{ said(one.method) }}</p>
        </template>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.kept { display: flex; flex-direction: column; gap: var(--space-4); min-inline-size: 0; }
.kept > :first-child { align-self: flex-start; }
.kept__for, .kept__method { margin: 0; line-height: var(--leading-body); }
.kept__method { color: var(--text-3); font-size: var(--type-1); }
</style>
