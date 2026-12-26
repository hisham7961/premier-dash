/// What waits for the reader over all their offices, by what is asked of them: first the questions, last what
/// stands still. Each piece of work names its office, and the one thing it asks for stands beside it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show WhoseLine;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/work.dart';
import '../workforce_page.dart';
import 'mine_acts.dart';
import 'work_words.dart';

class MineScreen extends StatefulWidget {
  const MineScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<MineScreen> createState() => _MineScreenState();
}

class _MineScreenState extends State<MineScreen> {
  static const _few = 20;
  static const _all = 50;
  int _most = _few;

  /// Until the reader chooses, the first group that has something in it.
  String? _chosen;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.mine',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final work = MyWorkRepository(office.desk);

      return [
        AsyncSection<List<Json>>(
          key: ValueKey(_most),
          rows: 5,
          load: () => work.groups(_most),
          builder: (context, groups) => _groups(context, work, groups),
        ),
      ];
    },
  );

  Widget _groups(BuildContext context, MyWorkRepository work, List<Json> groups) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('workforce.people.mine.$key', args);
    String many(Object? count) => countOf(context, count);
    if (groups.isEmpty) return StateBlock(state: LoadState.empty, title: t('none'));
    final group =
        groups.where((one) => one['what'] == _chosen).firstOrNull ??
        groups.where((one) => (one['total'] as num? ?? 0) > 0).firstOrNull ??
        groups.first;
    final orders = rowsOf(group['orders']);
    final total = (group['total'] as num? ?? orders.length).toInt();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        CenterTabs(
          tabs: [
            for (final one in groups)
              (
                '${one['what']}',
                '${inLanguage(strings, one['label'], one['label_ar']) ?? ''} ${many(one['total'])}',
              ),
          ],
          value: '${group['what']}',
          onChanged: (what) => setState(() => _chosen = what),
        ),
        RowsCard(
          key: ValueKey(group['what']),
          title: inLanguage(strings, group['label'], group['label_ar']) ?? '',
          empty: t('group.${group['what']}'),
          rows: [for (final order in orders) _row(context, work, order, what: '${group['what']}')],
          foot: [
            if (total > orders.length) ...[
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
                child: QuietLine(t('of', {'n': many(orders.length), 'of': many(total)})),
              ),
              if (_most < _all)
                FootButton(
                  t('more', {'n': many(total.clamp(0, _all))}),
                  () => setState(() => _most = _all),
                ),
            ],
          ],
        ),
      ],
    );
  }

  Widget _row(BuildContext context, MyWorkRepository work, Json order, {required String what}) {
    final strings = Strings.of(context);
    final office = mapOf(order['office']);
    final page = '${order['to']}?office=${office['id']}';
    final open = order['to'] == null
        ? null
        : anywhere(context, page, auth: widget.auth, filters: widget.filters);
    final acts = [
      // A result is read before anything is done with it, so that comes first.
      if (what == 'to_review' && open != null)
        PageAct.asking(strings('workforce.work.yours.act.to_review'), (_) async => open()),
      ...mineActs(strings, work, widget.auth, order),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        OrderRow(
          // The page of the work names its office, whichever is in view.
          {...lineOf(strings, order), if (order['to'] != null) 'to': page},
          isOwn: what == 'yours',
          tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
          children: [
            if (order['note'] case final String note when note.isNotEmpty)
              ProseText(isolated(note)),
            WhoseLine(isolated(inLanguage(strings, office['name'], office['name_ar']) ?? '')),
            if (order['accepted_at'] != null)
              QuietLine(
                strings('workforce.people.mine.accepted', {
                  'when': momentOf(context, order['accepted_at']),
                }),
              ),
          ],
        ),
        if (acts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: ActBar(first: acts.first, others: acts.sublist(1), firm: false),
          ),
      ],
    );
  }
}
