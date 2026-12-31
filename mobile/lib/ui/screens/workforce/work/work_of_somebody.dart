/// What an employee or a colleague has in hand and what came of it lately, on their own page, with the way to all
/// of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/faced_row.dart' show UsualLine, usualOf;
import '../parts/states.dart';
import '../parts/work.dart';
import '../workforce_page.dart' show OfficeSubject;
import 'work_words.dart';

/// Open work of whoever is named, the first few of it.
class WorkOfSomebody extends StatelessWidget {
  const WorkOfSomebody(
    this.who, {
    super.key,
    required this.words,
    required this.office,
    required this.auth,
    required this.filters,
  });

  /// `d12` or `u7`.
  final String who;

  /// `employee` or `person`: whose page it stands on.
  final String words;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('workforce.people.$words.$key');
    if (!auth.opensPage('workforce.work')) return const SizedBox.shrink();

    return AsyncSection<List<Json>>(
      title: t('work'),
      load: () async => rowsOf(
        (await OrdersRepository(office.desk)
            .orders({'who': who, 'stage': 'open', 'per_page': 6}))['data'],
      ),
      builder: (context, orders) {
        VoidCallback? tap(String? link) => anywhere(context, link, auth: auth, filters: filters);
        final all = tap('/workforce/work?as=list&who=$who&office=${office.desk.office}');

        final stage = usualOf<Object>([for (final order in orders) order['stage']]);
        final why = usualOf([for (final order in orders) sentenceOf(strings, order['why'])]);

        return RowPanel(
          title: t('work'),
          foot: orders.isNotEmpty && all != null ? WordLink.on(t('workAll'), onPressed: all) : null,
          children: [
            if (orders.isEmpty) Blank(title: t('workNone'), room: Room.row, sign: Signs.check),
            for (final order in orders)
              OrderRow(
                lineOf(strings, order),
                isOwn: true,
                tap: tap,
                usualStage: stage,
                usualWhy: why,
              ),
            if (stage != null || why != null)
              UsualLine([if (stage != null) stateWord(strings, StateOf.order, stage), why]),
          ],
        );
      },
    );
  }
}

/// What an employee made lately. A colleague has no results of their own.
class ResultsOfSomebody extends StatelessWidget {
  const ResultsOfSomebody(
    this.who, {
    super.key,
    required this.office,
    required this.auth,
    required this.filters,
  });

  final String who;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('workforce.people.employee.$key');
    if (!auth.opensPage('workforce.results')) return const SizedBox.shrink();

    return AsyncSection<List<Json>>(
      title: t('results'),
      load: () async => rowsOf(
        (await OrdersRepository(office.desk).results({'who': who, 'per_page': '5'}, 1))['data'],
      ),
      builder: (context, results) {
        VoidCallback? tap(String? link) => anywhere(context, link, auth: auth, filters: filters);
        final all = tap('/workforce/results?who=$who&office=${office.desk.office}');

        final usual = usualOf<Object>([for (final one in results) one['state']]);

        return RowsCard(
          title: t('results'),
          empty: t('resultsNone'),
          action: results.isNotEmpty && all != null ? (t('resultsAll'), all) : null,
          rows: [
            for (final one in results) ResultRow(one, tap: tap, isTheirs: true, usualState: usual),
            if (usual != null)
              RowSides(
                18,
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  child: UsualLine([stateWord(strings, StateOf.result, usual)]),
                ),
              ),
          ],
        );
      },
    );
  }
}
