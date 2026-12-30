<script setup>
/*
 * Every role against every part of the platform: a full disc holds the whole part, a disc with a figure in it so many of its
 * permissions, and a point none. A coral bead says that something sensitive is among them. The head of a column opens the role.
 *
 *     <RoleMatrix v-model:chosen="key" :roles="roles" :groups="groups" :name-of="nameOf" :caption="…" />
 */
import { computed } from 'vue';
import UiIcon from '../UiIcon.vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    roles: { type: Array, required: true },
    /** The catalogue as the server sends it: `[{ group, permissions: [{ key, sensitive, … }] }]`. */
    groups: { type: Array, required: true },
    nameOf: { type: Function, required: true },
    caption: { type: String, required: true },
});
const chosen = defineModel('chosen', { type: String, default: '' });
const { t, tn, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });

const rows = computed(() => props.groups.map(({ group, permissions }) => ({
    group,
    total: permissions.length,
    cells: props.roles.map((role) => {
        // An owner is not held to a list, so an empty one is not read as nothing.
        const held = role.is_owner_role ? permissions : permissions.filter(({ key }) => role.permissions.includes(key));

        return { id: String(role.id), held: held.length, part: held.length / Math.max(1, permissions.length), grave: held.some((one) => one.sensitive) };
    }),
})));
const said = (cell, row) => (cell.held === row.total ? t('admin.roles.wholePart') : t('admin.roles.heldOf', { held: n(cell.held), total: n(row.total) }));
</script>

<template>
  <div class="matrix" tabindex="0" role="region" :aria-label="caption">
    <table>
      <caption class="sr-only">{{ caption }}</caption>
      <thead>
        <tr>
          <td />
          <th v-for="role in roles" :key="role.id" scope="col" :class="{ on: chosen === String(role.id) }">
            <button type="button" class="matrix__role" :aria-pressed="String(chosen === String(role.id))" @click="chosen = String(role.id)"><span>{{ nameOf(role.key, role) }}</span><span class="matrix__people">{{ tn('admin.roles.people', role.user_count) }}</span></button>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.group">
          <th scope="row">{{ t(`permissions.group.${row.group}`, {}, row.group) }}<span class="matrix__of num">{{ n(row.total) }}</span></th>
          <td v-for="cell in row.cells" :key="cell.id" :class="{ on: chosen === cell.id }">
            <span class="sr-only">{{ said(cell, row) }}</span>
            <span class="disc" :class="{ 'disc--whole': cell.part === 1, 'disc--none': cell.held === 0 }" :style="{ '--part': `${cell.part * 100}%` }" aria-hidden="true"><UiIcon v-if="cell.part === 1" name="check" :size="15" /><template v-else-if="cell.held > 0">{{ n(cell.held) }}</template><i v-if="cell.grave" class="disc__grave" /></span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
/* What is only read aloud lies in the box that scrolls, or it would widen the page. */
.matrix { position: relative; overflow-x: auto; margin-inline: calc(-1 * var(--space-2)); }
table { inline-size: 100%; border-collapse: separate; border-spacing: 0; }
th { font-weight: var(--weight-word); }
tbody th { padding: 0 var(--space-3); font-size: var(--type-1); text-align: start; white-space: nowrap; }
.matrix__of { margin-inline: var(--space-2); color: var(--text-3); font-weight: var(--weight-text); }
thead th, thead td { padding: 0 var(--space-1) var(--space-2); vertical-align: bottom; }
.matrix__role { display: grid; align-content: end; gap: var(--space-1); justify-items: center; inline-size: 100%; min-inline-size: 84px; min-block-size: 74px; padding: var(--space-2); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); cursor: pointer; }
.matrix__role:hover { background: var(--control); }
.matrix__role[aria-pressed='true'] { background: var(--now); color: var(--on-now); }
.matrix__people { color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-text); }
[aria-pressed='true'] .matrix__people { color: inherit; }
tbody td { block-size: 40px; padding: 0; text-align: center; }
tbody tr > * { transition: background-color var(--time-quick) var(--spring); }
tbody tr:hover > * { background: color-mix(in srgb, var(--text) 6%, transparent); }
tbody tr > :first-child { border-start-start-radius: var(--corner-small); border-end-start-radius: var(--corner-small); }
tbody tr > :last-child { border-start-end-radius: var(--corner-small); border-end-end-radius: var(--corner-small); }
tbody td.on { background: color-mix(in srgb, var(--now) 13%, transparent); }
tbody tr:first-child td.on { border-start-start-radius: var(--corner-inner); border-start-end-radius: var(--corner-inner); }
tbody tr:last-child td.on { border-end-start-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
.disc { position: relative; display: inline-grid; place-items: center; inline-size: 30px; block-size: 30px; border-radius: var(--corner-pill); background: conic-gradient(var(--teal-hue) var(--part), var(--ring-rest) 0); font-size: var(--type-0); font-weight: var(--weight-lead); vertical-align: middle; }
.disc:not(.disc--whole, .disc--none)::before { content: ''; position: absolute; inset: 4px; border-radius: inherit; background: var(--fill-b, var(--tile)); z-index: 0; }
.disc { isolation: isolate; }
.disc:not(.disc--whole, .disc--none)::before { z-index: -1; }
.disc--whole { background: linear-gradient(150deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
.disc--none { inline-size: 6px; block-size: 6px; background: var(--body); }
.disc__grave { position: absolute; inset-block-start: -2px; inset-inline-end: -2px; inline-size: 11px; block-size: 11px; border: 2px solid var(--fill-b, var(--tile)); border-radius: var(--corner-pill); background: var(--coral-hue); }
@media (max-width: 1239px) { tbody th { position: sticky; inset-inline-start: 0; z-index: 1; white-space: normal; min-inline-size: 104px; border-radius: 0; background: color-mix(in srgb, var(--fill-a, var(--tile)) 45%, var(--fill-b, var(--tile))); } }
</style>
