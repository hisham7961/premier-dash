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
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart' show QuietLine;
import '../parts/further_pages.dart';
import '../parts/moments.dart' show momentOf;
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'quality_words.dart';

class AdviceScreen extends StatelessWidget {
  const AdviceScreen({super.key, required this.auth, required this.filters, this.done});

  final AuthController auth;
  final FiltersController filters;

  /// The one a history or a test led here for. It stands first, however old it is.
  final int? done;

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
      AsyncSection<Json>(
        rows: 2,
        load: () => QualityRepository(office.desk).whatWasCarriedOut(done: done),
        builder: (context, answer) => RowsCard(
          title: qualitySay(Strings.of(context), 'advice.carriedOut'),
          note: qualitySay(Strings.of(context), 'advice.carriedOutHow'),
          empty: qualitySay(Strings.of(context), 'advice.nothingCarriedOut'),
          most: 5,
          rows: [
            for (final isMeant in const [true, false])
              for (final one in rowsOf(answer['data']))
                if ((one['id'] == done) == isMeant) _done(context, office, one),
          ],
        ),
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
      spacing: Space.two,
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
    // The form the advice means, where this app has its page, and else the page of the employee.
    final form = _way(context, one['form'], office.desk.office);
    final own = may && one['form'] != null
        ? _way(context, mapOf(one['who'])['to'], office.desk.office)
        : null;

    return _frame([
      saidMark(strings, 'advice', one['kind']),
      WhoLine(one['who'], size: 32),
      if (one['with'] case final other?) ...[
        QuietLine(t(mapOf(one['kind'])['code'] == 'move_work' ? 'to' : 'with')),
        WhoLine(other, size: 32),
      ],
      for (final why in rowsOf(one['because'])) ProseText(saidIn(strings, why) ?? ''),
      if (form != null)
        LinkLine(t('ways.${mapOf(one['kind'])['code']}'), form)
      else if (own != null)
        LinkLine(t('ways.employee'), own),
    ]);
  }

  VoidCallback? _way(BuildContext context, Object? link, int? office) {
    if (link is! String) return null;
    final own = link.contains('office=') ? '' : '${link.contains('?') ? '&' : '?'}office=$office';

    return workforceLink(context, '$link$own', auth: auth, filters: filters);
  }

  /// What was done about an advice, with what spoke for it then, and the way to what was done.
  Widget _done(BuildContext context, OfficeSubject office, Json one) {
    final strings = Strings.of(context);
    final link = _way(context, one['to'], office.desk.office);

    return _frame([
      saidMark(strings, 'advice', one['kind']),
      WhoLine(one['who'], size: 32),
      ProseText(saidIn(strings, one['did']) ?? ''),
      for (final why in rowsOf(one['because'])) QuietLine(saidIn(strings, why) ?? ''),
      QuietLine(
        qualitySay(strings, 'advice.doneBy', {
          'when': momentOf(context, one['at']),
          'who': nameOrNobody(strings, one['by']),
        }),
      ),
      if (link != null) LinkLine(strings('workforce.people.employee.history'), link),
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
      if (_way(context, one['form'], null) case final open?)
        LinkLine(qualitySay(strings, 'advice.ways.share'), open),
    ]);
  }
}
