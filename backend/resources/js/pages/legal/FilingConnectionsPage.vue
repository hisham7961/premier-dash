<script setup>
/*
 * How far this platform is from being able to hand a filing to each authority by itself. It is
 * shipped connected to none, and a person carries every filing until all of this is in place.
 *
 * Every authority is a socket of three pins. The one that was begun and waits for its next step is on the signal; those that have an
 * address stand by themselves, and the many that have none are names with the act that begins.
 */
import { computed } from 'vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Sockets from '../../components/legal/filings/Sockets.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { filingConnections as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { connected: 'positive', no_connector: 'warning', host_not_approved: 'warning', no_verified_endpoint: 'neutral' };

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`legal.filing.connections.${key}`, values);

const known = useCompanyResource((signal) => api.list(signal));
const dialog = useDialog(() => known.load());

const authorities = computed(() => known.data.value?.data ?? []);
const isOpen = computed(() => known.data.value?.meta.sending_is_open === true);
const connected = computed(() => new Set(authorities.value.filter(({ state }) => state === 'connected').map(({ authority_id: id }) => id)).size);
const standing = computed(() => (connected.value === 0
    ? { word: word('none'), tone: 'neutral', why: word('noneWhy') }
    : { word: tn('legal.filing.connections.some', connected.value), tone: isOpen.value ? 'positive' : 'neutral', why: word('someWhy') }));

const mayRecord = computed(() => auth.can('legal.manage_jurisdictions'));
const mayAllow = computed(() => auth.can('legal.manage_settings'));

const rows = computed(() => authorities.value.map((row, at) => ({
    key: `${row.authority_id} ${row.endpoint?.id ?? 0}`,
    id: row.authority_id,
    // An authority with two addresses takes two rows, and an address is added to it once.
    first: authorities.value.findIndex(({ authority_id: id }) => id === row.authority_id) === at,
    endpoint: row.endpoint,
    name: inLocale(row, 'authority', locale.value),
    state: inLocale(row, 'state_label', locale.value),
    tone: TONES[row.state],
    place: inLocale(row, 'jurisdiction', locale.value),
    isConnected: row.state === 'connected',
    pins: [row.endpoint, row.endpoint?.verified_at, row.endpoint?.allowed_at].filter(Boolean).length,
    about: [
        inLocale(row, 'jurisdiction', locale.value),
        row.endpoint && word(row.endpoint.environment === 'live' ? 'liveAt' : 'testAt', { address: asWritten(row.endpoint.url) }),
        row.endpoint?.verified_at && word('seen', { date: formatDate(row.endpoint.verified_at, locale.value), where: asWritten(row.endpoint.verified_from) }),
    ],
})));

const begun = computed(() => rows.value.filter(({ endpoint }) => endpoint));
/** Those without an address, under their place. That they have none is said once, above them. */
const bare = computed(() => Object.entries(Object.groupBy(rows.value.filter(({ endpoint }) => !endpoint), ({ place }) => place)));
/** The first that was begun and still waits for a step. */
const waits = computed(() => begun.value.find(({ pins, isConnected }) => pins < 3 && !isConnected) ?? null);
const stepOf = (row) => (row.endpoint.verified_at ? mayAllow.value && { word: word('allow'), act: () => allow(row) } : mayRecord.value && { word: word('verify'), act: () => verify(row) });

/* ── What may be done about one ────────────────────────────────────────────────────────── */

const add = (row) => dialog.ask({
    title: word('add'),
    body: word('addBody', { authority: row.name }),
    fields: [
        { key: 'url', type: 'text', label: word('address'), hint: word('addressHint'), required: true, wide: true },
        { key: 'environment', type: 'choice', label: word('environment'), required: true, options: ['test', 'live'].map((value) => ({ value, label: word(`environments.${value}`) })) },
        { key: 'connector', type: 'text', label: word('connector'), hint: word('connectorHint'), required: true },
    ],
    held: { environment: 'test' },
    send: (body) => api.add({ ...body, authority_id: row.id }),
});
const verify = (row) => dialog.ask({
    title: word('verify'),
    body: word('verifyBody', { address: asWritten(row.endpoint.url) }),
    fields: [{ key: 'verified_from', type: 'long', label: word('where'), hint: word('whereHint'), required: true }],
    send: ({ verified_from: where }) => api.verify(row.endpoint.id, where),
});
const allow = (row) => dialog.ask({
    title: word('allow'),
    action: word('allow'),
    body: word('allowBody', { address: asWritten(row.endpoint.url) }),
    send: () => api.allow(row.endpoint.id),
});
const remove = (row) => dialog.ask({
    title: word('remove'),
    action: word('remove'),
    body: word('removeBody', { address: asWritten(row.endpoint.url) }),
    danger: true,
    send: () => api.remove(row.endpoint.id),
});
</script>

<template>
  <LegalPage :title="t('legal.filing.tabs.connections')" :subtitle="word('subtitle')">
    <FilingsTabs />

    <ResourceState :resource="known" :rows="5">
      <template v-if="rows.length > 0">
        <LeadArea form="step" :label="word('lead')" :statement="standing.word" :finding="standing.why">
          <Sockets :authorities="rows" />
          <template v-if="waits || !isOpen" #beside="{ grips }">
            <Tile :rank="waits && stepOf(waits) ? 'signal' : null" :hue="waits && stepOf(waits) ? null : 'graphite'" :title="waits ? waits.state : word('lead')" :grips="grips">
              <template v-if="waits">
                <p class="large"><bdi>{{ waits.name }}</bdi></p>
                <p class="says">{{ waits.place }}</p>
                <UiButton v-if="stepOf(waits)" class="act" variant="primary" size="sm" @click="stepOf(waits).act()">{{ stepOf(waits).word }}</UiButton>
              </template>
              <p v-else class="large">{{ word('switchedOff') }}</p>
            </Tile>
          </template>
          <template v-if="waits && !isOpen" #others>
            <Tile :title="word('sendingIs')" hue="sky"><p class="strong">{{ word('switchedOff') }}</p></Tile>
          </template>
        </LeadArea>

        <Sheet :title="word('authorities')" :notes="[word('steps')]">
          <SheetPart v-if="begun.length > 0" :title="word('withAddress')">
            <RowList bare :rows="begun">
              <template v-if="mayRecord || mayAllow" #acts="{ row }">
                <UiButton v-if="mayRecord && !row.endpoint.verified_at" size="sm" @click="verify(row)">{{ word('verify') }}</UiButton>
                <UiButton v-if="mayAllow && row.endpoint.verified_at && !row.endpoint.allowed_at" size="sm" @click="allow(row)">{{ word('allow') }}</UiButton>
                <UiButton v-if="mayRecord" size="sm" variant="ghost" @click="remove(row)">{{ t('legal.filing.forms.remove') }}</UiButton>
                <UiButton v-if="mayRecord && row.first" size="sm" variant="ghost" @click="add(row)">{{ word('add') }}</UiButton>
              </template>
            </RowList>
          </SheetPart>
          <SheetPart v-if="bare.length > 0" :title="word('without')">
            <div class="bare">
              <section v-for="[place, all] in bare" :key="place">
                <h4>{{ place }}</h4>
                <ul>
                  <li v-for="row in all" :key="row.key">
                    <span><bdi>{{ row.name }}</bdi></span> <span class="sr-only">{{ row.state }}</span>
                    <UiButton v-if="mayRecord && row.first" size="sm" variant="ghost" @click="add(row)">{{ word('add') }}</UiButton>
                  </li>
                </ul>
              </section>
            </div>
          </SheetPart>
        </Sheet>
      </template>
      <NothingYet v-else :text="t('legal.filing.published.noAuthority')" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.strong { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.act { align-self: flex-start; margin-block-start: auto; }
.bare { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-4) var(--space-7); font-size: var(--type-1); }
.bare h4 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.bare ul { margin: 0; padding: 0; list-style: none; }
.bare li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 44px; }
.bare li > span:first-child { font-weight: var(--weight-name); }
.bare li :deep(button) { flex: none; white-space: nowrap; }
</style>
