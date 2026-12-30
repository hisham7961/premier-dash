<script setup>
/*
 * The way to work as a road with its stops: at each stand those who wait there, by face and name, with what is in the way of the next
 * stop. A stretch where nobody stands is hatched. The first who waits for a yes of the reader stands on the signal, because the road
 * goes on there today.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { whoIs } from '../../../lib/workforce/studio.js';

/** `stages` of `GET studio`. */
const props = defineProps({ stages: { type: Array, required: true }, title: { type: String, required: true }, grips: { type: Object, default: () => ({}) } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.stage.${key}`, values);
const nameOf = (one) => inLocale(one.employee, 'name', locale.value);

/** Nothing is said of what comes next where the server did not look at it. */
function says({ next }) {
    if (!next) return null;
    if (next.in_the_way.length > 1) return tn('workforce.studio.stage.lacks', next.in_the_way.length, { first: saidIn(next.in_the_way[0], locale.value) });
    if (next.in_the_way.length === 1) return saidIn(next.in_the_way[0], locale.value);

    return next.you_may ? word(`yours.${next.to}`) : word('others', { rights: formatList(next.takes.map((one) => inLocale(one, 'name', locale.value)), locale.value) });
}
const isYours = ({ next }) => Boolean(next?.you_may) && next.in_the_way.length === 0;
/** The furthest who is ready is nearest to working, so that one is the first to be taken on. */
const first = computed(() => [...props.stages].reverse().flatMap(({ employees }) => employees).find(isYours)?.version.id ?? null);
const about = (one) => [one.is_new ? null : word('later', { n: one.version.number }), one.since ? word('since', { when: formatDate(one.since, locale.value) }) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
</script>

<template>
  <Piece as="section" class="road ink" hue="ink" :grips="grips" :aria-label="title">
    <header class="road__head"><h2>{{ title }}</h2><p v-if="$slots.default"><slot /></p></header>
    <ol class="road__stops">
      <li v-for="stop in stages" :key="stop.key" class="stop" :class="{ 'stop--empty': stop.count === 0 }">
        <div class="stop__head"><h3>{{ t(`workforce.parts.states.deployment.${stop.key}`) }}</h3><span class="stop__count big"><FigureText :value="stop.count" kind="count" /></span></div>
        <p v-if="stop.count === 0" class="stop__nobody">{{ t(`workforce.studio.none.${stop.key}`) }}</p>
        <FirstFew v-else v-slot="{ rows }" :rows="stop.employees" :most="5">
          <ul>
            <li v-for="one in rows" :key="one.employee.id">
              <OpenableLink class="stands" :class="{ 'stands--first on-signal': one.version.id === first }" :to="`/workforce/studio/versions/${one.version.id}`">
                <span class="sr-only">{{ word(one.version.may.includes('write') ? 'goOn' : 'open') }}: </span>
                <WhoFace :who="whoIs(one.employee)" :size="52" />
                <span class="stands__words">
                  <strong><bdi>{{ nameOf(one) }}</bdi></strong>
                  <span class="stands__title">{{ inLocale(one.employee, 'title', locale) }}</span>
                  <span v-if="says(one)" class="stands__says" :class="{ 'stands__says--yours': isYours(one) }">{{ isolateFigures(says(one)) }}</span>
                  <small>{{ isolateFigures(about(one)) }}</small>
                </span>
              </OpenableLink>
            </li>
          </ul>
        </FirstFew>
      </li>
    </ol>
  </Piece>
</template>

<style scoped>
.road { container-type: inline-size; display: grid; align-content: start; gap: var(--space-5); padding: var(--space-6); }
.road__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-5); }
.road :is(h2, h3, p) { margin: 0; line-height: var(--leading-body); }
.road h2 { font-size: var(--type-3); font-weight: var(--weight-name); }
.road__head p { font-size: var(--type-1); color: var(--text-2); }
.road ol, .road ul { margin: 0; padding: 0; list-style: none; }
.road__stops { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) 0; }
.stop { position: relative; padding-block-start: var(--space-5); min-width: 0; }
/* The road itself: full where somebody stands, hatched where nobody does. */
.stop::before { content: ''; position: absolute; inset-block-start: 4px; inset-inline: 0; block-size: 8px; background: var(--sky); }
.stop--empty::before { background: repeating-linear-gradient(135deg, var(--hatch) 0 3px, transparent 3px 7px); }
.stop::after { content: ''; position: absolute; inset-block-start: 0; inset-inline-start: 0; inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: var(--sky); box-shadow: 0 0 0 4px var(--tile); }
.stop--empty::after { box-sizing: border-box; background: var(--tile); border: 4px solid var(--hatch); }
/* The count stands with the name it belongs to: at the far end of its stretch it would be read with the next stop. */
.stop__head { display: flex; align-items: baseline; gap: var(--space-3); margin-block: var(--space-2) var(--space-3); }
.stop h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.stop__count { font-size: var(--figure-large); line-height: var(--leading-tight); }
.stop--empty .stop__count { color: var(--text-3); }
.stop__nobody { font-size: var(--type-1); color: var(--text-3); }
.stop ul { display: grid; gap: var(--space-1); margin-inline: calc(var(--space-3) * -1); }
.stands { display: grid; grid-template-columns: 52px minmax(0, 1fr); gap: var(--space-4); align-items: start; padding: var(--space-3); border-radius: var(--corner-inner); color: var(--text); text-decoration: none; }
.stands:hover { background: var(--up); }
.stands--first, .stands--first:hover { background: var(--lime); }
.stands__words { display: grid; min-width: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.stands__words strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.stands__title, .stands small { font-size: var(--type-0); color: var(--text-3); }
.stands__says { margin-block: var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.stands__says--yours { color: var(--text); font-weight: var(--weight-name); }
@container (min-width: 620px) { .stop { padding-inline-end: var(--space-4); } .stop ul { margin-inline-end: 0; } .road__stops { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (min-width: 1000px) { .road__stops { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>
