/// How the work of the AI employees of an office turns out, each by the measures of its own role. They stand in
/// the order of their departments and are never ranked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../parts/asking.dart' show QuietLine;
import '../parts/further_pages.dart';
import '../parts/said_mark.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'quality_words.dart';

const daysOfPerformance = ['30', '90', '180', '365'];

/// Over how many days it is counted. Ninety is what the server counts where nobody asks for more.
class DaysMenu extends StatelessWidget {
  const DaysMenu(this.days, {super.key, required this.onChanged});

  final String? days;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ChoiceMenu<String>(
      label: qualitySay(strings, 'performance.days'),
      value: days ?? '90',
      choices: [
        for (final one in {...daysOfPerformance, ?days})
          (one, strings.plural('workforce.quality.performance.last', int.tryParse(one) ?? 0)),
      ],
      onChanged: (one) => onChanged(one == '90' ? null : one),
    );
  }
}

/// What stands on somebody's table now, in one line.
String loadSaid(Strings strings, Json load) => together(strings, [
  strings.plural('workforce.quality.measures.open', load['open'] as int? ?? 0),
  for (final (key, words) in const [
    ('late', 'late'),
    ('in_review', 'inReview'),
    ('stuck', 'stuck'),
  ])
    if (load[key] case final int many when many > 0)
      strings.plural('workforce.quality.measures.$words', many),
]);

class PerformanceScreen extends StatefulWidget {
  const PerformanceScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> start;

  @override
  State<PerformanceScreen> createState() => _PerformanceScreenState();
}

class _PerformanceScreenState extends State<PerformanceScreen> {
  late String? _days = widget.start['days'];

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.performance',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) => [
      DaysMenu(_days, onChanged: (days) => setState(() => _days = days)),
      AsyncSection<Json>(
        key: ValueKey(_days),
        rows: 8,
        load: () => QualityRepository(office.desk).performance(_days),
        builder: (context, now) => _staff(context, office, now),
      ),
      FurtherPages(
        const ['workforce.performance.advice', 'workforce.models'],
        office: office,
        auth: widget.auth,
        filters: widget.filters,
      ),
    ],
  );

  Widget _staff(BuildContext context, OfficeSubject office, Json now) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'performance.$key');
    final staff = rowsOf(now['staff']);
    if (staff.isEmpty) {
      return StateBlock(state: LoadState.empty, title: t('none'));
    }
    // In the order the server gave them, one heading for each department.
    final departments = <({String name, List<Json> staff})>[];
    for (final one in staff) {
      final who = mapOf(one['who']);
      final name =
          inLanguage(strings, who['department'], who['department_ar']) ?? t('noDepartment');
      if (departments.lastOrNull?.name != name) departments.add((name: name, staff: []));
      departments.last.staff.add(one);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        QuietLine(
          '${daysSaid(context, now['from'], now['until'])}. ${t('how')}'
          '${fewerSaid(strings, [for (final one in staff) ...rowsOf(one['measures'])])}'
          '${leftOutSaid(strings, staff.fold<int>(0, (all, one) => all + (one['left_out'] as int? ?? 0)), 'measures.leftOut')}',
        ),
        for (final group in departments)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Semantics(
                header: true,
                child: Text(group.name, style: Theme.of(context).textTheme.titleMedium),
              ),
              for (final one in group.staff)
                _Staff(
                  one,
                  onTap: workforceLink(
                    context,
                    Uri(
                      path:
                          '/workforce/performance/${'${mapOf(one['who'])['id']}'.replaceFirst('d', '')}',
                      queryParameters: {'office': '${office.desk.office}', 'days': ?_days},
                    ).toString(),
                    auth: widget.auth,
                    filters: widget.filters,
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// One employee with the measures of its role: what was counted, out of how much, and what cannot be said yet.
class _Staff extends StatelessWidget {
  const _Staff(this.one, {required this.onTap});

  final Json one;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'measures.$key', args);
    final measures = rowsOf(one['measures']);
    final known = [
      for (final measure in measures)
        if (measuredSaid(context, measure) != null) measure,
    ];
    final unknown = [
      for (final measure in measures)
        if (measuredSaid(context, measure) == null) namedIn(strings, measure),
    ];
    final theme = Theme.of(context).textTheme;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            WhoLine(
              one['who'],
              onTap: onTap,
              beneath: QuietLine(loadSaid(strings, mapOf(one['load']))),
            ),
            for (final measure in known)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  Text(namedIn(strings, measure), style: theme.bodySmall),
                  Text(
                    measuredSaid(context, measure)!,
                    style: theme.titleMedium?.copyWith(fontWeight: FontWeight.w500),
                  ),
                  if (measure['reaches'] == false)
                    SaidMark(t('short'), Signal.warning, Signs.alert),
                  QuietLine(
                    together(strings, [
                      if (measure['share'] != null) countsSaid(context, measure),
                      if (measure['target'] case final target?)
                        t(measure['more_is_better'] == true ? 'goalUp' : 'goalDown', {
                          'goal': goalSaid(context, target),
                        }),
                    ]),
                  ),
                  if (mapOf(measure['state'])['code'] != 'verified')
                    saidMark(strings, 'measure', measure['state']),
                ],
              ),
            if (unknown.isNotEmpty)
              QuietLine(
                t(known.isEmpty ? 'allUnknown' : 'unknown', {
                  'names': formatsOf(context).list(unknown),
                }),
              ),
            if (onTap case final open?) LinkLine(t('details'), open),
          ],
        ),
      ),
    );
  }
}
