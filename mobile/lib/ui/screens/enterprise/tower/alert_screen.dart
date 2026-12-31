/// One matter with everybody who saw it: what each of them says and from when, why it stands where it does, and what
/// may be done with it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/tower_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/score.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show saidIn;
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show ViewFigure;

const _graveness = {
  'critical': Signal.danger,
  'high': Signal.warning,
  'medium': Signal.info,
  'low': Signal.none,
};

class AlertScreen extends StatelessWidget {
  const AlertScreen(this.alert, {super.key, required this.auth, required this.filters});

  /// Its key as an address has it.
  final String alert;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.alert',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = TowerRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$alert'),
          rows: 6,
          load: () => repository.alert(alert),
          builder: (context, told) => _Matter(
            told,
            act: (act, [said = const {}]) => repository.act(alert, act, said),
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Matter extends StatelessWidget {
  const _Matter(this.one, {required this.act, required this.opens});

  final Json one;
  final Future<void> Function(String act, [Json said]) act;
  final VoidCallback? Function(String? link) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('enterprise.tower.$key', args);
    String say(Object? words) => saidBy(strings, words) ?? '';
    final formats = formatsOf(context);
    final rank = mapOf(one['rank']);
    final names = mapOf(rank['names']);
    final may = mapOf(one['may']);
    final told = rowsOf(one['told']);
    final link = opens(one['link'] as String?);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: say(one['title']),
          note: saidBy(strings, one['says']),
          head: [
            Wrap(
              spacing: 8,
              runSpacing: 6,
              children: [
                StateChip(say(one['severity_said']), _graveness[one['severity']] ?? Signal.none),
                StateChip(say(one['state_said']), Signal.none),
              ],
            ),
            if (one['worth'] != null)
              FactRow(t('worth'), child: ViewFigure(Metric.from(one['worth']))),
            FactRow(t('who'), value: '${one['who'] ?? t('nobody')}'),
            FactRow(t('since'), value: dayIn(strings, one['since'])),
            if (one['due'] != null) FactRow(t('due'), value: dayIn(strings, one['due'])),
            FactRow(
              t('areas'),
              value: listOf(one['areas'])
                  .map(say)
                  .join(strings.locale.languageCode == 'ar' ? '، ' : ', '),
            ),
            FactRow(t('sure'), value: say(one['sure'])),
          ],
          rows: [if (link != null) RowTile(title: t('openThere'), onTap: link)],
          foot: [
            if (may['closed_where'] != null) ProseText(t('endsElsewhere')),
            ActBar(
              first: may['take'] == true ? _press(t, 'take') : null,
              others: [
                if (may['wake'] == true) _press(t, 'wake'),
                if (may['put_off'] == true) _putOff(strings, t),
                if (may['close'] == true) _close(context, strings, t),
              ],
            ),
          ],
        ),
        RowsCard(
          title: t('seenBy'),
          note: told.length > 1 ? t('seenBySays') : null,
          rows: [
            for (final its in told)
              RowTile(
                title: say(its['from']),
                lines: [
                  say(its['title']),
                  if (its['says'] != null) say(its['says']),
                  if (its['until'] != null) '${t('putOffUntil')} ${dayIn(strings, its['until'])}',
                  if (its['as_of'] != null)
                    t('read', {'when': isolated(formats.dateTime('${its['as_of']}'))}),
                ],
                chips: [
                  StateChip(say(its['severity_said']), _graveness[its['severity']] ?? Signal.none),
                ],
                onTap: opens(its['link'] as String?),
              ),
          ],
        ),
        RowsCard(
          title: t('whyHere'),
          note: rank['first'] == true ? t('alwaysFirst') : null,
          head: [for (final why in listOf(rank['why'])) ProseText(say(why))],
        ),
        ScoreCard(
          title: t('version', {'version': rank['version']}),
          score: mapOf(rank['score']),
          partName: (key) => saidBy(strings, names[key]) ?? key,
        ),
      ],
    );
  }

  PageAct _press(String Function(String, [Map<String, Object?>?]) t, String which) =>
      pressAct(t(which), send: () => act(which), done: t('done.$which'));

  PageAct _putOff(Strings strings, String Function(String, [Map<String, Object?>?]) t) => askAct(
    t('putOff'),
    body: t(one['severity'] == 'critical' ? 'putOffStays' : 'putOffMeans'),
    about: one['key'],
    asks: () async =>
        (_) => [
          FormAsk.day(
            'until',
            t('until'),
            hint: t('untilHint', {'day': dayIn(strings, one['last_day'])}),
            required: true,
            to: DateTime.tryParse('${one['last_day']}'),
          ),
          noteAsk('why', t('why')),
        ],
    send: (answers) => act('put-off', saidIn(answers)),
    done: t('done.putOff'),
  );

  /// Closed it is gone from the list, and there is nothing left to stand here.
  PageAct _close(
    BuildContext context,
    Strings strings,
    String Function(String, [Map<String, Object?>?]) t,
  ) => askAct(
    t('close'),
    record: inLanguage(strings, mapOf(one['title'])['text'], mapOf(one['title'])['text_ar']),
    body: t('closeMeans'),
    about: one['key'],
    asks: () async =>
        (_) => [
          FormAsk.choice('verdict', t('verdict'), [
            for (final its in rowsOf(one['verdicts']))
              ('${its['key']}', saidBy(strings, its['said']) ?? '', null),
          ], required: true),
          noteAsk('why', t('why')),
        ],
    send: (answers) => act('close', saidIn(answers)),
    done: t('done.close'),
    after: () => Navigator.of(context).maybePop(),
  );
}
