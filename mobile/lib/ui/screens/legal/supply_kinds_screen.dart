/// What each thing sold is for tax and customs, beside the type the books give it.
///
/// The two are shown together because they are often taken for one another: the books' type settles
/// a stock question, and the other is read in a law and rests on a text.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show RowTile, StateChip;
import 'dated_records.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'supply_acts.dart';

class SupplyKindsScreen extends StatelessWidget {
  const SupplyKindsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.kinds.$key');

    return LegalPage(
      module: LegalModule.crossBorder,
      page: 'legal.supply-kinds',
      title: strings('legal.crossBorder.tabs.kinds'),
      auth: auth,
      filters: filters,
      entity: true,
      regions: (context, subject) {
        final api = CrossBorderRepository(auth.api, subject.entityId);

        return [
          AsyncSection<Json>(
            load: () => api.classifications({'per_page': 1}),
            panel: true,
            rows: 1,
            builder: (context, answer) => LeadFigure(
              label: said('lead'),
              metric: counted(mapOf(answer['meta'])['classified']),
              kind: MetricKind.count,
              scope: [ProseText(said('note'), style: Theme.of(context).textTheme.bodySmall)],
            ),
          ),
          FindList(
            title: said('title'),
            hint: said('search'),
            ask: api.classifications,
            filters: (_) => [
              FormAsk.choice('only', said('show'), [
                ('unclassified', said('unclassified'), null),
                ('classified', said('classified'), null),
              ]),
            ],
            said: (name, value, _) => switch ((name, value)) {
              ('only', 'classified') => said('classified'),
              ('only', _) => said('unclassified'),
              _ => null,
            },
            none: (_) => said('none'),
            row: (row, _) => _Kind(row, auth: auth, entity: subject.entityId),
          ),
        ];
      },
    );
  }
}

class _Kind extends StatelessWidget {
  const _Kind(this.product, {required this.auth, required this.entity});

  final Json product;
  final AuthController auth;
  final int entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = SupplyActs(context, auth, entity);
    final mayWrite = auth.may('legal.manage_obligations');
    final kind = mapOrNull(product['classification']);
    final confirmed = kind?['is_confirmed'] == true;
    final (:words, :signal) = provenanceOf(strings, kind ?? const {});
    final books = '${product['books_type'] ?? ''}';

    return RowTile(
      title: isolated('${product['name']}'),
      lines: [
        inTurn([
          if (product['reference'] != null) isolated('${product['reference']}'),
          if (books.isNotEmpty)
            '${strings('legal.crossBorder.kinds.inBooks')}: ${strings.or('legal.crossBorder.kinds.books.$books', books)}',
        ]),
        if (kind == null)
          strings('legal.crossBorder.supply.notClassified')
        else ...[
          strings('legal.crossBorder.kinds.restsOnIt', {'basis': named(kind['basis'])}),
          if (kind['legal_source_version_id'] == null) strings('legal.crossBorder.kinds.noText'),
          periodOf(context, kind),
        ],
      ],
      chips: [
        if (kind != null) ...[
          StateChip(strings('legal.crossBorder.moves.${kind['kind']}'), Signal.none),
          if (!confirmed) StateChip(words, signal),
        ],
      ],
      // Most have no kind yet, and a button under each would weigh more than what the rows say.
      action: mayWrite && kind == null
          ? (
              strings('legal.crossBorder.supply.classify'),
              () async {
                final done = await showSheet<Object>(context, acts.classify(product).sheet!());
                if (done != null && context.mounted) await SectionedPage.refresh(context);
              },
            )
          : null,
      children: [
        if (mayWrite && kind != null)
          ActRow([
            if (!confirmed) acts.confirmKind(kind, about: named(product['name'])),
            acts.classify(product),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }
}
