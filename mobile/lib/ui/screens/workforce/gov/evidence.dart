/// What a request rests on: the test of a version and what it changes, or the task that needs it, with its
/// risk, its sources and its limits.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../cost/cost_words.dart' show amountSaid, costSay, sizeOf, unitSaid;
import '../people/employee_parts.dart' show LinkTap;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/who.dart' show Somebody, WhoFace;
import '../parts/work.dart' show riskTold;
import 'approval_parts.dart' show LevelStairs, NamedBeads;
import 'gov_words.dart';

class EvidenceCard extends StatelessWidget {
  const EvidenceCard(this.about, {super.key, required this.tap, this.asked});

  /// What else was asked and is told nowhere else: names with their answers, and what a yes costs.
  final (List<(String, Object)>, String)? asked;

  /// Of a `version`, a `grant`, a `lesson`, `work`, or the `plan` or `project_result` of a project.
  final Json about;
  final LinkTap tap;

  /// More permissions rest on the reasons that stand among what is asked, unless they were wanted for a piece of work,
  /// and a lesson is told itself.
  static bool hasSome(Json about) =>
      !const {'grant', 'lesson'}.contains(about['kind']) ||
      about['order_id'] != null ||
      listOf(about['missing']).isNotEmpty ||
      listOf(about['parts']).isNotEmpty;

  @override
  Widget build(BuildContext context) => Tile(
    title: govSay(Strings.of(context), 'evidence.title'),
    child: Builder(builder: _told),
  );

  Widget _told(BuildContext context) {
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
    final order = kind == 'work' ? about['id'] : about['order_id'];
    final units = [
      for (final unit in const ['seconds', 'pages', 'tokens'])
        if (limits[unit] case final num most when most > 0)
          (costSay(strings, 'units.$unit'), unitSaid(context, unit, most)),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (kind == 'version') _Test(test),
        if (kind == 'version' && about['before'] == null)
          _Titled(
            govSay(strings, 'changes.first'),
            children: [
              Text(govSay(strings, 'changes.firstNote'), style: context.type.bodyMedium),
              VersionCost(about),
            ],
          ),
        if (kind == 'work') ...[
          if ([
                if (riskTold(strings, about['risk']) case final risk?) (t('risk'), risk),
                if (sizeOf(limits['money']) > 0)
                  (t('atMost'), amountSaid(context, limits['money'], limits['currency'])),
                ...?asked?.$1,
              ]
              case final known when known.isNotEmpty)
            Pairs(known),
          if (rowsOf(about['sources']) case final sources when sources.isNotEmpty)
            NamedBeads(t('sources'), [for (final one in sources) nameIn(strings, one) ?? '']),
          if (units.isNotEmpty)
            _Titled(
              together(strings, [t('limits'), costSay(strings, 'windows.run')]),
              children: [Pairs(units)],
            ),
        ],
        if (asked case (_, final cost)?)
          Text(cost, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        if (missing.isNotEmpty)
          _Titled(
            t('missing'),
            children: [for (final one in missing) Text(one, style: context.type.bodyMedium)],
          ),
        if (rowsOf(about['parts']) case final parts when parts.isNotEmpty)
          _Titled(
            t(kind == 'plan' ? 'givenTo' : 'cameFrom'),
            children: [for (final one in parts) _Part(one)],
          ),
        for (final (link, says) in [
          if (ofAProject) ('${about['to']}', 'toProject'),
          if (order != null) ('/workforce/work/$order', 'toWork'),
        ])
          if (tap(link) case final open?) LinkLine(t(says), open),
      ],
    );
  }
}

class _Titled extends StatelessWidget {
  const _Titled(this.title, {required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Text(title, style: context.type.titleSmall),
      ...children,
    ],
  );
}

/// Whether the version held in its test, when that was, and what it was tried in.
class _Test extends StatelessWidget {
  const _Test(this.test);

  final Json? test;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => govSay(strings, 'evidence.$key');
    final test = this.test;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        FigureRow(
          start: Text(t('test'), style: context.type.titleSmall),
          end: test == null
              ? SaidMark(t('untested'), Signal.warning, Signs.help)
              : test['passed'] == true
              ? SaidMark(t('passed'), Signal.positive, Signs.check)
              : SaidMark(t('failed'), Signal.danger, Signs.close),
        ),
        if (mapOrNull(test?['why']) case final why?)
          Text(inLanguage(strings, why['en'], why['ar']) ?? '', style: context.type.bodyMedium),
        if (test?['at'] case final at?)
          Text('${t('testedAt')}: ${dayOf(context, at)}', style: quiet),
        if (rowsOf(test?['covers']) case final covers when covers.isNotEmpty)
          NamedBeads(t('covers'), [for (final one in covers) nameIn(strings, one) ?? '']),
      ],
    );
  }
}

/// A part of a project, and who it is given to or came from.
class _Part extends StatelessWidget {
  const _Part(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(mapOrNull(one['employee']));

    return MergeSemantics(
      child: Row(
        spacing: Space.three,
        children: [
          if (who != null)
            WhoFace(who, size: 36, isMarked: false)
          else
            Container(
              width: 36,
              height: 36,
              decoration: bead(context, null, corner: Corner.small, edge: context.shades.text3),
            ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                NameText(
                  isolated(inLanguage(strings, one['title'], one['title_ar']) ?? ''),
                  style: context.type.bodyMedium,
                ),
                Text(
                  who == null ? govSay(strings, 'evidence.nobody') : isolated(who.name(strings)),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

const _spans = ['month', 'day', 'run'];

List<String> _amounts(BuildContext context, Object? budget) => [
  for (final span in _spans)
    if (mapOf(budget)[span] case final amount?)
      '${amountSaid(context, amount, mapOf(budget)['currency'])} '
          '${Strings.of(context)('workforce.cost.windows.$span')}',
];

String _paid(BuildContext context, Object? budget) => switch (_amounts(context, budget)) {
  [] => govSay(Strings.of(context), 'changes.noBudget'),
  final many => formatsOf(context).list(many),
};

/// What a version may cost.
class VersionCost extends StatelessWidget {
  const VersionCost(this.version, {super.key});

  final Json version;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Pairs([
      (
        govSay(strings, 'approval.cost'),
        _amounts(context, version['budget']).isEmpty
            ? govSay(strings, 'changes.costsNothing')
            : '${govSay(strings, 'changes.atMost')} ${_paid(context, version['budget'])}',
      ),
    ]);
  }
}

/// What a version changes against the one in force: from and to beside each other, or added and taken away.
class VersionChanges extends StatelessWidget {
  const VersionChanges(this.version, {super.key});

  final Json version;

  @override
  Widget build(BuildContext context) => Tile(
    title: govSay(Strings.of(context), 'changes.title', {'n': isolated('${version['before']}')}),
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => govSay(strings, 'changes.$key');
        final changes = rowsOf(version['changes']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (changes.isEmpty) Text(t('nothing'), style: context.type.bodyMedium),
            for (final one in changes)
              _Titled(
                t('what.${one['what']}'),
                children: [
                  if (one['what'] == 'level')
                    _FromTo(_level(context, one['from']), _level(context, one['to']))
                  else if (one['what'] == 'budget')
                    _FromTo(
                      Text(_paid(context, one['from']), style: context.type.bodyMedium),
                      Text(_paid(context, one['to']), style: context.type.titleSmall),
                    )
                  else ...[
                    if (rowsOf(one['added']) case final many when many.isNotEmpty)
                      NamedBeads(t('added'), [
                        for (final one in many) nameIn(strings, one) ?? '',
                      ], hue: context.hues.teal),
                    if (rowsOf(one['taken_away']) case final many when many.isNotEmpty)
                      NamedBeads(t('takenAway'), [
                        for (final one in many) nameIn(strings, one) ?? '',
                      ], hue: context.hues.coral),
                  ],
                ],
              ),
            // What it may cost from now on stands above where that is what changes.
            if (!changes.any((one) => one['what'] == 'budget')) VersionCost(version),
          ],
        );
      },
    ),
  );

  Widget _level(BuildContext context, Object? level) => level is int
      ? LevelStairs(level, isSmall: true)
      : Text(govSay(Strings.of(context), 'changes.none'), style: context.type.titleSmall);
}

/// What holds until now and what would hold from now on. Time runs from left to right in both languages.
class _FromTo extends StatelessWidget {
  const _FromTo(this.from, this.to);

  final Widget from;
  final Widget to;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final way = Directionality.of(context);
    Widget side(String key, Widget child) => Expanded(
      child: Directionality(
        textDirection: way,
        child: MergeSemantics(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              Text(
                govSay(strings, 'changes.$key'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
              child,
            ],
          ),
        ),
      ),
    );

    return Directionality(
      textDirection: TextDirection.ltr,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.four,
        children: [side('before', from), side('after', to)],
      ),
    );
  }
}
