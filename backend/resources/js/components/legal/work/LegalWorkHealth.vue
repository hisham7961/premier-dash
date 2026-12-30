<script setup>
/*
 * Whether the legal work is running: what is counted every hour, the number somebody is told from and
 * who that is, and the work that gave up after its last try.
 *
 * What has reached its limit stands as a figure over its track, with the mark of the limit on it. What is under its limit is a name
 * and two figures. What each of them counts and who is told of it is looked up once and folded. What cannot be counted says so. A
 * nought would say that all is well.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import FoldedPart from '../FoldedPart.vue';
import Tile from '../../layout/Tile.vue';
import { admin } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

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
  <Tile :title="words('title')" :wide="12">
    <ResourceState :resource="watched" :rows="3">
      <div class="watch">
        <p class="watch__says"><b><bdi>{{ number(over.length) }}</bdi></b> {{ t('admin.sync.ofAll', { total: number(all.length) }) }} {{ words('reached') }}</p>
        <ul v-if="over.length" class="over">
          <li v-for="row in over" :key="row.key">
            <p class="over__name">{{ said(row.name, locale) }}</p>
            <p class="over__count"><b><FigureText :value="row.count" kind="count" /></b><span class="sr-only">{{ words('over') }}</span><span>{{ words('limit', { from: number(row.told_from) }) }}</span></p>
            <span class="over__track" aria-hidden="true"><i :style="{ '--share': share(row) }" /><em /></span>
          </li>
        </ul>
        <ul v-if="under.length || unknown.length" class="rest" :aria-label="tn('admin.errors.legalWork.under', under.length)">
          <li v-for="row in under" :key="row.key"><span>{{ said(row.name, locale) }}</span><b><FigureText :value="row.count" kind="count" /></b><small>{{ words('limit', { from: number(row.told_from) }) }}</small></li>
          <li v-for="row in unknown" :key="row.key" class="is-unknown"><span>{{ said(row.name, locale) }}</span><small>{{ words(row.none_because === 'withheld' ? 'withheld' : 'cannotBeCounted') }}</small></li>
        </ul>
        <FoldedPart v-if="all.length" :label="words('who')">
          <p class="about__all">{{ words('subtitle') }}</p>
          <dl class="about">
            <div v-for="row in all" :key="row.key"><dt>{{ said(row.name, locale) }}</dt><dd>{{ sentences(about(row)) }}</dd></div>
          </dl>
        </FoldedPart>
        <div class="gave">
          <p>{{ gaveUp.length > 0 ? `${words('gaveUp')}. ` : '' }}{{ tn(gaveUp.length > 0 ? 'admin.errors.legalWork.gaveUpBody' : 'admin.errors.legalWork.nobodyGaveUp', days) }}</p>
          <RowList v-if="gaveUp.length > 0" :rows="gaveUp" bare />
        </div>
      </div>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.watch { container-type: inline-size; display: grid; gap: var(--space-4); }
.watch p { margin: 0; line-height: var(--leading-body); }
.watch__says { color: var(--text-2); }
.watch__says b { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-figure); }
.over, .rest, .about { display: grid; margin: 0; padding: 0; list-style: none; }
.over { grid-template-columns: repeat(auto-fit, minmax(min(100%, 130px), 1fr)); gap: var(--space-4) var(--space-6); }
.over li { display: grid; gap: var(--space-1); }
.over__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.over .over__count { display: flex; align-items: baseline; gap: var(--space-2); color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-tight); }
.over__count b { color: var(--coral-ink); font-size: var(--type-6); font-weight: var(--weight-lead); }
.over__track { position: relative; block-size: 14px; margin-block-start: var(--space-2); border-radius: var(--corner-pill); background: var(--well); }
.over__track i { position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: max(14px, calc(var(--share) * 100%)); border-radius: var(--corner-pill); background: var(--coral-hue); }
.over__track em { position: absolute; inset-block: -4px; inset-inline-start: 34%; inline-size: 3px; border-radius: var(--corner-pill); background: var(--text); }
.rest { grid-template-columns: repeat(auto-fit, minmax(min(100%, 250px), 1fr)); gap: var(--space-2) var(--space-6); }
.rest li { display: flex; align-items: baseline; gap: var(--space-2); min-inline-size: 0; color: var(--text-2); }
.rest span { flex: 1; min-inline-size: 0; }
.rest b { color: var(--text); font-weight: var(--weight-figure); }
.rest small, .gave { color: var(--text-3); font-size: var(--type-1); }
.rest .is-unknown { padding-inline: var(--space-3); border-radius: var(--corner-pill); background: var(--hatched); }
.rest .is-unknown small { color: var(--text-2); }
.watch .about__all { margin-block-end: var(--space-4); color: var(--text-2); font-size: var(--type-1); }
.about { gap: var(--space-3) var(--space-6); }
.about dt { font-weight: var(--weight-name); }
.about dd { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
@container (min-width: 60rem) { .about { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
