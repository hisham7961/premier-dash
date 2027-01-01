/* The colours a drawing of a view gives to what it draws, by the name the server calls it. */

/** A cost in its own colour, the goods first; three that follow each other are never one. */
export const COSTS = ['amber', 'coral', 'orchid', 'sky', 'teal', 'azure', 'coral', 'orchid', 'sky', 'teal'];
/** What a cost is called decides its colour, so that the goods or a fee are the same colour on every page they are taken from. */
export const COST = { paid_from_bank: 'coral', store_given_back_of_orders: 'teal', store_goods_cost: 'amber', store_marketplace_fees: 'coral', store_payment_fees: 'orchid', store_delivery_cost: 'sky', store_way_back_cost: 'teal', store_lost_to_disputes: 'graphite', ad_spend: 'coral', goods: 'amber', marketplace_fee: 'coral', payment_fee: 'orchid', delivery: 'sky', way_back: 'teal', dispute: 'graphite' };
/** A state in the colour of its tone; two of one tone are told apart. */
export const TONES = { act: ['coral', 'orchid'], watch: ['amber', 'orchid'], good: ['teal', 'aqua'], unknown: ['graphite'] };
/** The sides of a score. */
export const ROSE = ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'];
/** Parts of one row: by when they fall due, how old they are, or how far they have come. */
export const CUT = { in_30: 'amber', in_60: 'orchid', in_90: 'violet', in_180: 'azure', later: 'teal', not_due: 'teal', week: 'amber', month: 'orchid', longer: 'coral', no_day: 'graphite', none: 'graphite', over: 'coral', up_to_30: 'amber', up_to_90: 'orchid', up_to_180: 'violet', older: 'coral' };
export const PARTS = { in_force: 'teal', waiting: 'amber', draft: 'graphite', answering: 'teal', old: 'amber', never: 'coral', new: 'orchid', again: 'violet' };
/** The parts of a row that is one band. */
export const BANDS = { goods: 'amber', marketplace_fee: 'coral', payment_fee: 'orchid', delivery: 'sky', way_back: 'teal', dispute: 'graphite', share: 'violet', free: 'azure', reserved: 'violet', damaged: 'coral', late: 'coral', this_month: 'amber', next_month: 'orchid', later: 'azure', no_day: 'graphite', critical: 'coral', high: 'amber', medium: 'sky' };
/** What has no colour of its own takes them in this order. */
export const HUES = ['violet', 'azure', 'amber', 'orchid', 'teal', 'sky', 'coral', 'graphite'];
