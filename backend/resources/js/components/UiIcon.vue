<script setup>
/*
 * The icon set.
 *
 * Drawn here rather than pulled from a package: the app needs two dozen marks, an icon
 * library would ship several hundred, and a private dashboard gains nothing from a
 * dependency that updates on someone else's schedule. Every mark is one 24×24 outline on
 * the same grid and the same 1.6 stroke, so the navigation reads as one family rather than
 * as whatever characters happened to be in the font — the difference between a product and
 * a prototype is often exactly this.
 *
 * `currentColor` throughout, so a mark takes the colour of the text beside it.
 */
const props = defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 18 },
});

const PATHS = {
    dashboard: ['M4 4h6.5v6.5H4z', 'M13.5 4H20v6.5h-6.5z', 'M4 13.5h6.5V20H4z', 'M13.5 13.5H20V20h-6.5z'],
    sales: ['M3 17.5l5.5-5.5 3.5 3.5L20 7.5', 'M15 7.5h5v5'],
    finance: ['M3 10l9-5.5 9 5.5', 'M5.5 10.5v7.5', 'M9.5 10.5v7.5', 'M14.5 10.5v7.5', 'M18.5 10.5v7.5', 'M3 20.5h18'],
    // Consolidation: three sets of books coming together over one line.
    consolidation: ['M4 3.5h4v5H4z', 'M10 3.5h4v5h-4z', 'M16 3.5h4v5h-4z', 'M6 8.5v3.5h12V8.5', 'M12 8.5V16', 'M5 20.5h14', 'M9 13.5l3 3 3-3'],
    inventory: ['M12 3l8.5 4.2v9.6L12 21l-8.5-4.2V7.2z', 'M3.5 7.2L12 11.4l8.5-4.2', 'M12 11.4V21'],
    orders: ['M8.5 6.5H20', 'M8.5 12H20', 'M8.5 17.5H20', 'M4.2 6.5h.01', 'M4.2 12h.01', 'M4.2 17.5h.01'],
    customers: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 11.5a2.8 2.8 0 1 0 0-5.6 2.8 2.8 0 0 0 0 5.6z', 'M6.6 18.6a6 6 0 0 1 10.8 0'],
    purchases: ['M3 4.5h2.2l2.3 10a1.8 1.8 0 0 0 1.8 1.4h7a1.8 1.8 0 0 0 1.7-1.3L20 8H6', 'M10 20h.01', 'M17 20h.01'],
    suppliers: ['M3 7h10.5v9H3z', 'M13.5 10.5H17l3.5 3.5V16h-7z', 'M7.5 18.5h.01', 'M17 18.5h.01'],
    invoices: ['M7 3h7l5 5v13H7z', 'M14 3v5h5', 'M10 13.5h7', 'M10 17.5h4.5'],
    // Payments: a banknote with its watermark. Deliberately not the bank building that
    // marks Finance, nor the document that marks Invoices — a payment is the cash itself.
    payments: ['M3 6.5h18v11H3z', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z', 'M6 10.5h.01', 'M18 13.5h.01'],
    // Deliveries: the Inventory cube, shifted along and given two motion lines. Stock that
    // is moving rather than stock that is sitting.
    deliveries: ['M13.5 4.2l6.5 3.2v7.2l-6.5 3.2L7 14.6V7.4z', 'M7 7.4l6.5 3.2L20 7.4', 'M13.5 10.6v7.2', 'M2 9.5h3', 'M2 13.5h2'],
    products: ['M20.4 13.2L13 20.6a1.9 1.9 0 0 1-2.7 0l-7-7V3.6h10l7.1 7.1a1.9 1.9 0 0 1 0 2.5z', 'M7.6 7.6h.01'],
    stock: ['M3.5 4h17v6h-17z', 'M3.5 14h17v6h-17z', 'M8.5 4v6', 'M15.5 14v6'],
    targets: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 16.8a4.8 4.8 0 1 0 0-9.6 4.8 4.8 0 0 0 0 9.6z', 'M12 13.4a1.4 1.4 0 1 0 0-2.8 1.4 1.4 0 0 0 0 2.8z'],
    // Reports: a bound sheaf with a ruled table in it. Deliberately not the single folded
    // document that marks Invoices, nor the arrow-out that marks Exports — a report is a
    // shelf of tables, and one of them is the thing you came for.
    reports: ['M5 3.5h14v17H5z', 'M8.5 3.5v17', 'M11.5 8h4.5', 'M11.5 12h4.5', 'M11.5 16h3'],
    exports: ['M12 3.5v11.5', 'M8 11.5l4 4 4-4', 'M4.5 20h15'],
    notifications: ['M6.2 9.5a5.8 5.8 0 1 1 11.6 0c0 4.6 1.9 5.6 1.9 5.6H4.3s1.9-1 1.9-5.6z', 'M10 19a2 2 0 0 0 4 0'],
    definitions: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M9.6 9.3a2.5 2.5 0 1 1 3 2.5c-.7.2-1 .8-1 1.5v.5', 'M11.9 17h.01'],
    users: ['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M4.6 20.2a7.6 7.6 0 0 1 14.8 0'],
    roles: ['M12 3.2l7.6 2.8v5.7c0 4.8-3.3 7.1-7.6 8.6-4.3-1.5-7.6-3.8-7.6-8.6V6z', 'M9.4 12.1l1.8 1.8 3.4-3.6'],
    companies: ['M4 21V5.2A2 2 0 0 1 6 3.2h7a2 2 0 0 1 2 2V21', 'M15 9.5h3a2 2 0 0 1 2 2V21', 'M8 7.5h3', 'M8 11.5h3', 'M8 15.5h3', 'M3 21h18'],
    odoo: ['M9 3v6', 'M15 3v6', 'M6 9h12v3a6 6 0 0 1-12 0z', 'M12 18v3'],
    sync: ['M20 12a8 8 0 1 1-2.4-5.7', 'M20 4.2v4.4h-4.4'],
    brands: ['M6.5 3.2h11V21l-5.5-3.8L6.5 21z'],
    // Statistics: four bars of different heights on one baseline — the shape of a comparison.
    statistics: ['M4 20.5h16', 'M7 20.5V13', 'M11.6 20.5V8.5', 'M16.2 20.5V15.5', 'M20.8 20.5V4.5'],
    // Explorer: a plotted field with one point picked out, for building a question by hand.
    explorer: ['M4 4v16h16', 'M8 15.5h.01', 'M12.5 11h.01', 'M17 13.5h.01', 'M8 15.5L12.5 11l4.5 2.5L21 7'],
    // Outlook: a measured line that carries on as a dotted one past the present.
    outlook: ['M4 4v16h16', 'M7 15l3.5-4 3 2L17 8', 'M18 7.5h.01', 'M20.5 10.5h.01', 'M21 14h.01'],
    thresholds: ['M4 18.2a8 8 0 1 1 16 0', 'M12 14.2l3.6-3.8', 'M4 18.2h3', 'M17 18.2h3'],
    ai: ['M4 12h3', 'M17 12h3', 'M8.5 7.5h7v9h-7z', 'M12 4v3.5', 'M12 16.5V20'],
    insights: ['M6 21V3.5', 'M6 4.6h11.4l-2.2 3.9 2.2 3.9H6'],
    assistant: ['M4 5.2h16v9.6H9.3L5.4 18.4v-3.6H4z', 'M8.6 10h.01', 'M12 10h.01', 'M15.4 10h.01'],
    link: ['M10.6 13.4a3.5 3.5 0 0 0 5.1 0l2.3-2.3a3.5 3.5 0 0 0-5-5l-1 1', 'M13.4 10.6a3.5 3.5 0 0 0-5.1 0L6 12.9a3.5 3.5 0 0 0 5 5l1-1'],
    // Attach: a paperclip. The one place in this interface where an icon is faster to read
    // than a word, because every mail client in the world has taught it.
    attach: ['M19 11.2l-7.6 7.6a4.6 4.6 0 0 1-6.5-6.5l8-8a3.1 3.1 0 0 1 4.4 4.4l-8 8a1.6 1.6 0 0 1-2.2-2.2l7.3-7.3'],
    /*
     * Voice. A microphone, a square stop, and a speaker — three shapes every recorder and
     * every media player has taught, which is the only reason an icon beats a word here.
     * `speaker` is drawn without waves so it reads at 13px, where two arcs become a smudge.
     */
    microphone: ['M12 3.6a2.6 2.6 0 0 1 2.6 2.6v5.2a2.6 2.6 0 0 1-5.2 0V6.2A2.6 2.6 0 0 1 12 3.6z', 'M6.4 11.2a5.6 5.6 0 0 0 11.2 0', 'M12 16.8V20.4', 'M9 20.4h6'],
    stop: ['M7.5 7.5h9v9h-9z'],
    speaker: ['M4.5 9.5h3l4-3.2v11.4l-4-3.2h-3z', 'M15.2 9.4a3.6 3.6 0 0 1 0 5.2', 'M17.8 7a7.2 7.2 0 0 1 0 10'],
    close: ['M6.5 6.5l11 11', 'M17.5 6.5l-11 11'],
    menu: ['M4.5 7h15', 'M4.5 12h15', 'M4.5 17h15'],
    search: ['M10.5 17.5a7 7 0 1 0 0-14 7 7 0 0 0 0 14z', 'M15.7 15.7l4.8 4.8'],
    audit: ['M9 3.6h6v3H9z', 'M7 5.1H6a2 2 0 0 0-2 2V19a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.1a2 2 0 0 0-2-2h-1', 'M9 12h6', 'M9 16h4'],

    tax: ['M7 3h10v18l-2.5-1.8L12 21l-2.5-1.8L7 21z', 'M9.8 8.4l4.4 5.2', 'M9.9 8.5h.01', 'M14.1 13.5h.01'],
    /*
     * Legal & Compliance: a balance. A gavel is the other obvious mark and at 18px it is a
     * hammer; the beam and two pans stay legible at navigation size, which is the only size
     * this is ever drawn at.
     */
    // A compass needle: which way to go from here.
    strategy: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M15.6 8.4l-2.1 5.1-5.1 2.1 2.1-5.1z'],
    workforce: ['M12 9.6a2.9 2.9 0 1 0 0-5.8 2.9 2.9 0 0 0 0 5.8z', 'M6.6 16.2a5.4 5.4 0 0 1 10.8 0', 'M3.4 16.2h17.2', 'M5.8 16.2v4', 'M18.2 16.2v4'],
    enterprise: ['M12 14.8a2.8 2.8 0 1 0 0-5.6 2.8 2.8 0 0 0 0 5.6z', 'M9.9 10.1 6.4 6.6', 'M14.1 10.1l3.5-3.5', 'M12 14.8v3.4', 'M5.2 7.2a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z', 'M18.8 7.2a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z', 'M12 21.8a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z'],
    meeting: ['M8.4 11.2a2.7 2.7 0 1 0 0-5.4 2.7 2.7 0 0 0 0 5.4z', 'M3.2 18.4a5.2 5.2 0 0 1 10.4 0', 'M15.6 6.2a2.6 2.6 0 0 1 0 5.1', 'M16.4 13.4a5.1 5.1 0 0 1 4.4 5'],
    running: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M10 8.4l5.6 3.6-5.6 3.6z'],
    pause: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M9.8 9v6', 'M14.2 9v6'],
    blocked: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M5.8 5.8l12.4 12.4'],
    power: ['M12 3.6v7.6', 'M7.4 6.8a7.4 7.4 0 1 0 9.2 0'],
    free: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z'],
    unknown: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M8.6 12h6.8'],
    legal: ['M12 4.2v15.3', 'M8.4 19.5h7.2', 'M4.5 7.4h15', 'M12 4.2a1.2 1.2 0 1 0 0 .01', 'M4.5 7.4L2.4 13h4.2z', 'M19.5 7.4L17.4 13h4.2z'],
    percent: ['M5.5 18.5L18.5 5.5', 'M7.8 10.1a2.3 2.3 0 1 0 0-4.6 2.3 2.3 0 0 0 0 4.6z', 'M16.2 18.5a2.3 2.3 0 1 0 0-4.6 2.3 2.3 0 0 0 0 4.6z'],
    profit: ['M3.5 7.2a2 2 0 0 1 2-2h11.5v3.6', 'M3.5 7.2V17a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H5.5', 'M16.8 13.5h.01'],
    collections: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 7.8v8.4', 'M8.6 12.8L12 16.2l3.4-3.4'],
    receivables: ['M7 17L17 7', 'M9.2 7H17v7.8'],
    payables: ['M7 7l10 10', 'M17 9.2V17H9.2'],
    cash: ['M2.5 6.8h19v10.4h-19z', 'M12 14.4a2.4 2.4 0 1 0 0-4.8 2.4 2.4 0 0 0 0 4.8z', 'M6 9.8h.01', 'M18 14.2h.01'],
    pending: ['M7 3.5h10', 'M7 20.5h10', 'M7.8 3.5c0 4 4.2 5 4.2 8.5s-4.2 4.5-4.2 8.5', 'M16.2 3.5c0 4-4.2 5-4.2 8.5s4.2 4.5 4.2 8.5'],
    average: ['M6.5 3h11v18l-2.2-1.6L13 21l-2.2-1.6L8.6 21 6.5 19.4z', 'M9.5 8.5h5', 'M9.5 12.5h5'],
    /*
     * The marks the finance, inventory and 360° tiles needed and the registry had not got.
     * Those four screens carried two dozen character literals — '∑', '↩', '☷', '❖' — passed
     * to a registry that has no such keys, so the badge looked up nothing and drew an empty
     * circle. A literal is not a name: every mark a template asks for is declared here.
     */
    // A sigma: a figure summed over the whole life of a record, not over the period.
    total: ['M16.5 4.5H7l5.4 7.5L7 19.5h9.5'],
    // A document with the arrow coming back: a credit note is an invoice in reverse.
    refund: ['M7 3h7l5 5v13H7z', 'M14 3v5h5', 'M14.5 15.5h-4.6', 'M12 13l-2.4 2.5L12 18'],
    // An open book: what the ledger says, as against what the invoices say.
    ledger: ['M3.5 5.2h7A2 2 0 0 1 12 7v12a2 2 0 0 0-1.5-1H3.5z', 'M20.5 5.2h-7A2 2 0 0 0 12 7v12a2 2 0 0 1 1.5-1h7z'],
    // A receipt with its total struck through at the foot: what the running costs.
    expenses: ['M6 3.2h12v17.6l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4-2 1.4z', 'M9 8h6', 'M9 11.5h6', 'M9 15h3.5'],
    // The outline of the cube that marks stock, dashed open at one corner: a value that was
    // estimated because the cost was not recorded, as against one that was measured.
    estimate: ['M12 3l8.5 4.2v9.6L12 21l-8.5-4.2V7.2z', 'M3.5 7.2L12 11.4l8.5-4.2', 'M12 11.4v3.2', 'M12 17.8V21'],

    // V3's surfaces. Each one depicts the thing itself rather than a generic glyph: a cycle
    // for a subscription that renews, ranked bars with a cumulative line for an ABC curve, a
    // branching path for a scenario. An icon that could belong to any screen is decoration.
    subscriptions: ['M4.2 12a7.8 7.8 0 0 1 13.3-5.5l2.3 2.2', 'M19.8 12a7.8 7.8 0 0 1-13.3 5.5l-2.3-2.2', 'M19.8 4.4v4.3h-4.3', 'M4.2 19.6v-4.3h4.3'],
    scenario: ['M5 20V9.5a2 2 0 0 1 2-2h4', 'M19 20V4.4', 'M11 4.4h8', 'M11 10.6h8', 'M3 20h18'],
    abc: ['M3 21h18', 'M5.5 21V9.5h3.4V21z', 'M11.3 21v-7h3.4v7z', 'M17.1 21v-3.6h3.4V21z', 'M4 6.2l6.5 3.2 6.5-3.6L21 8.4'],
    reorder: ['M3.2 7.3 12 3l8.8 4.3v9.4L12 21l-8.8-4.3z', 'M12 12.1 20.8 7.8', 'M12 12.1 3.2 7.8', 'M12 12.1V21'],
    budget: ['M3.5 5.5h17v13h-17z', 'M3.5 10.2h17', 'M8.8 10.2V18.5', 'M12 14h5.2'],
    quality: ['M12 3.2 20 6v5.6c0 4.4-3.2 7.6-8 9.2-4.8-1.6-8-4.8-8-9.2V6z', 'M8.6 12.2l2.4 2.4 4.4-4.6'],
    reconcile: ['M4 8.4h12.6', 'M13.4 5.2 16.6 8.4 13.4 11.6', 'M20 15.6H7.4', 'M10.6 12.4 7.4 15.6l3.2 3.2'],
    /*
     * A triangle with a stroke and a dot: the mark every reader already knows for a fault. Its own
     * entry rather than `notifications`, because a bell says somebody should look and a triangle
     * says something is broken — and the fault explorer is the screen where those two differ.
     */
    alert: ['M12 3.6 21.4 20H2.6z', 'M12 9.8v4.6', 'M12 17.2h.01'],
    benchmark: ['M3 21h18', 'M6.4 21V13', 'M12 21V6.6', 'M17.6 21v-5.4', 'M4.6 9.4 12 3.4l7.4 6'],
    classify: ['M4 5.4h7.2l1.8 2.4H20v10.8H4z', 'M9.4 12.6h7', 'M9.4 15.4h4.4'],
    // A bookmark with a tick: a finding the owner has decided about and kept.
    decisions: ['M6.4 3.6h11.2v16.8L12 16.4l-5.6 4z', 'M9.4 9.2l1.9 1.9 3.4-3.5'],
    // A shield with a tick: what one person is actually permitted to do.
    permissions: ['M12 3.2l7 2.6v5.4c0 4-2.8 7.4-7 9.6-4.2-2.2-7-5.6-7-9.6V5.8z', 'M8.9 11.9l2.2 2.2 4-4.3'],
    // A key: letting somebody back into their account.
    recover: ['M8.4 19.4a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9z', 'M11.6 11.7 20 3.4', 'M16.6 6.8l2.6 2.6', 'M13.8 9.5l1.9 1.9'],
    // A closed box with a cross on it: a file that was put away and opens for nobody.
    setAside: ['M3.5 4.5h17V8.6h-17z', 'M5 8.6h14v11H5z', 'M9.8 11.9l4.4 4.4', 'M14.2 11.9l-4.4 4.4'],
    // A screen on a stand: a dashboard somebody arranged for themselves. Deliberately not the
    // four-cell grid that marks the main Dashboard — one is the product's screen, this is yours.
    display: ['M3.2 5h17.6v10.4H3.2z', 'M9 19.4h6', 'M12 15.4v4'],
    // Three sliders: the settings of one thing, not of the application.
    sliders: ['M4 7.6h8.4', 'M16.4 7.6H20', 'M14.4 5.4v4.4', 'M4 16.4h4.4', 'M12.4 16.4H20', 'M10.4 14.2v4.4'],
    plus: ['M12 5.2v13.6', 'M5.2 12h13.6'],
    minus: ['M5.4 12h13.2'],
    // A house seen from the street, and one storey of it: the two ways an office is looked at.
    house: ['M5.2 20.4V4.8h9.6v15.6', 'M14.8 9.6h4v10.8', 'M3.4 20.4h17.2', 'M8 8.4h1.2M11 8.4h1.2M8 12h1.2M11 12h1.2M8 15.6h1.2M11 15.6h1.2'],
    floors: ['M12 3.8 20.4 8 12 12.2 3.6 8z', 'M4.6 12 12 15.8l7.4-3.8', 'M4.6 16 12 19.8l7.4-3.8'],
    // A plan on paper, against the model of the same rooms.
    plan: ['M4 4.6h16v14.8H4z', 'M4 11.4h7.2', 'M11.2 4.6v3.6M11.2 11.4v8', 'M15 13.2h5'],
    expand: ['M4.4 9.2V4.4h4.8', 'M14.8 4.4h4.8v4.8', 'M19.6 14.8v4.8h-4.8', 'M9.2 19.6H4.4v-4.8'],
    shrink: ['M9.2 4.4v4.8H4.4', 'M19.6 9.2h-4.8V4.4', 'M14.8 19.6v-4.8h4.8', 'M4.4 14.8h4.8v4.8'],
    // From one to the next through the house, on request.
    round: ['M6.4 17.6a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z', 'M17.6 10.8a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z', 'M8.6 15.4h6.6a3 3 0 0 0 2.4-4.6', 'M15.4 8.6H10'],
    nameTag: ['M4 6.4h16v11.2H4z', 'M8 10.4h8M8 13.8h5'],
    // The tools an office is arranged with.
    undo: ['M8.4 5 4.4 9l4 4', 'M4.4 9h9.4a5 5 0 0 1 0 10H8.4'],
    redo: ['M15.6 5l4 4-4 4', 'M19.6 9h-9.4a5 5 0 0 0 0 10h5.4'],
    turn: ['M18.8 12a6.8 6.8 0 1 1-2-4.8', 'M19.4 3.8v4h-4'],
    duplicate: ['M8.6 8.6h11v11h-11z', 'M5.4 15.4h-1V4.4h11v1'],
    bin: ['M5 7.2h14', 'M9.4 7.2V4.6h5.2v2.6', 'M7 7.2l.8 12.2h8.4L17 7.2', 'M10.4 10.6v5.4M13.6 10.6v5.4'],
    magnet: ['M5.6 4.6v7.8a6.4 6.4 0 0 0 12.8 0V4.6h-4v7.8a2.4 2.4 0 0 1-4.8 0V4.6z', 'M5.6 8.4h4M14.4 8.4h4'],
    // A tick on its own: a part somebody went through.
    check: ['M5.4 12.6l4.4 4.4 8.8-9.8'],
    // One chevron, pointing the way the page reads. Rotated for the other direction and
    // mirrored in Arabic by whatever draws it — see `DashboardWidget.vue`.
    chevron: ['M9.6 5.2 16.4 12l-6.8 6.8'],
};

/*
 * An undeclared name used to resolve to an empty array, so the component rendered an
 * `<svg>` with nothing in it: in a `MetricTile` that is a tinted circle with a hole in the
 * middle, which looks like a deliberate decoration rather than a mistake. Twenty-eight of
 * them shipped that way across /finance, /inventory and the customer and supplier records.
 *
 * Now a miss is noisy in development and absent in production — `declared` is false, the
 * caller draws nothing at all, and the badge goes with it. Absence is a defect anyone can
 * see; a blank badge is one nobody did.
 */
const declared = Object.hasOwn(PATHS, props.name);
if (!declared && import.meta.env?.DEV) {
    // eslint-disable-next-line no-console
    console.error(`UiIcon: no mark is declared for "${props.name}"`);
}

const paths = PATHS[props.name] ?? [];
</script>

<template>
    <svg
        v-if="declared"
        class="icon"
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
    >
        <path v-for="(d, i) in paths" :key="i" :d="d" />
    </svg>
</template>

<style scoped>
.icon {
    display: block;
    flex-shrink: 0;
}
</style>
