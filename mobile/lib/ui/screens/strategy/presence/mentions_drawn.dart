/// What the page of our reputation draws: the pages of others as balls on the month they were found, the first that waits
/// for a look, and the rows by what there is to ask of them. Nobody is accused here and nobody is written to.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../parts/charts.dart' show Bead, Beads;
import '../parts/lights.dart';
import '../parts/said.dart';
import 'presence_words.dart';

int _count(Object? n) => (shareOf(n) ?? 0).toInt();

/// Whether nobody has looked into it yet and there is something to ask.
bool waitsForALook(Json one) => mapOf(one['state'])['value'] == 'open' && one['issue'] != null;

/// What it is called, or where it stands where its title is not known.
String _called(Json one) => isolated('${one['title'] ?? one['host']}');

/// The pages that name us as balls on the month they were found: amber where there is something to ask, sky where a page only
/// names us, an empty place on the floor where none was found. Where a month holds more than can be counted at a glance its
/// balls melt into one post. The finger reads a month. Time runs from the left.
class FoundMonths extends StatefulWidget {
  const FoundMonths(this.months, {super.key, this.grip});

  /// `[{month, pages, to_ask}]`, the oldest first.
  final List<Json> months;

  /// Where the month that is read stands at the foot of the piece, beside what grips into it.
  final Cuts? grip;

  @override
  State<FoundMonths> createState() => _FoundMonthsState();
}

class _FoundMonthsState extends State<FoundMonths> {
  static const double _high = 132;
  static const double _gap = 3;

  /// The floor a month stands on.
  static const double _floor = 2;

  /// More than this are no longer counted one by one.
  static const int _most = 8;

  int? _chosen;

  @override
  void didUpdateWidget(FoundMonths before) {
    super.didUpdateWidget(before);
    if (before.months != widget.months) _chosen = null;
  }

  @override
  Widget build(BuildContext context) {
    final months = widget.months;
    if (months.isEmpty) return const SizedBox.shrink();
    final last = months.lastIndexWhere((one) => _count(one['pages']) > 0);
    final chosen = _chosen ?? (last < 0 ? months.length - 1 : last);
    final most = months.map((one) => _count(one['pages'])).fold(1, math.max);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Semantics(
          label: presenceSays(context, 'mentions.months'),
          value: [for (final one in months) _heard(context, one)].join('. '),
          child: LayoutBuilder(
            builder: (context, room) {
              void choose(double x) {
                final at = (x / room.maxWidth * months.length).floor().clamp(0, months.length - 1);
                if (at != chosen) setState(() => _chosen = at);
              }

              final ball = math.min(
                math.min(room.maxWidth / months.length - Space.two, 52.0),
                _high / most - _gap,
              );

              return GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTapDown: (touch) => choose(touch.localPosition.dx),
                onHorizontalDragUpdate: (touch) => choose(touch.localPosition.dx),
                child: ExcludeSemantics(
                  child: Row(
                    textDirection: TextDirection.ltr,
                    crossAxisAlignment: CrossAxisAlignment.end,
                    spacing: Space.one,
                    children: [
                      for (final (at, one) in months.indexed)
                        Expanded(
                          child: _month(
                            context,
                            one,
                            high: most > _most ? _high : most * (ball + _gap),
                            ball: ball,
                            most: most,
                            isChosen: at == chosen,
                          ),
                        ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        AboveGrip(widget.grip, child: ExcludeSemantics(child: _readout(context, months[chosen]))),
      ],
    );
  }

  String _name(BuildContext context, Json one) =>
      formatsOf(context).bucket('${one['month']}-01', 'month');

  String _heard(BuildContext context, Json one) => beside(Strings.of(context), [
    _name(context, one),
    presenceCounts(context, 'mentions.pagesOf', one['pages']),
    if (_count(one['to_ask']) > 0)
      '${presenceSays(context, 'mentions.toAsk')}: ${countOf(context, one['to_ask'])}',
  ]);

  Widget _month(
    BuildContext context,
    Json one, {
    required double high,
    required double ball,
    required int most,
    required bool isChosen,
  }) {
    final hues = context.hues;
    final (pages, asked) = (_count(one['pages']), _count(one['to_ask']));
    final foot = context.type.bodySmall;

    return Column(
      spacing: Space.one,
      children: [
        Container(
          height: high + Space.one + _floor,
          alignment: Alignment.bottomCenter,
          padding: const EdgeInsets.only(bottom: Space.one),
          decoration: BoxDecoration(
            border: Border(
              bottom: BorderSide(
                color: isChosen ? context.shades.text : context.shades.line,
                width: _floor,
              ),
            ),
          ),
          child: pages == 0
              ? null
              : most > _most
              ? _post(hues, pages, asked, high / most)
              : Column(
                  mainAxisAlignment: MainAxisAlignment.end,
                  spacing: _gap,
                  children: [
                    for (var n = pages; n > 0; n--) _ball(n <= asked ? hues.amber : hues.sky, ball),
                  ],
                ),
        ),
        // The name of the month alone, as wide as its column: under the finger it stands whole and in the size of the reader.
        Text(
          formatsOf(context).bucketShort('${one['month']}-01', 'month').split(' ').first,
          maxLines: 1,
          softWrap: false,
          overflow: TextOverflow.visible,
          textScaler: MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1),
          style: isChosen ? foot?.copyWith(color: context.shades.text) : foot,
        ),
      ],
    );
  }

  Widget _ball(HueStep hue, double size) => DecoratedBox(
    decoration: BoxDecoration(gradient: hue.run(), shape: BoxShape.circle),
    child: SizedBox.square(dimension: size),
  );

  Widget _post(Spectrum hues, int pages, int asked, double step) => ClipRRect(
    borderRadius: BorderRadius.circular(Corner.mark),
    child: SizedBox(
      width: Space.six,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final (n, hue) in [(pages - asked, hues.sky), (asked, hues.amber)])
            if (n > 0)
              DecoratedBox(
                decoration: BoxDecoration(gradient: hue.run()),
                child: SizedBox(height: n * step, width: double.infinity),
              ),
        ],
      ),
    ),
  );

  /// The month under the finger, and with its figures the key to the two hues.
  Widget _readout(BuildContext context, Json one) {
    final hues = context.hues;
    final small = context.type.bodySmall;

    return Wrap(
      spacing: Space.four,
      runSpacing: Space.one,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        Text(_name(context, one), style: context.type.titleSmall),
        for (final (hue, word, n) in [
          (hues.sky, 'found', one['pages']),
          (hues.amber, 'toAsk', one['to_ask']),
        ])
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.two,
            children: [
              Beads([(hue, Bead.done)], size: Space.two + 2),
              Flexible(
                child: Text(
                  '${presenceSays(context, 'mentions.$word')}: ${isolated(countOf(context, n))}',
                  style: small,
                ),
              ),
            ],
          ),
      ],
    );
  }
}

/// What leads: whether something waits, said in words where nothing does, over the months. Its foot holds the press of who
/// may name a page, and for anybody else the month that is read.
class SpokenOfUs extends StatelessWidget {
  const SpokenOfUs(
    this.meta, {
    super.key,
    required this.nothingWaits,
    required this.nothingRecurs,
    this.act,
    this.grip,
  });

  final Json meta;

  /// Known to be so: the list is whole and holds none. Of a narrowed list it is not known.
  final bool nothingWaits;
  final bool nothingRecurs;

  final Widget? act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final months = rowsOf(meta['months']);
    final asked = months.fold(0, (all, one) => all + _count(one['to_ask']));

    return Tile(
      rank: Rank.lead,
      title: presenceSays(context, 'mentions.months'),
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          if (nothingWaits)
            LargeSentence(
              presenceSays(context, 'mentions.noneWaits'),
              style: context.type.titleLarge,
            )
          else
            Wrap(
              spacing: Space.three,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(countOf(context, asked), style: FigureSize.lead.style(context)),
                Text(presenceSays(context, 'mentions.toAsk'), style: context.type.titleSmall),
              ],
            ),
          if (nothingRecurs)
            Text(presenceSays(context, 'mentions.noneRecurs'), style: context.type.bodySmall),
          FoundMonths(months, grip: act == null ? grip : null),
          if (act != null)
            AboveGrip(
              grip,
              child: Align(alignment: AlignmentDirectional.centerStart, child: act),
            ),
        ]),
      ),
    );
  }
}

/// What a page is, line by line, each in its parts: what it says of us and how strong the signs are, where it stands and
/// when it was seen, and what of ours it speaks of.
List<List<String?>> _linesOf(BuildContext context, Json one, Object? called) {
  final strings = Strings.of(context);
  final names = namesOf(context, calledOf(strings, one['names'], called));

  return [
    [
      codedOf(strings, one['nature']),
      if (one['issue'] != null) ...[
        codedOf(strings, one['issue']),
        codedOf(strings, one['strength']),
      ],
    ],
    [
      codedOf(strings, one['kind']),
      if (one['title'] != null) isolated('${one['host']}'),
      ratingOf(context, one['rating']),
      presenceSays(context, 'seenOnce', {
        'day': formatsOf(context).dayInList(one['last_seen_on'] as String?),
      }),
    ],
    [
      if (names != null) presenceSays(context, 'called', {'names': names}),
    ],
  ];
}

/// The parts as one line, the first with its capital.
String _joined(Strings strings, Iterable<String?> parts) => beside(strings, [
  for (final (at, part) in parts.nonNulls.indexed) at == 0 ? part : amidLine(part),
]);

/// What is asked for the thing on that page, or null where no price was seen.
String? _askedOn(Strings strings, Json one) => switch (mapOrNull(one['price'])) {
  final price? => figureOf(strings, price['amount'], price['currency']),
  null => null,
};

/// The first page nobody has looked into with something to ask, on the signal where this reader may answer it. All that
/// is known of it stands here, for it is not in the list again. It leads to the page of the thing and decides nothing.
class LookFirst extends StatelessWidget {
  const LookFirst(this.one, {super.key, required this.reader, required this.called, this.grip});

  final Json one;
  final PresenceReader reader;

  /// The names of what the pages speak of, by the keys the rows carry.
  final Object? called;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final open = reader.tap(context, '/strategy/reputation?mention=${one['id']}');
    final asked = _askedOn(strings, one);

    return Tile(
      rank: reader.mayJudge ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(presenceSays(context, 'mentions.open'), style: context.type.titleSmall),
          ),
          LargeSentence(codedOf(strings, one['issue']) ?? '', style: context.type.titleLarge),
          NameText(_called(one), style: context.type.titleSmall),
          PartsBelow(spacing: Space.one, [
            for (final line in [
              // How sure it is comes before what it is called, right under the question.
              _joined(strings, [
                codedOf(strings, one['strength']),
                codedOf(strings, one['nature']),
              ]),
              for (final parts in _linesOf(context, one, called).skip(1)) _joined(strings, parts),
              if (asked != null) presenceSays(context, 'mentions.price', {'price': asked}),
            ])
              if (line.isNotEmpty) Text(line, style: context.type.bodySmall),
          ]),
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                presenceSays(context, 'phone.openMention'),
                // The signal is for a step this reader can take.
                kind: reader.mayJudge ? ActKind.main : ActKind.usual,
                after: Signs.onward,
                onPressed: open,
              ),
            ),
        ]),
      ),
    );
  }
}

/// What is complained of on more than one site, a ball for each page that says it.
class RecurringConcerns extends StatelessWidget {
  const RecurringConcerns(this.all, {super.key});

  final List<Json> all;

  @override
  Widget build(BuildContext context) => RowPanel(
    title: presenceSays(context, 'mentions.recurring'),
    children: [
      for (final one in all)
        EntryRow(
          name: presenceSays(context, 'mentions.concernOn', {
            'label': codedOf(Strings.of(context), one),
            'pages': presenceCounts(context, 'mentions.pagesOf', one['pages']),
            'sites': presenceCounts(context, 'mentions.sitesOf', one['sites']),
          }),
          beneath: Beads(size: Space.three, [
            for (var n = 0; n < math.min(_count(one['pages']), 18); n++)
              (context.hues.amber, Bead.done),
          ]),
        ),
    ],
  );
}

/// The rows by how they stand: what there is to ask first, then what only names us, then what somebody has answered. What
/// all rows of a piece agree on stands once at its head.
class MentionsByStanding extends StatelessWidget {
  const MentionsByStanding(
    this.rows, {
    super.key,
    required this.reader,
    required this.called,
    this.led,
  });

  final List<Json> rows;
  final PresenceReader reader;

  /// The names of what the pages speak of, by the keys the rows carry.
  final Object? called;

  /// The page that stands over them already, and not among them.
  final Json? led;

  static String _standing(Json one) => switch (mapOf(one['state'])['value']) {
    'open' => one['issue'] == null ? 'noIssue' : 'anyIssue',
    final state => '$state',
  };

  @override
  Widget build(BuildContext context) => PartsBelow(spacing: Space.two, [
    for (final standing in {
      for (final known in const ['anyIssue', 'noIssue', 'looked_at', 'set_aside']) known,
      ...rows.map(_standing),
    })
      if ([
            for (final one in rows)
              if (_standing(one) == standing && one != led) one,
          ]
          case final some when some.isNotEmpty)
        _piece(context, standing, some),
  ]);

  Widget _piece(BuildContext context, String standing, List<Json> some) {
    final shared = some.length < 2
        ? const <String>{}
        : some
              .map((one) => _linesOf(context, one, called).expand((line) => line).nonNulls.toSet())
              .reduce((one, other) => one.intersection(other));

    return RowPanel(
      title: switch (standing) {
        'anyIssue' when led != null => presenceSays(context, 'phone.moreToAsk'),
        'anyIssue' || 'noIssue' => presenceSays(context, 'mentions.$standing'),
        _ => codedOf(Strings.of(context), some.first['state']),
      },
      about: shared.isEmpty ? null : _joined(Strings.of(context), shared),
      beside: standing == 'anyIssue' || standing == 'noIssue'
          ? Beads([
              (standing == 'anyIssue' ? context.hues.amber : context.hues.sky, Bead.done),
            ], size: Space.three)
          : null,
      children: [for (final one in some) _row(context, one, shared)],
    );
  }

  Widget _row(BuildContext context, Json one, Set<String> shared) {
    final strings = Strings.of(context);
    final asks = _askedOn(strings, one);
    final open = reader.tap(context, '/strategy/reputation?mention=${one['id']}');

    return EntryRow(
      name: _called(one),
      about: [
        for (final line in _linesOf(context, one, called))
          if (_joined(strings, line.where((part) => !shared.contains(part))) case final said
              when said.isNotEmpty)
            said,
      ].join('\n'),
      figureText: asks,
      under: asks == null ? null : presenceSays(context, 'mentions.asked'),
      goesOn: open != null,
      onTap: open,
    );
  }
}
