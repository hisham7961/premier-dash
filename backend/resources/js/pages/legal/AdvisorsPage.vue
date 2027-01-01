<script setup>
/*
 * People from outside the business who work for it: who waits for what, what each is engaged for,
 * and inviting another.
 *
 * An adviser is one person, whichever of the entities they are engaged for, so this list is not the
 * chosen entity's. An entity this reader cannot open is not named in it.
 */
import { computed, ref } from 'vue';
import AdvisorTabs from '../../components/legal/advisors/AdvisorTabs.vue';
import DotCount from '../../components/layout/DotCount.vue';
import FigureText from '../../components/ui/FigureText.vue';
import HoldsAlong from '../../components/legal/advisors/HoldsAlong.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkOnce from '../../components/legal/LinkOnce.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableName from '../../components/OpenableName.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale, inOneLine } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { legalAdvisers as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();

const list = useCompanyResource((signal) => api.all(signal));
const people = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const name = (row) => inLocale(row, 'name', locale.value);

/** An engagement that stands or is about to. What is over is on the adviser's own page. */
const current = ({ engagements }) => engagements.filter(({ state }) => ['standing', 'not_begun'].includes(state));
const engaged = computed(() => people.value.flatMap((person) => current(person).map((one) => ({ ...one, person }))).sort((a, b) => (a.until < b.until ? -1 : 1)));
const standing = computed(() => engaged.value.filter(({ state }) => state === 'standing').length);

const open = (row) => ({ name: 'legal.advisor', params: { advisor: row.id } });
const toEngagement = (one) => ({ name: 'legal.engagement', params: { entity: one.entity.id, engagement: one.id } });

/** Each engagement along its days, the first to end first. An account that was stopped keeps its engagement and opens nothing. */
/** What stands in the way of somebody signing in: an account that was closed, a link nobody opened. Who signs in has no word for it. */
const accountOf = (row) => {
    if (!row.active) return t('legal.adviser.blocked');

    return row.invitation === null || row.invitation.state === 'accepted' ? null : name(row.invitation.state_label);
};
const along = computed(() => engaged.value.map((one) => ({
    key: one.id,
    name: one.person.name,
    to: open(one.person),
    under: inOneLine([name(one.discipline_label), name(one.entity)], locale.value),
    underTo: toEngagement(one),
    note: inOneLine([one.person.role && name(one.person.role), accountOf(one.person)], locale.value) || null,
    from: one.from,
    until: one.until,
    looks: one.state,
    says: one.state === 'standing' ? null : name(one.state_label),
})));

/** What waits, by the engagement it waits under: what they ask of us, and what we asked them. */
const waits = (what) => {
    const rows = engaged.value.filter(({ waiting }) => waiting[what] > 0).map((one) => ({ key: one.id, name: one.person.name, under: name(one.entity), count: one.waiting[what], to: toEngagement(one) })).sort((a, b) => b.count - a.count);

    return { rows, count: rows.reduce((all, { count }) => all + count, 0) };
};
const ofUs = computed(() => waits('requests'));
const ofThem = computed(() => waits('reviews'));

/** Everybody who does nothing for us today, with what is so about their account. An account in use says nothing about itself. */
const idle = computed(() => people.value.filter((row) => current(row).length === 0).map((row) => ({
    row,
    account: accountOf(row),
    isDue: row.active && ['expired', 'ended'].includes(row.invitation?.state),
    until: row.active && row.invitation?.state === 'open' ? t('legal.adviser.untilWhen', { date: formatDate(row.invitation.expires_at, locale.value) }) : null,
})));
/** In use, and nobody has said that it is theirs: nothing of theirs counts as signed. */
const unsure = computed(() => people.value.filter((row) => row.active && !row.vouched && (row.invitation === null || row.invitation.state === 'accepted')));

/* ── Inviting ──────────────────────────────────────────────────────────────────────────── */

const invited = ref(null);
const dialog = useDialog((answer) => {
    invited.value = answer;
    list.load();
});

const invite = () => ({
    title: t('legal.adviser.invite.title'),
    body: t('legal.adviser.invite.body', { days: tn('legal.adviser.days', meta.value.invitation_days) }),
    action: t('legal.adviser.invite.act'),
    said: t('legal.adviser.invite.made'),
    fields: [
        { key: 'name', type: 'text', label: t('legal.adviser.invite.name'), required: true },
        { key: 'role', type: 'choice', label: t('legal.adviser.invite.role'), options: meta.value.choices.roles.map((row) => ({ value: row.key, label: name(row) })), required: true },
        { key: 'sign_in', as: 'username', type: 'text', label: t('legal.adviser.invite.signIn'), hint: t('legal.adviser.invite.signInHint'), required: true, wide: true },
        { key: 'locale', type: 'choice', label: t('legal.adviser.invite.language'), options: [{ value: 'ar', label: 'العربية' }, { value: 'en', label: 'English' }], start: locale.value, required: true },
    ],
    // One box for either: the server keeps an address and a name of one's own apart.
    send: ({ sign_in: signIn, ...body }) => api.invite({ ...body, [signIn.includes('@') ? 'email' : 'username']: signIn }),
});
</script>

<template>
  <LegalPage :title="t('legal.adviser.title')" :subtitle="t('legal.adviser.subtitle')">
    <template v-if="meta" #actions>
      <UiButton variant="primary" @click="dialog.ask(invite)">{{ t('legal.adviser.invite.title') }}</UiButton>
    </template>
    <AdvisorTabs />

    <ResourceState :resource="list">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="list.load()" /></template>
      <NothingYet v-if="people.length === 0" :text="t('legal.adviser.none')" />
      <template v-else>
        <LeadArea
          form="step" :label="t('legal.adviser.lead.engaged')" kind="count" :rows="[170, 150]"
          :metric="engaged.length > 0 ? counted(standing) : null" :statement="engaged.length > 0 ? null : t('legal.adviser.lead.nobody')"
          :finding="ofUs.count === 0 ? t('legal.adviser.lead.nothing') : null"
        >
          <HoldsAlong v-if="along.length > 0" :items="along" :today="meta.today" :label="t('legal.adviser.tabs.engagements')" />
          <template v-if="ofUs.count > 0" #beside="{ grips }">
            <Tile rank="signal" :title="t('legal.adviser.lead.requests')" :grips="grips" :wide="12">
              <div class="waits__top"><FigureText class="waits__count" :metric="counted(ofUs.count)" kind="count" /><DotCount :count="ofUs.count" :lines="1" large /></div>
              <ul class="waits">
                <li v-for="one in ofUs.rows" :key="one.key">
                  <OpenableName :to="one.to" class="waits__to"><bdi>{{ one.name }}</bdi></OpenableName>
                  <span v-if="ofUs.rows.length > 1" class="waits__how">{{ isolateFigures(tn('legal.adviser.askedCount', one.count)) }}</span>
                  <span class="waits__under">{{ one.under }}</span>
                </li>
              </ul>
            </Tile>
          </template>
          <template v-if="ofThem.count > 0" #others>
            <Tile hue="sky" :title="t('legal.adviser.lead.reviews')" :wide="12">
              <div class="waits__top"><FigureText class="waits__count" :metric="counted(ofThem.count)" kind="count" /><DotCount :count="ofThem.count" :lines="1" large /></div>
              <ul class="waits">
                <li v-for="one in ofThem.rows" :key="one.key">
                  <OpenableName :to="one.to" class="waits__to"><bdi>{{ one.name }}</bdi></OpenableName>
                  <span v-if="ofThem.rows.length > 1" class="waits__how">{{ isolateFigures(tn('legal.adviser.questions', one.count)) }}</span>
                  <span class="waits__under">{{ one.under }}</span>
                </li>
              </ul>
            </Tile>
          </template>
        </LeadArea>

        <TileGrid v-if="idle.length + unsure.length > 0">
          <Tile v-if="idle.length > 0" :title="t('legal.adviser.notEngaged')" :wide="unsure.length > 0 ? 6 : 12">
            <ul class="people">
              <li v-for="one in idle" :key="one.row.id">
                <OpenableName :to="open(one.row)" class="people__to"><bdi>{{ one.row.name }}</bdi></OpenableName>
                <span v-if="one.account" class="people__is" :class="{ 'people__is--due': one.isDue }">{{ one.account }}</span>
                <span v-if="one.row.role || one.until" class="people__under">{{ isolateFigures(inOneLine([one.row.role && name(one.row.role), one.until], locale)) }}</span>
              </li>
            </ul>
          </Tile>
          <Tile v-if="unsure.length > 0" :title="t('legal.adviser.vouch.missingAll')" :wide="idle.length > 0 ? 6 : 12">
            <ul class="people">
              <li v-for="row in unsure" :key="row.id">
                <OpenableName :to="open(row)" class="people__to"><bdi>{{ row.name }}</bdi></OpenableName>
                <span v-if="row.role" class="people__under">{{ name(row.role) }}</span>
              </li>
            </ul>
            <template #foot><p class="people__why">{{ t('legal.adviser.vouch.missingWhy') }}</p></template>
          </Tile>
        </TileGrid>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
    <LinkOnce
      :link="invited?.data.link ?? null"
      :title="t('legal.adviser.invite.link', { name: asWritten(invited?.data.name) })"
      :body="invited ? t('legal.adviser.invite.linkBody', { at: formatDateTime(invited.data.invitation?.expires_at, locale) }) : null"
      :note="invited ? inLocale(invited.meta.note, 'text', locale) : null"
      @close="invited = null"
    />
  </LegalPage>
</template>

<style scoped>
.waits__top { display: flex; align-items: center; gap: var(--space-4); }
.waits__count { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.waits, .people { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.waits { margin-block-start: auto; padding-block-start: var(--space-3); }
.waits li, .people li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-4); }
.waits__to, .people__to { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; overflow-wrap: anywhere; }
:is(.waits__to, .people__to):hover { text-decoration: underline; text-underline-offset: 3px; }
.waits__how { font-size: var(--type-1); font-weight: var(--weight-name); }
.waits__under { grid-column: 1; font-size: var(--type-1); line-height: var(--leading-body); }
.people__is { font-size: var(--type-1); font-weight: var(--weight-name); }
.people__is--due { color: var(--amber-ink); }
.people__under, .people__why { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.people__under { grid-column: 1; }
.people__why { margin: 0; }
</style>
