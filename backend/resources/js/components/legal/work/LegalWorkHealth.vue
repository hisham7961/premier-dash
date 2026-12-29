<script setup>
/*
 * Whether the legal work is running: what is counted every hour, the number somebody is told from and
 * who that is, and the work that gave up after its last try.
 *
 * What has reached its limit is drawn: its count beside its name, and how far it stands past the mark of the limit. What is
 * under its limit stands together on one line that opens. What cannot be counted says so. A nought would say that all is well.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import FoldedPart from '../FoldedPart.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import { admin } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

defineProps({ grips: { type: Object, default: () => ({}) } });

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`admin.errors.legalWork.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const watched = useResource((signal) => admin.legalWork(signal), { immediate: true });
const all = computed(() => watched.data.value?.data ?? []);
const over = computed(() => all.value.filter((row) => row.over));
const unknown = computed(() => all.value.filter((row) => !row.over && row.count === null));
const under = computed(() => all.value.filter((row) => !row.over && row.count !== null));
/** How much of the track a count takes: the limit stands at a third of it, and the end of the track is three times the limit or more. */
const AT = 0.34;
const share = (row) => Math.min(1, (Number(row.count) / Math.max(1, Number(row.told_from))) * AT);
const days = computed(() => watched.data.value?.meta.days ?? 0);

/** What is counted, whose it is, and who is told from which number: all of it about the name, so all of it under the name. */
const about = (row) => [
    said(row.counts, locale.value),
    row.of_your_entities && row.none_because === null ? words('yours') : null,
    words('tells', { who: said(row.told_to, locale.value), from: number(row.told_from) }),
].filter(Boolean);

const gaveUp = computed(() => (watched.data.value?.gave_up ?? []).map((one) => ({
    key: `${one.work.key}:${one.on}`,
    name: said(one.work, locale.value),
    about: [`${tn('admin.errors.legalWork.times', one.times)}. ${words('last', { when: formatDateTime(one.last_at, locale.value) })}.`],
})));
/** Each of them a sentence of its own, with the full stop it was sent without. */
const sentences = (said) => said.map((one) => (/[.؟?!]$/.test(one) ? one : `${one}.`)).join(' ');
</script>

<template>
  <Tile rank="lead" :title="words('title')" :wide="12" :grips="grips">
    <ResourceState :resource="watched" :rows="5">
      <div class="watch">
        <div class="watch__says">
          <p class="watch__many"><bdi>{{ number(over.length) }}</bdi><span>{{ t('admin.sync.ofAll', { total: number(all.length) }) }}</span></p>
          <p>{{ words('reached') }}</p>
        </div>
        <ul v-if="over.length" class="over">
          <li v-for="row in over" :key="row.key">
            <p class="over__name">{{ said(row.name, locale) }}</p>
            <p class="over__count"><UiIcon name="alert" :size="16" /><b><FigureText :value="row.count" kind="count" /></b><span class="sr-only">{{ words('over') }}</span></p>
            <span class="over__track" aria-hidden="true"><i :style="{ '--share': share(row) }" /><em /></span>
            <p class="over__about">{{ sentences(about(row)) }}</p>
          </li>
        </ul>
        <FoldedPart v-if="under.length" class="under" :label="tn('admin.errors.legalWork.under', under.length)">
          <ul class="few">
            <li v-for="row in under" :key="row.key">
              <p><b>{{ said(row.name, locale) }}</b> <FigureText :value="row.count" kind="count" /></p>
              <p class="quiet">{{ sentences(about(row)) }}</p>
            </li>
          </ul>
        </FoldedPart>
        <ul v-if="unknown.length" class="few few--unknown">
          <li v-for="row in unknown" :key="row.key">
            <p><b>{{ said(row.name, locale) }}</b> {{ words(row.none_because === 'withheld' ? 'withheld' : 'cannotBeCounted') }}</p>
            <p class="quiet">{{ sentences(about(row)) }}</p>
          </li>
        </ul>
        <div class="gave">
          <p>{{ gaveUp.length > 0 ? `${words('gaveUp')}. ` : '' }}{{ tn(gaveUp.length > 0 ? 'admin.errors.legalWork.gaveUpBody' : 'admin.errors.legalWork.nobodyGaveUp', days) }}</p>
          <RowList v-if="gaveUp.length > 0" :rows="gaveUp" bare />
        </div>
      </div>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.watch { display: grid; gap: var(--space-4); }
.watch p { margin: 0; line-height: var(--leading-body); }
.watch__says p { color: var(--text-2); }
.watch .watch__many { display: flex; align-items: baseline; gap: var(--space-2); color: var(--text); font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.watch__many span { color: var(--text-3); font-size: var(--type-4); font-weight: var(--weight-text); }
.over, .few { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.over li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(5rem, 1fr); align-items: center; gap: var(--space-1) var(--space-4); }
.over__name { grid-column: 1; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.over__track { position: relative; block-size: 34px; border-radius: var(--corner-pill); background: var(--well); }
.over__track i { position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: max(34px, calc(var(--share) * 100%)); border-radius: var(--corner-pill); background: var(--coral-hue); }
.over__track em { position: absolute; inset-block: -6px; inset-inline-start: 34%; inline-size: 3px; border-radius: var(--corner-pill); background: var(--text); }
.over li .over__count { display: flex; align-items: center; justify-content: flex-start; gap: var(--space-2); justify-self: start; z-index: 1; grid-column: 2; grid-row: 1; padding-inline-start: var(--space-3); color: var(--coral-on); font-size: var(--type-3); pointer-events: none; }
.over__track { grid-column: 2; grid-row: 1; }
.over__about { grid-column: 1 / -1; color: var(--text-3); font-size: var(--type-1); }
.few { gap: var(--space-3); }
.few b { font-weight: var(--weight-name); }
.few--unknown li { padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--hatched); }
.quiet, .gave { color: var(--text-3); font-size: var(--type-1); }
.few--unknown .quiet { color: var(--text-2); }
@container (min-width: 60rem) { .few { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
