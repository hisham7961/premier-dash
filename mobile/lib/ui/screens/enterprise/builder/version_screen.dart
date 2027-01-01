/// Whether a version of a connector may be let in: whom it asks, with which right and for what, and what of it is not as it
/// was.
///
/// Its server leads as the plug of a cable, with a strand to every question it is asked. Where the version stands and whose
/// the decision is grips into that, on lime where it is this reader's. Then what it was tried on, and what differs by
/// weight: what reaches outside before what a value means.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/builder_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../connect/connect_parts.dart' show Ways, sureAct;
import '../enterprise_page.dart';
import '../trust/trust_words.dart' show namedIn, wordsOf;
import 'builder_parts.dart';
import 'what_differs.dart';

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
    hasSides: true,
    regions: (context, subject) {
      final builder = BuilderRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}version$version'),
          rows: 8,
          panel: true,
          load: () => builder.version(version),
          builder: (context, told) => _Version(
            told,
            builder: builder,
            isMine: isForMe(auth, told),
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

class _Version extends StatelessWidget {
  const _Version(this.its, {required this.builder, required this.isMine, required this.approvals});

  final Json its;
  final BuilderRepository builder;

  /// It waits for the yes of this reader.
  final bool isMine;
  final Future<void> Function()? approvals;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('enterprise.builder.version.$key', args);

  Plugged get _as => switch (its['state']) {
    'in_force' => Plugged.whole,
    'waiting' => Plugged.waits,
    _ => Plugged.out,
  };

  bool get _isOver => its['state'] == 'refused' || its['state'] == 'stopped';

  String _name(Strings strings) => isolated(namedIn(strings, its['names']));

  @override
  Widget build(BuildContext context) => Sides.led([
    if (Gripping.isFor(context))
      Gripping(above: (grip) => _asks(context, grip), below: (grip) => _stands(context, grip))
    else
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [_asks(context, null), _stands(context, null)],
      ),
    _tried(context),
    WhatDiffers(its),
  ]);

  /// Its name, and under it whom it asks and for what.
  Widget _asks(BuildContext context, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final asks = mapOf(its['asks']);
        List<String> of(String key) => [for (final one in listOf(asks[key])) '$one'];
        final (hosts, rights, questions) = (of('hosts'), of('rights'), of('questions'));
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: Text(_name(strings), style: FigureSize.head.words(context)),
                ),
                Text(
                  strings('enterprise.builder.list.version', {'n': '${its['version']}'}),
                  style: quiet,
                ),
              ],
            ),
            Semantics(
              container: true,
              label: _t(context, 'reaches'),
              child: Cable(
                as: _as,
                head: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    if (hosts.isEmpty)
                      Text(_t(context, 'noServer'), style: context.type.titleMedium),
                    for (final host in hosts)
                      // One that is typed for each account has no name in the version.
                      if (_typed.hasMatch(host)) ...[
                        Text(_t(context, 'ownServer'), style: context.type.titleMedium),
                        CodeText(host, style: quiet),
                      ] else
                        CodeText(host, style: context.type.titleMedium),
                  ],
                ),
                ends: [
                  if (questions.isEmpty) Text(_t(context, 'noQuestion')),
                  for (final question in questions) CodeText(question),
                ],
              ),
            ),
            // The key it is asked with, in the foot of the piece, where nothing else has room beside the grip.
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(_t(context, rights.isEmpty ? 'noRight' : 'withRight'), style: quiet),
                  for (final right in rights) CodeText(right, style: context.type.titleSmall),
                ],
              ),
            ),
          ],
        );
      },
    ),
  );

  static final _typed = RegExp(r'^\{.+\}$');

  /// Where it stands, why it was written and by whom, and what can be done about it.
  Widget _stands(BuildContext context, Cuts? grip) {
    final isWaiting = its['state'] == 'waiting';
    final acts = _acts(context);

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: _isOver && acts.isEmpty ? (hues) => hues.coral : null,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final state = wordsOf(strings, its['state_label']);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: isWaiting
                    ? Headline(_t(context, isMine ? 'yours' : 'another'), about: state)
                    : Text(state, style: FigureSize.head.words(context)),
              ),
              if (its['shared_says'] != null)
                NewsMark(wordsOf(strings, its['shared_says']), news: News.watch)
              else if (its['is_own'] != true)
                Text(_t(context, 'ofAnother'))
              else if (its['is_shared'] == true)
                Text(strings('enterprise.builder.list.shared')),
              if (its['because'] case final because?) WhyWritten(because),
              Pairs([
                for (final (who, at, label) in const [
                  ('written_by', 'written_at', 'writtenBy'),
                  ('decided_by', 'decided_at', 'decidedBy'),
                ])
                  if (its[who] case final person?)
                    (
                      _t(context, label),
                      '${isolated('$person')}\n${formatsOf(context).date(formatsOf(context).dayOn(its[at]))}',
                    ),
              ]),
              if (isWaiting) Text(_t(context, 'waits')),
              if (isWaiting && approvals != null)
                Act(
                  strings('legal.shared.openApprovals'),
                  key: const ValueKey('version.approvals'),
                  kind: isMine ? ActKind.main : ActKind.usual,
                  isWide: true,
                  onPressed: () => approvals!(),
                ),
              if (acts.isNotEmpty) Ways(acts),
              if (listOf(its['may']).contains('go_on'))
                Text(
                  strings('enterprise.builder.phone.nextOnTheWeb'),
                  style: context.type.bodySmall,
                ),
            ],
          );
        },
      ),
    );
  }

  List<PageAct> _acts(BuildContext context) {
    final strings = Strings.of(context);
    final id = idOf(its['id']);
    final may = listOf(its['may']);
    final name = strings('enterprise.builder.list.versionOf', {
      'name': _name(strings),
      'n': '${its['version']}',
    });

    return [
      for (final (act, send) in [
        ('share', builder.share),
        ('keep', builder.keep),
        ('withdraw', builder.withdraw),
        ('go_back', builder.goBack),
        ('stop', builder.stop),
      ])
        if (may.contains(act))
          sureAct(
            _t(context, '$act.do'),
            title: _t(context, '$act.title'),
            record: name,
            body: _t(context, '$act.means'),
            danger: act == 'stop' || act == 'withdraw',
            about: '$act$id',
            send: () => send(id),
            done: strings('enterprise.builder.phone.done'),
          ),
    ];
  }

  /// On which answers it was tried, and how many rows of each fitted.
  Widget _tried(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final tries = rowsOf(its['proven']);

    return RowPanel(
      title: _t(context, 'proven'),
      about: tries.isEmpty ? _t(context, 'notProven') : null,
      children: [
        for (final one in tries)
          EntryRow(
            name: wordsOf(strings, one['label']),
            about: _t(context, 'provenLine', {
              'came': formats.count(idOf(one['came'])),
              'taken': formats.count(idOf(one['taken'])),
              'refused': formats.count(idOf(one['refused'])),
              'day': formats.dayInList('${one['at']}'),
            }),
            state: one['still_holds'] == true
                ? null
                : NewsMark(_t(context, 'provenOld'), news: News.watch),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _Fitted(taken: idOf(one['taken']), refused: idOf(one['refused'])),
                if (rowsOf(one['without']) case final parts when parts.isNotEmpty)
                  Text(
                    _t(context, 'provenWithout', {
                      'what': formats.facts([
                        for (final part in parts) wordsOf(strings, part['label']),
                      ]),
                    }),
                    style: context.type.bodySmall,
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

/// The rows of one try in one bar: those that fitted, and at its end those that did not. The line over it says both.
class _Fitted extends StatelessWidget {
  const _Fitted({required this.taken, required this.refused});

  final int taken;
  final int refused;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: Space.two,
      child: Row(
        spacing: 3,
        children: [
          for (final (count, hue) in [(taken, context.hues.teal), (refused, context.hues.coral)])
            if (count > 0)
              Expanded(
                flex: count,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: hue.hue,
                    borderRadius: BorderRadius.circular(Corner.pill),
                  ),
                  child: const SizedBox.expand(),
                ),
              ),
        ],
      ),
    ),
  );
}
