<script setup>
/*
 * The towers of several companies beside each other. On black every company is a lane, and every matter of it a capsule in the colour of how it
 * stands, under the question it answers. Then the matters where the companies part, each company under its own name, which stays in sight while
 * they are read; those that stand alike everywhere are one line that opens. Nothing is added up over them and no company is put in order.
 */
import { computed, ref, watch } from 'vue';
import FactValue from '../FactValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import StandMark from './StandMark.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import { countryName } from '../../../lib/countries.js';
import { directionOf, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { linesOfTheGroup, STANDS, standOf } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const props = defineProps({ days: { type: Number, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.group.${key}`, values);
const { scope } = useStrategyView();

const page = ref(1);
watch(() => JSON.stringify(scope.value), () => { page.value = 1; }, { flush: 'sync' });
const read = useStrategyResource((ask) => ask('/office/tower', { days: props.days, page: page.value }), { also: () => [props.days, page.value] });
const answer = computed(() => read.data.value);
const isOne = computed(() => (answer.value?.meta.last_page ?? 1) === 1);

const STATES = Object.keys(STANDS);
const LETTERS = { ar: 'أبجدهوزحطي', en: 'ABCDEFGHIJ' };
const nameOf = (company) => inLocale(company, 'name', locale.value);
const asked = computed(() => (answer.value?.data.questions ?? []).map(({ key, name }) => ({ key, name: sentenceOf(name, locale.value) })));
/** Each with a letter that stands for it where its whole name has no room. It is a sign and no rank. */
const companies = computed(() => (answer.value?.data.companies ?? []).map(({ company, state, failed, made_at: at, cards }, n) => ({
    key: String(company.id), letter: LETTERS[locale.value]?.[n] ?? String(n + 1), name: nameOf(company), to: `/strategy?entity=${company.id}`, hasFailed: state === 'failed',
    about: [company.country ? countryName(company.country, locale.value) : null, state === 'failed' ? word('failed') : word('madeAt', { at: formatDateTime(at, locale.value) }), failed > 0 ? tn('strategy.office.group.partsFailed', failed) : null].filter(Boolean).join('. '),
    lanes: asked.value.map((question) => {
        const own = cards.filter((card) => card.question === question.key).map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), state: standOf(card) })).sort((one, other) => STATES.indexOf(one.state) - STATES.indexOf(other.state));

        return { ...question, cards: own, says: `${question.name} ${formatList(own.map((one) => `${one.name}: ${t(`current.states.${one.state}`)}`), locale.value)}` };
    }),
})));

/** One that could not be asked stands like nobody, and neither do those of another page: only of these may it be said that they stand alike. */
const answered = computed(() => companies.value.filter(({ hasFailed }) => !hasFailed));
const isEvery = computed(() => isOne.value && answered.value.length === companies.value.length);

/** What a matter came to, where its sentence does not say it already: three in order, one late and one not known are five goals. */
const heldBeside = (card, says) => (card?.figure ? { figure: card.figure } : card?.count && !says.match(/\d[\d,.]*/g)?.some((one) => Number(one.replace(/[,.]$|,/g, '')) === card.count) ? { count: card.count } : null);

/** Every matter with what each company says to it. They part where one stands otherwise than another, or has nothing of it at all. */
const matters = computed(() => asked.value.flatMap((question) => linesOfTheGroup(question.key, answer.value.data.companies, (card) => sentenceOf(card.title, locale.value)).map((line) => {
    const cells = companies.value.map((company) => {
        const card = line.facts[company.key];

        const says = card ? sentenceOf(card.said, locale.value) ?? line.label : word(company.hasFailed ? 'failed' : 'noCard');

        return { company, card, state: card ? standOf(card) : null, says, held: heldBeside(card, says) };
    });
    const stands = new Set(cells.filter(({ company }) => !company.hasFailed).map(({ state }) => state));

    return { key: line.key, label: line.label, question: question.key, cells, alike: answered.value.length > 1 && stands.size === 1 ? [...stands][0] : null };
})));
const apart = computed(() => asked.value.map((question) => ({ ...question, matters: matters.value.filter((one) => one.question === question.key && one.alike === null) })).filter(({ matters: own }) => own.length > 0));
const alike = computed(() => STATES.map((state) => ({ state, matters: matters.value.filter((one) => one.alike === state) })).filter(({ matters: own }) => own.length > 0)
    .map((one) => ({ ...one, label: `${t(`current.states.${one.state}`)}: ${formatList(one.matters.map(({ label }) => label), locale.value)}` })));
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="answer" class="group">
      <Tile rank="lead" :title="word('title')" :wide="12">
        <NothingYet v-if="companies.length === 0" :text="t('strategy.parts.region.empty')" />
        <template v-else>
          <div class="lanes" :style="{ '--asks': asked.length }">
            <div class="lanes__head" aria-hidden="true"><span /><span v-for="one in asked" :key="one.key">{{ one.name }}</span></div>
            <article v-for="company in companies" :key="company.key" class="lane">
              <header><b class="letter" aria-hidden="true">{{ company.letter }}</b><div><h3><OpenableName :to="company.to"><bdi>{{ company.name }}</bdi></OpenableName></h3><p>{{ isolateFigures(company.about) }}</p></div></header>
              <div v-for="one in company.lanes" :key="one.key" class="lane__asks" role="img" :aria-label="one.says">
                <small>{{ one.name }}</small>
                <i v-for="card in one.cards" :key="card.key" :class="[`is-${card.state}`, `hue-${STANDS[card.state]}`]" :title="card.name" />
              </div>
            </article>
          </div>
          <ul class="legend"><li v-for="state in STATES" :key="state"><StandMark :state="state" named />{{ t(`current.states.${state}`) }}</li></ul>
          <p class="group__none">{{ word('note') }}</p>
        </template>
      </Tile>

      <div v-if="matters.length > 0" class="matters" :style="{ '--companies': companies.length }" :class="{ 'is-many': companies.length > 3 }">
        <div class="who" aria-hidden="true"><span class="who__space" /><span v-for="company in companies" :key="company.key" class="who__one"><b class="letter">{{ company.letter }}</b><bdi>{{ company.name }}</bdi></span></div>
        <section v-for="question in apart" :key="question.key" class="ask">
          <h2>{{ question.name }}</h2>
          <ul>
            <li v-for="matter in question.matters" :key="matter.key" class="matter">
              <h3>{{ matter.label }}</h3>
              <p v-for="cell in matter.cells" :key="cell.company.key" class="cell" :class="{ 'is-nothing': !cell.card }">
                <b class="letter" aria-hidden="true">{{ cell.company.letter }}</b><span class="sr-only">{{ cell.company.name }}</span>
                <StandMark v-if="cell.card" :state="cell.state" :named="cell.state !== 'plain'" /><span v-if="cell.card && cell.state !== 'plain'" class="cell__stands">{{ t(`current.states.${cell.state}`) }}</span><FactValue v-if="cell.held" class="cell__held" :fact="cell.held" />
                <OpenableLink v-if="cell.card?.link" :to="cell.card.link" :aria-label="`${matter.label}: ${cell.company.name}`"><bdi :dir="directionOf(cell.says, locale)">{{ isolateFigures(cell.says) }}</bdi></OpenableLink>
                <span v-else>{{ isolateFigures(cell.says) }}</span>
              </p>
            </li>
          </ul>
        </section>
        <section v-if="alike.length > 0" class="ask ask--alike">
          <h2>{{ word(isEvery ? 'alikeTitle' : 'alikeAnswered') }}</h2>
          <FoldedPart v-for="one in alike" :key="one.state" :label="one.label">
            <ul>
              <li v-for="matter in one.matters" :key="matter.key" class="matter">
                <h3>{{ matter.label }}</h3>
                <p v-for="cell in matter.cells" :key="cell.company.key" class="cell"><b class="letter" aria-hidden="true">{{ cell.company.letter }}</b><span class="sr-only">{{ cell.company.name }}</span><FactValue v-if="cell.held" class="cell__held" :fact="cell.held" /><OpenableLink v-if="cell.card?.link" :to="cell.card.link" :aria-label="`${matter.label}: ${cell.company.name}`">{{ isolateFigures(cell.says) }}</OpenableLink><span v-else>{{ isolateFigures(cell.says) }}</span></p>
              </li>
            </ul>
          </FoldedPart>
        </section>
      </div>
      <TablePager v-if="!isOne" :meta="answer.meta" @page="page = $event" />
      <p v-if="answer.data.left_out.length > 0" class="group__none group__left">{{ word('leftOut', { names: formatList(answer.data.left_out.map(({ company }) => nameOf(company)), locale) }) }}</p>
    </div>
  </ResourceState>
</template>

<style scoped>
.group { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.group > :nth-child(n) { grid-column: 1 / -1; }
.group__none { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.group__left { margin: 0; padding-inline: var(--space-5); }
.letter { flex: none; display: inline-grid; place-items: center; inline-size: 26px; block-size: 26px; border-radius: var(--corner-mark); background: var(--control); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-lead); line-height: var(--leading-tight); }

.lanes { display: grid; gap: var(--space-5); }
.lanes__head { display: none; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
.lane { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-3) var(--space-4); }
.lane header { grid-column: 1 / -1; display: flex; gap: var(--space-3); }
.lane h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.lane h3 :deep(a) { color: inherit; text-decoration: none; }
.lane h3 :deep(a:hover) { text-decoration: underline; }
.lane header p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lane__asks { display: flex; flex-wrap: wrap; align-content: start; gap: var(--space-1); }
.lane__asks small { inline-size: 100%; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
.lane__asks i { inline-size: 14px; block-size: 34px; border-radius: var(--corner-pill); background: var(--hue); }
.lane__asks .is-plain { opacity: 0.55; }
.lane__asks .is-unknown { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 5px); box-shadow: inset 0 0 0 1px var(--hatch); }
.legend { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: var(--space-5) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.legend li { display: flex; align-items: center; gap: var(--space-2); }

.matters { display: grid; gap: var(--space-2); }
.who { position: sticky; inset-block-start: 0; z-index: 3; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-4); border-radius: var(--corner-tile); background: var(--tile); box-shadow: 0 1px 0 var(--line); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
.who__space { display: none; }
.who__one { display: flex; align-items: center; gap: var(--space-2); min-inline-size: 0; }
.who__one bdi { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.ask { padding: var(--space-4); border-radius: var(--corner-tile); background: var(--tile); }
.ask h2 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.ask ul { margin: 0; padding: 0; list-style: none; }
.matter { display: grid; gap: var(--space-2) var(--space-5); padding-block: var(--space-3); border-block-end: 1px solid var(--line); }
.matter:last-child { border: 0; }
.matter h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-word); }
.cell { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.cell > :deep(.stand) { margin-block-start: var(--space-1); }
.cell__stands { flex: none; color: var(--text); font-weight: var(--weight-word); }
.cell__held { flex: none; font-weight: var(--weight-name); color: var(--text); }
.cell :deep(a) { color: inherit; text-decoration: none; }
.cell :deep(a:hover) { color: var(--text); text-decoration: underline; }
.is-nothing { color: var(--text-3); }
.cell .letter { inline-size: 22px; block-size: 22px; font-size: var(--type-0); }
@media (min-width: 1000px) {
    .lanes__head { display: grid; }
    .lanes__head, .lane { grid-template-columns: minmax(0, 1.5fr) repeat(var(--asks), minmax(0, 1fr)); gap: var(--space-5); }
    .lane { align-items: center; }
    .lane header { grid-column: auto; }
    .lane__asks { align-content: center; }
    .lane__asks small { display: none; }
    .lane__asks i { inline-size: 18px; block-size: 52px; }
    .ask, .who { padding-inline: var(--space-5); }
}
@media (min-width: 720px) {
    .matters:not(.is-many) :is(.who, .matter) { display: grid; grid-template-columns: minmax(0, 11rem) repeat(var(--companies), minmax(0, 1fr)); align-items: start; gap: var(--space-2) var(--space-5); }
    .matters:not(.is-many) .who { align-items: center; }
    .matters:not(.is-many) .who__space { display: block; }
    .matters:not(.is-many) .cell .letter { display: none; }
}
</style>
