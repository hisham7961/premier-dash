<script setup>
/*
 * Documents between two companies of the group that stand beside nothing: what was sold and nobody recorded as bought on one side, and the
 * bills for a sale nobody recorded on the other. One of each is put together by hand, and is still checked like any other pair. Only two
 * that are with each other's company belong together: once one is chosen, those of the other side that cannot be its counterpart step back.
 * Where the contact may be one of several companies the row says which.
 */
import { computed, ref, watch } from 'vue';
import OpenableName from '../OpenableName.vue';
import AmountCell from './AmountCell.vue';
import NothingYet from '../legal/NothingYet.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import ResourceState from '../ResourceState.vue';
import Tile from '../layout/Tile.vue';
import TileGrid from '../layout/TileGrid.vue';
import UiButton from '../UiButton.vue';
import { isolateFigures } from '../figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { areWithEachOther, said } from '../../lib/consolidation.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatChoice, formatDate, formatFacts, formatNumber } from '../../lib/format.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAct } from '../../composables/useAct.js';
import { useGroup } from '../../composables/useGroup.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    /** `{ from, to }`: the days looked at, which this list always needs. */
    span: { type: Object, required: true },
    /** Only what one company sold or bought, by its id as text; empty for every one. */
    company: { type: String, default: '' },
});
const emit = defineEmits(['paired']);

const { t, locale } = useI18n();
const { id, group, may } = useGroup();
const { busy, refusals, run, forget } = useAct();
const word = (key, params) => t(`consolidation.alone.${key}`, params);

const listed = useResource((signal) => api.alone(id.value, props.span, signal));
const ticked = ref([]);
watch(() => [props.span.from, props.span.to], () => {
    ticked.value = [];
    forget();
    listed.load();
}, { immediate: true });

/** A span the server does not take, in its own words. */
const isRefused = computed(() => listed.error.value?.status === 422);

const pairs = computed(() => may.value.prepare && !group.value.archived_at);
const rows = computed(() => (listed.data.value?.data ?? []).filter((one) => props.company === '' || [one.company, one.with, ...one.may_be].some((company) => String(company?.id) === props.company)));
const isSale = ({ kind }) => kind.code.startsWith('out_');
const chosen = computed(() => rows.value.filter((one) => ticked.value.includes(one.id)));
const sold = computed(() => chosen.value.filter(isSale));
const bought = computed(() => chosen.value.filter((one) => !isSale(one)));
const isOneOfEach = computed(() => sold.value.length === 1 && bought.value.length === 1);
const isPair = computed(() => isOneOfEach.value && areWithEachOther(sold.value[0], bought.value[0]));

/** One of a side at a time: choosing another lets go of the first. */
const tick = (one, on) => { ticked.value = [...chosen.value.filter((held) => held.id !== one.id && isSale(held) !== isSale(one)).map(({ id: held }) => held), ...(on ? [one.id] : [])]; };
/** Whether a row can still be the counterpart of what is chosen on the other side. */
const fits = (one) => { const across = (isSale(one) ? bought : sold).value[0]; return !across || areWithEachOther(one, across); };
const sides = computed(() => [['sold', 'azure', rows.value.filter(isSale)], ['bought', 'violet', rows.value.filter((one) => !isSale(one))]].map(([key, hue, all]) => ({ key, hue, all, name: word(key) })));

async function put() {
    const isDone = await run(() => api.pair(id.value, { sold_id: sold.value[0].id, bought_id: bought.value[0].id }));
    if (!isDone) return;

    useUiStore().toast(word('done'), 'success');
    emit('paired');
}

</script>

<template>
  <RefusalNote v-if="isRefused" :reasons="refusalsOf(listed.error.value, t, locale)" />
  <ResourceState v-else :resource="listed" :rows="6">
    <NothingYet v-if="rows.length === 0" :text="word('none')" />
    <div v-else class="alone">
      <TileGrid>
        <Tile v-for="side in sides" :key="side.key" :title="side.name" :period="formatNumber(side.all.length, { locale })" :wide="6">
          <ul v-if="side.all.length > 0" class="docs" :class="`hue-${side.hue}`">
            <li v-for="row in side.all" :key="row.id" class="docs__row" :class="{ 'docs__row--on': ticked.includes(row.id), 'docs__row--off': !fits(row) }">
              <input v-if="pairs" type="checkbox" class="docs__tick" :checked="ticked.includes(row.id)" :aria-label="word('chooseOne', { name: row.name ?? '' })" @change="tick(row, $event.target.checked)" />
              <div class="docs__says">
                <OpenableName :to="{ name: 'invoice', params: { id: row.id } }" class="docs__name"><bdi>{{ row.name ?? t('consolidation.matches.noNumber') }}</bdi></OpenableName>
                <span><bdi>{{ row.company?.name }}</bdi> <template v-if="row.with">{{ word('with') }} <bdi>{{ row.with.name }}</bdi></template></span>
                <span v-if="!row.with && row.may_be.length > 0" class="docs__open">{{ word('mayBe', { companies: formatChoice(row.may_be.map(({ name }) => asWritten(name)), locale) }) }}<template v-if="row.partner">, {{ t('consolidation.matches.contact') }} <bdi>{{ row.partner }}</bdi></template></span>
                <span>{{ formatFacts([said(row.kind, locale), formatDate(row.on, locale)], locale) }}<template v-if="row.reference">, {{ t('consolidation.matches.reference') }} <bdi>{{ row.reference }}</bdi></template></span>
              </div>
              <b class="docs__amount"><AmountCell :metric="row.untaxed" /></b>
            </li>
          </ul>
          <p v-else class="docs__none">{{ word('noneOfSide') }}</p>
        </Tile>
      </TileGrid>
      <p class="note">{{ word('amount') }}<template v-if="listed.data.value.meta.more">. {{ isolateFigures(word('more', { n: formatNumber(listed.data.value.meta.most, { locale }) })) }}</template></p>
      <RefusalNote :reasons="refusals" />
      <div v-if="ticked.length > 0" class="hand" role="status">
        <p>{{ word(isPair ? 'ready' : isOneOfEach ? 'notWithEachOther' : 'needsTwo') }}</p>
        <UiButton size="sm" variant="ghost" :disabled="busy" @click="ticked = []">{{ word('undo') }}</UiButton>
        <UiButton size="sm" variant="primary" :disabled="!isPair" :loading="busy" @click="put">{{ word('put') }}</UiButton>
      </div>
    </div>
  </ResourceState>
</template>

<style scoped>
.alone { display: grid; gap: var(--space-3); }
.docs { display: grid; gap: var(--space-1); margin: 0 calc(var(--space-3) * -1); padding: 0; list-style: none; }
.docs__row { display: flex; align-items: flex-start; gap: var(--space-3); padding: var(--space-3); border-radius: var(--corner-inner); transition: opacity var(--time-quick) var(--spring); }
.docs__row--on { background: color-mix(in srgb, var(--hue) 16%, transparent); box-shadow: inset 0 0 0 2px var(--hue); }
.docs__row--off { opacity: 0.45; }
.docs__tick { flex: none; inline-size: 22px; block-size: 22px; margin: var(--space-1) 0 0; accent-color: var(--hue); }
.docs__says { flex: 1; display: grid; min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.docs__says :deep(.docs__name) { justify-self: start; color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; }
.docs__says :deep(a.docs__name:hover) { text-decoration: underline; }
.docs__open { color: var(--watch); }
.docs__amount { flex: none; font-size: var(--type-2); font-weight: var(--weight-figure); }
.docs__none, .note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note { padding-inline: var(--space-3); }
.hand { position: sticky; inset-block-end: var(--space-3); z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding: var(--space-3) var(--space-5); border-radius: var(--corner-tile); background: var(--lime-fill); color: var(--lime-on); }
.hand p { flex: 1 1 12rem; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
