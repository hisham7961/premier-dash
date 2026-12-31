/// What an employee or a colleague has in hand and what came of it lately, on their own page, with the way to all
/// of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' show RowSides;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../memory/memory_words.dart' show anywhere;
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

        return RowsCard(
          title: t('work'),
          empty: t('workNone'),
          action: orders.isNotEmpty && all != null ? (t('workAll'), all) : null,
          rows: [
            for (final order in orders)
              RowSides(18, child: OrderRow(lineOf(strings, order), isOwn: true, tap: tap)),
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

        return RowsCard(
          title: t('results'),
          empty: t('resultsNone'),
          action: results.isNotEmpty && all != null ? (t('resultsAll'), all) : null,
          rows: [for (final one in results) ResultRow(one, tap: tap)],
        );
      },
    );
  }
}
