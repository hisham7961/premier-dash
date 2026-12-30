<script setup>
/*
 * Who may do what in the center for this company, and who holds what is sensitive?
 *
 * The people lead: each is a line of the rights there are, filled where the right is theirs, so that whoever holds
 * everything and whoever holds four of them are told apart before a word is read. A person who is pressed narrows the
 * rights under it to their own. In the list a right is its name and what it means; who holds it is said once for nearly
 * all of them, and a right that differs says only by whom. The owners hold every right and stand beside it. It is given and
 * taken where people are administered.
 */
import { computed, ref } from 'vue';
import BigFigure from '../../../components/enterprise/opening/BigFigure.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.holders.${key}`, values);
const store = useEnterpriseStore();
const holders = useEnterpriseResource((ask) => ask('/holders'));
const calledAs = (one) => (one.is_from_outside ? `${asWritten(one.name)} (${word('outside')})` : asWritten(one.name));
const names = (people) => formatList(people.map(calledAs), locale.value);
const n = (value) => formatNumber(value, { locale: locale.value });

const owners = computed(() => holders.data.value?.data?.owners ?? []);
/** What may be seen, and what may be done: a right is one or the other, and its key says which. */
const GROUPS = ['see', 'act'];
const rights = computed(() => (holders.data.value?.data?.rights ?? []).map((one) => ({
    ...one,
    id: one.key,
    group: one.key.startsWith('enterprise.view') ? 'see' : 'act',
    called: inLanguage(locale.value, one.name, one.name_ar),
    who: one.people.length > 0 ? names(one.people) : word('nobody'),
    says: inLanguage(locale.value, one.says, one.says_ar),
})).sort((one, other) => GROUPS.indexOf(one.group) - GROUPS.indexOf(other.group)));
const sensitive = computed(() => rights.value.filter(({ is_sensitive: it }) => it).length);
/** Everybody who holds at least one right here, each once, whoever holds most of them first. */
const everybody = computed(() => {
    const found = new Map(rights.value.flatMap(({ people }) => people.map((one) => [one.id, one])));

    return [...found.values()].map((one) => ({ ...one, holds: new Set(rights.value.filter(({ people }) => people.some(({ id }) => id === one.id)).map(({ key }) => key)) }))
        .sort((one, other) => other.holds.size - one.holds.size);
});

/** What the list is narrowed to: one person's rights, or those that are sensitive. */
const only = ref(null);
const narrow = (to) => { only.value = only.value === to ? null : to; };
const person = computed(() => everybody.value.find(({ id }) => id === only.value) ?? null);
const isNarrow = useNarrow('row');
const shown = computed(() => rights.value.filter((one) => (only.value === null || (only.value === 'sensitive' ? one.is_sensitive : person.value?.holds.has(one.key)))));
const groups = computed(() => GROUPS.map((key) => ({ key, rows: shown.value.filter(({ group }) => group === key) })).filter(({ rows }) => rows.length > 0));

/* Who holds a right is the same for most of them: said once over the list, and a right that differs says by whom. */
const grid = computed(() => sameForAll([{ key: 'name', label: word('right') }, { key: 'who', label: word('people') }], rights.value, {
    of: (row, key) => (key === 'who' ? row.who : row.called),
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row) => !grid.value.columns.some(({ key }) => key === 'who') || isUsual(row.who, grid.value.usual.who);
const usual = computed(() => rights.value.find(isQuiet)?.people ?? null);
const without = (people, others) => people.filter(({ id }) => !others.some((one) => one.id === id));
const differs = (row) => {
    if (row.people.length === 0) return [word('nobody')];
    if (usual.value === null) return [row.who];
    const [more, fewer] = [without(row.people, usual.value), without(usual.value, row.people)];

    return [more.length > 0 ? word('and', { names: names(more) }) : null, fewer.length > 0 ? word('without', { names: names(fewer) }) : null].filter(Boolean);
};
const forAll = computed(() => (rights.value.length === 0 ? [] : grid.value.forAll.map((one) => isolateFigures(one))));
const title = computed(() => (person.value ? word('rightsOf', { name: calledAs(person.value) }) : only.value === 'sensitive' ? word('sensitiveRights') : word('rights')));
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.holders')" :subtitle="word('subtitle', { company: asWritten(inLocale(store.company, 'name', locale)) })">
    <template #actions><OpenableLink class="to" to="/admin/permissions">{{ word('open') }}</OpenableLink></template>
    <ResourceState :resource="holders" :rows="10" page>
      <Gripping v-if="rights.length > 0" form="step" stacked :wide="8" :rows="[170, 170]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('peopleFact')" :wide="12" :grips="grips">
            <p class="count"><BigFigure class="big" :metric="{ state: 'ok', value: everybody.length }" kind="count" /> <span class="count__of">{{ isolateFigures(tn('enterprise.center.holders.besideOwners', everybody.length, { n: n(everybody.length) })) }}</span></p>
            <ul class="people">
              <li v-for="one in everybody" :key="one.id">
                <button type="button" class="person" :aria-pressed="only === one.id" @click="narrow(one.id)">
                  <span class="person__name"><bdi>{{ calledAs(one) }}</bdi></span>
                  <span class="person__rights" aria-hidden="true">
                    <i v-for="right in rights" :key="right.key" class="right" :class="[`right--${right.group}`, { 'right--held': one.holds.has(right.key), 'right--sensitive': right.is_sensitive }]" :title="right.called" />
                  </span>
                  <b class="num">{{ n(one.holds.size) }}</b><span class="heard">{{ isolateFigures(word('ofRights', { n: n(rights.length) })) }}</span>
                </button>
              </li>
            </ul>
            <ul class="legend">
              <li><i class="right right--held" aria-hidden="true" />{{ word('held') }}</li>
              <li><i class="right right--held right--sensitive" aria-hidden="true" />{{ word('heldSensitive') }}</li>
              <li><i class="right" aria-hidden="true" />{{ word('notHeld') }}</li>
            </ul>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile hue="orchid" :title="word('owners')" :wide="12" :grips="grips">
            <p class="owners">{{ names(owners) }}</p>
            <p v-if="owners.length > 0" class="owners__say">{{ word('ownersSay') }}</p>
          </Tile>
        </template>
        <Tile hue="amber" :title="word('sensitiveRights')" :wide="12">
          <p class="count"><BigFigure class="big" :metric="{ state: 'ok', value: sensitive }" kind="count" /> <span>{{ isolateFigures(word('ofRights', { n: n(rights.length) })) }}</span></p>
          <span v-if="sensitive > 0" class="part" aria-hidden="true"><i :style="{ inlineSize: `${(sensitive / rights.length) * 100}%` }" /></span>
          <UiButton v-if="sensitive > 0" class="show" size="sm" variant="primary" :aria-pressed="only === 'sensitive'" @click="narrow('sensitive')">{{ word(only === 'sensitive' ? 'showAll' : 'showThem') }}</UiButton>
        </Tile>
      </Gripping>
      <Sheet v-if="rights.length > 0" :title="title" :notes="forAll">
        <div v-if="only !== null" class="narrowed"><span>{{ isolateFigures(tn('enterprise.center.holders.shownN', shown.length, { n: n(shown.length), all: n(rights.length) })) }}</span><UiButton size="sm" @click="only = null">{{ word('showAll') }}</UiButton></div>
        <section v-for="group in groups" :key="group.key" class="group" :aria-labelledby="`rights-${group.key}`">
          <h3 :id="`rights-${group.key}`">{{ word(`groups.${group.key}`) }}</h3>
          <ul class="rights">
            <li v-for="row in group.rows" :key="row.id" class="one">
              <!-- On a phone the names are read down, and what a right means is behind its name. -->
              <details v-if="row.says && isNarrow"><summary class="one__name"><i class="right right--held" :class="{ 'right--sensitive': row.is_sensitive }" aria-hidden="true" />{{ row.called }} <span v-if="row.is_sensitive" class="one__sensitive">{{ word('sensitive') }}</span></summary><p class="one__says">{{ row.says }}</p></details>
              <template v-else>
                <p class="one__name"><i class="right right--held" :class="{ 'right--sensitive': row.is_sensitive }" aria-hidden="true" />{{ row.called }} <span v-if="row.is_sensitive" class="one__sensitive">{{ word('sensitive') }}</span></p>
                <p v-if="row.says" class="one__says">{{ row.says }}</p>
              </template>
              <template v-if="!isQuiet(row)"><p v-for="line in differs(row)" :key="line" class="one__who">{{ isolateFigures(line) }}</p></template>
              <!-- Whoever hears the page hears every right with all of its holders. -->
              <p class="heard">{{ word('people') }}: {{ row.who }}</p>
            </li>
          </ul>
        </section>
      </Sheet>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.to { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--brand-ink); }
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-2); }
.count :deep(.big) { font-size: var(--type-7); }
.count__of { color: var(--text-muted); }
/* How many of all rights are sensitive, as one length: the dots beside it say who holds them. */
.part { display: block; block-size: 28px; margin-block: auto; overflow: hidden; background: color-mix(in srgb, currentcolor 18%, transparent); border-radius: var(--corner-pill); }
.part i { display: block; block-size: 100%; background: currentcolor; border-radius: inherit; }
/* Every right there is, a dot for each: filled where it is theirs, amber where it is sensitive, a ring where it is not theirs. */
.right { display: inline-block; flex: none; box-sizing: border-box; inline-size: 12px; block-size: 12px; border: 1.5px solid var(--text-3); border-radius: var(--corner-pill); }
.right--held { background: var(--orchid-hue); border-color: var(--orchid-hue); }
.right--held.right--sensitive { background: var(--amber-hue); border-color: var(--amber-hue); }
.right--sensitive:not(.right--held) { border-color: var(--amber-hue); border-style: dotted; }
.people { display: grid; margin: var(--space-4) calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.person { display: grid; grid-template-columns: minmax(0, 14rem) minmax(0, 1fr) auto; align-items: center; gap: var(--space-4); inline-size: 100%; min-block-size: 38px; padding: var(--space-1) var(--space-3); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); color: inherit; text-align: start; background: none; border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.person:hover { background: color-mix(in srgb, var(--text) 8%, transparent); }
.person[aria-pressed='true'] { background: color-mix(in srgb, var(--text) 18%, transparent); }
.person__rights { display: flex; gap: var(--space-1); min-inline-size: 0; }
.person__rights .right { flex: 0 1 14px; inline-size: auto; block-size: auto; aspect-ratio: 1; }
.person__rights .right--see + .right--act { margin-inline-start: var(--space-3); }
.person b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.legend { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: auto 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-muted); }
.legend li { display: flex; align-items: center; gap: var(--space-2); }
.owners { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.owners__say { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-2); }
.show { align-self: start; justify-self: start; margin-block-start: auto; }
.narrowed { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding-inline: var(--space-5); font-size: var(--type-2); }
/* The sheet gives no room at its sides to what it holds. */
.group { display: grid; grid-template-columns: 10rem minmax(0, 1fr); gap: var(--space-4) var(--space-5); padding: var(--space-5); }
.group + .group { border-block-start: 1px solid var(--border); }
.group h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.rights { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.one { display: grid; align-content: start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.one p { margin: 0; }
.one__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.one__name .right { margin-inline-end: var(--space-2); }
.one__sensitive { margin-inline-start: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--warning-text); }
.one__says { color: var(--text-muted); }
.one summary { min-block-size: 28px; cursor: pointer; }
.one__who { font-weight: var(--weight-name); }
.one .heard, .heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
@media (max-width: 760px) {
  .group { grid-template-columns: minmax(0, 1fr); padding-inline: var(--space-4); }
  .narrowed { padding-inline: var(--space-4); }
  .person { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); border-radius: var(--corner-small); }
  .person__rights { grid-area: 2 / 1 / auto / span 2; gap: 0; justify-content: space-between; }
  .person__rights .right { flex-basis: 9px; }
  .rights { gap: var(--space-4); }
}
</style>
