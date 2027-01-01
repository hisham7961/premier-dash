/// How long what came from the providers is kept, kind by kind, and the forgetting of one person who asks for it.
///
/// Every kind is a line in the first piece: it runs on where nobody chose an end, and is cut where somebody did. They
/// stand by what they are about, and a kind that is pressed is the way to change it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show wholeTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class KeepingScreen extends StatelessWidget {
  const KeepingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.keeping',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 10,
          panel: true,
          load: of.keeping,
          // Somebody who asks to be forgotten does not wait until the list of days can be read.
          over: (context) => _forgetting(context, of, null),
          builder: (context, now) => _kept(context, of, rowsOf(now['data'])),
        ),
      ];
    },
  );

  Widget _kept(BuildContext context, ConnectRepository of, List<Json> all) {
    final groups = [
      for (final group in [..._groups.keys, 'work'])
        if (all.where((one) => _groupOf(one) == group).toList() case final its when its.isNotEmpty)
          (group, its),
    ];
    Widget lead(Cuts? grip) => _lead(context, groups, grip);
    Widget forget(Cuts? grip) => _forgetting(context, of, grip);

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: lead, below: forget)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), forget(null)],
        ),
      _kinds(context, of, groups),
    ]);
  }

  /// Every kind is a line that runs on to the edge, and one that somebody cut ends where its days do.
  Widget _lead(BuildContext context, List<(String, List<Json>)> groups, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => centerSay(strings, 'keeping.$key');
    final all = [for (final (_, its) in groups) ...its];
    final cut = [
      for (final one in all)
        if (one['days'] != null) one,
    ];
    final longest = cut.fold(1, (most, one) => math.max(most, idOf(one['days'])));

    return Tile(
      rank: Rank.lead,
      title: t('days'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(
              cut.isEmpty
                  ? t('forever')
                  : strings.plural('enterprise.center.keeping.cutN', cut.length),
              style: FigureSize.high.words(context),
            ),
            ExcludeSemantics(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  for (final (group, its) in groups)
                    Row(
                      spacing: Space.three,
                      children: [
                        Expanded(
                          flex: 2,
                          child: Text(t('groups.$group'), style: context.type.bodySmall),
                        ),
                        Expanded(
                          flex: 4,
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 3,
                            children: [
                              for (final one in its)
                                _Line(
                                  // What has no end goes past the longest that has one.
                                  reach: one['days'] == null
                                      ? 1
                                      : idOf(one['days']) / longest * 0.7,
                                  isCut: one['days'] != null,
                                ),
                            ],
                          ),
                        ),
                      ],
                    ),
                ],
              ),
            ),
            AboveGrip(
              grip,
              child: Text(
                strings.plural('enterprise.center.phone.kindsKept', all.length),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _forgetting(BuildContext context, ConnectRepository of, Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(centerSay(strings, 'keeping.forgetTitle'))),
            Text(centerSay(strings, 'keeping.forgetSays')),
            ActBar(first: _forget(strings, of)),
          ],
        );
      },
    ),
  );

  Widget _kinds(BuildContext context, ConnectRepository of, List<(String, List<Json>)> groups) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'keeping.$key', args);

    return RowPanel(
      title: centerSay(strings, 'phone.everyKind'),
      about: centerSay(strings, 'phone.usuallyKept', {
        'usual': '${t('forever')}${strings.isArabic ? '، ' : ', '}${amidLine(t('usual'))}',
      }),
      foot: Text(
        '${t('staysTitle')}: ${formatsOf(context).list([
          for (final one in const ['closed', 'law', 'open']) amidLine(t('stays.$one')),
        ])}',
        style: context.type.bodySmall,
      ),
      children: [
        for (final (group, its) in groups)
          FoldRow(
            key: ValueKey('keeping.$group'),
            name: t('groups.$group'),
            about: _few(strings, [for (final one in its) namedOf(strings, one)]),
            isAboutKept: false,
            isOpen: its.any((one) => one['days'] != null),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final row in its)
                  _KindRow(
                    row,
                    key: ValueKey('kind.${row['dataset']}'),
                    change: _change(strings, of, row),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  static String _few(Strings strings, List<String> names) => [
    ...amidLines(names.take(2)),
    if (names.length > 2) '+${names.length - 2}',
  ].join(strings.isArabic ? '، ' : ', ');

  static PageAct _change(Strings strings, ConnectRepository of, Json row) {
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'keeping.$key', args);

    return askAct(
      t('change'),
      title: t('changeTitle', {'what': namedOf(strings, row)}),
      body: _long(strings, row),
      follows: t('shorter'),
      action: centerSay(strings, 'steps.save'),
      danger: true,
      about: row['dataset'],
      held: {'days': '${row['chosen'] ?? ''}'},
      asks: () async =>
          (_) => [
            FormAsk.words('days', t('daysLabel'), hint: t('daysHint'), number: true),
            whyAsk(strings),
          ],
      send: (answers) => of.keep(row, wholeTyped(answers['days']), '${answers['why']}'.trim()),
      done: t('changed'),
    );
  }

  static PageAct _forget(Strings strings, ConnectRepository of) {
    String t(String key) => centerSay(strings, 'keeping.$key');

    return askAct(
      t('forget'),
      title: t('forgetTitle'),
      body: t('forgetSays'),
      follows: t('forgetWarns'),
      danger: true,
      // Whom it was asked for stands in no form afterwards.
      goesOn: true,
      asks: () async =>
          (_) => [
            FormAsk.choice('kind', t('kind'), [
              for (final kind in const ['email', 'phone', 'account', 'number'])
                (kind, t('kinds.$kind'), null),
            ], required: true),
            FormAsk.words('value', t('value'), required: true),
          ],
      send: (answers) => of.forget('${answers['kind']}', '${answers['value']}'.trim()),
      done: centerSay(strings, 'phone.forgotten'),
    );
  }
}

/// The kinds as they belong together, as on the web. One that is not named here yet stands among the last.
const _groups = {
  'stores': {'orders', 'returns', 'listings', 'promotions'},
  'money': {
    'charges',
    'refunds',
    'disputes',
    'payouts',
    'balances',
    'movements',
    'ledger_balances',
    'ledger_entries',
  },
  'goods': {'parcels', 'stock', 'supplies', 'freights', 'defects'},
  'found': {'campaigns', 'creatives', 'ad_days', 'web_days', 'search_days'},
  'technology': {
    'subscriptions',
    'plans',
    'bills',
    'cost_lines',
    'usage_days',
    'service_checks',
    'incidents',
    'resources',
  },
};

String _groupOf(Json row) => _groups.entries
    .where((one) => one.value.contains(row['dataset']))
    .map((one) => one.key)
    .firstWhere((_) => true, orElse: () => 'work');

String _long(Strings strings, Json row) => row['days'] == null
    ? centerSay(strings, 'keeping.forever')
    : strings.plural('enterprise.center.keeping.daysN', idOf(row['days']));

class _Line extends StatelessWidget {
  const _Line({required this.reach, required this.isCut});

  final double reach;
  final bool isCut;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 4,
    child: FractionallySizedBox(
      alignment: AlignmentDirectional.centerStart,
      widthFactor: reach.clamp(0.04, 1),
      child: DecoratedBox(
        decoration: bead(context, isCut ? context.hues.amber.hue : context.hues.teal.hue),
      ),
    ),
  );
}

/// A kind and its days where it has an end; whoever chose them, or the rule that holds, under its name.
class _KindRow extends StatefulWidget {
  const _KindRow(this.row, {super.key, required this.change});

  final Json row;
  final PageAct change;

  @override
  State<_KindRow> createState() => _KindRowState();
}

class _KindRowState extends State<_KindRow> with Acts {
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final row = widget.row;
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'keeping.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: namedOf(strings, row),
          about: row['whose'] != null && row['whose'] != 'company'
              ? t('byRule')
              : row['chosen_by'] != null
              ? t('chosen', {
                  'name': isolated('${row['chosen_by']}'),
                  'at': isolated(formatsOf(context).dateTime('${row['chosen_at']}')),
                })
              : row['days'] != null
              ? t('usual')
              : null,
          figureText: row['days'] == null && row['chosen_by'] == null
              ? null
              : isolated(_long(strings, row)),
          goesOn: true,
          onTap: busy ? null : () => act(() async => widget.change.form!(context)),
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}
