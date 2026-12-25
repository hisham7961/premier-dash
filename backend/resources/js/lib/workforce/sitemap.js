/*
 * The five groups of the AI Workforce Center and the order of the pages in each, on the web as on the
 * phone. It says where a page stands, and not that there is one: a page is there once a file of
 * `lib/workforce/pages` lists it. One that is not named here comes last in its group.
 */
export const SITEMAP = {
    headquarters: ['office', 'organisation', 'rooms', 'meetings'],
    workforce: ['employees', 'studio', 'templates', 'skills', 'people', 'assistant'],
    operations: ['tower', 'ask', 'myWork', 'work', 'projects', 'schedules', 'results', 'messages', 'myLook'],
    learning: ['academy', 'memory', 'lessons', 'performance', 'models', 'cost'],
    governance: ['approvals', 'governance', 'quality', 'emergency', 'trail', 'health', 'settings'],
};

export const WORKFORCE_GROUPS = Object.keys(SITEMAP);

const placeOf = ({ group, key }) => (SITEMAP[group].includes(key) ? SITEMAP[group].indexOf(key) : SITEMAP[group].length);

/** The pages of the navigation in the order they are drawn in. */
export const inOrder = (pages) => WORKFORCE_GROUPS.flatMap((group) => pages.filter((page) => page.group === group).sort((one, other) => placeOf(one) - placeOf(other)));
