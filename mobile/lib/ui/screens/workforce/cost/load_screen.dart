/// What waits in an office and who has room for it: the next tasks, every AI employee at work, and where the
/// open tasks stand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show RowSides;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'cost_parts.dart';
import 'cost_words.dart';

class LoadScreen extends StatelessWidget {
  const LoadScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.costs.load',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<Json>(
        rows: 7,
        panel: true,
        load: CostRepository(office.desk).load,
        builder: (context, now) => _load(context, office, now),
      ),
      FurtherPages(
        const ['workforce.costs', 'workforce.costs.budgets', 'workforce.costs.lines'],
        office: office,
        auth: auth,
        filters: filters,
      ),
    ],
  );

  Widget _load(BuildContext context, OfficeSubject office, Json now) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'load.$key', args);
    VoidCallback? tap(String link) =>
        workforceLink(context, '$link?office=${office.desk.office}', auth: auth, filters: filters);
    final open = now['open'] as int? ?? 0;
    final stages = mapOf(now['by_stage']);
    final employees = rowsOf(now['employees']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          title: t('open'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              Text(
                open == 0 ? t('nothingOpen') : countOf(context, open),
                style: open == 0
                    ? Theme.of(context).textTheme.titleLarge
                    : Theme.of(context).textTheme.displaySmall
                          ?.copyWith(fontSize: TypeStep.five, fontWeight: FontWeight.w500),
              ),
              if (now['waiting_since'] case final at?)
                QuietLine(t('since', {'when': momentOf(context, at)})),
              if (now['may_be_more'] == true) QuietLine(t('more')),
              if (open > 0)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final (key, label) in const [
                      ('waiting', 'waiting'),
                      ('overdue', 'overdue'),
                      ('waits_for_a_budget_in_all', 'forMoney'),
                    ])
                      FactRow(t(label), value: countOf(context, now[key]), quiet: now[key] == 0),
                  ],
                ),
            ],
          ),
        ),
        RowsCard(
          title: t('next'),
          note: t('order'),
          empty: t('noNext'),
          most: 5,
          rows: [
            for (final one in rowsOf(now['next']))
              RowSides(18, child: WaitingOrder(one, tap: tap, isStaged: true)),
          ],
        ),
        RowsCard(
          title: t('employees'),
          empty: t('noEmployees'),
          most: 8,
          rows: [for (final one in employees) _employee(context, one, tap)],
        ),
        if (stages.isNotEmpty)
          SectionCard(
            title: t('stages'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: [
                for (final MapEntry(key: stage, value: orders) in stages.entries)
                  FigureRow(
                    start: StateMark(StateOf.order, stage),
                    end: Text(countOf(context, orders)),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  Widget _employee(BuildContext context, Json one, VoidCallback? Function(String link) tap) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'load.$key');
    final free = one['free'] as int? ?? 0;
    final skills = [
      for (final skill in rowsOf(one['skills']))
        inLanguage(strings, skill['name'], skill['name_ar']) ?? costSay(strings, 'unnamed'),
    ];
    String fact(String label, Object? value) => '${t(label)}: ${isolated(countOf(context, value))}';

    return RowTile(
      title: isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
      onTap: tap('/workforce/employees/${one['deployment']}'),
      chips: [
        StateMark(StateOf.deployment, one['state']),
        Text(
          free > 0 ? fact('free', free) : t('full'),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
            fontWeight: FontWeight.w500,
            color: free > 0 ? null : PremierColors.of(context).warning,
          ),
        ),
      ],
      lines: [
        together(strings, [fact('running', one['running']), fact('queue', one['waiting'])]),
        skills.isEmpty ? t('noSkills') : formatsOf(context).list(skills),
      ],
    );
  }
}
