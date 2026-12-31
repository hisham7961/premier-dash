/// One version of a connector: whom it asks and with which right, what differs from the one before, and what can be done.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/builder_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'builder_parts.dart';
import '../trust/trust_words.dart' show namedIn, wordsOf;
import 'connectors_screen.dart' show versionSignals;

class VersionScreen extends StatelessWidget {
  const VersionScreen(this.version, {super.key, required this.auth, required this.filters});

  final int version;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.connector.version',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final builder = BuilderRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}version$version'),
          rows: 8,
          load: () => builder.version(version),
          builder: (context, told) => _Version(
            told,
            builder: builder,
            approvals: approvalsLink(
              context,
              subject.companies.single['id'],
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );
}

/// Whom it asks, for what and with which right come before what a value means.
const _first = ['host', 'question', 'right', 'meaning', 'field', 'rest'];

class _Version extends StatelessWidget {
  const _Version(this.its, {required this.builder, required this.approvals});

  final Json its;
  final BuilderRepository builder;
  final Future<void> Function()? approvals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('enterprise.builder.version.$key', args);
    String written(Object? value) => isolated(value is String ? value : jsonEncode(value));
    final id = idOf(its['id']);
    final asks = mapOf(its['asks']);
    final may = [for (final act in its['may'] as List? ?? const []) '$act'];
    final sends = {
      'go_back': () => builder.goBack(id),
      'share': () => builder.share(id),
      'keep': () => builder.keep(id),
      'withdraw': () => builder.withdraw(id),
      'stop': () => builder.stop(id),
    };
    final name = strings('enterprise.builder.list.versionOf', {
      'name': isolated(namedIn(strings, its['names'])),
      'n': '${its['version']}',
    });
    final acts = [
      for (final MapEntry(key: act, value: send) in sends.entries)
        if (may.contains(act))
          askAct(
            t('$act.do'),
            title: t('$act.title'),
            record: name,
            body: t('$act.means'),
            action: t('$act.do'),
            danger: act == 'stop' || act == 'withdraw',
            asks: () async =>
                (_) => const <FormAsk>[],
            send: (_) => send(),
            done: strings('enterprise.builder.phone.done'),
          ),
    ];
    final differs = rowsOf(its['difference'])
      ..sort((a, b) => _first.indexOf('${a['what']}').compareTo(_first.indexOf('${b['what']}')));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: name,
          note: its['shared_says'] != null
              ? wordsOf(strings, its['shared_says'])
              : its['is_own'] == true
              ? null
              : t('ofAnother'),
          action: its['state'] == 'waiting' && approvals != null
              ? (strings('legal.shared.openApprovals'), () => approvals!())
              : null,
          head: [
            StateChip(
              wordsOf(strings, its['state_label']),
              versionSignals[its['state']] ?? Signal.none,
            ),
            if (its['state'] == 'waiting') ProseText(t('waits')),
          ],
          rows: [
            for (final (who, at, label) in const [
              ('written_by', 'written_at', 'writtenBy'),
              ('decided_by', 'decided_at', 'decidedBy'),
            ])
              if (its[who] != null)
                FactRow(t(label), value: '${its[who]}, ${dayIn(strings, its[at])}'),
            if (its['because'] != null) FactRow(t('because'), value: isolated('${its['because']}')),
          ],
          foot: [if (acts.isNotEmpty) ActBar(others: acts)],
        ),
        RowsCard(
          title: t('asksTitle'),
          rows: [
            for (final key in const ['hosts', 'rights', 'questions'])
              RowTile(
                title: t(key),
                lines: [
                  for (final one in asks[key] as List? ?? const []) isolated('$one'),
                  if ((asks[key] as List? ?? const []).isEmpty) t('none'),
                ],
              ),
          ],
        ),
        RowsCard(
          title: its['follows'] == null ? t('allNew') : t('differs', {'n': '${its['follows']}'}),
          note: its['not_shown'] is int && (its['not_shown'] as int) > 0
              ? t('notShown', {'n': '${its['not_shown']}'})
              : t('differsSays'),
          empty: t('same'),
          most: 12,
          rows: [
            for (final one in differs)
              RowTile(
                title: wordsOf(strings, one['where']),
                chips: [
                  StateChip(
                    wordsOf(strings, one['change_label']),
                    _first.indexOf('${one['what']}') < 3 ? Signal.warning : Signal.none,
                  ),
                ],
                lines: [
                  wordsOf(strings, one['what_label']),
                  if (one['is_part'] == true) t('isPart'),
                  if (one['before'] != null) '${t('before')} ${written(one['before'])}',
                  if (one['now'] != null) '${t('now')} ${written(one['now'])}',
                ],
              ),
          ],
        ),
        RowsCard(
          title: t('proven'),
          empty: t('notProven'),
          rows: [
            for (final one in rowsOf(its['proven']))
              RowTile(
                title: wordsOf(strings, one['label']),
                chips: [if (one['still_holds'] != true) StateChip(t('provenOld'), Signal.warning)],
                lines: [
                  t('provenLine', {
                    'came': '${one['came']}',
                    'taken': '${one['taken']}',
                    'refused': '${one['refused']}',
                    'day': dayIn(strings, one['at']),
                  }),
                  if (rowsOf(one['without']).isNotEmpty)
                    t('provenWithout', {
                      'what': rowsOf(one['without'])
                          .map((part) => wordsOf(strings, part['label']))
                          .join(strings.isArabic ? '، ' : ', '),
                    }),
                ],
              ),
          ],
        ),
      ],
    );
  }
}
