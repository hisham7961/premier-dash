/// Who works for whom, one team at a time: whoever leads it large, those who work for them as faces under a thread, and
/// the way back up over them. And the places of the office that nobody has.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show Acts, RefusalNote;
import '../../legal/compliance_pieces.dart' show FirstFew, Folded, PageAct;
import '../parts/faced_row.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/who.dart';
import 'staff_words.dart';
import 'team_now.dart' show Portrait;

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.people.organisation.$key', args);

/// The people of an office by whom they work for, out of `nodes` of `GET organisation`.
class Teams {
  Teams(Iterable<Json> nodes) : _by = {for (final one in nodes) one['id']: one} {
    for (final one in _by.values) {
      final above = _by.containsKey(one['under']) && one['under'] != one['id']
          ? one['under']
          : null;
      (_under[above] ??= []).add(one);
    }
  }

  final Map<Object?, Json> _by;
  final _under = <Object?, List<Json>>{};

  bool get isEmpty => _by.isEmpty;
  Json? operator [](Object? id) => _by[id];

  /// Who works for them, whoever leads a team of their own first.
  List<Json> of(Object? id) {
    final all = _under[id] ?? const <Json>[];

    return [
      for (final one in all)
        if (_under.containsKey(one['id'])) one,
      for (final one in all)
        if (!_under.containsKey(one['id'])) one,
    ];
  }

  /// Everybody below them, however deep.
  int below(Object? id, [Set<Object?>? seen]) {
    final counted = seen ?? {id};
    var many = 0;
    for (final one in _under[id] ?? const <Json>[]) {
      if (counted.add(one['id'])) many += 1 + below(one['id'], counted);
    }

    return many;
  }

  /// Those over them, the highest first.
  List<Json> over(Object? id) {
    final seen = <Object?>{id};
    final way = <Json>[];
    for (var at = _by[_by[id]?['under']]; at != null && seen.add(at['id']); at = _by[at['under']]) {
      way.insert(0, at);
    }

    return way;
  }

  /// Those nobody stands over. Whoever has the most under them leads the picture.
  late final List<Json> tops = [...?_under[null]]
    ..sort((one, other) => below(other['id']).compareTo(below(one['id'])));
}

/// Whoever leads a team, those who work for them, and the way into each of their teams.
class WhoWorksForWhom extends StatefulWidget {
  const WhoWorksForWhom(
    this.teams, {
    super.key,
    required this.open,
    this.grip,
    this.isFilled = false,
  });

  final Teams teams;
  final VoidCallback? Function(String? link) open;
  final Cuts? grip;

  /// No place of the office is without somebody.
  final bool isFilled;

  @override
  State<WhoWorksForWhom> createState() => _WhoWorksForWhomState();
}

class _WhoWorksForWhomState extends State<WhoWorksForWhom> {
  Object? _at;

  /// All of a long team, and those who stand beside whoever leads the picture, are seen once they are asked for.
  bool _isWhole = false;
  bool _isBeside = false;

  void _goTo(Object? id) => setState(() {
    _at = id;
    _isWhole = false;
  });

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final teams = widget.teams;
        // Who was looked at may be gone once the page is read again.
        final top = teams[_at] ?? teams.tops.first;
        final team = teams.of(top['id']);
        final over = teams.over(top['id']);
        final beside = [
          if (over.isEmpty)
            for (final one in teams.tops)
              if (one['id'] != top['id']) one,
        ];
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(_t(strings, 'tree')),
            if (over.isNotEmpty) _wayUp(context, over),
            AnimatedSwitcher(
              duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
              layoutBuilder: (now, before) => now ?? const SizedBox.shrink(),
              child: Column(
                key: ValueKey(top['id']),
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _leader(context, top),
                  if (team.isNotEmpty) ...[
                    CustomPaint(
                      size: const Size(double.infinity, 22),
                      painter: _Thread(
                        color: context.shades.text3,
                        isRight: Directionality.of(context) == TextDirection.rtl,
                        from: _face / 2,
                      ),
                    ),
                    _faces(context, team),
                  ],
                ],
              ),
            ),
            if (beside.isNotEmpty) ...[
              _besides(context, beside),
              if (_isBeside) _faces(context, beside),
            ],
            if (widget.isFilled || widget.grip != null)
              AboveGrip(
                widget.grip,
                child: widget.isFilled
                    ? NewsMark(_t(strings, 'gapsNone'), news: News.good, isQuiet: true)
                    : null,
              ),
          ],
        );
      },
    ),
  );

  static const double _face = 72;

  Widget _wayUp(BuildContext context, List<Json> over) {
    final strings = Strings.of(context);

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.one,
      children: [
        for (final one in over)
          if (Somebody.from(one) case final who?)
            Semantics(
              button: true,
              label: _t(strings, 'show', {'name': isolated(who.name(strings))}),
              excludeSemantics: true,
              onTap: () => _goTo(one['id']),
              child: InkWell(
                onTap: () => _goTo(one['id']),
                borderRadius: BorderRadius.circular(Corner.pill),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.two,
                    children: [
                      Icon(Signs.back, size: 18, color: context.shades.text2),
                      WhoFace(who, size: 28, isMarked: false),
                      Flexible(
                        child: NameText(
                          isolated(who.name(strings)),
                          style: context.type.titleSmall,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
      ],
    );
  }

  Widget _leader(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final who = Somebody.from(one);
    if (who == null) return const SizedBox.shrink();
    final open = widget.open(who.to);
    final below = widget.teams.below(one['id']);

    return MergeSemantics(
      child: Semantics(
        button: open != null,
        child: InkWell(
          onTap: open,
          borderRadius: BorderRadius.circular(Corner.small),
          child: Row(
            spacing: Space.three,
            children: [
              WhoFace(who, size: _face, isMarked: false),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 2,
                  children: [
                    NameText(isolated(who.name(strings)), style: context.type.titleLarge),
                    Text(who.about(strings), style: quiet),
                    if (below > 0)
                      Text(
                        strings.plural('workforce.people.organisation.team', below),
                        style: quiet,
                      ),
                  ],
                ),
              ),
              if (open != null) Icon(Signs.onward, size: 18, color: context.shades.text3),
            ],
          ),
        ),
      ),
    );
  }

  /// Those nobody stands over either, in one line that opens.
  Widget _besides(BuildContext context, List<Json> beside) {
    final words = peopleSay(Strings.of(context), 'organisation.besideThem');

    return Semantics(
      button: true,
      expanded: _isBeside,
      label: words,
      excludeSemantics: true,
      onTap: () => setState(() => _isBeside = !_isBeside),
      child: InkWell(
        onTap: () => setState(() => _isBeside = !_isBeside),
        borderRadius: BorderRadius.circular(Corner.small),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Row(
            spacing: Space.two,
            children: [
              Expanded(
                child: Text(
                  words,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ),
              if (!_isBeside)
                for (final one in beside.take(4))
                  if (Somebody.from(one) case final who?) WhoFace(who, size: 28, isMarked: false),
              Icon(_isBeside ? Signs.up : Signs.down, size: 18, color: context.shades.text3),
            ],
          ),
        ),
      ),
    );
  }

  /// Those with a team of their own say how many it has and lead into it, the others to their page.
  Widget _faces(BuildContext context, List<Json> all) => LayoutBuilder(
    builder: (context, room) {
      final letters = MediaQuery.textScalerOf(context).scale(1);
      final across = (room.maxWidth / (54 * letters)).floor().clamp(3, 14);
      final wide = room.maxWidth / across;
      // Two lines of faces are seen at once. One face more is not worth a press.
      final isCut = !_isWhole && all.length > across * 2;
      final shown = isCut ? across * 2 - 1 : all.length;

      return Wrap(
        runSpacing: Space.three,
        children: [
          for (final one in all.take(shown))
            Container(
              width: wide,
              padding: const EdgeInsetsDirectional.only(end: Space.one),
              child: switch (widget.teams.below(one['id'])) {
                0 => Portrait(one, open: widget.open, lines: 2),
                final below => _withTeam(context, one, below),
              },
            ),
          if (isCut) _more(context, all.length - shown, all.length),
        ],
      );
    },
  );

  Widget _more(BuildContext context, int many, int all) {
    final strings = Strings.of(context);

    return Semantics(
      button: true,
      expanded: false,
      label: strings('legal.compliance.showAll', {'n': all}),
      excludeSemantics: true,
      onTap: () => setState(() => _isWhole = true),
      child: InkWell(
        onTap: () => setState(() => _isWhole = true),
        borderRadius: BorderRadius.circular(Corner.small),
        child: Container(
          width: 44,
          height: 48,
          alignment: Alignment.center,
          decoration: bead(context, null, corner: Corner.small, edge: context.shades.text3),
          child: Text(
            '\u200e+$many',
            textScaler: TextScaler.noScaling,
            style: context.type.titleSmall,
          ),
        ),
      ),
    );
  }

  Widget _withTeam(BuildContext context, Json one, int below) {
    final strings = Strings.of(context);

    return Semantics(
      button: true,
      label: [
        _t(strings, 'show', {'name': namedIn(strings, one)}),
        strings.plural('workforce.people.organisation.team', below),
      ].join(strings.isArabic ? '، ' : ', '),
      excludeSemantics: true,
      onTap: () => _goTo(one['id']),
      child: Stack(
        children: [
          Portrait(one, press: () => _goTo(one['id']), lines: 2),
          PositionedDirectional(
            start: 28,
            top: 26,
            child: IgnorePointer(
              child: Container(
                constraints: const BoxConstraints(minWidth: 22, minHeight: 22),
                padding: const EdgeInsets.symmetric(horizontal: 5),
                alignment: Alignment.center,
                decoration: bead(context, context.shades.text),
                child: Text(
                  '$below',
                  textScaler: TextScaler.noScaling,
                  style: context.type.labelSmall?.copyWith(color: context.shades.tile),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// From whoever leads down to those who work for them: a stem that turns into the line they hang on.
class _Thread extends CustomPainter {
  const _Thread({required this.color, required this.isRight, required this.from});

  final Color color;
  final bool isRight;
  final double from;

  @override
  void paint(Canvas canvas, Size size) {
    double x(double along) => isRight ? size.width - along : along;
    final middle = size.height / 2;
    final path = Path()
      ..moveTo(x(from), 4)
      ..lineTo(x(from), middle - 6)
      ..quadraticBezierTo(x(from), middle, x(from + 6), middle)
      ..lineTo(x(math.max(from + 6, size.width - 24)), middle);
    canvas.drawPath(
      path,
      Paint()
        ..color = color
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.5
        ..strokeCap = StrokeCap.round,
    );
  }

  @override
  bool shouldRepaint(_Thread old) => old.color != color || old.isRight != isRight;
}

/// The places nobody has, by what is missing: that is said once, and under it for whom, each with what fills it.
class PlacesToFill extends StatefulWidget {
  const PlacesToFill(this.gaps, {super.key, required this.fill, required this.open, this.grip});

  /// `empty` of `GET organisation`: `[{what, department, who}]`.
  final List<Json> gaps;

  /// The act that fills one of them here. Null where it is filled on the page of whom it is about, or not by this reader.
  final PageAct? Function(Json gap) fill;
  final VoidCallback? Function(Json gap) open;
  final Cuts? grip;

  @override
  State<PlacesToFill> createState() => _PlacesToFillState();
}

class _PlacesToFillState extends State<PlacesToFill> with Acts {
  static const _few = 4;

  /// The sheet is opened from the page and not from the lime, whose ink it would take. Opening it asks the server, and
  /// that can fail.
  Future<void> _fill(PageAct chosen) => act(() async => chosen.form!(context));

  @override
  Widget build(BuildContext context) {
    final PlacesToFill(:gaps, :fill, :grip) = widget;
    final isMine = gaps.any((one) => fill(one) != null);
    final kinds = <Object?, List<Json>>{};
    for (final one in gaps) {
      (kinds[one['what']] ??= []).add(one);
    }
    final all = [for (final some in kinds.values) ...some];

    return FirstFew(
      count: all.length,
      most: all.length == _few + 1 ? all.length : _few,
      builder: (_, shown, more) => Tile(
        rank: isMine ? Rank.signal : Rank.usual,
        grip: grip,
        child: Builder(
          builder: (context) {
            final strings = Strings.of(context);
            final title = Headline(_t(strings, 'gaps'));

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (grip case final cut?) BesideGrip(cut, child: title) else title,
                for (final (index, one) in all.take(shown).indexed) ...[
                  if (_isMany(kinds, one) && (index == 0 || all[index - 1]['what'] != one['what']))
                    Padding(
                      padding: const EdgeInsets.only(top: Space.three),
                      child: Semantics(
                        header: true,
                        child: Text(
                          _t(strings, 'gaps_of.${one['what']}'),
                          style: context.type.titleLarge,
                        ),
                      ),
                    ),
                  _row(context, strings, one, isMany: _isMany(kinds, one)),
                ],
                ...more,
                if (refusals.isNotEmpty) RefusalNote(refusals),
              ],
            );
          },
        ),
      ),
    );
  }

  /// Two and more of a kind stand under one name of it; one by itself says its whole sentence.
  bool _isMany(Map<Object?, List<Json>> kinds, Json one) =>
      kinds[one['what']]!.length > 1 && (one['who'] ?? one['department']) != null;

  Widget _row(BuildContext context, Strings strings, Json one, {required bool isMany}) {
    final fills = widget.fill(one);
    final onTap = widget.open(one);
    final (who, department) = (namedIn(strings, one['who']), namedIn(strings, one['department']));

    return RowTouch(
      onTap: onTap,
      padding: const EdgeInsets.symmetric(vertical: Space.one),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: Row(
          spacing: Space.two,
          children: [
            Expanded(
              child: Text(
                isMany
                    ? isolated(who ?? department ?? '')
                    : _t(strings, 'gap.${one['what']}', {
                        'who': isolated(who ?? ''),
                        'department': isolated(department ?? ''),
                      }),
                style: context.type.titleMedium,
              ),
            ),
            if (fills != null)
              Semantics(
                hint: isolated(who ?? department ?? ''),
                child: Act(fills.label, onPressed: busy ? null : () => _fill(fills)),
              )
            else if (onTap != null)
              Icon(Signs.onward, size: 18, color: context.shades.text2),
          ],
        ),
      ),
    );
  }
}

/// Who worked here before, the latest first, folded.
class FormerOf extends StatelessWidget {
  const FormerOf(this.former, {super.key, required this.open});

  /// `former` of `GET organisation`: `{total, people, employees}`.
  final Json former;
  final VoidCallback? Function(String? link) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = [...rowsOf(former['people']), ...rowsOf(former['employees'])]
      ..sort((one, other) => '${other['until_on']}'.compareTo('${one['until_on']}'));
    final total = idOf(former['total'] ?? all.length);

    return Folded(
      title: strings.plural('workforce.phone.people.organisation.formerMany', total),
      flush: true,
      children: [
        RowSides(
          18,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in all)
                if (Somebody.from(one) case final who?)
                  FacedRow(
                    name: isolated(who.name(strings)),
                    who: who,
                    onTap: open(who.to),
                    lines: [who.about(strings), _days(context, strings, one)],
                  ),
              if (all.length < total)
                Padding(
                  padding: const EdgeInsets.fromLTRB(18, Space.one, 18, Space.three),
                  child: Text(
                    _t(strings, 'formerMore', {'n': all.length, 'of': total}),
                    style: context.type.bodySmall,
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }

  String? _days(BuildContext context, Strings strings, Json one) =>
      switch ((one['from_on'], one['until_on'])) {
        (_, null) => null,
        (null, final until) => _t(strings, 'formerUntil', {'until': dayOf(context, until)}),
        (final from, final until) => _t(strings, 'formerDays', {
          'from': dayOf(context, from),
          'until': dayOf(context, until),
        }),
      };
}
