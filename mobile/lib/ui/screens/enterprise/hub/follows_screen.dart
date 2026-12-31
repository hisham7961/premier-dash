/// What does each kind of event set off here, and has anybody changed it?
///
/// Every kind is a place and every effect a line of beads over them, with whose choice it is gripping in. Under both the
/// kinds stand together that set off the same, and each opens what follows of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../legal/act_sheet.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../connect/connect_parts.dart' show Ways;
import '../enterprise_page.dart';
import 'event_days.dart';
import 'hub_parts.dart';
import 'kinds_set_off.dart';

class FollowsScreen extends StatelessWidget {
  const FollowsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.follows',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final hub = HubRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 8,
          panel: true,
          load: hub.follows,
          builder: (context, now) => _Follows(now, hub: hub),
        ),
      ];
    },
  );
}

/// The kinds that set off the same.
typedef _Alike = ({List<String> effects, List<Json> kinds});

class _Follows extends StatelessWidget {
  const _Follows(this.now, {required this.hub});

  final Json now;
  final HubRepository hub;

  static const _grave = ['critical', 'warning', 'notice', 'info'];

  bool get _mayChoose => listOf(now['may']).contains('choose');

  List<String> _codesOf(Json kind) => [
    for (final one in rowsOf(now['choices']))
      if (listOf(kind['follows']).contains(one['code'])) '${one['code']}',
  ];

  /// What sets off most first, and what is only written down last; the gravest first among those that are alike.
  List<_Alike> get _alike {
    final found = <String, _Alike>{};
    final kinds = [...rowsOf(now['data'])]
      ..sort(
        (one, other) =>
            _grave.indexOf(codeOf(one['usually'])) - _grave.indexOf(codeOf(other['usually'])),
      );
    for (final kind in kinds) {
      final effects = _codesOf(kind);
      (found[effects.join('|')] ??= (effects: effects, kinds: [])).kinds.add(kind);
    }

    return [...found.values]..sort((one, other) => other.effects.length - one.effects.length);
  }

  String _nameOf(Strings strings, String effect) =>
      told(strings, rowsOf(now['choices']).firstWhere((one) => '${one['code']}' == effect));

  /// From which gravity on something follows: said once over the kinds of a piece where they agree.
  Set<String> _fromOf(_Alike alike) => {for (final kind in alike.kinds) '${kind['from']}'};

  String _gravity(Strings strings, Object? code) =>
      told(strings, rowsOf(now['severities']).where((one) => one['code'] == code).firstOrNull);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final alike = _alike;
    final kinds = [for (final one in alike) ...one.kinds];
    final chosen = [
      for (final one in kinds)
        if (one['is_chosen'] == true) one,
    ];
    Widget lead(Cuts? grip) => _lead(context, kinds, grip);
    Widget whose(Cuts? grip) => _whose(context, kinds.length, chosen, grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: whose)
        else ...[
          lead(null),
          whose(null),
        ],
        for (final one in alike)
          RowPanel(
            title: one.effects.isEmpty
                ? hubSay(strings, 'rules.nothing')
                : formatsOf(context).facts([
                    for (final (nth, effect) in one.effects.indexed)
                      nth == 0 ? _nameOf(strings, effect) : amidLine(_nameOf(strings, effect)),
                  ]),
            about: one.effects.isNotEmpty && _fromOf(one).length == 1
                ? '${hubSay(strings, 'rules.from')}: ${_gravity(strings, _fromOf(one).first)}'
                : null,
            children: [
              for (final kind in one.kinds)
                _Kind(
                  kind,
                  change: _mayChoose ? _change(strings, kind) : null,
                  from: one.effects.isNotEmpty && _fromOf(one).length > 1
                      ? '${hubSay(strings, 'rules.from')}: ${_gravity(strings, kind['from'])}'
                      : null,
                ),
            ],
          ),
      ],
    );
  }

  Widget _lead(BuildContext context, List<Json> kinds, Cuts? grip) {
    final strings = Strings.of(context);
    Set<int> where(bool Function(List<String> effects) isSo) => {
      for (final (nth, kind) in kinds.indexed)
        if (isSo(_codesOf(kind))) nth,
    };

    return Tile(
      rank: Rank.lead,
      title: hubSay(strings, 'rules.kindsFact'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Digits(Decimal.tryParse(kinds.length), style: FigureSize.lead.style(context)),
            ),
            if (kinds.isEmpty)
              AboveGrip(grip)
            else
              KindsSetOff(
                kinds,
                grip: grip,
                effects: [
                  for (final one in rowsOf(now['choices']))
                    (
                      code: '${one['code']}',
                      name: told(strings, one),
                      has: where((effects) => effects.contains('${one['code']}')),
                    ),
                  (
                    code: '',
                    name: hubSay(strings, 'rules.nothing'),
                    has: where((effects) => effects.isEmpty),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Widget _whose(BuildContext context, int all, List<Json> chosen, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      block: chosen.isEmpty ? (hues) => hues.teal : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(hubSay(strings, 'rules.whose'))),
            Text(
              chosen.isEmpty
                  ? hubSay(strings, 'rules.allUsual', {'n': isolated('$all')})
                  : hubSay(strings, 'rules.someChosen', {
                      'n': isolated('$all'),
                      'chosen': isolated('${chosen.length}'),
                    }),
              style: context.type.titleMedium,
            ),
            for (final kind in chosen)
              NameAndFigure(
                least: Space.eight,
                way: Directionality.of(context),
                children: [
                  Text(told(strings, kind['type'])),
                  if (_mayChoose)
                    Ways(key: ValueKey('back.${codeOf(kind['type'])}'), [_back(strings, kind)])
                  else
                    const SizedBox.shrink(),
                ],
              ),
          ],
        ),
      ),
    );
  }

  PageAct _change(Strings strings, Json row) {
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'rules.$key', args);
    final choices = choicesOf(strings, rowsOf(now['choices']));
    final kind = told(strings, row['type']);

    return askAct(
      t('change'),
      title: t('title', {'what': kind}),
      body: usuallyOf(strings, row),
      action: t('save'),
      about: kind,
      held: {
        'follows': [
          for (final one in choices)
            if (listOf(row['follows']).contains(one.$1)) one,
        ],
        'from': row['from'],
      },
      asks: () async =>
          (_) => [
            severalAsk('follows', t('pick'), choices),
            FormAsk.choice(
              'from',
              t('from'),
              choicesOf(strings, rowsOf(now['severities'])),
              hint: t('fromHint'),
              required: true,
            ),
          ],
      send: (answers) => hub.choose(codeOf(row['type']), [
        for (final one in (answers['follows'] as List?) ?? const <Choice>[]) (one as Choice).$1,
      ], answers['from'] as String?),
      done: t('saved'),
    );
  }

  PageAct _back(Strings strings, Json row) {
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'rules.$key', args);
    final kind = told(strings, row['type']);

    return askAct(
      t('back'),
      title: t('title', {'what': kind}),
      body: t('backMeans'),
      about: kind,
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => hub.choose(codeOf(row['type']), null),
      done: t('saved'),
    );
  }
}

/// A kind among those that set off the same. It opens what follows of it where this reader may change that.
class _Kind extends StatefulWidget {
  const _Kind(this.kind, {this.change, this.from});

  final Json kind;
  final PageAct? change;
  final String? from;

  @override
  State<_Kind> createState() => _KindState();
}

class _KindState extends State<_Kind> with Acts {
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kind = widget.kind;
    final about = [if (kind['is_chosen'] == true) hubSay(strings, 'rules.chosen'), ?widget.from];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          key: ValueKey('kind.${codeOf(kind['type'])}'),
          lead: HueMark(hueOfSeverity(kind['usually'])),
          name: told(strings, kind['type']),
          about: about.isEmpty ? null : formatsOf(context).facts(about),
          figureText: usuallyOf(strings, kind),
          goesOn: widget.change != null,
          onTap: widget.change == null || busy
              ? null
              : () => act(() async => widget.change!.form!(context)),
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}
