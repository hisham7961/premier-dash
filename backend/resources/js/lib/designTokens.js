/* Written by design/build.mjs out of design/tokens.json. Change it there. For a canvas, which reads no custom property. */
export const FACE = "Alexandria";

export const TYPE = { 0: 12, 1: 13, 2: 15, 3: 17, 4: 21, 5: 30, 6: 46, 7: 68 };

/** Each colour as `{ dark, light }`. */
export const COLOUR = {
    page: { dark: '#000000', light: '#e8eaee' },
    tile: { dark: '#1a1b1e', light: '#ffffff' },
    up: { dark: '#28292e', light: '#eff1f4' },
    float: { dark: '#232428', light: '#ffffff' },
    line: { dark: '#303238', light: '#dfe2e8' },
    edge: { dark: '#7d7f89', light: '#7b7f8b' },
    body: { dark: '#383a42', light: '#d5d9e1' },
    text: { dark: '#ffffff', light: '#0a0a0c' },
    'text-2': { dark: '#c6c8cf', light: '#43454f' },
    'text-3': { dark: '#9c9ea8', light: '#5f626e' },
    bone: { dark: '#ffffff', light: '#0a0a0c' },
    'on-bone': { dark: '#0a0a0c', light: '#ffffff' },
    signal: { dark: '#d2fb28', light: '#d2fb28' },
    'on-signal': { dark: '#0d1000', light: '#0d1000' },
    'signal-ink': { dark: '#d2fb28', light: '#4a5f00' },
    in: { dark: '#4fe08d', light: '#0a6d3b' },
    out: { dark: '#ff8a70', light: '#c4330f' },
    third: { dark: '#b99fff', light: '#6a2be0' },
    fourth: { dark: '#ffbf47', light: '#845500' },
    good: { dark: '#4fe08d', light: '#0a6d3b' },
    watch: { dark: '#ffbf47', light: '#845500' },
    critical: { dark: '#ff8080', light: '#c21a2b' },
    scrim: { dark: '#000000c4', light: '#0a0a0ca6' },
    accent: { dark: '#d2fb28', light: '#d2fb28' },
    'on-accent': { dark: '#0d1000', light: '#0d1000' },
    'accent-ink': { dark: '#d2fb28', light: '#4a5f00' },
    now: { dark: '#d2fb28', light: '#0a0a0c' },
    trunk: { dark: '#7d42f4', light: '#7d42f4' },
    'on-trunk': { dark: '#ffffff', light: '#ffffff' },
};

/** Each hue of the drawings: its lit step, the hue, its deep step, and its ink as a word or a line, by theme. */
export const HUE = {
    lime: { dark: ['#eaff8a', '#d2fb28', '#a8cf00'], light: ['#eaff8a', '#cdf620', '#9ec400'], ink: { dark: '#d2fb28', light: '#4a5f00' } },
    violet: { dark: ['#c3a8ff', '#8f5bff', '#5a22cf'], light: ['#a985ff', '#7a3cf5', '#5a22cf'], ink: { dark: '#bda3ff', light: '#6a2be0' } },
    azure: { dark: ['#9dbfff', '#3f7bff', '#1746d1'], light: ['#7da4ff', '#2b66ff', '#1239b0'], ink: { dark: '#8fb4ff', light: '#1b4fdb' } },
    coral: { dark: ['#ffb3a1', '#ff6647', '#c93517'], light: ['#ff9a85', '#f2492a', '#b92c10'], ink: { dark: '#ff8a70', light: '#c4330f' } },
    orchid: { dark: ['#edb8ff', '#d56bfa', '#9a2fc4'], light: ['#dd8cf8', '#bd45e6', '#8f24b8'], ink: { dark: '#e39cff', light: '#8d23b6' } },
    teal: { dark: ['#7ff0e0', '#1fc9b5', '#0a8a7b'], light: ['#5fd9ca', '#0d9f8e', '#06705f'], ink: { dark: '#45dccb', light: '#076f63' } },
    aqua: { dark: ['#c0fbf3', '#5fe3d3', '#1cbcab'], light: ['#9aeee3', '#2fbfae', '#0d8b7d'], ink: { dark: '#8ff0e4', light: '#0a7065' } },
    amber: { dark: ['#ffdc97', '#ffb021', '#b87400'], light: ['#f5bb55', '#d98500', '#8f5600'], ink: { dark: '#ffbf47', light: '#845500' } },
    sky: { dark: ['#bfe3ff', '#6bbcf5', '#2d7fc0'], light: ['#93cdf7', '#2f8fd6', '#1a639b'], ink: { dark: '#8fd0ff', light: '#1763a0' } },
    petrol: { dark: ['#4f9db2', '#1d6e86', '#0a4557'], light: ['#3f8ea4', '#15607a', '#0a4557'], ink: { dark: '#7fc4d6', light: '#0d5b70' } },
    graphite: { dark: ['#7c7e8a', '#55575f', '#35373d'], light: ['#c5cad5', '#9aa0ae', '#6d727f'], ink: { dark: '#c6c8cf', light: '#43454f' } },
};

/** The hues of the parts of one whole, in the order they are taken: neighbours are told apart by whoever sees no red or no green. */
export const ORDER = ['violet', 'teal', 'azure', 'coral', 'orchid', 'amber', 'sky'];

/** The two hues of a center, and the pattern its light has. */
export const CENTER = {
    overview: { a: 'violet', b: 'lime', pattern: 'current' },
    finance: { a: 'azure', b: 'violet', pattern: 'falls' },
    sales: { a: 'violet', b: 'orchid', pattern: 'columns' },
    customers: { a: 'orchid', b: 'azure', pattern: 'weave' },
    stock: { a: 'amber', b: 'teal', pattern: 'crates' },
    strategy: { a: 'teal', b: 'violet', pattern: 'threads' },
    legal: { a: 'graphite', b: 'sky', pattern: 'seal' },
    enterprise: { a: 'teal', b: 'azure', pattern: 'circuit' },
    workforce: { a: 'sky', b: 'lime', pattern: 'swarm' },
    plans: { a: 'violet', b: 'amber', pattern: 'branches' },
    tools: { a: 'graphite', b: 'teal', pattern: 'grid' },
};
