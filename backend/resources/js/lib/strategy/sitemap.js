/*
 * The seven groups of the strategic center and the order of the pages in each, on the web as on the
 * phone. It says where a page stands, and not that there is one: a page is there once a file of
 * `lib/strategy/pages` lists it. One that is not named here comes last in its group.
 */
export const SITEMAP = {
    overview: ['tower', 'portfolio', 'health', 'coverage', 'briefing'],
    business: ['onboarding', 'knowledge', 'assets', 'brands'],
    market: [
        'research', 'finds', 'expansion', 'markets', 'gaps', 'competitors', 'comparisons', 'changes',
        'presence', 'channels', 'reputation', 'brandScore', 'watchlists',
    ],
    opportunities: ['pipeline', 'papers', 'partners', 'plans', 'objectives', 'initiatives', 'analyses', 'capitalOptions'],
    autopilot: ['guardians', 'incidents', 'forecasts', 'remediation'],
    executive: ['warRoom', 'decisions', 'office', 'briefings', 'accountability'],
    administration: ['workspace', 'officer', 'sources', 'budget', 'settings'],
};

export const STRATEGY_GROUPS = Object.keys(SITEMAP);

const placeOf = ({ group, key }) => (SITEMAP[group].includes(key) ? SITEMAP[group].indexOf(key) : SITEMAP[group].length);

/** The pages of the navigation in the order they are drawn in. */
export const inOrder = (pages) => STRATEGY_GROUPS.flatMap((group) => pages.filter((page) => page.group === group).sort((one, other) => placeOf(one) - placeOf(other)));
