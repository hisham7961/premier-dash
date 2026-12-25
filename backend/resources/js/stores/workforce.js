/*
 * What is in view in the AI Workforce Center: which office, which way it is read, and what it is narrowed to.
 *
 * An office is of one company or of a group, and is chosen by its name. A group is a record of its own and
 * never the sum of what somebody has chosen elsewhere. The office of a company brings that company into view
 * in the other centers; somebody who chooses another company there finds this center on the office of it.
 *
 * The address says the same (`useWorkforceAddress`). Neither is a permission: the server is asked again
 * each time, and an office that is not in its list is not opened whatever the address says.
 */
import { computed, ref, watch } from 'vue';
import { defineStore } from 'pinia';
import { workforce as api } from '../api/workforce.js';
import { useResource } from '../composables/useResource.js';
import { daysIn } from '../lib/strategy/filters.js';
import { OF_AN_OFFICE, VIEWS, numberIn, wordIn } from '../lib/workforce/filters.js';
import { RANGE_PRESETS, useFilterStore } from './filters.js';

const STORAGE_KEY = 'premier.workforce';
/** How the office itself is drawn once somebody chose: the model, or the plan that needs no graphics card. */
const DRAWINGS = ['model', 'plan'];
/** `under` is the company that was chosen in the application when the office was: another one since then leads to its own office. */
const nothing = () => ({ office: null, under: null, entity: null, department: null, role: null, picked: null });
const readable = (name, value) => (name === 'entity' ? numberIn(value) : wordIn(value));

/** An office that was opened by its number, and a company without one by that company. */
export const keyOf = (office) => (office === null ? null : office.id === null ? `company-${office.companies[0]?.id}` : String(office.id));

function restored() {
    try {
        const { kept, view, drawing } = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '{}');

        return {
            kept: {
                office: wordIn(kept?.office), under: Number.isInteger(kept?.under) ? kept.under : null, picked: wordIn(kept?.picked),
                ...Object.fromEntries(OF_AN_OFFICE.map((name) => [name, readable(name, kept?.[name] == null ? null : String(kept[name]))])),
            },
            view: VIEWS.includes(view) ? view : VIEWS[0],
            drawing: DRAWINGS.includes(drawing) ? drawing : null,
        };
    } catch {
        return { kept: nothing(), view: VIEWS[0], drawing: null };
    }
}

export const useWorkforceStore = defineStore('workforce', () => {
    const filters = useFilterStore();
    /** Somebody is in the center. Outside it a change of company asks nothing here. */
    const isOpen = ref(false);
    const center = useResource((signal) => api.offices(signal), { ready: () => isOpen.value });

    const before = restored();
    const kept = ref(before.kept);
    const view = ref(before.view);
    const drawing = ref(before.drawing);
    /** What an address names, until the list says whether it is theirs: `{ office }` or `{ entity }`. */
    const named = ref(null);
    const isRefused = ref(false);

    const answer = computed(() => center.data.value?.data ?? center.data.value ?? null);
    const isOn = computed(() => answer.value?.on === true);
    /** Those the reader may know of, a company without an office among them, each with why it is closed. */
    const offices = computed(() => answer.value?.offices ?? []);
    const isOpenFor = (one) => isOn.value && one.id !== null && (one.why ?? null) === null && ['on', 'paused', 'stopped'].includes(one.state);

    const ofCompany = (id) => offices.value.find(({ kind, companies }) => kind === 'company' && companies[0]?.id === id) ?? null;

    const office = computed(() => {
        const chosen = offices.value.find((one) => keyOf(one) === kept.value.office) ?? null;
        if (chosen !== null && kept.value.under === filters.entity) return chosen;

        return ofCompany(filters.entity) ?? chosen ?? offices.value.find(isOpenFor) ?? offices.value[0] ?? null;
    });

    /** The number of the office in view where it stands open, or null. */
    const openId = computed(() => (office.value !== null && isOpenFor(office.value) ? office.value.id : null));

    function choose(key) {
        const one = offices.value.find((other) => keyOf(other) === key);
        if (!one) return;
        if (one.kind === 'company') filters.setEntity(one.companies[0].id);
        // A department, a role and whoever was picked belong to the office that is left.
        kept.value = { ...nothing(), office: key, under: filters.entity };
    }

    // Before anything is drawn: the page of an address never opens on another office than the one it names.
    watch([named, () => center.state.value, offices], () => {
        if (named.value === null || center.state.value !== 'ready') return;
        const { office: id, entity, ...own } = named.value;
        const found = id !== null ? offices.value.find((one) => one.id === id) : office.value?.companies.some((one) => one.id === entity) ? office.value : ofCompany(entity);
        named.value = null;
        isRefused.value = !found;
        if (!found) return;
        if (keyOf(found) !== keyOf(office.value)) choose(keyOf(found));
        narrow({ ...own, entity });
    }, { flush: 'sync' });

    const isOurs = () => kept.value.office === keyOf(office.value) && kept.value.under === filters.entity;
    const hasCompany = (id) => office.value?.kind === 'group' && office.value.companies.some((one) => one.id === id);

    /** What a filter stands on, or null where it is not narrowed by it. */
    const valueOf = (name) => {
        if (name === 'days') return filters.range;
        if (!isOurs()) return null;

        return name === 'entity' && !hasCompany(kept.value.entity) ? null : kept.value[name];
    };

    /** @param {object} changes by name of the filter, `picked` among them; `days` is `{ range, start, end }` */
    function narrow({ days, ...own }) {
        if (days?.range === 'custom') filters.setCustomRange(days.start, days.end);
        else if (days && RANGE_PRESETS.includes(days.range)) filters.setRange(days.range);
        const said = Object.fromEntries(Object.entries(own).filter(([, value]) => value !== undefined));
        if (Object.keys(said).length === 0 || office.value === null) return;
        kept.value = { ...(isOurs() ? kept.value : { ...nothing(), office: keyOf(office.value), under: filters.entity }), ...said };
    }

    /** The filters of these names as an address and a request have them: only those that are set. */
    const inAddress = (names) => Object.fromEntries(names.flatMap((name) => {
        if (name !== 'days') return [[name, valueOf(name)]];

        return filters.isCustom ? [['range', 'custom'], ['start', filters.start], ['end', filters.end]] : [['range', filters.range]];
    }).filter(([, value]) => value !== null).map(([name, value]) => [name, String(value)]));

    /** Takes from an address what it names, and leaves everything else as it was chosen. */
    function read(query, { of, takes, drawn }) {
        isRefused.value = false;
        const days = takes.includes('days') ? daysIn(query, RANGE_PRESETS) : null;
        if (days !== null) narrow({ days });
        if (of !== 'office') return;

        if (drawn && VIEWS.includes(query.view)) view.value = query.view;
        const said = [...takes.filter((name) => OF_AN_OFFICE.includes(name)), ...(drawn ? ['picked'] : [])]
            .map((name) => [name, readable(name, query[name])]).filter(([, value]) => value !== null);
        const [id, entity] = [numberIn(query.office), numberIn(query.entity)];
        if (id !== null || entity !== null) named.value = { ...Object.fromEntries(said), office: id, entity: entity ?? undefined };
        else if (said.length > 0) narrow(Object.fromEntries(said));
    }

    watch([kept, view, drawing], () => {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ kept: kept.value, view: view.value, drawing: drawing.value }));
        } catch {
            // Without storage the choice lasts as long as the page does.
        }
    });

    function enter() {
        isOpen.value = true;
        if (center.state.value === 'idle') center.load();
    }

    function leave() {
        isOpen.value = false;
    }

    function reset() {
        kept.value = nothing();
        named.value = null;
        isRefused.value = false;
        view.value = VIEWS[0];
        drawing.value = null;
        center.clear();
    }

    return {
        state: center.state, error: center.error, answer, isOn, offices, office, openId, named, isRefused, view, drawing, isOpenFor,
        choose, valueOf, narrow, inAddress, read, enter, leave, reset,
        reload: () => center.load(),
        setView: (chosen) => { if (VIEWS.includes(chosen)) view.value = chosen; },
        setDrawing: (chosen) => { if (DRAWINGS.includes(chosen)) drawing.value = chosen; },
        forgetNamed: () => { isRefused.value = false; },
    };
});
