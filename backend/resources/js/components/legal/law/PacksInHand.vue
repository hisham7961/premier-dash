<script setup>
/*
 * What somebody is preparing that is not law yet: the first pack on the signal with what it waits for, the others under it.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { versionLine } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The packs in hand, from `useCompanyResource()`. */
    resource: { type: Object, required: true },
    /** The page is narrowed to a place: nothing found is nothing there, and not nothing at all. */
    viewed: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const words = computed(() => ({ t, locale: locale.value }));
const n = (value) => formatNumber(value, { locale: locale.value });
const hand = computed(() => props.resource.data.value?.data ?? []);
const left = computed(() => (props.resource.data.value?.meta.total ?? 0) - hand.value.length);
const addressOf = (row) => ({ name: 'legal.pack', params: { pack: row.pack.id }, query: { version: row.version.id } });
/** What the version itself waits for once every rule is ready, and until then what its rules do. */
const waitsFor = (row) => (row.waiting.length > 0
    ? row.waiting.map((one) => t('legal.law.waitsTimes', { what: said(one, locale.value), rules: tn('legal.law.rules', one.count) }))
    : [row.next ? said(row.next, locale.value) : t('legal.law.nothingWaits')]);
</script>

<template>
  <div class="hand">
    <ResourceState :resource="resource" :rows="3">
      <Tile v-if="hand.length > 0" rank="signal" :grips="grips" :title="t('legal.law.inHand')" :period="n(resource.data.value.meta.total)">
        <div v-for="(row, at) in hand" :key="row.version.id" class="one" :class="{ 'one--first': at === 0 }">
          <p class="one__name"><OpenableName :to="addressOf(row)"><bdi>{{ inLocale(row.pack, 'title', locale) }}</bdi></OpenableName></p>
          <p class="one__of">{{ inOneLine([inLocale(row.place ?? row.jurisdiction, 'name', locale), versionLine(row.version, words), said(row.version.worded, locale), row.pack.test_only && t('legal.law.invented')], locale) }}</p>
          <div class="one__done">
            <DotCount v-if="row.rules > 0" :count="row.rules_done" :of="row.rules" :lines="1" />
            <span>{{ isolateFigures(row.rules > 0 ? tn('legal.law.readyOf', row.rules, { n: n(row.rules_done), total: n(row.rules) }) : t('legal.place.noRules')) }}</span>
            <span v-if="row.proposed_by_a_model > 0">{{ isolateFigures(tn('legal.place.byModel', row.proposed_by_a_model)) }}</span>
          </div>
          <ul :aria-label="t('legal.law.waitsFor')"><li v-for="line in waitsFor(row)" :key="line">{{ isolateFigures(line) }}</li></ul>
        </div>
        <p class="means">{{ inOneLine([t('legal.law.inHandMeans'), left > 0 && tn('legal.law.moreInHand', left)], ' ') }}</p>
      </Tile>
      <Tile v-else :grips="grips" :title="t('legal.law.inHand')"><p class="none">{{ t(viewed ? 'legal.view.nothing' : 'legal.law.nothingInHand') }}</p></Tile>
    </ResourceState>
  </div>
</template>

<style scoped>
.hand { display: grid; }
.one + .one { margin-block-start: var(--space-5); }
.one + .means { padding-block-start: var(--space-4); }
.one { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.one p { margin: 0; }
.one__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.one--first .one__name { font-size: var(--type-4); font-weight: var(--weight-lead); }
.one a { color: inherit; text-decoration-color: color-mix(in srgb, currentcolor 40%, transparent); text-underline-offset: 4px; }
.one__done { display: grid; margin-block: var(--space-1); font-weight: var(--weight-name); }
.one ul { display: grid; gap: var(--space-1); margin: 0; padding-inline-start: var(--space-4); }
.means { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.none { margin: 0; line-height: var(--leading-body); color: var(--text-2); }
</style>
