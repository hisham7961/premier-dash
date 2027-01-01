<script setup>
/*
 * What companies of the group sold to each other, both sides together: the pairs down one side, and the one that is read face to face
 * beside them. A pair is proposed from what is recorded and says why; it is taken out of a report once somebody has verified it, and what
 * the two sides do not agree on stays in sight. Beside the pairs stand the documents without one and the contacts nobody has settled.
 *
 * Verifying sends back what was on the screen. Where that has changed since, nothing is verified and
 * the page shows what is there now.
 */
import { computed, ref, useId, watch } from 'vue';
import AmountCell from '../../components/consolidation/AmountCell.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import GroupContacts from '../../components/consolidation/GroupContacts.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import LoneDocuments from '../../components/consolidation/LoneDocuments.vue';
import MatchReading from '../../components/consolidation/MatchReading.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiIcon from '../../components/UiIcon.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import PageComing from '../../components/layout/PageComing.vue';
import { isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { isOpen, monthsThatAreOver, said } from '../../lib/consolidation.js';
import { formatDate, formatFacts, formatNumber } from '../../lib/format.js';
import { useAct } from '../../composables/useAct.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { isAvailable } from '../../lib/metric.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const { id, group, may, reload } = useGroup();
const field = useId();
const { asked, filters, set, clear } = useAddressFilters(['state', 'company_id', 'from', 'to', 'page', 'match']);
const { busy, refusals, run, forget } = useAct();
const word = (key, params) => t(`consolidation.matches.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const ALONE = 'alone';
const CONTACTS = 'contacts';
const state = computed(() => filters.value.state || 'candidate');
const decides = computed(() => may.value.prepare && !group.value.archived_at);
/** The one a report led to, on its own. */
const one = computed(() => filters.value.match);

const listed = useResource(async (signal) => {
    if (one.value) return { data: [(await api.match(id.value, one.value, signal)).data], meta: null };

    const { state: _, match: __, ...others } = asked.value;

    return api.matches(id.value, { ...others, state: state.value }, signal);
});
const contacts = useResource((signal) => api.contacts(id.value, signal));
if (may.value.see_figures) contacts.load();

const ticked = ref([]);
watch(asked, (now, before) => {
    ticked.value = [];
    forget();
    if ([ALONE, CONTACTS].includes(state.value) && !one.value) return;
    if (now.state !== before?.state || now.match !== before?.match) listed.clear();
    listed.load();
}, { immediate: true });

const counts = ref(null);
watch(() => listed.data.value?.meta?.counts, (now) => { if (now) counts.value = now; });
const states = computed(() => {
    const known = { ...counts.value, [CONTACTS]: contacts.data.value?.meta.open };

    return ['candidate', 'verified', 'refused', ALONE, CONTACTS].map((value) => ({
        value,
        label: known[value] === undefined ? word(`states.${value}`) : word('counted', { what: word(`states.${value}`), n: number(known[value]) }),
    }));
});
const companies = computed(() => [{ value: '', label: word('everyCompany') }, ...group.value.companies.map((company) => ({ value: company.id, label: company.name }))]);
const span = computed(() => ({ ...monthsThatAreOver(), ...(filters.value.from ? { from: filters.value.from } : {}), ...(filters.value.to ? { to: filters.value.to } : {}) }));

const rows = computed(() => listed.data.value?.data ?? []);
const meta = computed(() => listed.data.value?.meta ?? null);
/** Which pair is read beside the list. */
const open = useInAddress('open');
/* A document of a company this reader does not hold is not there at all: that is another thing than one without a number. */
const numberOf = (document) => (document ? document.name ?? word('noNumber') : t('consolidation.notYours'));
const nameOf = (match) => match.sold?.name ?? match.bought?.name ?? word('onePair');
const differs = ({ difference }) => isAvailable(difference) && Number(difference.value) !== 0;

/* ── What a person decides ── */
const toast = (text, tone = 'success') => useUiStore().toast(text, tone);
/** Why some of several were left as they were, by the pair each is about. */
const left = ref([]);

async function after(done) {
    left.value = [];
    await done?.();
    ticked.value = [];
    reload();
    await listed.load();
}

/** What the server would not take may have changed since it was shown, so the list is read again behind the reason. */
const orShownAgain = (request) => request.catch(async (cause) => {
    if (cause?.status === 422) await listed.load();
    throw cause;
});

const decide = async (match, body) => {
    if (await run(() => orShownAgain(api.decideMatch(id.value, match.id, body)))) {
        await after();
        toast(word(`is.${body.state}`));
    }
};
const takeBack = (match) => decide(match, { state: 'candidate' });

const deciding = useDialog((answer) => after(() => { left.value = answer?.data.left ?? []; }));

/** Where a contact is not known for certain, whoever verifies the pair says why the two belong together. */
function verify(match) {
    const body = { state: 'verified', seen_digest: match.digest };

    return match.needs_note ? deciding.ask({
        title: word('verifyTitle'),
        action: word('verify'),
        body: match.remarks.filter((remark) => isOpen(remark, match)).map((remark) => said(remark, locale.value)).join(' '),
        fields: [{ key: 'note', type: 'long', label: word('whyInside'), required: true }],
        send: ({ note }) => orShownAgain(api.decideMatch(id.value, match.id, { ...body, note })),
        said: word('is.verified'),
    }) : decide(match, body);
}

const refuse = (ids) => deciding.ask({
    title: tn('consolidation.matches.refuseTitle', ids.length, { n: number(ids.length) }),
    action: word('refuse'),
    body: word('refuseBody'),
    fields: [{ key: 'note', type: 'long', label: word('note') }],
    send: ({ note }) => api.decideMatches(id.value, { ids, state: 'refused', ...(note ? { note } : {}) }),
    said: word('is.refused'),
});

const verifyTicked = async () => {
    let answer = null;
    const seen = Object.fromEntries(rows.value.filter((match) => ticked.value.includes(match.id)).map((match) => [match.id, match.digest]));

    if (await run(async () => { answer = await api.decideMatches(id.value, { ids: ticked.value, state: 'verified', seen_digests: seen }); })) {
        await after(() => { left.value = answer.data.left; });
        if (answer.data.done.length > 0) toast(tn('consolidation.matches.verifiedMany', answer.data.done.length, { n: number(answer.data.done.length) }));
    }
};
const leftSaid = computed(() => left.value.map(({ id: which, reasons }) => {
    const match = rows.value.find((row) => row.id === which);

    return `${match?.sold?.name ? asWritten(match.sold.name) : word('onePair')}: ${reasons.map((reason) => said(reason, locale.value)).join(' ')}`;
}));

/** A pair with a document that is not here any more cannot be verified, so it is decided on its own. */
const whole = computed(() => rows.value.filter((match) => match.digest !== null));
const tick = (match, on) => { ticked.value = on ? [...ticked.value, match.id] : ticked.value.filter((held) => held !== match.id); };
/** Several can be decided together where more than one waits and is whole. */
const several = computed(() => decides.value && !one.value && state.value === 'candidate' && whole.value.length > 1);
const tickAll = (on) => { ticked.value = on ? whole.value.map((match) => match.id) : []; };

/* ── Looking for them ── */
const finding = useDialog(async ({ data }) => {
    reload();
    toast(data.proposed > 0 ? tn('consolidation.matches.found', data.proposed, { n: number(data.proposed) }) : word('foundNone'), data.proposed > 0 ? 'success' : 'info');
    if (state.value === 'candidate' && !one.value) await listed.load();
    else set({ state: null, match: null, page: null });
});
const find = () => finding.ask({
    title: word('findTitle'), action: word('find'), body: word('findBody'),
    held: span.value,
    fields: [{ key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), required: true }],
    send: (body) => api.findMatches(id.value, body), said: '',
});
const paired = () => {
    reload();
    set({ state: null, page: null });
};
const settled = () => {
    reload();
    contacts.load();
};
</script>

<template>
  <GroupPage :purpose="word('subtitle')">
    <template #actions>
      <UiButton v-if="decides" size="sm" variant="primary" @click="find">{{ word('find') }}</UiButton>
    </template>

    <NothingYet v-if="!may.see_figures" :text="t('consolidation.noFigures')" />
    <template v-else>
      <p v-if="one" class="only"><button type="button" class="link" @click="clear"><UiIcon name="chevron" class="only__back" :size="16" />{{ word('showAll') }}</button></p>
      <template v-else>
        <SegmentedTabs :model-value="state" :options="states" :aria-label="word('state')" class="states" @update:model-value="set({ state: $event === 'candidate' ? null : $event, page: null, open: null })" />
        <FilterBar v-if="state !== CONTACTS">
          <UiField :label="word('company')" :for-id="`${field}-company`"><UiSelect :id="`${field}-company`" :model-value="filters.company_id" :options="companies" @update:model-value="set({ company_id: $event, page: null })" /></UiField>
          <UiField :label="word('from')" :for-id="`${field}-from`"><UiInput :id="`${field}-from`" type="date" :model-value="state === ALONE ? span.from : filters.from" @update:model-value="set({ from: $event, page: null })" /></UiField>
          <UiField :label="word('to')" :for-id="`${field}-to`"><UiInput :id="`${field}-to`" type="date" :model-value="state === ALONE ? span.to : filters.to" @update:model-value="set({ to: $event, page: null })" /></UiField>
        </FilterBar>
      </template>

      <LoneDocuments v-if="state === ALONE && !one" :span="span" :company="filters.company_id" @paired="paired" />
      <GroupContacts v-else-if="state === CONTACTS && !one" :contacts="contacts" @settled="settled" />
      <ResourceState v-else :resource="listed">
        <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="whole" @retry="again" /></template>
        <ListAndReading v-if="rows.length > 0" v-model:chosen="open" :items="rows" :label="word(`states.${state}`)" :name-of="nameOf">
          <template v-if="several" #bar>
            <label class="all"><input type="checkbox" class="tick" :checked="ticked.length === whole.length" @change="tickAll($event.target.checked)" /> {{ word('chooseAll') }}</label>
          </template>
          <template #item="{ item }">
            <span class="pair">
              <span class="pair__names"><b><bdi>{{ numberOf(item.sold) }}</bdi></b><UiIcon name="reconcile" :size="15" /><b><bdi>{{ numberOf(item.bought) }}</bdi></b><UiIcon v-for="remark in (item.remarks ?? []).filter((one) => isOpen(one, item))" :key="remark.code" class="pair__ask" name="alert" :size="15" :label="said(remark, locale)" /><UiIcon v-if="ticked.includes(item.id)" name="done" :size="18" :label="word('chosen')" /></span>
              <span class="pair__figure"><AmountCell :metric="(item.sold ?? item.bought)?.untaxed" /></span>
              <span class="pair__says">{{ said(item.basis, locale) }} <bdi>{{ formatFacts([...new Set([item.sold, item.bought].filter((one) => one?.on).map((one) => formatDate(one.on, locale)))], locale) }}</bdi></span>
              <span class="pair__gap" :class="{ 'pair__gap--open': differs(item) }"><template v-if="differs(item)">{{ word('difference') }} <AmountCell :metric="item.difference" signed :show-currency="false" /></template><template v-else-if="!item.difference">{{ word('noDifference') }}</template></span>
            </span>
          </template>
          <template #reading="{ item }">
            <MatchReading :match="item" :decides="decides">
              <template #acts>
                <label v-if="several && item.digest" class="all"><input type="checkbox" class="tick" :checked="ticked.includes(item.id)" :aria-label="word('chooseOne', { name: item.sold?.name ?? '' })" @change="tick(item, $event.target.checked)" /> {{ word('withOthers') }}</label>
                <UiButton v-if="item.state.code === 'candidate'" size="sm" variant="ghost" :disabled="busy" @click="refuse([item.id])">{{ word('refuse') }}</UiButton>
                <UiButton v-if="item.state.code !== 'candidate'" size="sm" variant="ghost" :disabled="busy" @click="takeBack(item)">{{ word('undo') }}</UiButton>
                <UiButton v-if="item.digest && !item.counts" size="sm" variant="primary" :disabled="busy" @click="verify(item)">{{ word('verify') }}</UiButton>
              </template>
            </MatchReading>
          </template>
          <template v-if="meta?.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" /></template>
        </ListAndReading>
        <NothingYet v-else :text="word(`none.${state}`)"><UiButton v-if="decides && state === 'candidate'" size="sm" @click="find">{{ word('find') }}</UiButton></NothingYet>
      </ResourceState>

      <RefusalNote :reasons="[...refusals, ...leftSaid]" />
      <div v-if="ticked.length > 0" class="hand" role="status">
        <p>{{ isolateFigures(tn('consolidation.matches.ticked', ticked.length, { n: number(ticked.length) })) }}</p>
        <UiButton size="sm" :disabled="busy" @click="refuse(ticked)">{{ word('refuse') }}</UiButton>
        <UiButton size="sm" variant="primary" :loading="busy" @click="verifyTicked">{{ word('verify') }}</UiButton>
      </div>
    </template>
    <LegalDialog :dialog="finding" />
    <LegalDialog :dialog="deciding" />
  </GroupPage>
</template>

<style scoped>
.states { align-self: flex-start; }
.only { margin: 0; }
.link { display: inline-flex; align-items: center; gap: var(--space-1); min-block-size: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; }
.link:hover { text-decoration: underline; }
html:not([dir='rtl']) .only__back { transform: scaleX(-1); }
.all { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding-inline: var(--space-3); font-size: var(--type-1); cursor: pointer; }
.tick { inline-size: 20px; block-size: 20px; accent-color: var(--text); }
.pair { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.pair__names { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); min-inline-size: 0; font-size: var(--type-1); }
.pair__names b { font-weight: var(--weight-name); }
.pair__names svg { flex: none; color: var(--text-3); }
.pair__names .pair__ask { color: var(--watch); }
.pair__figure { font-weight: var(--weight-figure); }
.pair__says, .pair__gap { font-size: var(--type-1); color: var(--text-3); }
.pair__gap { text-align: end; }
.pair__gap--open { color: var(--critical); font-weight: var(--weight-word); }
.hand { position: sticky; inset-block-end: var(--space-3); z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding: var(--space-3) var(--space-5); border-radius: var(--corner-tile); background: var(--lime-fill); color: var(--lime-on); }
.hand p { flex: 1 1 12rem; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
