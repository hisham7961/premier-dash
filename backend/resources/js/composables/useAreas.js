/*
 * The places of the application as this reader has them: the groups of the menu, each with its pages, and a center with the
 * groups of its own. The dock, the map and the row under the command bar are three drawings of this one list.
 *
 * What there is and whose it is stays with the register (`menuOf` and `leadsTo` in `lib/menu.js`, `navigationOf` of a center).
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { leadsTo, menuOf } from '../lib/menu.js';
import { navigationOf } from '../lib/center.js';
import { ENTERPRISE_CENTER } from '../lib/enterprise/center.js';
import { LEGAL_CENTER } from '../lib/legalModules.js';
import { STRATEGY_CENTER } from '../lib/strategy/center.js';
import { WORKFORCE_CENTER } from '../lib/workforce/center.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { useOpenable } from './useOpenable.js';

/** The connectivity center also leads to pages that have their place elsewhere, and those are not named twice. */
const CENTERS = Object.fromEntries([LEGAL_CENTER, STRATEGY_CENTER, WORKFORCE_CENTER, { ...ENTERPRISE_CENTER, pages: ENTERPRISE_CENTER.pages.filter(({ id }) => id !== undefined) }]
    .map((center) => [center.home, center]));

const holds = (home, path) => (home === '/' ? path === '/' : path === home || path.startsWith(`${home}/`));

export function useAreas() {
    const auth = useAuthStore();
    const terminology = useTerminologyStore();
    const route = useRoute();
    const opens = useOpenable();
    const { t } = useI18n();

    const areas = computed(() => {
        // Before the address has been read nobody stands anywhere yet: that is not the first page.
        const path = route?.matched?.length === 0 ? '' : route?.path ?? '/';
        const groups = menuOf(t, terminology, auth.legalWaiting).map((group) => ({
            key: group.key,
            icon: group.icon,
            waiting: group.items.reduce((sum, item) => sum + (item.waiting ?? 0), 0),
            items: group.items.map((item) => ({ ...item, home: item.to, to: leadsTo(item, opens, auth.isFromOutside) })).filter(({ to }) => to !== null),
        })).filter(({ items }) => items.length > 0);
        // The longest address that holds the page: "my decisions" stands within the insights.
        const here = groups.flatMap(({ items }) => items).filter(({ home }) => holds(home, path)).sort((a, b) => b.home.length - a.home.length)[0]?.home ?? null;

        return groups.map(({ items, ...group }) => {
            const center = items.length === 1 ? CENTERS[items[0].home] ?? null : null;

            return {
                ...group,
                name: center ? items[0].label : t(`nav.${group.key}`),
                to: items[0].to,
                current: items.some(({ home }) => home === here),
                pages: center ? [] : items.map(({ to, home, label, icon }) => ({ to, label, icon, current: home === here })),
                groups: center ? navigationOf(center, opens, path).map((one) => ({
                    key: one.key, name: t(center.groupName(one.key)), pages: one.pages.map((page) => ({ ...page, label: t(center.pageName(page.key)) })),
                })) : [],
            };
        });
    });

    return { areas, here: computed(() => areas.value.find(({ current }) => current) ?? null) };
}
