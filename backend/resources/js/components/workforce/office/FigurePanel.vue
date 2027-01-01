<script setup>
/*
 * Whoever is chosen in the picture: who it is, how they stand and why, what they do with the steps that were
 * done, what comes next, what came out, who stands over them, and what the reader may do. All of it is one
 * answer of the server, and every act goes through the page or the dialog that has it.
 */
import { computed, ref, watch } from 'vue';
import FirstFew from '../../FirstFew.vue';
import GiveWork from '../work/GiveWork.vue';
import LevelNote from '../shared/LevelNote.vue';
import MarkSign from '../../office/MarkSign.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import ProgressBar from '../../ProgressBar.vue';
import ResourceState from '../../ResourceState.vue';
import RestDialog from '../shared/RestDialog.vue';
import SideCard from './SideCard.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StopDialog from '../shared/StopDialog.vue';
import StepsOf from './StepsOf.vue';
import UiButton from '../../UiButton.vue';
import WhoFace from '../shared/WhoFace.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { handsOf, signOf, whoIs } from '../../../lib/workforce/office.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The figure of the picture; the panel is another one for another figure. */
    figure: { type: Object, required: true },
    zone: { type: String, default: undefined },
    /** The picture is old, and so is what stands here. */
    old: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'changed']);

const { t, tn, locale } = useI18n();
const ui = useUiStore();
const word = (key, values) => t(`workforce.office.panel.${key}`, values);
const resource = useWorkforceResource((ask) => ask(`/figures/${props.figure.id}`));
watch(() => JSON.stringify([props.figure.state, props.figure.since, props.figure.doing, props.figure.waiting]), () => resource.load());

const told = computed(() => resource.data.value?.data ?? null);
const who = computed(() => whoIs(props.figure));
const name = computed(() => inLocale(who.value, 'name', locale.value));
const about = computed(() => [inLocale(who.value, 'title', locale.value), inLocale(who.value, 'department', locale.value)].filter(Boolean));
const doing = computed(() => props.figure.doing);
const hands = computed(() => handsOf(props.figure));
/** What did not succeed or is done cannot be paused any more. */
const isOver = computed(() => ['failed', 'done'].includes(props.figure.state));
const isCounted = computed(() => Number.isInteger(doing.value?.steps_known) && doing.value.steps_known > 0);
/** The picture has no count for whoever waits, where the answer has the steps themselves: they are told by their list. */
const noSteps = computed(() => !resource.isLoading.value && (told.value?.steps ?? []).length === 0);
const others = computed(() => (told.value?.doing ?? []).filter(({ id }) => id !== doing.value?.order));
const lines = computed(() => [['next', others.value], ['heldUp', (told.value?.held_up ?? []).filter(({ id }) => id !== doing.value?.order)], ['done', told.value?.done ?? []]].filter(([, list]) => list.length > 0));
const over = computed(() => ['manager', 'reviewer', 'answers_for_it'].map((key) => ({ key, who: told.value?.[key] ?? null })).filter((one) => one.who !== null));
const spent = computed(() => (told.value?.cost ? ['actual', 'estimated'].flatMap((key) => told.value.cost[key].map((one) => ({ ...one, key }))) : []));

/** What waits for somebody: a decision, an answer, a result to look at. It stands right under how they stand, and before all else. */
const asks = computed(() => {
    if (told.value === null && resource.isLoading.value && props.figure.state === 'waiting_approval') return [{ key: 'due', isDue: true }];
    const list = (told.value?.approvals ?? []).map((one) => ({ key: `a${one.id}`, to: one.to, word: 'decide', isFirst: true }));
    if (props.figure.state === 'waiting_answer' && doing.value?.to) list.push({ key: 'answer', to: doing.value.to, word: 'answer', isFirst: true });

    return [...list, ...(told.value?.reviews ?? []).map((one) => ({ key: `r${one.id}`, to: one.to, word: one.is_yours ? 'reviewYours' : one.what === 'gives' ? 'reviewGives' : 'reviewGets', isFirst: one.is_yours, order: one.order }))];
});
/** Lime goes to what waits for the reader, and to talking only where nothing does. */
const first = computed(() => asks.value.filter(({ isFirst, isDue }) => isFirst || isDue));
/** What is only to be looked at stands among the other acts. */
const looks = computed(() => asks.value.filter((one) => !first.value.includes(one)));
/** Several ways of one name say which piece of work each is about, or their number where that is not told. */
function called(one) {
    const alike = asks.value.filter((other) => other.word === one.word);
    if (alike.length < 2) return word(one.word);
    const work = [doing.value && { ...doing.value, id: doing.value.order }, ...['doing', 'held_up', 'done'].flatMap((key) => told.value?.[key] ?? [])].find((of) => of && of.id === one.order);

    return `${word(one.word)}: ${(work && inLocale(work, 'title', locale.value)) || formatNumber(alike.indexOf(one) + 1)}`;
}
/** What the server says that this reader may do with them. */
const may = (act) => props.figure.may.includes(act);
const deployment = computed(() => (props.figure.being === 'ai' ? Number(props.figure.id.slice(1)) : null));
const opened = ref(null);
/** The piece of work an act was opened for. It stays that one while the picture goes on. */
const held = ref(null);
function openFor(act) {
    held.value = { order: doing.value.order, title: doing.value.title, seen: told.value?.work?.seen ?? 0 };
    opened.value = act;
}
const movedOn = computed(() => (doing.value?.order === held.value?.order ? null : word('movedOn', { name: name.value })));
const mayCallOff = computed(() => doing.value !== null && told.value?.work?.order === doing.value.order && told.value.work.may.includes('cancel'));
const office = useWorkforceApi();
async function callOff(why) {
    const { order, seen } = held.value;
    try {
        return await office.post(`/orders/${order}/cancel`, { seen, why });
    } catch (error) {
        if (error.status === 409) {
            await resource.load();
            emit('changed');
            if (told.value?.work?.order === order) held.value = { ...held.value, seen: told.value.work.seen };
        }
        throw error;
    }
}
const talk = () => ui.openAsk({ kind: 'workforce_employee', id: deployment.value, label: name.value });
function changed() {
    resource.load();
    emit('changed');
}
</script>

<template>
  <SideCard :title="t(`workforce.parts.being.${figure.being === 'ai' ? 'ai' : 'human'}`)" closes @close="emit('close')">
    <div class="who">
      <WhoFace :who="who" :size="76" />
      <div class="who__words">
        <p class="who__name"><OpenableName :to="figure.to"><bdi>{{ name }}</bdi></OpenableName></p>
        <p class="who__about"><bdi v-for="one in about" :key="one">{{ one }}</bdi></p>
        <p class="who__state"><MarkSign :sign="signOf(figure)" :size="16" />{{ saidIn(figure.said, locale) }}</p>
      </div>
    </div>
    <ul v-if="first.length > 0" class="asks"><li v-for="one in first" :key="one.key"><span v-if="one.isDue" class="asks__due" /><OpenableLink v-else class="asks__way" :to="one.to">{{ isolateFigures(called(one)) }}</OpenableLink></li></ul>
    <div v-if="may('talk') || may('give_work') || looks.length > 0" class="acts">
      <UiButton v-if="may('talk')" size="sm" :variant="first.length > 0 ? 'secondary' : 'primary'" @click="talk">{{ word('talk') }}</UiButton>
      <UiButton v-if="may('give_work')" size="sm" @click="opened = 'give'">{{ word('give') }}</UiButton>
      <OpenableLink v-for="one in looks" :key="one.key" class="acts__look" :to="one.to">{{ isolateFigures(called(one)) }}</OpenableLink>
    </div>
    <section v-if="doing" class="part">
      <h3>{{ word(figure.is_at_work ? 'task' : 'taskOf') }}</h3>
      <p class="part__lead"><OpenableName :to="doing.to"><bdi>{{ doing.title }}</bdi></OpenableName></p>
      <template v-if="isCounted"><ProgressBar :percent="(doing.steps_done / doing.steps_known) * 100" :height="7" aria-hidden="true" /></template>
      <p v-if="doing.steps_said" class="part__small">{{ isolateFigures(saidIn(doing.steps_said, locale)) }}</p>
      <p v-else-if="noSteps" class="part__small">{{ t('workforce.parts.steps.unknown') }}</p>
      <p v-if="doing.step" class="part__now">{{ word('now') }} <bdi>{{ saidIn(doing.step, locale) }}</bdi></p>
    </section>
    <p v-else-if="hands === 'nothing' || hands === 'waiting'" class="part part__small">{{ hands === 'nothing' ? word('nothing') : isolateFigures(tn('workforce.office.panel.waiting', figure.waiting)) }}</p>
    <p v-if="figure.why" class="why">{{ isolateFigures(saidIn(figure.why, locale)) }}</p>
    <SinceWhen v-if="figure.since || figure.last_heard" class="when" :since="figure.since" :heard="figure.last_heard" :zone="zone" :stale="old" />
    <p v-if="figure.elsewhere" class="why">{{ isolateFigures(saidIn(figure.elsewhere, locale) ?? '') }}</p>

    <ResourceState :resource="resource" :rows="3">
      <div v-if="told">
        <section v-if="told.gathering" class="part"><h3>{{ word('meeting') }}</h3><p class="part__lead"><OpenableName :to="told.gathering.to"><bdi>{{ told.gathering.subject ?? word('meetingClosed') }}</bdi></OpenableName></p></section>
        <StepsOf v-if="told.steps.length > 0" class="part" :steps="told.steps" />
        <section v-for="[key, list] in lines" :key="key" class="part">
          <h3>{{ word(key) }}</h3>
          <FirstFew v-slot="{ rows }" :rows="list" :most="3"><ul class="lines"><li v-for="one in rows" :key="one.id"><OpenableName :to="one.to"><bdi>{{ one.title }}</bdi></OpenableName><small>{{ saidIn(one.stage_said, locale) }}<template v-if="one.why">{{ locale === 'ar' ? '، ' : ', ' }}{{ saidIn(one.why, locale) }}</template></small></li></ul></FirstFew>
        </section>
        <section v-if="told.timeline.length > 0" class="part">
          <h3>{{ word('timeline') }}</h3>
          <FirstFew v-slot="{ rows }" :rows="told.timeline" :most="5"><ol class="time"><li v-for="one in rows" :key="one.seq"><time :datetime="one.at">{{ formatDateTime(one.at, locale, zone) }}</time><span>{{ isolateFigures(saidIn(one.said, locale)) }}<bdi v-if="one.title">{{ one.title }}</bdi></span></li></ol></FirstFew>
        </section>
        <section v-if="over.length > 0 || told.level" class="part">
          <h3>{{ word('over') }}</h3>
          <dl class="over"><div v-for="one in over" :key="one.key"><dt>{{ word(one.key) }}</dt><dd><WhoLine :who="one.who" :size="28" /></dd></div></dl>
          <LevelNote v-if="told.level" :level="told.level" />
        </section>
        <section v-if="told.cost" class="part">
          <h3>{{ word('cost') }}</h3>
          <p v-for="one in spent" :key="`${one.key}${one.currency}`" class="part__small"><MoneyText :value="one.amount" :currency="one.currency" /> {{ word(`spent.${one.key}`) }}</p>
          <p v-if="spent.length === 0" class="part__small">{{ word('spent.none') }}</p>
          <p v-if="told.cost.unknown" class="part__small">{{ typeof told.cost.unknown === 'number' ? isolateFigures(tn('workforce.office.panel.spent.unknown', told.cost.unknown)) : word('spent.notAll') }}</p>
        </section>
      </div>
    </ResourceState>

    <template v-if="may('pause') || mayCallOff" #foot>
      <div class="rests">
        <UiButton v-if="may('pause')" size="sm" variant="ghost" @click="opened = 'pause'">{{ word('pause') }}</UiButton>
        <UiButton v-if="may('pause') && doing && !isOver" size="sm" variant="ghost" @click="openFor('rest')">{{ word('pauseWork') }}</UiButton>
        <UiButton v-if="mayCallOff" size="sm" variant="danger-quiet" @click="openFor('stop')">{{ word('stop') }}</UiButton>
      </div>
    </template>

    <GiveWork v-if="opened === 'give'" :to="figure.id" @close="opened = null" @done="opened = null; changed()" />
    <RestDialog v-else-if="opened === 'pause'" scope="employee" :target="deployment" :name="name" @close="opened = null" @done="opened = null; changed()" />
    <StopDialog v-else-if="opened === 'stop'" kind="work" :name="held.title" :note="movedOn" :send="callOff" @close="opened = null" @done="opened = null; changed()" />
    <RestDialog v-else-if="opened === 'rest'" scope="run" :target="held.order" :name="held.title" :note="movedOn" @close="opened = null" @done="opened = null; changed()" />
  </SideCard>
</template>

<style scoped>
.who { display: flex; align-items: center; gap: var(--space-4); }
.who__words { display: grid; gap: var(--space-1); min-width: 0; }
.who__words p, .why, .part p { margin: 0; }
.who__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.part__lead :deep(a), .lines :deep(a) { display: inline-flex; align-items: center; min-block-size: 24px; }
.who__name :deep(a), .part :deep(a) { color: inherit; text-decoration: underline; text-decoration-color: var(--hq-line); text-underline-offset: 3px; }
.who__name :deep(a:hover), .part :deep(a:hover) { text-decoration-color: currentColor; }
.who__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
.who__state { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.why { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.when { margin-block-start: var(--space-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.acts__look { display: inline-flex; align-items: center; min-height: 32px; padding: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-word); color: var(--text); text-decoration: none; background: var(--control); border-radius: var(--corner-pill); }
.acts__look:hover { background: var(--control-lit); }
.acts__look:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.part { display: grid; gap: var(--space-2); margin-block-start: var(--space-4); }
.part h3 { margin: 0; font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--hq-muted); }
.part__lead { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.part__small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
.part__now { font-size: var(--type-1); line-height: var(--leading-body); }
.asks { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.asks li:empty { display: none; }
.asks__way, .asks__due { display: flex; align-items: center; justify-content: center; min-height: 44px; padding: var(--space-2) var(--space-4); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-lead); text-align: center; color: var(--on-accent); background: var(--accent); border-radius: var(--corner-pill); text-decoration: none; }
.asks__due { background: var(--hq-tint); }
.asks__way:hover { box-shadow: inset 0 0 0 2px var(--hq-ink); }
.asks__way:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.rests { display: flex; flex-wrap: wrap; gap: 0; margin-inline: calc(-1 * var(--space-3)); }
.lines { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lines li { display: grid; overflow-wrap: anywhere; }
.lines small { font-size: var(--type-0); color: var(--hq-muted); }
.time { display: grid; margin: 0; padding: 0; list-style: none; }
.time li { position: relative; display: grid; gap: 0; padding: 0 0 var(--space-3); padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.time li::before { content: ''; position: absolute; inset-block-start: var(--space-2); inset-inline-start: 0; width: 8px; height: 8px; border-radius: var(--corner-pill); background: var(--hq-lead); }
.time li:not(:last-child)::after { content: ''; position: absolute; inset-block: var(--space-5) 0; inset-inline-start: 3.5px; width: 1px; background: var(--hq-line); }
.time time { font-size: var(--type-0); color: var(--hq-muted); text-align: start; justify-self: start; }
.time bdi { display: block; color: var(--hq-muted); overflow-wrap: anywhere; }
.over { display: grid; gap: var(--space-2); margin: 0; }
.over dt { font-size: var(--type-0); color: var(--hq-muted); }
.over dd { margin: var(--space-1) 0 0; }
</style>
