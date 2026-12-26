/// What a request rests on: the test of a version and what it changes, or the task that needs it, with its
/// risk, its sources and its limits.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid, sizeOf;
import '../parts/amounts.dart' show levelTold;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/who.dart';
import '../parts/work.dart' show riskTold;
import 'gov_words.dart';

class EvidenceCard extends StatelessWidget {
  const EvidenceCard(this.request, {super.key, required this.about, required this.tap});

  final Json request;

  /// Of a `version`, a `grant`, a `lesson`, `work`, or the `plan` or `project_result` of a project.
  final Json about;
  final VoidCallback? Function(String link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => govSay(strings, 'evidence.$key');
    final kind = about['kind'];
    final ofAProject = kind == 'plan' || kind == 'project_result';
    final test = mapOrNull(about['test']);
    final limits = mapOf(about['limits']);
    final missing = [
      for (final one in listOf(about['missing']))
        one is Map
            ? inLanguage(strings, one['en'] ?? one['name'], one['ar'] ?? one['name_ar']) ?? ''
            : '$one',
    ];
    final employee = mapOrNull(about['employee']);
    final order = kind == 'work' ? about['id'] : about['order_id'];

    return SectionCard(
      title: t('title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          if (employee != null)
            WhoLine(employee, size: 36, onTap: tap('/workforce/employees/${employee['id']}')),
          if (kind == 'version') ...[
            FigureRow(
              start: Text(t('test')),
              end: test == null
                  ? SaidMark(t('untested'), Signal.warning, Icons.help_outline_rounded)
                  : test['passed'] == true
                  ? SaidMark(t('passed'), Signal.positive, Icons.check_rounded)
                  : SaidMark(t('failed'), Signal.danger, Icons.close_rounded),
            ),
            if (mapOrNull(test?['why']) case final why?)
              ProseText(inLanguage(strings, why['en'], why['ar']) ?? ''),
            if (test?['at'] case final at?) QuietLine('${t('testedAt')}: ${dayOf(context, at)}'),
            if (rowsOf(test?['covers']) case final covers when covers.isNotEmpty)
              QuietLine('${t('covers')}: ${namesIn(context, covers)}'),
          ],
          if (kind == 'work')
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (riskTold(strings, about['risk']) case final risk?)
                  FactRow(t('risk'), value: risk),
                if (rowsOf(about['sources']) case final sources when sources.isNotEmpty)
                  FactRow(t('sources'), value: namesIn(context, sources)),
                if (sizeOf(limits['money']) > 0)
                  FactRow(
                    t('atMost'),
                    value: amountSaid(context, limits['money'], limits['currency']),
                  ),
                for (final MapEntry(key: unit, value: most) in limits.entries)
                  if (unit != 'money' && unit != 'currency' && most is num)
                    FactRow(
                      together(strings, [t('limits'), strings('workforce.cost.units.$unit')]),
                      value: countOf(context, most),
                    ),
              ],
            ),
          if (missing.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(t('missing'), style: Theme.of(context).textTheme.titleSmall),
                for (final one in missing) ProseText(one),
              ],
            ),
          if (rowsOf(about['parts']) case final parts when parts.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  t(kind == 'plan' ? 'givenTo' : 'cameFrom'),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
                for (final one in parts)
                  FactRow(
                    inLanguage(strings, one['title'], one['title_ar']) ?? '',
                    value: nameIn(strings, mapOrNull(one['employee'])) ?? t('nobody'),
                  ),
              ],
            ),
          if ((kind == 'work' || kind == 'lesson' || ofAProject) &&
              request['status'] == 'pending' &&
              about['is_the_same'] == false)
            ProseText(t(kind == 'lesson' ? 'movedLesson' : 'moved')),
          if (kind == 'grant')
            QuietLine(t(about['asked_by_itself'] == true ? 'grantItself' : 'grant')),
          if (kind == 'lesson')
            if (tap('/workforce/lessons/${about['id']}') case final open?)
              LinkLine(t('toLesson'), open),
          if (ofAProject)
            if (tap('${about['to']}') case final open?) LinkLine(t('toProject'), open),
          if (order != null)
            if (tap('/workforce/work/$order') case final open?) LinkLine(t('toWork'), open),
        ],
      ),
    );
  }
}

/// What a version changes against the one in force: from and to, or added and taken away. A first one changes
/// nothing and is said to be the first.
class VersionChanges extends StatelessWidget {
  const VersionChanges(this.version, {super.key});

  final Json version;

  static const _spans = ['month', 'day', 'run'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'changes.$key', args);
    final isFirst = version['before'] == null;
    final changes = isFirst ? const <Json>[] : rowsOf(version['changes']);
    List<String> amounts(Object? budget) => [
      for (final span in _spans)
        if (mapOf(budget)[span] case final amount?)
          '${amountSaid(context, amount, mapOf(budget)['currency'])} '
              '${strings('workforce.cost.windows.$span')}',
    ];
    String paid(Object? budget) => switch (amounts(budget)) {
      [] => t('noBudget'),
      final many => formatsOf(context).list(many),
    };
    String level(Object? level) =>
        level is int ? levelTold(strings, level, isShort: true) : t('none');
    final theme = Theme.of(context).textTheme;

    return SectionCard(
      title: isFirst ? t('first') : t('title', {'n': isolated('${version['before']}')}),
      subtitle: isFirst ? t('firstNote') : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (!isFirst && changes.isEmpty) ProseText(t('nothing')),
          for (final one in changes)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                Text(t('what.${one['what']}'), style: theme.titleSmall),
                if (one['what'] == 'level')
                  ProseText(t('fromTo', {'from': level(one['from']), 'to': level(one['to'])}))
                else if (one['what'] == 'budget') ...[
                  ProseText('${t('before')} ${paid(one['from'])}'),
                  ProseText('${t('after')} ${paid(one['to'])}'),
                ] else ...[
                  if (rowsOf(one['added']) case final many when many.isNotEmpty)
                    ProseText('${t('added')} ${namesIn(context, many)}'),
                  if (rowsOf(one['taken_away']) case final many when many.isNotEmpty)
                    ProseText('${t('takenAway')} ${namesIn(context, many)}'),
                ],
              ],
            ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              Text(govSay(strings, 'approval.cost'), style: theme.titleSmall),
              ProseText(
                amounts(version['budget']).isEmpty
                    ? t('costsNothing')
                    : '${t('atMost')} ${paid(version['budget'])}',
              ),
            ],
          ),
        ],
      ),
    );
  }
}
