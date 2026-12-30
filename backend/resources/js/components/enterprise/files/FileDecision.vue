<script setup>
/*
 * What becomes of a file, beside what it holds. One that waits is decided here, on lime: what has to be settled first is settled
 * at this place, then the points somebody has to stand for with their reason, then taking it in or leaving it. One that is done
 * tells its course, by whom and why, with the way back under it.
 */
import { computed, reactive, ref, watch } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isClean, isFigure, isUnderWay } from '../../../lib/enterprise/files.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    /** Why the last press was refused. */
    refusals: { type: Array, default: () => [] },
    /** The columns can be explained from here: what no first line shows. */
    explains: Boolean,
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['take', 'look', 'let-go', 'undo', 'explain']);
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const said = (one) => isolateFigures(inLanguage(locale.value, one.text, one.text_ar));
const at = (moment) => formatDateTime(moment, locale.value);
const may = (act) => props.file.may.includes(act);
const of = (level) => props.file.findings.filter((one) => one.level === level);

const stops = computed(() => of('stops'));
const asks = computed(() => of('asks'));
const waits = computed(() => props.file.state.key === 'looked');
const isYours = computed(() => ['take', 'let_go'].some(may));
const confirmed = ref([]);
const because = ref('');
const given = reactive({});
watch(() => props.file.digest, () => { confirmed.value = []; });
watch(() => props.file.given, (now) => { Object.assign(given, now); }, { immediate: true });
const mayTake = computed(() => asks.value.every(({ code }) => confirmed.value.includes(code)) && (asks.value.length === 0 || because.value.trim() !== ''));
const choosesAccount = computed(() => props.file.accounts.length > 1 && waits.value);
const fillsIn = computed(() => props.file.asked.length > 0 && waits.value);
const wordsOf = ({ words }) => words.map((one) => ({ value: one.key, label: named(one) }));

const look = computed(() => {
    const { state } = props.file;
    if (isUnderWay(props.file)) return { hue: 'aqua' };
    if (isYours.value) return onSignal(true);

    return { hue: { stopped: 'amber', taken: 'teal' }[state.key] ?? 'graphite' };
});
/** Nothing has to be settled: its course stands here with the step that is next. */
const clean = computed(() => isClean(props.file));
/** Its course from the day it was brought, each with who and why. */
const course = computed(() => {
    const { looked, taken, undone, because: why, undone_because: whyBack } = props.file;

    return [{ key: 'brought', by: looked }, { key: 'taken', by: taken, why }, { key: 'undone', by: undone, why: whyBack }].filter(({ by }) => by).concat(clean.value ? [{ key: 'taken', isNext: true }] : []);
});
</script>

<template>
  <Tile class="decides" v-bind="look" :title="named(file.state)" :wide="12" :grips="grips">
    <p v-if="isUnderWay(file)" class="decides__says">{{ word(`working.${file.state.key}`) }}</p>
    <p v-else-if="file.why" class="decides__says">{{ said(file.why) }}</p>
    <p v-else-if="file.state.key === 'let_go'" class="decides__says">{{ word('letGoSaid') }}</p>

    <section v-if="stops.length > 0" class="decides__part">
      <h3>{{ word('stops') }}</h3>
      <p v-for="one in stops" :key="one.code + one.text" class="decides__first">{{ said(one) }}</p>
    </section>

    <section v-if="choosesAccount" class="decides__part">
      <h3>{{ word('accounts') }}</h3>
      <div class="acts"><UiButton v-for="one in file.accounts" :key="one.account ?? ''" :disabled="busy || one.account === null" @click="emit('look', { account: one.account })">{{ one.hint ? word('accountEnding', { hint: one.hint }) : word('unknownAccount') }} <bdi v-if="one.currency">{{ one.currency }}</bdi></UiButton></div>
    </section>

    <form v-if="fillsIn" class="decides__part" @submit.prevent="emit('look', { given: { ...given } })">
      <h3>{{ word('given') }}</h3>
      <UiField v-for="one in file.asked" :key="one.key" :label="named(one)" :for-id="`given-${one.key}`">
        <UiSelect v-if="one.type === 'one_of'" :id="`given-${one.key}`" v-model="given[one.key]" :placeholder="t('enterprise.files.shape.choose')" :options="wordsOf(one)" />
        <UiInput v-else :id="`given-${one.key}`" v-model="given[one.key]" :type="one.type === 'day' ? 'date' : 'text'" :numeric="isFigure(one)" />
      </UiField>
      <div class="acts"><UiButton type="submit" :variant="may('take') ? 'secondary' : 'primary'" :loading="busy">{{ word('lookAgain') }}</UiButton></div>
    </form>

    <section v-if="asks.length > 0" class="decides__part">
      <h3>{{ word('asks') }}</h3>
      <ul>
        <li v-for="one in asks" :key="one.code + one.text">
          <label v-if="may('take')" class="ask"><input v-model="confirmed" type="checkbox" :value="one.code" /><span>{{ said(one) }}</span></label>
          <template v-else>{{ said(one) }}</template>
        </li>
      </ul>
      <UiField v-if="may('take')" :label="word('because')" :hint="word('becauseHint')" for-id="because" required><UiTextArea id="because" v-model="because" :rows="2" /></UiField>
    </section>

    <ol v-if="(!waits || clean) && course.length > 0" class="course" :aria-label="word('course')">
      <li v-for="one in course" :key="one.key" :class="{ 'is-next': one.isNext }">
        <i aria-hidden="true" />
        <div><h3>{{ word(one.isNext ? 'take' : one.key) }}</h3><p v-if="one.isNext">{{ word('clean') }}</p><template v-else><p v-if="one.by.by"><bdi>{{ one.by.by }}</bdi></p><p><bdi>{{ at(one.by.at) }}</bdi></p></template><p v-if="one.why" class="course__why"><bdi dir="auto"><q>{{ one.why }}</q></bdi></p></div>
      </li>
    </ol>

    <div v-if="refusals.length > 0" class="wrong" role="alert"><p v-for="line in refusals" :key="line">{{ line }}</p></div>
    <div v-if="may('take') || may('let_go') || may('undo') || explains" class="acts acts--end">
      <UiButton v-if="may('take')" variant="primary" :loading="busy" :disabled="!mayTake" @click="emit('take', { acknowledged: confirmed, ...(asks.length > 0 ? { because } : {}) })">{{ word(file.state.key === 'stopped' ? 'continue' : 'take') }}</UiButton>
      <UiButton v-if="explains" :disabled="busy" @click="emit('explain')">{{ t('enterprise.files.shape.title') }}</UiButton>
      <UiButton v-if="may('let_go')" :disabled="busy" @click="emit('let-go')">{{ word('letGo') }}</UiButton>
      <UiButton v-if="may('undo')" :disabled="busy" @click="emit('undo')">{{ word('undo') }}</UiButton>
    </div>
    <p v-if="isYours && file.kept_until" class="until">{{ isolateFigures(word('keptUntil', { when: at(file.kept_until) })) }}</p>
  </Tile>
</template>

<style scoped>
.decides p { margin: 0; }
.decides p.decides__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.decides__part { display: grid; gap: var(--space-3); }
.decides :is(.decides__says, .decides__part, .course, .wrong) + :is(.decides__part, .course, .wrong) { margin-block-start: var(--space-5); }
h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.decides p.decides__first { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.ask { display: flex; gap: var(--space-3); align-items: start; min-block-size: 28px; cursor: pointer; }
.ask input { flex: none; inline-size: 20px; block-size: 20px; margin: 0; accent-color: var(--on); }
.course { display: grid; margin: 0; padding: 0; list-style: none; }
.course li { position: relative; display: grid; grid-template-columns: 22px minmax(0, 1fr); gap: var(--space-3); padding-block-end: var(--space-5); }
.course li:last-child { padding-block-end: 0; }
.course i { z-index: 1; inline-size: 22px; block-size: 22px; border: 5px solid var(--on); border-radius: var(--corner-pill); }
.course li:last-child:not(.is-next) i { background: var(--on); }
.course .is-next i { border-style: dashed; border-width: 3px; }
.course li:not(:last-child)::before { content: ''; position: absolute; inset-block: 22px 0; inset-inline-start: 9px; inline-size: 4px; background: var(--on); }
.course p { font-size: var(--type-1); line-height: var(--leading-body); }
.course p.course__why { margin-block-start: var(--space-2); font-size: var(--type-2); overflow-wrap: anywhere; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.acts--end { margin-block-start: var(--space-5); }
.wrong { padding-inline-start: var(--space-3); border-inline-start: 4px solid var(--on); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.decides p.until { margin-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
