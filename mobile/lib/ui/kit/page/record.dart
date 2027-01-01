/// The page of one thing: what it is and how it stands at the top, what is known of it, and what can be done with it
/// under the thumb.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart' show ProseText;
import '../act.dart';
import '../mark.dart';
import '../rows.dart';
import '../sheet.dart';
import '../signs.dart';
import '../tile.dart';

/// What the page is about, on the page itself: its kind and number small, its name large, its state, and the figure
/// that belongs to it.
class SubjectHead extends StatelessWidget {
  const SubjectHead(
    this.name, {
    super.key,
    this.kind,
    this.states = const [],
    this.about,
    this.figure,
    this.reading,
    this.drawing,
    this.lead,
  });

  final String name;

  /// What it is, and the number it is known by.
  final String? kind;

  /// Only where they are not the usual ones.
  final List<Widget> states;

  /// The quiet line: until when, with whom.
  final String? about;
  final Widget? figure;

  /// Under the figure: what it is, in a few quiet words. The heading names the subject and the figure
  /// leads; what the figure means is read beneath it and is never the heading
  /// (`docs/design/SYSTEM.md`, 28 December).
  final String? reading;

  /// What the figure is made of, drawn: the part of an invoice that is open, the days of an agreement.
  final Widget? drawing;

  /// A face, a letter, a picture.
  final Widget? lead;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: Space.two),
    child: Tile(
      rank: Rank.lead,
      child: Builder(builder: _body),
    ),
  );

  /// On the piece that leads, black in both themes.
  Widget _body(BuildContext context) {
    final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (lead != null) ...[lead!, const SizedBox(width: Space.three)],
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (kind case final kind?) Text(kind, style: quiet),
                  Semantics(header: true, child: NameText(name, style: context.type.headlineSmall)),
                ],
              ),
            ),
          ],
        ),
        if (states.isNotEmpty || about != null)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                ...states,
                if (about case final words?)
                  Text(
                    Directionality.of(context) == TextDirection.rtl
                        ? isolateFiguresInProse(words)
                        : words,
                    style: quiet,
                  ),
              ],
            ),
          ),
        if (figure != null)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Align(alignment: AlignmentDirectional.centerStart, child: figure),
          ),
        if (reading case final said?)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: Text(said, style: quiet),
          ),
        if (drawing case final own?)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Builder(builder: (context) => own),
          ),
      ],
    );
  }
}

/// What is known of one thing: small names over their answers, two beside each other where both are short. One that
/// comes to stand alone has the whole line.
class Pairs extends StatelessWidget {
  const Pairs(this.known, {super.key});

  /// By name. The answer is words, or a part of its own such as a figure or a state.
  final List<(String, Object)> known;

  /// Two figures or days with a dash between them.
  static final _span = RegExp(r'[0-9\u0660-\u0669].* [-\u2013\u2014] .*[0-9\u0660-\u0669]');

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final parts = room.maxWidth >= 560 ? 3 : 2;
      const gap = Space.four;
      final own = (room.maxWidth - gap * (parts - 1)) / parts;
      final scaler = MediaQuery.textScalerOf(context);

      // From one day to another is one thing, and so is a number: it stands on one line where the whole width holds it.
      bool isShort(String words, TextStyle style) {
        final line = TextPainter(
          text: TextSpan(text: words, style: style),
          textDirection: Directionality.of(context),
          textScaler: scaler,
          maxLines: _span.hasMatch(words) || !words.contains(' ') ? 1 : 2,
        )..layout(maxWidth: own);
        final fits = !line.didExceedMaxLines;
        line.dispose();

        return fits;
      }

      final halves = [
        for (final (_, answer) in known)
          answer is! String || isShort(answer, context.type.titleSmall!),
      ];
      // Whether it begins a line and nothing comes beside it.
      bool isAlone(int at) =>
          (at + 1 == known.length || !halves[at + 1]) &&
          halves.take(at).toList().reversed.takeWhile((one) => one).length % parts == 0;

      return Wrap(
        spacing: gap,
        runSpacing: Space.four,
        children: [
          for (final (at, (name, answer)) in known.indexed)
            SizedBox(
              width: halves[at] && !isAlone(at) ? own : room.maxWidth,
              child: MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      name,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                    ),
                    const SizedBox(height: 2),
                    answer is Widget ? answer : NameText('$answer', style: context.type.titleSmall),
                  ],
                ),
              ),
            ),
        ],
      );
    },
  );
}

/// One thing that can be done with what the page is about.
class Doing {
  const Doing(
    this.words,
    this.sign,
    this.onPressed, {
    this.about,
    this.harms = false,
    this.isUnderWay = false,
    this.count = 0,
  });

  final String words;
  final IconData sign;

  /// Null where it cannot be done now. [about] then says why.
  final VoidCallback? onPressed;
  final String? about;

  /// Something is taken away or refused by it.
  final bool harms;
  final bool isUnderWay;
  final int count;
}

/// What stays at the foot while the rest goes away under it. The last of what is above fades into [ground].
///
/// The fade lies over the lines above and takes no room, so a page that ends where the foot begins is not cut off
/// there either. It need not run on behind the foot, where an open field could end up under the keys.
class FadingFoot extends StatelessWidget {
  const FadingFoot({super.key, required this.ground, required this.child});

  final Color ground;
  final Widget child;

  @override
  Widget build(BuildContext context) => Stack(
    clipBehavior: Clip.none,
    children: [
      Positioned(
        top: -_fading,
        left: 0,
        right: 0,
        height: _fading,
        child: IgnorePointer(
          child: DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [ground.withValues(alpha: 0), ground],
              ),
            ),
          ),
        ),
      ),
      ColoredBox(
        color: ground,
        child: SafeArea(top: false, child: child),
      ),
    ],
  );

  static const double _fading = 24;
}

/// What can be done, at the foot of the page where the thumb is: the first in words over the width, two more as round
/// buttons, and the rest behind one more.
class ThumbBar extends StatelessWidget {
  const ThumbBar(this.doings, {super.key, this.isMain = false});

  /// The one the page is opened for comes first.
  final List<Doing> doings;

  /// The first one is the one thing that waits on this page, and takes the ground of the signal.
  final bool isMain;

  @override
  Widget build(BuildContext context) {
    if (doings.isEmpty) return const SizedBox.shrink();
    final first = doings.first;
    final rest = doings.skip(1).toList();
    // One is never put behind a button that says there is more.
    final shown = rest.length <= 2 ? rest : rest.take(1).toList();
    final more = rest.skip(shown.length).toList();

    return FadingFoot(
      ground: context.shades.page,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, Space.two),
        child: Center(
          heightFactor: 1,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 560),
            child: Row(
              spacing: Space.two,
              children: [
                Expanded(
                  child: Act(
                    first.words,
                    sign: first.sign,
                    kind: first.harms
                        ? ActKind.usual
                        : isMain
                        ? ActKind.main
                        : ActKind.bone,
                    harms: first.harms,
                    isWide: true,
                    isUnderWay: first.isUnderWay,
                    onPressed: first.onPressed,
                  ),
                ),
                for (final one in shown)
                  RoundAct(
                    one.sign,
                    says: one.words,
                    size: 50,
                    count: one.count,
                    ink: one.harms ? context.shades.critical : null,
                    ground: context.shades.floating,
                    onPressed: one.onPressed,
                  ),
                if (more.isNotEmpty)
                  RoundAct(
                    Signs.more,
                    says: Strings.of(context)('kit.more'),
                    size: 50,
                    ground: context.shades.floating,
                    onPressed: () => showDoings(context, more),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Several things that can be done, on a sheet: each with its sign, and with why where it cannot be done now.
Future<void> showDoings(BuildContext context, List<Doing> doings, {String? title}) =>
    openSheet<void>(
      context,
      title: title ?? Strings.of(context)('kit.more'),
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in doings)
            ChoiceRow(
              one.words,
              about: one.about,
              lead: Icon(
                one.sign,
                size: 20,
                color: one.onPressed == null
                    ? sheet.shades.text3
                    : one.harms
                    ? sheet.shades.critical
                    : sheet.shades.text2,
              ),
              isChosen: false,
              onTap: one.onPressed == null
                  ? null
                  : () {
                      Navigator.of(sheet).pop();
                      one.onPressed!();
                    },
            ),
        ],
      ),
    );

/// Something that happened to it, or is going to.
class Happening {
  const Happening(
    this.day,
    this.what, {
    this.about,
    this.state,
    this.isNotYet = false,
    this.saysSo = false,
    this.onOpen,
  });

  /// As it is written.
  final String day;
  final String what;
  final String? about;
  final NewsMark? state;

  /// It is planned or expected. Its mark is an open ring and the line to it broken.
  final bool isNotYet;

  /// Its own words say that it did not happen yet, so the line over them does not say it as well.
  final bool saysSo;
  final VoidCallback? onOpen;
}

/// What happened, one under the other along a line: whole as far as it has happened, broken from there on.
class TimeLine extends StatelessWidget {
  const TimeLine(this.happenings, {super.key});

  final List<Happening> happenings;

  static String _over(BuildContext context, Happening one) => [
    if (one.day.isNotEmpty) one.day,
    if (one.isNotYet && !one.saysSo) Strings.of(context)('kit.notYet'),
  ].join('  ·  ');

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final (at, one) in happenings.indexed)
        CustomPaint(
          painter: _Line(
            context,
            isNotYet: one.isNotYet,
            isFirst: at == 0,
            goesOn: at < happenings.length - 1,
            isNextNotYet: at < happenings.length - 1 && happenings[at + 1].isNotYet,
          ),
          child: MergeSemantics(
            child: RowTouch(
              onTap: one.onOpen,
              child: Padding(
                padding: const EdgeInsetsDirectional.only(start: 26),
                child: Row(
                  spacing: Space.two,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          // A step without a day of its own is its words alone.
                          if (_over(context, one) case final over
                              when over.isNotEmpty || one.state != null)
                            Wrap(
                              spacing: Space.three,
                              children: [
                                if (over.isNotEmpty)
                                  Text(
                                    over,
                                    style: context.type.bodySmall?.copyWith(
                                      color: context.shades.text3,
                                    ),
                                  ),
                                ?one.state,
                              ],
                            ),
                          ProseText(
                            one.what,
                            style: context.type.titleSmall?.copyWith(
                              color: one.isNotYet ? context.shades.text2 : null,
                            ),
                          ),
                          if (one.about case final about?)
                            ProseText(about, style: context.type.bodySmall),
                        ],
                      ),
                    ),
                    if (one.onOpen != null)
                      Icon(Signs.onward, size: 18, color: context.shades.text3),
                  ],
                ),
              ),
            ),
          ),
        ),
    ],
  );
}

class _Line extends CustomPainter {
  _Line(
    BuildContext context, {
    required this.isNotYet,
    required this.isFirst,
    required this.goesOn,
    required this.isNextNotYet,
  }) : shades = context.shades,
       isRight = Directionality.of(context) == TextDirection.rtl;

  final Shades shades;
  final bool isRight;
  final bool isNotYet;
  final bool isFirst;
  final bool goesOn;
  final bool isNextNotYet;

  static const _mark = 21.0;

  @override
  void paint(Canvas canvas, Size size) {
    final x = isRight ? size.width - 6 : 6.0;
    final rule = Paint()
      ..color = shades.edge
      ..strokeWidth = 1.5;
    void part(double from, double to, {required bool isBroken}) {
      if (!isBroken) {
        canvas.drawLine(Offset(x, from), Offset(x, to), rule);
        return;
      }
      for (var y = from; y < to; y += 7) {
        canvas.drawLine(Offset(x, y), Offset(x, (y + 3.5).clamp(from, to)), rule);
      }
    }

    if (!isFirst) part(0, _mark - 8, isBroken: isNotYet);
    if (goesOn) part(_mark + 8, size.height, isBroken: isNextNotYet);
    final mark = Offset(x, _mark);
    if (isNotYet) {
      canvas.drawCircle(
        mark,
        5,
        Paint()
          ..color = shades.text3
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5,
      );
    } else {
      canvas.drawCircle(
        mark,
        5,
        Paint()..color = goesOn && !isNextNotYet ? shades.text3 : shades.bone,
      );
    }
  }

  @override
  bool shouldRepaint(_Line old) =>
      old.shades != shades ||
      old.isRight != isRight ||
      old.isNotYet != isNotYet ||
      old.isFirst != isFirst ||
      old.goesOn != goesOn ||
      old.isNextNotYet != isNextNotYet;
}
