/*
 * The acts on one employee: which the server offers its reader, and what each opens. A move is `MoveDialog`, which
 * says first what it changes; a new name is a form.
 */
import { computed, shallowRef } from 'vue';
import { useDialog } from './useDialog.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';
import { useWorkforceStore } from '../stores/workforce.js';
import { useWhatWasRead } from './useWhatWasRead.js';

/** What is met most first. An approval and the tests of a version are on the page of its terms. */
const MOVES = ['promotion', 'place', 'active', 'limited', 'draft', 'suspended', 'transfer', 'rename', 'retired'];

/** @param {import('vue').Ref<object|null>} one as `GET deployments/{d}` tells it */
export function useStaffActs(one, after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const store = useWorkforceStore();
    const dialog = useDialog(after);
    const moving = shallowRef(null);
    const word = (key) => t(`workforce.people.employee.${key}`);

    /** Moving and promoting are asked for with the same right; another company takes a second office that is open. */
    const offered = (may) => ({
        promotion: may.includes('place'), transfer: may.includes('retired') && ['active', 'limited', 'suspended', 'approved'].includes(one.value.state) && store.offices.some((other) => other.id !== null && other.id !== store.openId && other.kind === 'company'),
        // Only one that was at work comes back to it; a draft becomes one by its tests.
        active: one.value.state === 'suspended' && may.includes('active'), limited: one.value.state === 'suspended' && may.includes('limited'), draft: one.value.state === 'retired' && may.includes('draft'),
    });
    const acts = computed(() => {
        const may = one.value?.may ?? [];
        const own = one.value ? offered(may) : {};

        return MOVES.filter((act) => own[act] ?? may.includes(act));
    });

    const read = useWhatWasRead(() => one.value?.lock_version, after);
    const rename = () => dialog.ask(read.asked({
        title: word('renameTitle'), about: inLocale(one.value, 'name', locale.value), body: word('renameBody'), action: word('save'), said: word('saved'),
        held: { name: one.value.name, name_ar: one.value.name_ar, title: one.value.title, title_ar: one.value.title_ar, about: one.value.about, about_ar: one.value.about_ar },
        fields: [
            { key: 'name', type: 'both', label: word('nameField'), required: true }, { key: 'title', type: 'both', label: word('title'), required: true },
            { key: 'about', type: 'bothLong', label: word('about') }, { key: 'reason', type: 'long', label: word('reason') },
        ],
        send: ({ name, title, about, ...body }) => read.send((seen) => office.put(`/deployments/${one.value.id}`, {
            name_en: name, name_ar: body.name_ar, title_en: title, title_ar: body.title_ar, about_en: about, about_ar: body.about_ar, reason: body.reason, lock_version: seen,
        })),
    }));

    return {
        acts, dialog, moving,
        name: (act) => word(act === 'rename' ? 'rename' : `act.${act}`),
        act: (act) => (act === 'rename' ? rename() : (moving.value = act)),
        moved: () => { moving.value = null; after(); },
    };
}
