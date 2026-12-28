/// One experiment: what was asked, how people were left out, what was counted, and what follows from it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/strategy_links.dart';
import '../enterprise_page.dart';
import 'experiment_parts.dart';

class ExperimentScreen extends StatelessWidget {
  const ExperimentScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.experiment',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = AdvertisingRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$id'),
          rows: 8,
          load: () => desk.experiment(id),
          builder: (context, one) => _Experiment(
            one,
            acts: (auth.user?.can('enterprise.improve') ?? false)
                ? ExperimentActs(Strings.of(context), desk).next(one)
                : const [],
            opens: (link) => strategyLink(context, link, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Experiment extends StatelessWidget {
  const _Experiment(this.one, {required this.acts, required this.opens});

  final Json one;
  final List<PageAct> acts;
  final VoidCallback? Function(String link) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
    String day(Object? told) => told == null ? t('noDays') : isolated(formats.date('$told'));
    String number(Object? told, {int places = 2}) =>
        isolated(formats.decimal(Decimal.tryParse('$told'), places: places));
    final measured = mapOrNull(one['measured']);
    final decision = mapOrNull(one['decision']);
    final lessons = rowsOf(decision?['lessons']);
    final open = decision?['link'] == null ? null : opens('${decision!['link']}');
    final compared = measured?['difference'] != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: isolated('${one['title']}'),
          note: t('writtenBy', {'name': isolated('${one['written_by'] ?? t('somebody')}')}),
          head: [
            experimentChip(strings, one),
            if (one['read_at'] != null)
              ProseText(
                t('readBy', {
                  'name': isolated('${one['read_by'] ?? t('somebody')}'),
                  'day': day(one['read_at']),
                }),
              ),
          ],
          foot: [if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.skip(1).toList())],
        ),
        if (one['state'] == 'read')
          RowsCard(
            title: t('seen'),
            note: t('verdicts.${one['verdict']}'),
            head: [
              ProseText(
                t(switch (measured?['why_observed']) {
                  'written_late' => 'writtenLate',
                  'no_share' => 'noShare',
                  _ => 'resultMeans.${one['result']}',
                }),
              ),
              if (measured?['draw_held'] == false && measured?['why_observed'] != 'written_late')
                ProseText(t('drawDidNotHold')),
              if (hasEndedEarly(one))
                ProseText(
                  t('endedEarly', {
                    'last': day(one['ends_on']),
                    'planned': day(one['planned_until']),
                  }),
                ),
              if (compared) ...[
                FactRow(
                  t('difference'),
                  value: t('points', {'by': number(measured!['difference'])}),
                ),
                FactRow(
                  t('span'),
                  value: t('fromToPoints', {
                    'from': number(measured['from']),
                    'to': number(measured['to']),
                  }),
                ),
                FactRow(
                  t('lift'),
                  value: measured['lift'] == null
                      ? t('noLift')
                      : t('ofAHundredMore', {'by': number(measured['lift'], places: 1)}),
                ),
                FactRow(t('extra'), value: number(measured['extra'], places: 1)),
              ],
            ],
            rows: [
              for (final group in rowsOf(one['groups']))
                RowTile(
                  title: isolated('${group['name']}'),
                  lines: [
                    together(strings, [
                      '${t('people')}: ${number(group['people'], places: 0)}',
                      '${t('counted')}: ${number(group['results'], places: 0)}',
                    ]),
                    if (measured?['rate_${group['key']}'] case final rate?)
                      '${t('ofAHundred')}: ${number(rate)}',
                  ],
                ),
            ],
            foot: [
              if (one['conclusion'] != null)
                FactRow(t('conclusion'), value: isolated('${one['conclusion']}')),
              if (one['limits'] != null) FactRow(t('limits'), value: isolated('${one['limits']}')),
            ],
          ),
        RowsCard(
          title: t('plan'),
          head: [
            for (final (key, said) in [
              ('question', one['question']),
              ('expected', one['expected']),
              ('changed', one['changed']),
              ('place', one['place']),
              ('controlHow', one['control_how']),
              ('leftOutPercent', one['left_out_percent']),
            ])
              if (said != null) FactRow(t(key), value: isolated('$said')),
            FactRow(t('measure'), value: t('measures.${one['measure']}')),
            FactRow(t('control'), value: t('controls.${one['control']}')),
            FactRow(t('firstDay'), value: day(one['starts_on'])),
            FactRow(t('lastDay'), value: day(one['ends_on'])),
            if (one['planned_until'] != null && one['planned_until'] != one['ends_on'])
              FactRow(t('plannedUntil'), value: day(one['planned_until'])),
          ],
        ),
        if (decision != null)
          RowsCard(
            title: t('follows'),
            head: [
              if (decision['id'] == null)
                ProseText(t('decisionHidden'))
              else if (lessons.isEmpty)
                ProseText(t('noLesson')),
              for (final lesson in lessons) ProseText(isolated('${lesson['text']}')),
              if (open != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: TextButton(onPressed: open, child: Text(t('openDecision'))),
                ),
            ],
          ),
      ],
    );
  }
}
