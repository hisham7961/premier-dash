/// An opportunity as it is seen first: what it is and how far it has come, its priority as the parts it is made of, and
/// the sides somebody judged.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/charts.dart' show Petal, Rose, hueOfPart;
import '../parts/coded.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/said.dart';
import 'chance_desk.dart';
import 'chance_way.dart' show StageRun;
import 'paper_lead.dart' show FootBeside, byItsNumber, hueOfBasis, inOneLine, lightsOf, quietly;

/// What it is on black, over the run of its twelve stages.
class ChanceHead extends StatelessWidget {
  const ChanceHead(this.one, {super.key, required this.desk, this.join, this.grip});

  final Json one;
  final ChanceDesk desk;

  /// Says which of two that are the same goes on. Null where there is none, or for whoever may not.
  final PageAct? join;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('standing.$key', args);
    final stage = wordOf(one['stage']);
    final isStopped = ended.contains(stage);
    // One that ended stands where it was left.
    final at = journey.indexOf(
      isStopped
          ? rowsOf(one['moves'])
                    .where(
                      (move) =>
                          wordOf(move['to']) == stage &&
                          const ['made', 'refused'].contains(wordOf(move['state'])),
                    )
                    .map((move) => wordOf(move['from']))
                    .firstOrNull ??
                journey.first
          : stage,
    );
    final names = {
      for (final stage in rowsOf(one['stages'])) '${stage['value']}': desk.label(stage),
    };
    final score = mapOf(one['score']);
    final stopped = sentencesOf(desk.strings, one['blockers']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
          Widget onward(String address) => switch (desk.tap(context, address)) {
            null => const SizedBox.shrink(),
            final open => Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('toTheOther'), onPressed: open),
            ),
          };

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(
                    inOneLine(desk, {
                      ?desk.label(one['type']),
                      ?desk.label(one['scope']),
                      // A name keeps its capital.
                      if (desk.country(one['country']) case final country?) isolated(country),
                    }),
                    style: quiet,
                  ),
                  // What the center found is called by a whole sentence: in smaller letters its way stays in sight.
                  LargeSentence(
                    isolated(desk.title(one)),
                    style: desk.title(one).length > 60
                        ? context.type.headlineSmall
                        : context.type.headlineMedium,
                  ),
                ],
              ),
              if (at >= 0) StageRun(steps: journey, at: at, isStopped: isStopped),
              if (one['reopened'] == true) ProseText(t('reopened'), style: quiet),
              if (one['joined_to'] case final other?) ...[
                ProseText(t('joinedTo')),
                onward('/strategy/pipeline/$other'),
              ],
              for (final twin in rowsOf(one['twins'])) ...[
                NewsMark(isolated(desk.title(twin)), news: News.watch),
                ProseText(t('twin', {'stage': desk.label(twin['stage']) ?? ''}), style: quiet),
                onward('${twin['link']}'),
              ],
              if (join case final act?) ActBar(firm: false, first: act),
              if (stopped.isNotEmpty) ...[
                Text(desk.strings('strategy.parts.score.blockers'), style: context.type.titleSmall),
                for (final line in stopped) NewsMark(line, news: News.critical),
              ],
              // It stands in the foot, beside what grips into it.
              FootBeside(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    if (at >= 0)
                      Text(
                        isStopped
                            ? inOneLine(desk, [
                                desk.label(one['stage']),
                                desk.strings('strategy.parts.stage.stopped', {
                                  'stage': names[journey[at]] ?? journey[at],
                                }),
                              ])
                            : byItsNumber(
                                desk.strings('strategy.parts.stage.at', {
                                  'stage': names[journey[at]] ?? journey[at],
                                  'n': desk.count(at + 1),
                                  'of': desk.count(journey.length),
                                }),
                              ),
                        style: context.type.titleSmall,
                      ),
                    ProseText(
                      score['value'] == null
                          ? inOneLine(desk, [
                              desk.t('priority.none'),
                              if (score['coverage'] != null)
                                desk.t('pipeline.known', {
                                  'share': shareText(score['coverage']) ?? desk.notKnown,
                                }),
                            ])
                          : desk.priority(score),
                      style: quiet,
                    ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

double? _number(Object? raw) => raw == null ? null : double.tryParse('$raw');

/// Its place in the order as a rose of what it is made of: a part nobody knows is hatched to its whole length. The finger
/// holds a part and it is read under it.
class ChancePriority extends StatefulWidget {
  const ChancePriority(this.one, {super.key, required this.desk});

  final Json one;
  final ChanceDesk desk;

  @override
  State<ChancePriority> createState() => _ChancePriorityState();
}

class _ChancePriorityState extends State<ChancePriority> {
  int? _held;

  ChanceDesk get _desk => widget.desk;

  String _name(Object? key) =>
      sentenceOf(_desk.strings, mapOf(widget.one['score_parts'])['$key']) ?? '$key';

  String _points(Object? value) =>
      pointsText(_desk.strings, value) ?? _desk.strings('strategy.parts.score.notKnown');

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) =>
        _desk.strings('strategy.parts.$key', args);
    final score = mapOf(widget.one['score']);
    final parts = rowsOf(score['parts']);
    final value = pointsText(_desk.strings, score['value']);
    final whyNone = sentenceOf(_desk.strings, score['why_none']);
    // Before a finger is on it the heaviest part that nobody knows is read: what would tell the most.
    int? open;
    for (final (at, part) in parts.indexed) {
      if (part['value'] == null &&
          (open == null ||
              (_number(part['weight']) ?? 0) > (_number(parts[open]['weight']) ?? 0))) {
        open = at;
      }
    }
    final read = _held ?? open;

    return Tile(
      title: _desk.t('priority.now'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // A score that cannot be worked out is no nought. The reason stands in its place.
            if (value == null)
              ProseText(whyNone ?? t('score.none'), style: context.type.titleSmall)
            else
              ProseText(_desk.priority(score), style: context.type.titleSmall),
            if (parts.isNotEmpty)
              Rose(
                [
                  for (final part in parts)
                    Petal(
                      name: _name(part['key']),
                      weight: _number(part['weight']) ?? 0,
                      value: _number(part['value']),
                    ),
                ],
                says: inOneLine(_desk, [
                  if (value != null) t('score.of', {'value': value}),
                  for (final part in parts) '${_name(part['key'])} ${_points(part['value'])}',
                ]),
                middle: value == null
                    ? null
                    : Text(
                        value,
                        textDirection: TextDirection.ltr,
                        style: FigureSize.lead.style(context),
                      ),
                chosen: _held,
                onChoose: (place) => setState(() => _held = place),
              ),
            if (read != null) Semantics(liveRegion: true, child: _part(context, parts[read], read)),
            if (sentencesOf(_desk.strings, score['blockers']) case final all when all.isNotEmpty)
              SaidLines(score['blockers'], title: t('score.blockers'), isInTheWay: true),
            if (mapOrNull(widget.one['confidence']) case final sure?) ConfidenceNote(sure),
            quietly(context, [_before(), sentenceOf(_desk.strings, widget.one['score_about'])]),
            if (parts.isNotEmpty)
              FoldRow(
                name: t('score.parts'),
                figureText: isolated(_desk.count(parts.length)),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    quietly(context, [t('score.note')]),
                    for (final (place, part) in parts.indexed) _part(context, part, place),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _part(BuildContext context, Json part, int place) => EntryRow(
    name: _name(part['key']),
    lead: PointLight(part['value'] == null ? null : hueOfPart(place, context.hues)),
    about: inOneLine(_desk, [
      if (part['weight'] != null)
        _desk.strings('strategy.parts.score.weight', {
          'weight': pointsText(_desk.strings, part['weight']),
        }),
      if (pointsText(_desk.strings, part['contribution']) case final gives?)
        _desk.strings('strategy.parts.score.gives', {'points': gives}),
    ]),
    figureText: _points(part['value']),
    beneath: switch (sentenceOf(_desk.strings, part['missing'])) {
      null => null,
      final why => quietly(context, [why]),
    },
  );

  /// What it was before, or why the two cannot be compared.
  String? _before() {
    final trend = mapOf(widget.one['trend']);
    final points = rowsOf(trend['points']);
    if (points.length < 2) return null;
    final last = points[points.length - 2];
    final whyNot = sentenceOf(_desk.strings, trend['why_not_compared']);

    return whyNot == null && last['value'] != null
        ? _desk.t('says.before', {
            'value': named(pointsText(_desk.strings, last['value'])),
            'day': _desk.day(last['on']),
          })
        : whyNot;
  }
}

/// Why it is ours, and every side of it as somebody judged it. A side nobody spoke of is no nought.
class ChanceSides extends StatelessWidget {
  const ChanceSides(this.one, {super.key, required this.desk, this.isOpen = false, this.note});

  final Json one;
  final ChanceDesk desk;
  final bool isOpen;

  /// Where a side is judged. Null for whoever may not.
  final String? note;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('says.$key', args);

  /// What is only supposed is never drawn like what is known.
  HueStep? _hue(Json its, Spectrum hues) => switch ('${its['state']}') {
    'known' => its['basis'] == null ? hues.teal : hueOfBasis(wordOf(its['basis']), hues),
    'unknown' => hues.coral,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final sides = rowsOf(one['says']);
    final offers = desk.names(rowsOf(one['offers']));
    final why = sentencesOf(desk.strings, one['why_us']);

    return RowPanel(
      title: desk.t('one.tabs.picture'),
      children: [
        EntryRow(
          name: _t('why'),
          about: why.isEmpty ? _t('noWhy') : null,
          beneath: why.isEmpty && offers == null
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final line in why) ProseText(line),
                    if (offers != null) ProseText(_t('offers', {'names': offers})),
                  ],
                ),
        ),
        FoldRow(
          name: _t('title'),
          about: desk.t('phone.one.judged', {
            'n': desk.count(sides.where((its) => its['state'] == 'known').length),
            'of': desk.count(sides.length),
          }),
          beneath: lightsOf([for (final its in sides) _hue(its, context.hues)]),
          isOpen: isOpen,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              quietly(context, [_t('note'), note]),
              for (final its in sides) _side(context, its),
            ],
          ),
        ),
      ],
    );
  }

  Widget _side(BuildContext context, Json its) {
    final state = '${its['state']}';
    final isAnswered = state == 'known' || state == 'unknown';

    return EntryRow(
      name: sentenceOf(desk.strings, its['label']) ?? '',
      lead: PointLight(_hue(its, context.hues)),
      about: state == 'known' && its['basis'] != null
          ? desk.label(its['basis']) ?? desk.notKnown
          : _t('states.$state'),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (_judged(its) case final said?) ProseText(said, style: context.type.titleSmall),
          if (its['text'] case final String text) QuoteText(text),
          for (final item in rowsOf(its['items']))
            ProseText(
              desk.formats.facts([
                [
                  named(item['what']),
                  if (item['level'] != null) '(${_t('risk.${item['level']}')})',
                ].join(' '),
                if ((item['answer'] ?? item['because']) case final more?) named(more),
              ]),
            ),
          quietly(context, [
            // That nobody said anything yet is in its line already.
            if (!isAnswered && state != 'nobody_said') sentenceOf(desk.strings, its['why']),
            if (listOf(its['evidence_ids']).isNotEmpty) _t('rests'),
            if (isAnswered && its['on'] != null)
              its['by'] == null
                  ? desk.day(its['on'])
                  : _t('by', {'name': named(its['by']), 'day': desk.day(its['on'])}),
          ]),
        ],
      ),
    );
  }

  /// What somebody judged, in one line, or null where it is told in words or in a list.
  String? _judged(Json its) {
    if (its['level'] != null) return desk.label(its['level']);
    if (its['low'] != null) {
      final (low, high) = (
        desk.amount(its['low'], its['currency']),
        desk.amount(its['high'], its['currency']),
      );
      final sum = high != null && high != low
          ? _t('between', {'low': low, 'high': high})
          : _t('about', {'low': low});

      return its['over_months'] == null
          ? sum
          : _t('over', {'sum': sum, 'n': desk.count(its['over_months'])});
    }
    final (from, until) = (its['from'], its['until']);
    if (from == null && until == null) return null;

    return from != null && until != null
        ? daysNamed(desk.strings, {'start': from, 'end': until})
        : _t(from != null ? 'from' : 'until', {'day': desk.day(from ?? until)});
  }
}
