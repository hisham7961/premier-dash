/**
 * The furniture as a page offers it: in groups, each kind in one, in the order one furnishes a room. No names here: the page writes
 * them in both languages. The pictures are in `pictures.js`. The lift and the entrance belong to the house and are not offered.
 */
export const CATALOGUE = Object.freeze({
    work: ['desk', 'executive_desk', 'reception_desk', 'printer'],
    tables: ['table_round_4', 'table_round_6', 'table_8', 'table_12', 'table_oval_10', 'table_oval_14', 'model_table'],
    seats: ['sofa', 'armchair', 'coffee_table', 'low_table_round', 'side_table'],
    shelves: ['bookshelf', 'law_shelf', 'binder_shelf', 'product_shelf', 'ledger_shelf', 'cabinet', 'credenza', 'coffee_bar'],
    boards: ['display', 'review_wall', 'divider', 'wall_screen', 'dark_screens', 'plan_board'],
    walls: ['picture', 'relief', 'swatches', 'green_wall', 'curtain'],
    plants: ['plant_tall', 'plant_low', 'planter'],
    light: ['floor_lamp', 'wall_lamp'],
    rugs: ['rug', 'rug_large', 'rug_wide'],
});

const groupOf = new Map(Object.entries(CATALOGUE).flatMap(([group, kinds]) => kinds.map((k) => [k, group])));

/** What a kind may be exchanged for without another thought: the others of its group. */
export const alike = (kind) => (CATALOGUE[groupOf.get(kind)] ?? []).filter((k) => k !== kind);
