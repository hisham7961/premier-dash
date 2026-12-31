<script setup>
/*
 * What was expected of a decision beside what came of it, a lane each on a scale of its own: a ring where it was expected, with the room that
 * still counts as expected hatched around it, a full ball where it came, and the way between them in the hue of the outcome. What could not
 * be read has a hatched lane and the reason.
 *
 *     <CameOf :outcomes="[{ id, name, to, measure, expected, real, apart, outcome, tone, at, aim, room, beside }]" />
 *
 * `aim` and `at` are the plain figures of the lane, `room` how far from `aim` still counts as expected; `at` is null where nothing was read.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ outcomes: { type: Array, required: true } });
const { t } = useI18n();
const word = (key) => t(`strategy.board.account.${key}`);
const drawn = computed(() => props.outcomes.map((one) => {
    const [aim, at] = [Number(one.aim), one.at === null ? null : Number(one.at)];
    const ends = [0, aim + one.room, aim - one.room, at ?? 0];
    const [least, most] = [Math.min(...ends), Math.max(...ends) || 1];
    const place = (value) => 2 + ((value - least) / (most - least || 1)) * 94;
    const from = Math.min(aim, at ?? aim);

    return {
        ...one, ring: `${place(aim)}%`, ball: at === null ? null : `${place(at)}%`, way: at === null ? null : { left: `${place(from)}%`, width: `${place(Math.max(aim, at)) - place(from)}%` },
        about: one.room > 0 ? { left: `${place(aim - one.room)}%`, width: `${place(aim + one.room) - place(aim - one.room)}%` } : null,
    };
}));
</script>

<template>
  <ul class="came">
    <li v-for="one in drawn" :key="one.id" :class="`is-${one.outcome}`">
      <p class="came__name"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName><span>{{ isolateFigures(one.measure) }}</span></p>
      <span class="came__lane" :class="{ 'is-unread': !one.ball }" aria-hidden="true"><s v-if="one.about" :style="one.about" /><i v-if="one.way" class="came__way" :style="one.way" /><i class="came__ring" :style="{ left: one.ring }" /><i v-if="one.ball" class="came__ball" :style="{ left: one.ball }" /></span>
      <dl>
        <div class="came__real"><dt>{{ word('real') }}</dt><dd>{{ isolateFigures(one.real) }}</dd></div>
        <div><dt>{{ word('expected') }}</dt><dd>{{ isolateFigures(one.expected) }}</dd></div>
        <div v-if="one.apart"><dt>{{ word('apart') }}</dt><dd>{{ isolateFigures(one.apart) }}</dd></div>
        <div><dt>{{ word('outcome') }}</dt><dd><StatusChip :tone="one.tone" :label="one.said" /></dd></div>
      </dl>
      <p v-if="one.beside" class="came__beside">{{ isolateFigures(one.beside) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.came { display: grid; gap: var(--space-6); margin: auto 0; padding: 0; list-style: none; }
.came li { display: grid; gap: var(--space-3); min-width: 0; --mark: var(--teal-hue); }
.came .is-worse { --mark: var(--coral-hue); }
.came__name { display: grid; justify-items: start; gap: var(--space-1); margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.came__name span, .came__beside { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
.came__lane { direction: ltr; position: relative; display: block; block-size: 48px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.came__lane.is-unread { background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 8px); }
.came__lane s { position: absolute; inset-block: 0; background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 6px); }
.came__lane i { position: absolute; inset-block-start: 50%; border-radius: var(--corner-pill); }
.came__way { block-size: 10px; transform: translateY(-50%); background: var(--mark); }
.came__lane .came__way { border-radius: var(--corner-pill); }
.came__ring { inline-size: 30px; block-size: 30px; transform: translate(-50%, -50%); background: var(--tile); box-shadow: inset 0 0 0 4px var(--text-2); }
.came__ball { inline-size: 42px; block-size: 42px; transform: translate(-50%, -50%); background: var(--mark); }
.came dl { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-6); margin: 0; }
.came dt { font-size: var(--type-1); color: var(--text-3); }
.came dd { margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: var(--weight-figure); }
.came .came__real dd { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
/* One alone is told as large as the piece it stands in. */
.came li:only-child { gap: var(--space-4); }
.came li:only-child .came__name { font-size: var(--type-4); }
.came li:only-child .came__real dd { font-size: var(--type-6); }
.came li:only-child dd { font-size: var(--type-3); }
</style>
