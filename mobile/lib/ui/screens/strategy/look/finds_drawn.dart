/// What the finds and one of them draw: all of them on the line of how well they fit, the best that waits with its
/// answer, and the places they were found at.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/look_repository.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow;
import 'look_words.dart';

/// What was said to a find: yes, nothing yet, or no, whichever of the two ways of leaving it out it was.
Verdict saidTo(Json one) => switch (codeOf(one['decision'])) {
  'confirmed' => Verdict.yes,
  'suggested' => Verdict.waits,
  _ => Verdict.no,
};

double? fitOf(Json one) => shareOf(one['relevance'])?.toDouble();

String wordOfSaid(LookWords words, Verdict said) => words('finds.answers.${said.name}');

/// All that was found, by how well it fits.
class FoundByFit extends StatefulWidget {
  const FoundByFit(this.finds, {super.key, required this.total, this.strength = '', this.grip});

  final List<Json> finds;

  /// How many there are of them in all, more than are here where the list goes on.
  final int total;

  /// The strength that is looked at. The others step back.
  final String strength;
  final Cuts? grip;

  @override
  State<FoundByFit> createState() => _FoundByFitState();
}

class _FoundByFitState extends State<FoundByFit> {
  Set<int> _held = const {};

  @override
  void didUpdateWidget(FoundByFit old) {
    super.didUpdateWidget(old);
    if (old.finds.length != widget.finds.length) _held = const {};
  }

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final finds = widget.finds;
    int those(Verdict said) => finds.where((one) => saidTo(one) == said).length;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: words('finds.field'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          FitField(
            [for (final one in finds) (fitOf(one), saidTo(one))],
            says: [
              words('finds.field'),
              for (final said in Verdict.values)
                if (those(said) case final n when n > 0)
                  '${wordOfSaid(words, said)}: ${words.count(n)}',
            ].join('. '),
            ends: (
              least: words('finds.least'),
              most: words('finds.mostly'),
              unknown: words('finds.unknown'),
            ),
            chosen: _held,
            lit: widget.strength.isEmpty
                ? null
                : {
                    for (final (index, one) in finds.indexed)
                      if (codeOf(one['strength']) == widget.strength) index,
                  },
            onChoose: (held) => setState(() => _held = held),
          ),
          if (_held.isEmpty)
            Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [
                for (final said in Verdict.values)
                  if (those(said) case final n when n > 0)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.two,
                      children: [
                        VerdictMark(said),
                        Text(
                          words('run.each', {'what': wordOfSaid(words, said), 'n': words.count(n)}),
                        ),
                      ],
                    ),
              ],
            )
          else
            _read(context, words),
          if (widget.total > finds.length)
            Text(
              words.strings('strategy.phone.look.drawn', {
                'n': words.count(finds.length),
                'total': words.count(widget.total),
              }),
              style: context.type.bodySmall,
            ),
          if (widget.grip case final grip?) AboveGrip(grip),
        ]),
      ),
    );
  }

  /// Those the finger holds, by their names and how well they fit.
  Widget _read(BuildContext context, LookWords words) {
    final held = [for (final index in _held) widget.finds[index]];
    final fit = pointsText(words.strings, held.first['relevance']);

    return PartsBelow(spacing: 0, [
      NameText(
        {for (final one in held) words.name(one)}.join(words.strings.isArabic ? '، ' : ', '),
        style: context.type.titleSmall,
      ),
      Text(
        words.line([
          fit == null ? words('finds.noFit') : '${isolated(fit)} ${words('finds.outOf')}',
          words.counted('finds.count', held.length),
        ]),
        style: context.type.bodySmall,
      ),
    ]);
  }
}

/// The one that fits best of those nobody has answered, with both answers under the thumb.
class BestThatWaits extends StatelessWidget {
  const BestThatWaits(
    this.one, {
    super.key,
    required this.others,
    required this.repository,
    required this.may,
    required this.onAnswered,
    this.onOpen,
    this.grip,
  });

  final Json one;
  final int others;
  final LookRepository repository;
  final bool may;
  final void Function(String code) onAnswered;
  final VoidCallback? onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final id = idOf(one['id']);
    final fit = pointsText(words.strings, one['relevance']);

    return Tile(
      rank: may ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(words('finds.answers.waits'), style: context.type.titleSmall),
          ),
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: NameText(words.name(one), style: context.type.titleLarge),
          ),
          Text(
            words.line([
              words.said(one['kind']),
              if (one['host'] != null) isolated('${one['host']}'),
              fit == null ? words('finds.noFit') : '${isolated(fit)} ${words('finds.outOf')}',
            ]),
            style: context.type.bodySmall,
          ),
          if (sentencesOf(words.strings, one['why']) case final why when why.isNotEmpty)
            ProseText(why.take(2).join(' ')),
          if (may)
            ActBar(
              isEven: true,
              first: doesAtOnce(words('find.confirm'), words('find.confirmed'), () async {
                await repository.decide(id, 'confirm');
                onAnswered('confirmed');
              }),
              others: [
                asksFirst(
                  words('find.reject'),
                  title: words('find.rejectTitle', {'name': words.name(one)}),
                  body: words('find.rejectNote'),
                  done: words('find.rejected'),
                  danger: true,
                  asks: (context, _) => [whyAsk(context)],
                  send: (sent) async {
                    await repository.decide(id, 'reject', sent);
                    onAnswered('rejected');
                  },
                ),
              ],
            ),
          if (onOpen case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(words.strings('strategy.phone.look.speaks'), onPressed: open),
            ),
          if (others > 0)
            Text(
              words.strings.plural('strategy.phone.know.moreWait', others),
              style: context.type.bodySmall,
            ),
        ]),
      ),
    );
  }
}

/// The finds under what their fit comes to. A place is met once, however often it was found: its fit and its reasons
/// are the same each time, and what differs is as what it was found.
class FoundPlaces extends StatelessWidget {
  const FoundPlaces(this.finds, {super.key, required this.strengths, required this.to});

  final List<Json> finds;
  final List<Json> strengths;
  final VoidCallback? Function(Json one) to;

  /// The first things said of each, once and not for every find.
  static String _lines(LookWords words, Iterable<Object?> some, int most) =>
      {for (final one in some) ...sentencesOf(words.strings, one).take(most)}.join(' ');

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final known = {for (final one in strengths) codeOf(one)};

    return PartsBelow([
      for (final strength in [
        ...strengths,
        for (final one in finds)
          if (known.add(codeOf(one['strength']))) mapOf(one['strength']),
      ])
        if ([
              for (final one in finds)
                if (codeOf(one['strength']) == codeOf(strength)) one,
            ]
            case final some when some.isNotEmpty)
          _group(context, words, strength, some),
    ]);
  }

  Widget _group(BuildContext context, LookWords words, Json strength, List<Json> some) {
    final places = <(Object?, Object?), List<Json>>{};
    for (final one in some) {
      places.putIfAbsent((one['host'] ?? words.name(one), one['relevance']), () => []).add(one);
    }
    final against = {
      for (final finds in places.values) _lines(words, [finds.first['against']], 1),
    };
    // What speaks against every one of them is said once over them.
    final ofAll = places.length > 1 && against.length == 1 && against.single.isNotEmpty
        ? against.single
        : null;

    return RowPanel(
      title: words.said(strength),
      about: [
        if (codeOf(strength) == 'weak') words('finds.weak'),
        if (ofAll != null) words('finds.against', {'why': ofAll}),
      ].join('\n').nonEmpty,
      children: [
        for (final finds in places.values)
          _place(context, words, finds, isSaidAbove: ofAll != null),
      ],
    );
  }

  Widget _place(
    BuildContext context,
    LookWords words,
    List<Json> finds, {
    required bool isSaidAbove,
  }) {
    final first = finds.first;
    final fit = pointsText(words.strings, first['relevance']);
    final names = {for (final one in finds) words.name(one)};
    final why = _lines(words, [for (final one in finds) one['why']], 2);
    final against = isSaidAbove ? '' : _lines(words, [for (final one in finds) one['against']], 1);
    final reasons = [
      if (why.isNotEmpty) words('finds.for', {'why': why}),
      if (against.isNotEmpty) words('finds.against', {'why': against}),
      if (first['is_exploratory'] == true) words('exploratory'),
    ];
    // A fit that could not be worked out is no nought, and is said without opening anything.
    final unknown = fit == null ? Text(words('finds.noFit'), style: context.type.bodySmall) : null;
    final host = first['host'] == null ? null : isolated('${first['host']}');
    final waiting = finds.where((one) => saidTo(one) == Verdict.waits).length;

    if (finds.length == 1) {
      final open = to(first);

      return EntryRow(
        lead: VerdictMark(saidTo(first)),
        name: names.first,
        about: [
          _about(words, first, [host]),
          ...reasons,
        ].join('\n'),
        figureText: fit,
        beneath: unknown,
        goesOn: open != null,
        onTap: open,
      );
    }

    return FoldRow(
      lead: VerdictMark(
        waiting > 0
            ? Verdict.waits
            : finds.any((one) => saidTo(one) == Verdict.yes)
            ? Verdict.yes
            : Verdict.no,
      ),
      name: names.first,
      about: words.line([
        ...names.skip(1),
        host,
        words.counted('finds.count', finds.length),
        if (waiting > 0) words.strings.plural('strategy.phone.look.wait', waiting),
      ]),
      figureText: fit,
      beneath: unknown,
      within: (context) => PartsBelow(spacing: Space.two, [
        for (final line in reasons) ProseText(line, style: context.type.bodySmall),
        for (final one in finds)
          EntryRow(
            lead: VerdictMark(saidTo(one)),
            name: words.said(one['kind']) ?? words.name(one),
            about: _about(words, one, const [], isKindSaid: true),
            goesOn: to(one) != null,
            onTap: to(one),
          ),
      ]),
    );
  }

  static String _about(LookWords words, Json one, List<String?> more, {bool isKindSaid = false}) =>
      words.line([
        if (!isKindSaid) words.said(one['kind']),
        ...more,
        words.said(one['decision']),
        words('finds.foundOn', {'day': words.day(one['found_on'])}),
        if (one['relevance'] != null)
          words('finds.known', {
            'share': shareText(one['coverage']) ?? words.strings('strategy.parts.notKnown'),
          }),
      ]);
}

extension on String {
  String? get nonEmpty => isEmpty ? null : this;
}
