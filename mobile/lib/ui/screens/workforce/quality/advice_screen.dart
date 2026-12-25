/// What could be changed about the AI staff of an office and what speaks for it. Nothing here changes anything:
/// the way leads to where it is decided.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart' show QuietLine;
import '../parts/further_pages.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'quality_words.dart';

/// Where it is decided: the Academy or the open work, and for all else the employee's own page.
const _ways = {'academy': '/workforce/academy', 'orders': '/workforce/work'};

class AdviceScreen extends StatelessWidget {
  const AdviceScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.performance.advice',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<Json>(
        rows: 5,
        load: QualityRepository(office.desk).advice,
        builder: (context, answer) => _advice(context, office, answer),
      ),
      FurtherPages(const ['workforce.performance'], office: office, auth: auth, filters: filters),
    ],
  );

  Widget _advice(BuildContext context, OfficeSubject office, Json answer) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'advice.$key');
    final meta = mapOf(answer['meta']);
    final may = listOfActs(meta).contains('change_staff');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        QuietLine(t('subtitle')),
        RowsCard(
          title: t('here'),
          note: strings.plural('workforce.quality.advice.how', meta['days'] as int? ?? 0),
          empty: t('none'),
          most: 8,
          rows: [for (final one in rowsOf(answer['data'])) _one(context, office, one, may: may)],
        ),
        // What several offices could share is about all of them, and only for whoever may change their staff.
        if (may)
          AsyncSection<Json>(
            title: t('between'),
            rows: 2,
            load: () => whatOfficesCouldShare(WorkforceDesk.ofTheCenter(auth.api)),
            builder: (context, answer) => RowsCard(
              title: t('between'),
              note: t('betweenHow'),
              empty: t('noneBetween'),
              rows: [for (final one in rowsOf(answer['data'])) _between(context, one)],
            ),
          ),
      ],
    );
  }

  Widget _frame(List<Widget> children) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 8, children: children),
  );

  Widget _one(BuildContext context, OfficeSubject office, Json one, {required bool may}) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'advice.$key');
    VoidCallback? tap(String? link) => link == null
        ? null
        : workforceLink(
            context,
            '${link.split('?').first}?office=${office.desk.office}',
            auth: auth,
            filters: filters,
          );
    final where = '${one['leads_to']}';
    final there = may ? tap(_ways[where]) : null;
    final own = may ? tap(mapOf(one['who'])['to'] as String?) : null;

    return _frame([
      saidMark(strings, 'advice', one['kind']),
      WhoLine(one['who'], size: 32),
      if (one['with'] case final other?) ...[
        QuietLine(t(mapOf(one['kind'])['code'] == 'move_work' ? 'to' : 'with')),
        WhoLine(other, size: 32),
      ],
      for (final why in rowsOf(one['because'])) ProseText(saidIn(strings, why) ?? ''),
      if (there != null)
        LinkLine(t('ways.$where'), there)
      else if (own != null)
        LinkLine(t('ways.employee'), own),
    ]);
  }

  Widget _between(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String officeName(Object? id) {
      final its = filters.workforce.offices.where((one) => one['id'] == id).firstOrNull;

      return its == null
          ? qualitySay(strings, 'advice.anOffice')
          : isolated(inLanguage(strings, its['name'], its['name_ar']) ?? '');
    }

    return _frame([
      saidMark(strings, 'advice', one['kind']),
      for (final its in rowsOf(one['staff']))
        WhoLine(its['who'], size: 32, beneath: QuietLine(officeName(its['office_id']))),
      ProseText(saidIn(strings, one) ?? ''),
    ]);
  }
}
