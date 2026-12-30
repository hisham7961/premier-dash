/// What a version is about, what has to be settled before it can be approved, and what it rests on: what it takes for
/// granted, what is still open, and what the law says of each place.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../../kit/kit.dart';
import '../office/brief_points.dart' show PointLight;
import '../parts/said.dart';
import '../parts/standing_of.dart';
import 'plan_beside.dart' show doubtsOf;
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'frame.$key', args);

/// What the version is about: why this way and what is given up for it as they were written, then its days, places and sums.
class PlanAbout extends StatelessWidget {
  const PlanAbout(this.plan, {super.key, required this.desk});

  final Json plan;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) {
    final version = mapOf(plan['version']);
    final instead = mapOrNull(plan['instead_of']);
    final budget = version['budget'];
    final sums = sumsOf(budget);
    String? called(Object? all) =>
        listed(context, [for (final one in listOf(all)) sentence(context, one)]);

    return Tile(
      title: _t(context, 'title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            for (final (key, value, missing) in [
              // A version that is not in force yet is led by it.
              if (!const {'draft', 'waiting'}.contains(codeOf(version['state'])))
                ('because', asSaid(version['because']), null),
              ('tradeOff', asSaid(version['trade_off']), null),
              ('question', asSaid(mapOf(version['question'])['question']), null),
              ('days', lasts(context, version['starts_on'], version['ends_on']), 'noDays'),
              ('owner', personOf(version['owner']), 'nobody'),
              (
                'places',
                listed(context, [
                  for (final code in listOf(version['countries'])) placeCalled(context, code),
                ]),
                null,
              ),
              ('offers', called(version['offers']), null),
              ('segments', called(version['segments']), null),
              ('budget', listed(context, sums), budget == null ? 'budgetWithheld' : 'noBudget'),
            ])
              if (value != null || missing != null)
                (_t(context, key), value ?? _t(context, missing!)),
          ]),
          if (sums.length > 1) PageNote(_t(context, 'notAdded')),
          if (instead != null)
            EntryRow(
              name: asSaid(instead['name']) ?? '',
              about: _t(context, 'insteadOf'),
              goesOn: true,
              onTap: desk.tap(context, '/strategy/plans/${instead['id']}'),
            ),
          if (desk.mayUseModels)
            _InWords(
              key: ValueKey('${plan['id']}/${version['version']}/${version['revision']}'),
              plan: (plan['id'] as num).toInt(),
              version: version['version'],
              desk: desk,
            ),
        ],
      ),
    );
  }
}

/// What has to be settled before the version can be approved. It stands over everything else of it.
class PlanHeld extends StatelessWidget {
  const PlanHeld(this.open, {super.key, this.grip});

  final List<Json> open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Text(_t(context, 'inTheWay'), style: context.type.titleMedium)),
          SaidLines(open),
        ],
      ),
    ),
  );
}

HueStep? _hueOfStep(Object? state, Spectrum hues) => switch (state) {
  'found' => hues.teal,
  'partly' => hues.sky,
  'missing' => hues.amber,
  _ => null,
};

HueStep? _hueOfLaw(Object? state, Spectrum hues) => switch (state) {
  'clear' => hues.teal,
  'blocked' => hues.coral,
  'partly_known' => hues.amber,
  _ => null,
};

/// What the version rests on: what it takes for granted, what could go wrong, what is still open, what went into the draft,
/// and what the law says of each place. Each is a row that opens.
class PlanGrounds extends StatelessWidget {
  const PlanGrounds(this.plan, {super.key, required this.desk, this.isOpen = false});

  final Json plan;
  final PlansDesk desk;

  /// A link leads to what it takes for granted and what could go wrong.
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final version = mapOf(plan['version']);
    final rest = [
      for (final one in rowsOf(version['open']))
        if (one['is_in_the_way'] != true) one,
    ];
    final steps = rowsOf(version['steps']);
    final law = mapOf(version['law']);

    return RowPanel(
      title: Strings.of(context)('strategy.phone.plan.grounds'),
      children: [
        ...doubtsOf(context, plan, desk: desk, isOpen: isOpen),
        if (rest.isNotEmpty)
          FoldRow(
            name: _t(context, 'open'),
            lead: PointLight(context.hues.amber),
            figureText: isolated(countOf(context, rest.length)),
            within: (_) => SaidLines(rest),
          ),
        if (steps.isNotEmpty)
          FoldRow(
            name: _t(context, 'stepsTitle'),
            about: _t(context, 'stepsNote'),
            figureText: isolated(countOf(context, steps.length)),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in steps)
                  EntryRow(
                    name: sentence(context, one['name']) ?? '',
                    lead: PointLight(_hueOfStep(one['state'], context.hues)),
                    about: [
                      _t(context, 'steps.${one['state']}'),
                      ...sentencesOf(Strings.of(context), one['said']),
                    ].join('\n'),
                  ),
              ],
            ),
          ),
        if (law.isEmpty) EntryRow(name: _t(context, 'law'), about: _t(context, 'noPlaces')),
        for (final MapEntry(key: country, value: standing) in law.entries)
          FoldRow(
            name: Strings.of(context)('strategy.phone.plan.lawOf', {
              'place': placeCalled(context, country),
            }),
            lead: PointLight(_hueOfLaw(mapOf(standing)['state'], context.hues)),
            about: Strings.of(context)(
              'strategy.parts.law.states.${mapOf(standing)['state'] ?? 'not_researched'}',
            ),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                PageNote(_t(context, 'lawNote')),
                LawCard(mapOf(standing), opens: (link) => desk.tap(context, link)),
              ],
            ),
          ),
      ],
    );
  }
}

/// The plan put into words by a model. They are read here and kept nowhere.
class _InWords extends StatefulWidget {
  const _InWords({super.key, required this.plan, required this.version, required this.desk});

  final int plan;
  final Object? version;
  final PlansDesk desk;

  @override
  State<_InWords> createState() => _InWordsState();
}

class _InWordsState extends State<_InWords> {
  Json? _words;
  bool _asked = false;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      if (_words case final words?) ...[
        Directionality(
          textDirection: words['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr,
          child: ProseText('${words['text']}'),
        ),
        PageNote(
          _t(context, 'wordsBy', {
            'at': isolated(moment(context, words['writtenAt']) ?? notKnown(context)),
          }),
        ),
      ] else if (_asked)
        ProseText(_t(context, 'noWords')),
      ActBar(
        firm: false,
        first: PageAct.taking(_t(context, 'words'), (_) async {
          final words = await widget.desk.repository.words(
            widget.plan,
            widget.version,
            Strings.of(context).locale.languageCode,
          );
          if (mounted) {
            setState(() {
              _asked = true;
              _words = words?['text'] == null ? null : words;
            });
          }

          return null;
        }),
      ),
    ],
  );
}
