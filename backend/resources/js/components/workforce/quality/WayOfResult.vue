<script setup>
/* One result on its way: how it stood its checks, and who looked at it with what they said. */
import { computed } from 'vue';
import CheckRows from '../shared/CheckRows.vue';
import OpenableName from '../../OpenableName.vue';
import ReviewSaid from '../shared/ReviewSaid.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A result as `GET orders/{order}/quality` tells it. */
    result: { type: Object, required: true },
    /** With the way to its own page. */
    leads: { type: Boolean, default: false },
    /** Somebody may be asked for a second look. */
    looks: { type: Boolean, default: false },
});
defineEmits(['look']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.way.${key}`, values);
/** The checks somebody set aside, by their keys. */
const aside = computed(() => props.result.reviews.flatMap(({ set_aside: one }) => one?.checks.map(({ key }) => key) ?? []));
</script>

<template>
  <article class="way__result">
    <header>
      <h3><OpenableName :to="leads ? result.to : null">{{ isolateFigures(word('result', { n: formatNumber(result.number, { locale }) })) }}</OpenableName></h3>
      <SinceWhen :on="result.made_at" />
      <UiButton v-if="looks" size="sm" @click="$emit('look')">{{ word('look') }}</UiButton>
    </header>
    <div class="way__parts">
      <div><h4>{{ word('checks') }}</h4><CheckRows :checks="result.checks" :aside="aside" /></div>
      <div><h4>{{ word('reviews') }}</h4>
        <p v-if="result.reviews.length === 0" class="way__note">{{ word('nobodyLooked') }}</p>
        <div v-else class="way__reviews"><ReviewSaid v-for="review in [...result.reviews].reverse()" :key="review.id" :review="review" leads /></div>
      </div>
    </div>
  </article>
</template>

<style scoped>
.way__note { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.way__result { padding: 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.way__result header { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 16px; margin-block-end: 12px; }
.way__result header > button { margin-inline-start: auto; }
.way__result h3 { margin: 0; font-size: 15.5px; line-height: 1.6; }
.way__result h4 { margin: 0 0 8px; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.way__parts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(17rem, 100%), 1fr)); gap: 20px 32px; }
.way__reviews { display: grid; gap: 16px; }
.way__reviews > * + * { padding-block-start: 16px; border-block-start: 1px solid var(--border); }
</style>
