<script setup>
/*
 * Whether the benchmark knows a better model for a kind of work: the one asked first and the one proposed on one scale of right answers, the
 * proposed with the heavy mark. It proposes, and a person puts it first or does not. Works for which it knows none better are one line.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { api } from '../../../api/client.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const { busy, refusals, run, forget } = useAct();
const advice = useResource((signal) => api.get('/ai/profiles/advice', { signal }), { immediate: true });

const say = (key, words) => t(`strategy.spend.advice.${key}`, words);
const right = (side) => (side?.quality?.share ? say('right', { share: formatNumber(side.quality.share, { locale: locale.value, decimals: 1 }), answers: formatNumber(side.answers, { locale: locale.value }) }) : null);
const side = (key, one) => (one ? {
    key, name: asWritten(inLocale(one, 'name', locale.value)), role: say(key), place: one.quality?.share ? `${Math.min(100, Math.max(0, Number(one.quality.share)))}%` : null,
    says: [right(one), one.measured_on && say('measuredOn', { date: formatDate(one.measured_on, locale.value) })].filter(Boolean).join('. '),
} : null);
const all = computed(() => (advice.data.value?.data ?? []).map((one) => ({
    id: one.profile.id, work: inLocale(one.profile, 'name', locale.value), sides: [side('now', one.now), side('proposed', one.proposed)].filter(Boolean),
    why: one.better_in.length > 0 ? formatList(one.better_in.map((key) => say(`better_in.${key}`)), locale.value) : inLocale(one, 'said', locale.value),
    model: one.proposed?.id ?? null, name: one.proposed ? asWritten(inLocale(one.proposed, 'name', locale.value)) : null,
})));
const rows = computed(() => all.value.filter(({ model }) => model !== null));
/** Works without a proposal, under the reason they share, each with the model it asks now and how often that was right. */
const others = computed(() => [...new Set(all.value.filter(({ model }) => model === null).map(({ why }) => why))].map((why) => ({ why, its: all.value.filter((one) => one.model === null && one.why === why) })).map(({ why, its }) => ({
    why, works: formatList(its.map(({ work }) => asWritten(work)), locale.value),
    asked: its.flatMap(({ id, work, sides }) => sides.map(({ role, name, says }) => ({ id, says: `${its.length > 1 ? `${asWritten(work)}. ` : ''}${[`${role}: ${name}`, says].filter(Boolean).join('. ')}` }))),
})));

const accepting = ref(null);
function ask(row) {
    forget();
    accepting.value = row;
}
async function accept() {
    const { id, model } = accepting.value;
    if (!await run(() => api.post(`/ai/profiles/${id}/advice`, { model_id: model }))) return;
    accepting.value = null;
    ui.toast(say('accepted'));
    await advice.load();
}
</script>

<template>
  <CenterRegion :title="say('title')" :subtitle="say('note')">
    <ResourceState :resource="advice" :rows="2">
      <NothingYet v-if="all.length === 0" :text="say('none')" />
      <ul v-if="rows.length > 0" class="advice">
        <li v-for="row in rows" :key="row.id">
          <div><h3>{{ row.work }}</h3><p>{{ isolateFigures(row.why) }}</p></div>
          <dl><div v-for="one in row.sides" :key="one.key" :class="`is-${one.key}`"><dt>{{ one.role }}</dt><dd><b>{{ one.name }}</b><span v-if="one.place" class="advice__scale" aria-hidden="true"><i :style="{ left: one.place }" /></span><small>{{ isolateFigures(one.says) }}</small></dd></div></dl>
          <UiButton size="sm" variant="primary" @click="ask(row)">{{ say('accept') }}</UiButton>
        </li>
      </ul>
      <div v-for="one in others" :key="one.why" class="others"><p><b>{{ isolateFigures(one.works) }}</b> {{ isolateFigures(one.why) }}</p><small v-for="its in one.asked" :key="its.id">{{ isolateFigures(its.says) }}</small></div>
    </ResourceState>
    <ActDialog
      v-if="accepting" open :title="say('acceptTitle', { model: accepting.name })" :body="say('acceptBody')" :action="say('accept')" :busy="busy" :refusals="refusals"
      @close="accepting = null" @done="accept"
    />
  </CenterRegion>
</template>

<style scoped>
.advice { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.advice li { display: grid; gap: var(--space-3) var(--space-5); align-items: center; justify-items: start; }
.advice li > * { min-inline-size: 0; }
.advice h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.advice p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.advice dl { display: grid; gap: var(--space-3); inline-size: 100%; margin: 0; }
.advice dl > div { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: var(--space-3); font-size: var(--type-1); }
.advice dt { color: var(--text-3); }
.advice dd { display: grid; gap: var(--space-1); margin: 0; }
.advice dd b { font-size: var(--type-2); font-weight: var(--weight-name); }
.advice small { font-size: var(--type-1); color: var(--text-3); }
.advice__scale { direction: ltr; position: relative; display: block; block-size: 8px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.advice__scale i { position: absolute; inset-block-start: 50%; inline-size: 18px; block-size: 18px; transform: translate(-50%, -50%); border-radius: 50%; background: var(--tile); box-shadow: inset 0 0 0 4px var(--rest-lit); }
.is-proposed .advice__scale i { inline-size: 26px; block-size: 26px; background: var(--teal-hue); box-shadow: none; }
.others { display: grid; gap: var(--space-1); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.others p { margin: 0; }
.others b { font-weight: var(--weight-name); color: var(--text); }
@media (min-width: 900px) { .advice li { grid-template-columns: 13rem minmax(0, 1fr) auto; } }
</style>
