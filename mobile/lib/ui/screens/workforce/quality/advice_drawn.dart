/// One advice about the AI staff, drawn: whom it is about, whoever takes part of it beside them, and over each
/// sentence that speaks for it the things it counts as places, so many of so many. What was found against somebody is
/// coral, what held is teal, work that lies open amber; days or pieces of work that never were stay open.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/amounts.dart' show CountedDisc;
import '../parts/moments.dart' show momentOf;
import '../parts/who.dart';
import 'quality_words.dart';

/// More places than these are told by their sentence alone, or by a bar where they are so many of so many.
const _mostPlaces = 48;

String _say(BuildContext context, String key) => qualitySay(Strings.of(context), 'advice.$key');

/// Whom an advice is about, with what stands under each name in place of their title: the office each works in.
typedef Advisee = ({Object? who, String? at, VoidCallback? open});

/// What joins the first to the second, or null where they are only named beside each other.
String? joinOf(Json one) => one['with'] == null
    ? null
    : mapOf(one['kind'])['code'] == 'move_work'
    ? 'to'
    : 'with';

class AdviceDrawn extends StatelessWidget {
  const AdviceDrawn(this.whom, {super.key, required this.because, this.join, this.isLarge = false});

  final List<Advisee> whom;

  /// What the server sends as `because`.
  final List<Json> because;
  final String? join;
  final bool isLarge;

  /// Two people and as many sentences, one about each.
  bool get _isPair =>
      whom.length == 2 && because.map((one) => one['key']).join(' ') == 'open_work open_work_there';

  @override
  Widget build(BuildContext context) {
    final hasRoom = MediaQuery.textScalerOf(context).scale(1) < 1.25;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: isLarge ? Space.five : Space.three,
      children: [
        if (whom.length == 2 && hasRoom)
          _Two(whom, because: _isPair ? because : const [], join: join, isLarge: isLarge)
        else
          for (final (at, one) in whom.indexed)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (at > 0 && join != null)
                  Text(_say(context, join!), style: context.type.bodySmall),
                _Person(one, size: isLarge ? 56 : 40, isLarge: isLarge),
                if (_isPair) _Why(because[at], isLarge: isLarge),
              ],
            ),
        if (!_isPair)
          for (final why in because) _Why(why, isLarge: isLarge),
      ],
    );
  }
}

/// Two beside each other: what joins them runs from the one face to the other, and what lies with each is under them.
class _Two extends StatelessWidget {
  const _Two(this.whom, {required this.because, required this.join, required this.isLarge});

  final List<Advisee> whom;
  final List<Json> because;
  final String? join;
  final bool isLarge;

  @override
  Widget build(BuildContext context) {
    final size = isLarge ? 64.0 : 40.0;
    Widget each(int at) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        _Person(whom[at], size: size, isLarge: isLarge, isStanding: true),
        if (because.isNotEmpty) _Why(because[at], isLarge: isLarge),
      ],
    );

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        Expanded(child: each(0)),
        SizedBox(
          width: 48,
          child: join == null
              ? null
              : Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(Signs.onward, size: TypeStep.four, color: context.shades.text2),
                    Text(
                      _say(context, join!),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ],
                ),
        ),
        Expanded(child: each(1)),
      ],
    );
  }
}

class _Person extends StatelessWidget {
  const _Person(this.one, {required this.size, required this.isLarge, this.isStanding = false});

  final Advisee one;
  final double size;
  final bool isLarge;

  /// The name under the face, where two stand beside each other.
  final bool isStanding;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(one.who);
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        NameText(
          who?.name(strings) ?? strings('workforce.parts.nobody'),
          style: isLarge ? context.type.titleLarge : context.type.titleSmall,
        ),
        if (one.at ?? who?.about(strings) case final said? when said.isNotEmpty)
          Text(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    );
    final face = who == null ? null : WhoFace(who, size: size);

    return RowTouch(
      onTap: one.open,
      child: MergeSemantics(
        child: isStanding
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (face != null) Align(alignment: AlignmentDirectional.centerStart, child: face),
                  words,
                ],
              )
            : Row(
                spacing: Space.three,
                children: [
                  ?face,
                  Expanded(child: words),
                ],
              ),
      ),
    );
  }
}

/// One thing that speaks for it: its places over its sentence.
class _Why extends StatelessWidget {
  const _Why(this.one, {required this.isLarge});

  final Json one;
  final bool isLarge;

  HueStep _hue(Spectrum hues) => switch (one['key']) {
    'critical_findings' || 'same_finding' => hues.coral,
    'accepted_first_time' || 'good_at' => hues.teal,
    'not_good_at' || 'open_work' || 'open_work_there' => hues.amber,
    _ => hues.mute,
  };

  /// How many are filled, and of how many. So many days without a piece of work are open, and none of them is filled.
  (int, int) get _places {
    final (count, of) = (one['count'], one['of']);
    if (one['key'] == 'no_work_in_days') return (0, count is int ? count : 0);
    if (count is! int) return (0, of is int ? of : 0);

    return (count, of is int && of >= count ? of : count);
  }

  @override
  Widget build(BuildContext context) {
    final (filled, all) = _places;
    final color = _hue(context.hues).hue;
    final size = !isLarge
        ? 10.0
        : all <= 12
        ? 20.0
        : 14.0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (all > 0 && all <= _mostPlaces)
          ExcludeSemantics(
            child: Wrap(
              spacing: size / 3,
              runSpacing: size / 3,
              children: [
                for (var n = 0; n < all; n++) CountedDisc(color, isWhole: n < filled, size: size),
              ],
            ),
          )
        else if (all > filled && filled > 0)
          Bullet(
            value: filled.toDouble(),
            of: all.toDouble(),
            color: color,
            high: isLarge ? 14 : 8,
          ),
        ProseText(
          saidIn(Strings.of(context), one) ?? '',
          style: isLarge
              ? context.type.bodyLarge
              : context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
      ],
    );
  }
}

/// What was done about an advice, the latest first: what came of it with the way there, for whom, by whom and when,
/// and what spoke for it then. The first few stand open, the older ones behind a line that counts them.
class AdviceFollowed extends StatefulWidget {
  const AdviceFollowed(this.rows, {super.key, required this.title, required this.wayOf, this.grip});

  final List<Json> rows;
  final String title;
  final VoidCallback? Function(Json one) wayOf;
  final Cuts? grip;

  @override
  State<AdviceFollowed> createState() => _AdviceFollowedState();
}

class _AdviceFollowedState extends State<AdviceFollowed> {
  static const _most = 3;
  bool _hasAll = false;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.teal,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final head = Headline(widget.title, about: _say(context, 'carriedOutHow'));
        final older = widget.rows.length - _most;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (widget.grip case final cut?) BesideGrip(cut, child: head) else head,
            for (final one in _hasAll ? widget.rows : widget.rows.take(_most)) _one(context, one),
            if (older > 0)
              WordLink.folds(
                Strings.of(context).plural('workforce.quality.advice.older', older),
                isOpen: _hasAll,
                onPressed: () => setState(() => _hasAll = !_hasAll),
              ),
          ],
        );
      },
    ),
  );

  Widget _one(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final who = Somebody.from(one['who']);
    final way = widget.wayOf(one);
    final isAlone = widget.rows.length == 1;

    return RowTouch(
      onTap: way,
      child: MergeSemantics(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            if (who != null) WhoFace(who, size: isAlone ? 56 : 40),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  ProseText(
                    saidIn(strings, one['did']) ?? '',
                    style: isAlone ? context.type.titleLarge : context.type.titleSmall,
                  ),
                  ProseText(followedWhom(strings, one), style: context.type.bodySmall),
                  for (final why in rowsOf(one['because']))
                    ProseText(saidIn(strings, why) ?? '', style: context.type.bodySmall),
                  ProseText(followedBy(context, one), style: context.type.bodySmall),
                ],
              ),
            ),
            if (way != null) const Icon(Signs.onward, size: TypeStep.three),
          ],
        ),
      ),
    );
  }
}

/// The kind of an advice and whose it was: "Move work to another, Nour to Salem".
String followedWhom(Strings strings, Json one) {
  final names = [
    if (Somebody.from(one['who']) case final who?) isolated(who.name(strings)),
    if (one['with'] case final other?) ...[
      qualitySay(strings, 'advice.${joinOf(one)}'),
      isolated(Somebody.from(other)?.name(strings) ?? strings('workforce.parts.nobody')),
    ],
  ].join(' ');

  return [
    ?saidIn(strings, one['kind']),
    if (names.isNotEmpty) names,
  ].join(strings.isArabic ? '، ' : ', ');
}

/// When it was carried out, and by whom.
String followedBy(BuildContext context, Json one) {
  final strings = Strings.of(context);

  return qualitySay(strings, 'advice.doneBy', {
    'when': momentOf(context, one['at']),
    'who': isolated(Somebody.from(one['by'])?.name(strings) ?? strings('workforce.parts.nobody')),
  });
}
