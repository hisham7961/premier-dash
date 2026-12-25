<script setup>
/* One result in a line: what it says first, whether it counts yet, who made it and when. Only one that passed looks finished. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET results`. */
    result: { type: Object, required: true },
    /** On the page of its work, where the title and who made it stand already. */
    own: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.results.${key}`, values);
const title = computed(() => (props.result.is_closed_to_you ? word('closed') : props.own ? word('number', { n: props.result.number }) : props.result.title ?? word('number', { n: props.result.number })));
</script>

<template>
  <li class="made">
    <div class="made__what">
      <p class="made__title"><OpenableName :to="result.is_closed_to_you ? null : result.to"><bdi>{{ isolateFigures(title) }}</bdi></OpenableName></p>
      <p v-if="result.first_line" class="made__says">{{ isolateFigures(inLocale(result.first_line, 'text', locale)) }}</p>
      <div class="made__about">
        <StateMark of="result" :state="result.state" :why="result.why" />
        <span>{{ t(`workforce.work.form.${result.form}`, {}, '') }}</span>
        <span v-if="result.is_of_a_former_aim">{{ word('former') }}</span>
        <SinceWhen :on="result.at" />
      </div>
    </div>
    <WhoLine v-if="!own" :who="result.who" :size="32" />
  </li>
</template>

<style scoped>
.made { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px 20px; padding: 12px 0; border-block-end: 1px solid var(--border); }
.made:last-child { border-block-end: 0; }
.made p { margin: 0; }
.made__title { font-size: 14.5px; line-height: 1.6; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.made__says { max-width: 72ch; margin-block-start: 2px !important; font-size: 14px; line-height: 1.7; color: var(--text); overflow-wrap: anywhere; }
.made__about { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; margin-block-start: 4px; font-size: 13px; color: var(--text-muted); }
@media (min-width: 760px) { .made:has(> :nth-child(2)) { grid-template-columns: minmax(0, 1fr) minmax(180px, 260px); align-items: center; } }
</style>
