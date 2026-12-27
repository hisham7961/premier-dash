<script setup>
/*
 * Whether the law is looked for without being asked, how much that may read in a day and how much of it
 * today has taken, and the sites somebody named as a public body's or ruled out.
 */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import ActForm from '../ActForm.vue';
import AlertBanner from '../../AlertBanner.vue';
import FactList from '../FactList.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { lawSearch as api } from '../../../api/endpoints.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The places on record, for a site that is named for one. */
    places: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const words = (key, values) => t(`legal.lawSearch.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value, decimals: Number.isInteger(Number(n)) ? 0 : 1 });

const rules = useCompanyResource((signal) => api.rules(signal), () => null);
const now = computed(() => rules.data.value?.data ?? null);
const mayChange = computed(() => rules.data.value?.meta.may_change === true);

/** What today has taken of each limit that is of a day. */
const TAKEN = { pages_a_day: 'pages', megabytes_a_day: 'megabytes', renders_a_day: 'renders', searches_a_day: 'searches' };
const limits = computed(() => [
    ...now.value.limits.map((one) => ({
        key: one.code,
        label: said(one, locale.value),
        value: TAKEN[one.code] ? words('rules.ofLimit', { used: count(now.value.used_today[TAKEN[one.code]]), limit: count(one.is) }) : count(one.is),
        sentence: true,
    })),
    { key: 'paid', label: words('rules.paid'), value: words(now.value.paid_research_is_on ? 'rules.paidOn' : 'rules.paidOff'), sentence: true },
]);

const sites = computed(() => now.value.sites.map((site) => ({
    key: site.id,
    name: asWritten(site.host),
    about: [
        site.jurisdiction && inLocale(site.jurisdiction, 'name', locale.value),
        site.with_subdomains && words('sites.withBeneath'),
        site.start_address && words('sites.startsAt', { address: asWritten(site.start_address) }),
        words('sites.setBy', { name: site.set_by ? asWritten(site.set_by) : t('legal.source.somebody'), when: formatDateTime(site.set_at, locale.value) }),
    ],
    quote: site.note,
    state: said(site.standing, locale.value),
    tone: site.standing.code === 'official' ? 'positive' : 'neutral',
    site,
})));

/* ── Changing them ─────────────────────────────────────────────────────────────────────── */

const doing = ref(null);
const removing = ref(null);
const { busy, refusals, run, forget } = useAct();
const isOfficial = ({ standing }) => standing === 'official';

const form = computed(() => doing.value && {
    limits: () => ({
        title: words('rules.form'),
        action: t('app.save'),
        body: words('rules.note'),
        size: 'lg',
        fields: [
            { key: 'is_unattended', type: 'yes_no', label: words('rules.unattended'), required: true, wide: true },
            ...now.value.limits.map((one) => ({ key: one.code, type: 'number', label: said(one, locale.value), hint: words('rules.most', { n: count(one.most) }), required: true })),
        ],
        held: { is_unattended: now.value.is_unattended, ...Object.fromEntries(now.value.limits.map((one) => [one.code, String(one.is)])) },
        send: (body) => api.setRules({
            is_unattended: body.is_unattended ?? now.value.is_unattended,
            limits: Object.fromEntries(now.value.limits.filter((one) => one.code in body && String(body[one.code]) !== String(one.is)).map((one) => [one.code, body[one.code]])),
        }),
    }),
    site: () => ({
        title: words('sites.add'),
        action: words('sites.add'),
        fields: [
            { key: 'host', type: 'text', label: words('sites.host'), hint: words('sites.hostHint'), required: true, wide: true },
            { key: 'standing', type: 'choice', label: words('sites.standing'), options: ['official', 'refused'].map((value) => ({ value, label: words(`sites.${value}`) })), start: 'official', required: true },
            { key: 'jurisdiction_id', type: 'choice', label: words('sites.place'), options: props.places.map((place) => ({ value: String(place.id), label: inLocale(place, 'name', locale.value) })), required: true, when: isOfficial },
            { key: 'with_subdomains', type: 'yes_no', label: words('sites.subdomains') },
            { key: 'start_address', type: 'text', label: words('sites.start'), hint: words('sites.startHint'), placeholder: 'https://', wide: true, when: isOfficial },
            { key: 'note', type: 'long', label: words('sites.noteField') },
        ],
        send: ({ jurisdiction_id: place, ...body }) => api.listSite({ ...body, ...(place && { jurisdiction_id: Number(place) }) }),
    }),
}[doing.value]());

async function remove() {
    if (!await run(() => api.removeSite(removing.value.id))) return;
    removing.value = null;
    rules.load();
}
</script>

<template>
  <ResourceState :resource="rules" :rows="8">
    <PageSection :title="words('rules.title')" :subtitle="words('rules.note')">
      <template v-if="mayChange" #actions><UiButton size="sm" @click="doing = 'limits'">{{ words('rules.change') }}</UiButton></template>
      <p class="standing">
        <StatusChip :tone="now.is_unattended ? 'positive' : 'neutral'" :label="words(now.is_unattended ? 'rules.on' : 'rules.off')" />
        <span>{{ words(now.is_unattended ? 'rules.onMeans' : 'rules.offMeans') }}</span>
      </p>
      <AlertBanner v-if="now.only_these_hosts.length > 0" class="only" tone="info" :title="words('rules.only')">
        <p class="only__hosts"><bdi v-for="host in now.only_these_hosts" :key="host" dir="ltr">{{ host }}</bdi></p>
      </AlertBanner>
      <div class="boxed"><FactList :facts="limits" /></div>
      <p class="onward">
        <OpenableLink :to="{ name: 'strategy.sources' }">{{ words('rules.toShared') }}</OpenableLink>
        <OpenableLink :to="{ name: 'strategy.budget' }">{{ words('rules.toBudget') }}</OpenableLink>
      </p>
    </PageSection>

    <PageSection :title="words('sites.title')" :subtitle="words('sites.note')">
      <template v-if="mayChange" #actions><UiButton size="sm" @click="doing = 'site'">{{ words('sites.add') }}</UiButton></template>
      <RowList v-if="sites.length > 0" :rows="sites">
        <template v-if="mayChange" #acts="{ row }">
          <UiButton size="sm" variant="danger-quiet" :aria-label="words('sites.removeOf', { name: row.name })" @click="forget(); removing = row.site">{{ words('sites.remove') }}</UiButton>
        </template>
      </RowList>
      <NothingYet v-else :text="words('sites.none')" />
    </PageSection>
  </ResourceState>

  <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="rules.load()" />
  <ActDialog v-if="removing" open danger :title="words('sites.removeOf', { name: asWritten(removing.host) })" :body="words('sites.removeBody')" :action="words('sites.remove')" :busy="busy" :refusals="refusals" @close="removing = null" @done="remove" />
</template>

<style scoped>
.standing { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.only { margin-block-end: var(--space-3); }
.only__hosts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-1) 0 0; font-size: var(--type-1); }
.boxed { padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.onward { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); }
.onward a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.onward:empty { display: none; }
</style>
