/*
 * The form that puts a report together, opened on one that exists or on a new one, with what there
 * is to choose from. The lists are long and most readers never need them, so they are asked for
 * when the form is.
 */
import { intelligence } from '../api/endpoints.js';
import { useDialog } from './useDialog.js';

export function useReportForm(after) {
    const dialog = useDialog(after);

    return {
        dialog,
        opening: dialog.opening,
        ask: (report = null) => dialog.ask(async () => {
            const [metrics, dimensions] = await Promise.all([intelligence.metrics(), intelligence.dimensions()]);

            return { report, figures: metrics.data, groupings: dimensions.data, grains: dimensions.meta.grains };
        }),
    };
}
