/*
 * Every page this reader may open, with its name in both languages, for the search box: of the whole
 * application, or of the legal center alone.
 */
import { computed } from 'vue';
import { LEGAL_MODULES, PAGES_WITHIN, legalModuleAt, legalNavigation, wayIntoTheCenter } from '../lib/legalModules.js';
import { leadsTo, menuOf } from '../components/SideNav.vue';
import { tIn, useI18n } from '../i18n/index.js';
import { useAuthStore } from '../stores/auth.js';
import { useOpenable } from './useOpenable.js';
import { useTerminologyStore } from '../stores/terminology.js';

const LANGUAGES = ['ar', 'en'];
/** The word everybody uses, for a page that this business calls something else. */
const USUAL = { term: (word, label) => label };

export function useNamedPages() {
    const auth = useAuthStore();
    const opens = useOpenable();
    const terminology = useTerminologyStore();
    const { t } = useI18n();
    const parts = () => [auth.user?.legal_parts_off, auth.user?.legal_parts_resting];

    /** One page by the keys of its names, the first of which it is shown by. `within` are the keys of where it stands. */
    const called = (to, keys, within, stands) => ({
        to,
        title: t(keys[0]),
        within: t(stands),
        names: [t, ...LANGUAGES.map((language) => (key) => tIn(language, key))]
            .flatMap((say) => keys.map((key) => [say(key), within.map(say).join(' ')])),
    });

    /** `beside` says which of the names it stands under is read next to it: in the center its group, and elsewhere the center. */
    const center = (beside) => {
        const offered = legalNavigation(auth.canSomewhere, '/legal', ...parts()).flatMap(({ key: group, pages }) => pages.map(({ to, key }) => ({ to, key, group })));

        return offered.flatMap(({ to, key, group }) => {
            const own = LEGAL_MODULES.find((module) => module.key === key);
            const under = [`legal.groups.${group}`, 'nav.legal'];

            return [
                called(to, [`legal.modules.${key}`], under, beside === 'group' ? under[0] : 'nav.legal'),
                ...Object.entries(PAGES_WITHIN)
                    .filter(([address]) => legalModuleAt(address) === own && opens(address) !== null)
                    .map(([address, names]) => called(address, names, [`legal.modules.${key}`, ...under], `legal.modules.${key}`)),
            ];
        });
    };

    /** The main menu in the reader's words, each page with its names in both languages beside them. */
    const menu = () => {
        const shown = menuOf(t, terminology);
        const said = LANGUAGES.map((language) => menuOf((key) => tIn(language, key), USUAL));
        const way = wayIntoTheCenter(auth.canSomewhere, ...parts());

        return shown.flatMap((group, g) => group.items.map((item, i) => ({
            to: leadsTo(item, auth.can, way),
            title: item.label,
            within: t(`nav.${group.key}`),
            names: [[item.label, t(`nav.${group.key}`)], ...said.map((one, l) => [one[g].items[i].label, tIn(LANGUAGES[l], `nav.${group.key}`)])],
        }))).filter(({ to }) => to !== null);
    };

    return {
        /** The pages of the center, for the box that stands in it. */
        ofTheCenter: computed(() => center('group')),
        /** Everything, for the box in the top bar. The reader's own account is on no menu but their own. */
        everywhere: computed(() => [...menu(), { ...called('/settings', ['nav.settings'], [], 'nav.settings'), within: null }, ...center()]),
    };
}
