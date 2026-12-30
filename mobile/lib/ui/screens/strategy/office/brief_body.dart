/// One brief as this reader may read it: what leads it, the brief nobody has taken on, its points part by part, and
/// what stands behind it. Told, nothing changed, not known and not open to them are four answers, and none of them is
/// drawn as another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart' show Acts, RefusalNote, formatsOf;
import '../../legal/compliance_pieces.dart' show settledOn;
import '../guard/guard_words.dart' as guard show say;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'brief_head.dart';
import 'brief_points.dart';
import 'brief_work.dart';
import 'office_parts.dart';

/// A brief on a page of its own.
class BriefWhole extends StatefulWidget {
  const BriefWhole(this.brief, {super.key, required this.desk});

  final Json brief;
  final OfficeDesk desk;

  @override
  State<BriefWhole> createState() => _BriefWholeState();
}

class _BriefWholeState extends State<BriefWhole> {
  String? _gravity;

  @override
  Widget build(BuildContext context) {
    final (brief, desk) = (widget.brief, widget.desk);
    // What is grave and with nobody waits for somebody. A brief of an ordinary day is taken on by the way.
    final asks =
        !isTaken(brief) &&
        (brief['severity'] != null || pointsIn(brief).any(isGrave) || brief['kind'] == 'event');
    Widget lead([Cuts? grip]) => BriefHead(
      brief,
      desk: desk,
      isAskedBelow: asks,
      grip: grip,
      gravity: _gravity,
      onGravity: (gravity) => setState(() => _gravity = gravity),
    );
    Widget waits([Cuts? grip]) => _TakesOn(brief, desk: desk, grip: grip);

    return Sides([
      if (brief['later_edition'] case final later?)
        StateLine(
          [Caution(title: say(context, 'brief.later'))],
          act: switch (desk.tap(
            context,
            '/strategy/briefings/$later?entity=${desk.subject.company['id']}',
          )) {
            final open? => RoundAct(
              Signs.goOn,
              says: say(context, 'brief.openLater'),
              onPressed: open,
            ),
            null => null,
          },
        ),
      if (!asks)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: waits, share: 0.57)
      else ...[
        lead(),
        waits(),
      ],
      ...BriefBody(brief, desk: desk, gravity: _gravity).pieces(context),
    ]);
  }
}

/// Nobody has taken it on: the gravest of its points, and the press that ends the asking for everybody.
class _TakesOn extends StatefulWidget {
  const _TakesOn(this.brief, {required this.desk, required this.grip});

  final Json brief;
  final OfficeDesk desk;
  final Cuts? grip;

  @override
  State<_TakesOn> createState() => _TakesOnState();
}

class _TakesOnState extends State<_TakesOn> with Acts {
  Future<void> _take() => act(() async {
    final said = await takeOnAct(context, widget.brief['id'], widget.desk).press!(context);
    if (mounted) await settledOn(context, said is String ? said : null);
  });

  @override
  Widget build(BuildContext context) {
    final points = pointsIn(widget.brief);
    // The one point of a brief leads the page itself.
    final first = points.length < 2 ? null : byGravity(points).firstOrNull;
    final open = first == null ? null : widget.desk.tap(context, first['link'] as String?);

    return Tile(
      rank: Rank.signal,
      grip: widget.grip,
      padding: Tile.room.copyWith(top: widget.grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              widget.grip,
              child: Text(say(context, 'acts.notTaken'), style: context.type.labelLarge),
            ),
            const SizedBox(height: Space.three),
            LargeSentence(
              first == null
                  ? say(context, 'briefing.graveNote')
                  : sentence(context, first['said']) ?? '',
              style: first == null ? context.type.bodyMedium : context.type.headlineSmall,
            ),
            const SizedBox(height: Space.four),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                Act(
                  say(context, 'acts.acknowledge'),
                  kind: ActKind.main,
                  isUnderWay: busy,
                  onPressed: _take,
                ),
                if (open != null)
                  Act(Strings.of(context)('kit.open'), kind: ActKind.plain, onPressed: open),
              ],
            ),
            RefusalNote(refusals),
          ],
        ),
      ),
    );
  }
}

class BriefBody extends StatelessWidget {
  const BriefBody(this.brief, {super.key, required this.desk, this.gravity});

  final Json brief;
  final OfficeDesk desk;

  /// Only the points as grave as this.
  final String? gravity;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: pieces(context),
  );

  /// Points can be left out because there are too many. What says so is told, too.
  static bool _isTold(Json one) =>
      one['state'] == 'told' && (rowsOf(one['facts']).isNotEmpty || howMany(one['more']) > 0);

  /// A part none of whose points is open to them told something, and not that nothing happened.
  static bool _isClosed(Json one) =>
      one['state'] == 'withheld' ||
      one['state'] == 'told' && !_isTold(one) && one['some_are_withheld'] == true;

  /// Each a piece of the page: what is told, the figures where something graver leads, and what stands behind it.
  List<Widget> pieces(BuildContext context) {
    final sections = rowsOf(brief['sections']);
    final lead = leadOf(brief);
    // What the piece that leads tells whole is not told once more.
    bool isAbove(Json fact) => switch (lead) {
      BriefLead.one => true,
      BriefLead.figures => mapOrNull(mapOrNull(fact['figure'])?['metric']) != null,
      _ => false,
    };
    final hasFigures = lead == BriefLead.weighed && figuresOf(context, brief).isNotEmpty;
    bool isBeside(Json fact) =>
        isAbove(fact) || hasFigures && mapOrNull(mapOrNull(fact['figure'])?['metric']) != null;
    final told = [
      for (final one in sections.where(_isTold))
        (
          one,
          [
            for (final fact in rowsOf(one['facts']))
              if (!isBeside(fact)) fact,
          ],
        ),
    ].where((one) => one.$2.isNotEmpty || _notes(context, one.$1).isNotEmpty).toList();
    final drawn = switch (figuresOf(context, brief).firstOrNull) {
      final first? => lineOfFigure(brief, first.id)?.$1['id'],
      null => null,
    };
    final lines = [
      for (final line in rowsOf(brief['lines']))
        if (line['id'] != drawn) line,
    ];

    return [
      if (gravity case final chosen?)
        _weighed(context, chosen)
      else if (told.length == 1)
        RowPanel(
          title: sentence(context, told.single.$1['title']) ?? '',
          children: _points(context, told.single),
        )
      else if (told.isNotEmpty)
        RowPanel(
          title: Strings.of(context)('strategy.phone.brief.parts'),
          children: [for (final one in told) _part(context, one)],
        ),
      if (hasFigures) Aside(Tile(child: BriefFigures(brief, desk: desk))),
      if (lines.isNotEmpty)
        Aside(
          Tile(
            title: say(context, 'brief.lines'),
            about: say(context, 'brief.linesNote'),
            child: LinesOverTime(lines),
          ),
        ),
      Aside(_behind(context, sections)),
    ];
  }

  List<Widget> _points(BuildContext context, (Json, List<Json>) one) => [
    ShortList([for (final fact in one.$2) BriefPoint(fact, brief: brief, desk: desk)]),
    ..._notes(context, one.$1),
  ];

  List<Widget> _notes(BuildContext context, Json section) => [
    if (howMany(section['more']) case final more when more > 0)
      ProseText(sayMany(context, 'brief.morePoints', more), style: context.type.bodySmall),
    if (section['some_are_withheld'] == true) const RegionNotes(isWithheld: true),
  ];

  Widget _part(BuildContext context, (Json, List<Json>) one) {
    final (section, facts) = one;
    final more = howMany(section['more']);
    final name = sentence(context, section['title']) ?? '';
    final count = countOf(context, facts.length + more);
    final closed = section['some_are_withheld'] == true
        ? Strings.of(context)('strategy.parts.region.withheld')
        : null;

    // Where none of its points is here, there is nothing to open: why stands under its name.
    return facts.isEmpty
        ? EntryRow(
            name: name,
            about: [if (more > 0) sayMany(context, 'brief.morePoints', more), ?closed].join(' '),
            figureText: count,
          )
        : FoldRow(
            name: name,
            about: closed,
            figureText: count,
            beneath: PointLights(facts),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ShortList([for (final fact in facts) BriefPoint(fact, brief: brief, desk: desk)]),
                if (more > 0)
                  ProseText(
                    sayMany(context, 'brief.morePoints', more),
                    style: context.type.bodySmall,
                  ),
              ],
            ),
          );
  }

  Widget _weighed(BuildContext context, String chosen) => RowPanel(
    title: gravitySaid(Strings.of(context), chosen),
    children: [
      ShortList(first: 8, [
        for (final section in rowsOf(brief['sections']))
          for (final fact in rowsOf(section['facts']))
            if (gravityOf(fact) == chosen)
              BriefPoint(fact, brief: brief, desk: desk, of: sentence(context, section['title'])),
      ]),
    ],
  );

  /// What it could not say, what it looked at in vain, what is not open to this reader, and out of what it was written.
  Widget _behind(BuildContext context, List<Json> sections) {
    final formats = formatsOf(context);
    final notKnown = mapOf(brief['not_known']);
    final unknown = unknownIn(notKnown) + (notKnown['lines_failed'] == true ? 1 : 0);
    final sources = rowsOf(mapOf(brief['rests_on'])['sources']);
    String names(Iterable<Json> of) =>
        formats.list([for (final one in of) ?sentence(context, one['title'])]);
    final still = sections.where((one) => one['state'] == 'nothing_changed');
    final closed = sections.where(_isClosed);

    return RowPanel(
      title: Strings.of(context)('strategy.phone.brief.behind'),
      children: [
        if (unknown > 0)
          FoldRow(
            name: say(context, 'brief.notKnown'),
            about: say(context, 'brief.notMeans'),
            figureText: countOf(context, unknown),
            lead: const PointLight(null),
            within: (_) => NotKnownNote(notKnown, isPlain: true, isNamed: false),
          ),
        if (closed.isNotEmpty)
          EntryRow(
            name: say(context, 'brief.withheld'),
            about: names(closed),
            lead: Icon(Signs.lock, size: 16, color: context.shades.text3),
          ),
        if (still.isNotEmpty)
          EntryRow(
            name: say(context, 'brief.nothingChanged'),
            about: names(still),
            lead: PointLight(context.hues.teal),
          ),
        FoldRow(
          name: say(context, 'brief.madeFrom'),
          about: say(context, 'brief.written', {'at': at(context, brief['made_at'])}),
          lead: Icon(Signs.layers, size: 16, color: context.shades.text3),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SaidLines([
                beside(Strings.of(context), [
                  say(context, 'brief.because.${brief['because']}'),
                  say(context, 'brief.edition', {'n': countOf(context, brief['edition'])}),
                ]),
                if (leadOf(brief) != BriefLead.words) sentence(context, brief['came_to']),
                if (sources.isEmpty) say(context, 'brief.noSources'),
              ], isQuiet: true),
              for (final one in sources) _source(context, one),
            ],
          ),
        ),
        if (brief['withheld'] == true)
          ProseText(say(context, 'brief.somethingWithheld'), style: context.type.bodySmall),
      ],
    );
  }

  static Widget _source(BuildContext context, Json one) => EntryRow(
    name: _opening(sentence(context, one['name'])),
    about: beside(Strings.of(context), [
      _opening(sentence(context, one['state_said'])),
      '${guard.say(context, 'guardians.read')}: '
          '${isolated(moment(context, one['last_read']) ?? guard.say(context, 'guardians.neverRead'))}',
    ]),
    lead: PointLight(_hueOfSource(one['state'], context.hues)),
  );

  static HueStep? _hueOfSource(Object? state, Spectrum hues) => switch (state) {
    'read' => hues.teal,
    'arriving' => hues.sky,
    'stale' || 'never' => hues.amber,
    'failed' => hues.coral,
    _ => null,
  };

  /// The server's words for a source stand inside sentences too, so they begin small. Here they begin a row.
  static String _opening(String? words) =>
      words == null || words.isEmpty ? '' : '${words[0].toUpperCase()}${words.substring(1)}';
}
