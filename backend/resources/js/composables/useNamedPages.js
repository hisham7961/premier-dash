/*
 * Every page this reader may open, with its name in both languages, for the search box: of the whole
 * application, or of the legal center alone.
 */
import { computed } from 'vue';
import { navigationOf, pageAt } from '../lib/center.js';
import { ENTERPRISE_CENTER } from '../lib/enterprise/center.js';
import { LEGAL_CENTER } from '../lib/legalModules.js';
import { STRATEGY_CENTER } from '../lib/strategy/center.js';
import { WORKFORCE_CENTER } from '../lib/workforce/center.js';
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

    /** One page by the keys of its names, the first of which it is shown by. `within` are the keys of where it stands. */
    const called = (to, keys, within, stands) => ({
        to,
        title: t(keys[0]),
        within: t(stands),
        names: [t, ...LANGUAGES.map((language) => (key) => tIn(language, key))]
            .flatMap((say) => keys.map((key) => [say(key), within.map(say).join(' ')])),
    });

    /** `beside` says which of the names it stands under is read next to it: in the center its group, and elsewhere the center. */
    const pagesOf = (center, beside) => navigationOf(center, opens, center.home)
        .flatMap(({ key: group, pages }) => pages.map(({ to, key }) => ({ to, key, group })))
        .flatMap(({ to, key, group }) => {
            const own = center.pages.find((page) => page.key === key);
            const name = center.pageName(key);
            const under = [center.groupName(group), center.title];

            return [
                called(to, [name], under, beside === 'group' ? under[0] : center.title),
                ...Object.entries(center.within)
                    .filter(([address]) => pageAt(center, address) === own && opens(address) !== null)
                    .map(([address, names]) => called(address, names, [name, ...under], name)),
            ];
        });

    /** The main menu in the reader's words, each page with its names in both languages beside them. */
    const menu = () => {
        const shown = menuOf(t, terminology);
        const said = LANGUAGES.map((language) => menuOf((key) => tIn(language, key), USUAL));

        return shown.flatMap((group, g) => group.items.map((item, i) => ({
            to: leadsTo(item, opens, auth.isFromOutside),
            title: item.label,
            within: t(`nav.${group.key}`),
            names: [[item.label, t(`nav.${group.key}`)], ...said.map((one, l) => [one[g].items[i].label, tIn(LANGUAGES[l], `nav.${group.key}`)])],
        }))).filter(({ to }) => to !== null);
    };

    return {
        /** The pages of a center, for the box that stands in it. */
        ofTheCenter: computed(() => pagesOf(LEGAL_CENTER, 'group')),
        ofStrategy: computed(() => pagesOf(STRATEGY_CENTER, 'group')),
        ofWorkforce: computed(() => pagesOf(WORKFORCE_CENTER, 'group')),
        ofEnterprise: computed(() => pagesOf(ENTERPRISE_CENTER, 'group')),
        /** Everything, for the box in the top bar. The reader's own account is on no menu but their own. */
        everywhere: computed(() => [...menu(), { ...called('/settings', ['nav.settings'], [], 'nav.settings'), within: null }, ...pagesOf(LEGAL_CENTER), ...pagesOf(STRATEGY_CENTER), ...pagesOf(WORKFORCE_CENTER), ...pagesOf({ ...ENTERPRISE_CENTER, pages: ENTERPRISE_CENTER.pages.filter(({ id }) => id !== undefined) })]),
    };
}
