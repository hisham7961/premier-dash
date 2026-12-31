<script setup>
/*
 * Theirs beside ours on one scale: our price is the heavy line down the middle, and each of theirs reaches from it as far as it lies below
 * or above. Every pair stands on the basis both share, so the distances of different offers may be looked at together. The names stand on the
 * other side of the line, where nothing is drawn.
 *
 *     <BesideOurs :groups="[{ key, name, to, note, rows: [{ key, name, percent, isUnchecked, to }] }]" />
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiIcon from '../../UiIcon.vue';
import { distanceOf, wayOf } from '../../../lib/strategy/rivals.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ groups: { type: Array, required: true }, label: { type: String, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.compare.${key}`, values);
const all = computed(() => props.groups.flatMap(({ rows }) => rows.map(({ percent }) => Number(percent))));
const below = computed(() => Math.max(4, ...all.value.map((one) => -one)));
const above = computed(() => Math.max(4, ...all.value));
/** Either side has room for the names of the other, so our line never stands at the edge. */
const zero = computed(() => Math.min(66, Math.max(34, (below.value / (below.value + above.value)) * 100)));
const drawn = computed(() => props.groups.map((group) => ({ ...group, rows: group.rows.map((row) => {
    const way = wayOf(row.percent);
    const wide = way === 'below' ? (-Number(row.percent) / below.value) * (zero.value - 17) : (Number(row.percent) / above.value) * (100 - zero.value - 17);

    return { ...row, way, wide: Math.max(1.5, wide), words: way === 'same' ? null : isolateFigures(distanceOf(row.percent, locale.value)) };
}) })));
</script>

<template>
  <div class="beside" role="group" :aria-label="label" :style="{ '--zero': `${zero}%` }">
    <p class="beside__ends" aria-hidden="true"><span><UiIcon name="down" :size="13" /> {{ word('cheaper') }}</span><b>{{ word('ours') }}</b><span>{{ word('dearer') }} <UiIcon name="up" :size="13" /></span></p>
    <section v-for="group in drawn" :key="group.key" class="beside__group">
      <h3><OpenableLink v-if="group.to" :to="group.to">{{ group.name }}</OpenableLink><span v-else>{{ group.name }}</span><small v-if="group.note" class="num">{{ group.note }}</small></h3>
      <ul>
        <li v-for="row in group.rows" :key="row.key" :class="`is-${row.way}`">
          <span class="beside__name" :title="row.name"><OpenableLink :to="row.to"><bdi>{{ row.name }}</bdi></OpenableLink></span>
          <span class="beside__reach" :class="{ 'is-unchecked': row.isUnchecked }" :style="{ inlineSize: `${row.wide}%` }" aria-hidden="true" />
          <b class="beside__far" :style="{ '--wide': `${row.wide}%` }"><span class="sr-only">{{ word(row.way, { share: row.words }) }}</span><span class="num" aria-hidden="true">{{ row.words ?? '=' }}</span></b>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.beside { position: relative; display: grid; gap: var(--space-3); padding-block-end: var(--space-2); }
.beside::before { content: ''; position: absolute; z-index: 1; inset-block: 26px 0; inset-inline-start: calc(var(--zero) - 4px); inline-size: 8px; border-radius: var(--corner-pill); background: var(--text); }
.beside__ends { position: relative; block-size: 24px; margin: 0; font-size: var(--type-1); color: var(--text-3); }
.beside__ends > * { position: absolute; display: inline-flex; align-items: center; gap: var(--space-1); white-space: nowrap; }
.beside__ends > span:first-child { inset-inline-start: 0; }
.beside__ends > span:last-child { inset-inline-end: 0; }
.beside__ends b { display: block; inset-inline: calc(var(--zero) - 60px) calc(100% - var(--zero) - 60px); text-align: center; color: var(--text); font-weight: var(--weight-lead); }
.beside__group { display: grid; gap: var(--space-1); }
.beside h3 { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); line-height: var(--leading-head); }
.beside h3 > :first-child { max-inline-size: calc(var(--zero) - 14px); overflow-wrap: anywhere; }
.beside h3 small { max-inline-size: calc(100% - var(--zero) - 14px); font-size: var(--type-1); white-space: nowrap; }
.beside a { color: inherit; text-decoration: none; }
.beside a:hover { text-decoration: underline; }
.beside ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.beside li { position: relative; block-size: 32px; }
.beside li > * { position: absolute; }
.beside__reach { inset-block: 4px; border-radius: var(--corner-small); }
.is-below .beside__reach { inset-inline-end: calc(100% - var(--zero) + 8px); background: linear-gradient(var(--coral-lit), var(--coral-deep)); }
.is-above .beside__reach { inset-inline-start: calc(var(--zero) + 8px); background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.is-same .beside__reach { inset-inline-start: calc(var(--zero) + 8px); inline-size: 24px !important; background: var(--rest-lit); }
.beside__reach.is-unchecked { opacity: 0.55; }
.beside__far { inset-block-start: 5px; font-size: var(--type-2); font-weight: var(--weight-figure); line-height: var(--leading-body); white-space: nowrap; }
.is-below .beside__far { inset-inline-end: calc(100% - var(--zero) + var(--wide) + 16px); }
.is-above .beside__far, .is-same .beside__far { inset-inline-start: calc(var(--zero) + var(--wide) + 16px); }
.beside__name { inset-block-start: 5px; max-inline-size: calc(100% - var(--zero) - 14px); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-body); }
.is-below .beside__name { inset-inline-start: calc(var(--zero) + 14px); }
.is-above .beside__name, .is-same .beside__name { inset-inline-end: calc(100% - var(--zero) + 14px); max-inline-size: calc(var(--zero) - 14px); }
@media (max-width: 640px) { .beside__ends { block-size: 46px; } .beside__ends b { inset-block-start: 24px; } .beside::before { inset-block-start: 48px; } }
</style>
