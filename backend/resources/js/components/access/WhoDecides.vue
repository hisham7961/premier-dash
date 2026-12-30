<script setup>
/*
 * Who may say yes today to what waits for a second person, permission by permission.
 *
 * Only an owner hands these out, and somebody may have one with their role, by name, for some
 * companies or through an engagement. It is only read here: a person's own rows are where it changes.
 *
 * Read as a table: a person a column, a permission a row, and a bead where they may. A half bead is for some companies only, and for
 * which stands under the table. How each came to it is said in words to whoever hears the page, and in a narrow window, where the
 * table has no room, to everybody.
 */
import { computed } from 'vue';
import FirstFew from '../FirstFew.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import ResourceState from '../ResourceState.vue';
import RowList from '../legal/RowList.vue';
import { admin as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { companiesHeld } from '../../lib/companiesHeld.js';
import { formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';

const { t, tn, locale } = useI18n();
const word = (key, slots) => t(`permissions.decides.${key}`, slots);
const named = (list) => formatList(list.map(({ name }) => asWritten(name)), locale.value);

const isNarrow = useNarrow();
const held = useResource((signal) => api.whoDecides(signal), { immediate: true });
defineExpose({ load: held.load });

/** How they came to it is said once over all who came to it the same way. Who has it for some companies has a line of their own. */
const heldBy = (people) => [...new Set(people.map((one) => (one.source === 'companies' ? one : one.source)))].map((way) => (typeof way === 'string'
    ? word(`through.${way}`, { names: named(people.filter((one) => one.source === way)) })
    : word('from.companies', { name: asWritten(way.name), companies: companiesHeld(way, tn, locale.value) })));

const owners = computed(() => named(held.data.value.meta.owners));
const rows = computed(() => held.data.value.data.map((permission) => ({
    key: permission.key,
    name: inLocale(permission, 'label', locale.value),
    about: permission.people.length === 0
        ? [word('nobody')]
        : heldBy(permission.people),
    by: new Map(permission.people.map((one) => [one.id, one.source === 'companies' ? 'some' : one.source])),
})));
/** Everybody who may say yes to something, whoever may to most of it first. */
const people = computed(() => [...new Map(held.data.value.data.flatMap((one) => one.people).map((one) => [one.id, asWritten(one.name)]))]
    .map(([id, name]) => ({ id, name, many: rows.value.filter(({ by }) => by.has(id)).length })).sort((a, b) => b.many - a.many));
/** The ways that somebody came to one of these, each with the bead that stands for it. */
const ways = computed(() => ['role', 'override', 'engagement'].filter((way) => held.data.value.data.some((one) => one.people.some(({ source }) => source === way))));
/** For which companies the half beads are, once for each person and set of companies. */
const partly = computed(() => [...new Set(held.data.value.data.flatMap((one) => one.people).filter((one) => one.source === 'companies').map((way) => word('from.companies', { name: asWritten(way.name), companies: companiesHeld(way, tn, locale.value) })))]);
</script>

<template>
  <ResourceState :resource="held" :rows="4">
    <Sheet :title="word('title')" :notes="[word('note'), word('owners', { names: owners })]">
      <SheetPart>
        <FirstFew v-if="isNarrow || people.length === 0" v-slot="{ rows: shown }" :rows="rows" :most="5"><RowList bare :rows="shown" /></FirstFew>
        <div v-else class="table" tabindex="0" role="group" :aria-label="word('title')">
          <table>
            <thead aria-hidden="true"><tr><td /><th v-for="one in people" :key="one.id" scope="col"><bdi>{{ one.name }}</bdi></th></tr></thead>
            <tbody>
              <tr v-for="row in rows" :key="row.key">
                <th scope="row">{{ row.name }}<p v-for="line in row.about" :key="line" :class="row.by.size > 0 ? 'sr-only' : 'table__nobody'">{{ line }}</p></th>
                <td v-for="one in people" :key="one.id" aria-hidden="true"><i :class="`is-${row.by.get(one.id) ?? 'none'}`" /></td>
              </tr>
            </tbody>
          </table>
        </div>
        <ul v-if="!isNarrow && ways.length + partly.length > 0" class="partly" aria-hidden="true"><li v-for="way in ways" :key="way"><i :class="`is-${way}`" />{{ word(`way.${way}`) }}</li><li v-for="line in partly" :key="line"><i class="is-some" />{{ line }}</li></ul>
      </SheetPart>
    </Sheet>
  </ResourceState>
</template>

<style scoped>
/* What is only read aloud lies in the box that scrolls, or it would widen the page. */
.table { position: relative; overflow-x: auto; }
table { inline-size: 100%; border-collapse: separate; border-spacing: 0; }
thead th { min-inline-size: 72px; max-inline-size: 112px; padding: 0 var(--space-1) var(--space-3); vertical-align: bottom; font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-head); }
tbody th { min-inline-size: 168px; padding: var(--space-1) var(--space-3) var(--space-1) 0; font-size: var(--type-1); font-weight: var(--weight-word); text-align: start; }
tbody td { block-size: 36px; padding: 0; text-align: center; }
tbody tr:hover > * { background: var(--up); }
tbody tr > :first-child { border-start-start-radius: var(--corner-small); border-end-start-radius: var(--corner-small); }
tbody tr > :last-child { border-start-end-radius: var(--corner-small); border-end-end-radius: var(--corner-small); }
.table__nobody { margin: 0; color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-text); }
i { display: inline-block; vertical-align: middle; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); background: var(--teal-hue); }
/* A role fills the bead, a name in its own right has a ring around it, and an engagement is a bar. */
.is-override { box-sizing: border-box; border: 2px solid var(--teal-hue); background: radial-gradient(circle, var(--teal-hue) 4px, transparent 4.5px); }
.is-engagement { block-size: 8px; }
.is-some { box-sizing: border-box; border: 2px solid var(--teal-hue); background: linear-gradient(to top, var(--teal-hue) 50%, transparent 50%); }
.is-none { inline-size: 5px; block-size: 5px; background: var(--body); }
.partly { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; color: var(--text-2); font-size: var(--type-1); }
.partly li { display: inline-flex; align-items: center; gap: var(--space-2); }
</style>
