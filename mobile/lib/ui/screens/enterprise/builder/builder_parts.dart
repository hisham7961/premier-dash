/// What the pages of connectors written here share.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/legal_links.dart' show legalLink;
import '../enterprise_links.dart' show enterpriseLink;

/// Where a request of the center is answered: among all requests for whoever may open that page, and for anybody else
/// what waits for them in the tower, which has nothing to do with the legal center. Null where neither is theirs.
Future<void> Function()? approvalsLink(
  BuildContext context,
  Object? company, {
  required AuthController auth,
  required FiltersController filters,
}) =>
    legalLink(context, '/legal/approvals', auth: auth, filters: filters) ??
    enterpriseLink(
      context,
      '/enterprise?view=tower.decisions&entity=$company',
      auth: auth,
      filters: filters,
    );

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.builder.$key', args);

/// Whether this reader decides on a version that waits: whoever wrote it may take it back, and not say yes to it.
bool isForMe(AuthController auth, Json version) =>
    version['state'] == 'waiting' &&
    version['is_own'] == true &&
    (auth.user?.can('enterprise.approve_connectors') ?? false) &&
    !listOf(version['may']).contains('withdraw');

/// Who did something to a version, and on which day.
String byWhom(BuildContext context, Object who, Object? at) => _say(
  Strings.of(context),
  'list.writtenBy',
  {'name': isolated('$who'), 'day': formatsOf(context).dayInList('$at')},
);

/// What somebody wrote to say why, in their words and the direction of their language.
class WhyWritten extends StatelessWidget {
  const WhyWritten(this.because, {super.key});

  final Object because;

  @override
  Widget build(BuildContext context) => Text(
    isolated('$because'),
    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
  );
}

/// An address, a right or a value as the version has it written: from left to right in both languages, beginning where the
/// lines of the page begin.
class CodeText extends StatelessWidget {
  const CodeText(this.code, {super.key, this.style, this.says});

  final String code;
  final TextStyle? style;

  /// What is heard in its place, where the eye sees from its look what it is.
  final String? says;

  @override
  Widget build(BuildContext context) => Text(
    // In large letters it may break after a point, and so never in the middle of a word.
    MediaQuery.textScalerOf(context).scale(1) > 1.2 ? code.replaceAll('.', '.\u200B') : code,
    semanticsLabel: says,
    textDirection: TextDirection.ltr,
    textAlign: Directionality.of(context) == TextDirection.rtl ? TextAlign.right : TextAlign.left,
    style: style ?? context.type.bodyMedium,
  );
}

/// How a connector stands at its plug: read by, held until somebody says yes, or pulled out.
enum Plugged { whole, waits, out }

/// One connector as a cable: its plug beside [head], and out of it a strand for each of [ends], which turns off to it.
///
/// Whole where it is read by, in dashes where nobody has said yes yet, and pulled out of its plug where it is used no
/// more. It runs with the reading.
class Cable extends StatelessWidget {
  const Cable({super.key, required this.head, required this.ends, this.as = Plugged.whole});

  final Widget head;
  final List<Widget> ends;
  final Plugged as;

  static const double _wide = 48;

  @override
  Widget build(BuildContext context) {
    final hues = context.hues;
    final inks = switch (as) {
      Plugged.whole => [hues.teal.hue, hues.aqua.hue],
      Plugged.waits => [context.shades.text],
      Plugged.out => [context.shades.text3],
    };
    Widget line(int? nth, Widget child, {double least = 0}) => CustomPaint(
      painter: _Strands(
        nth: nth,
        of: ends.length,
        as: as,
        inks: inks,
        isTurned: Directionality.of(context) == TextDirection.rtl,
      ),
      child: Padding(
        padding: const EdgeInsetsDirectional.only(start: _wide + Space.two),
        child: ConstrainedBox(
          constraints: BoxConstraints(minHeight: least),
          child: Align(alignment: AlignmentDirectional.centerStart, heightFactor: 1, child: child),
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        line(
          null,
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: head,
          ),
          least: Space.six + Space.two,
        ),
        for (final (nth, end) in ends.indexed) line(nth, end, least: Space.six),
      ],
    );
  }
}

/// The plug with all strands under it ([nth] null), or one line of the ends: its own strand turns off, the later ones go on
/// down.
class _Strands extends CustomPainter {
  const _Strands({
    required this.nth,
    required this.of,
    required this.as,
    required this.inks,
    required this.isTurned,
  });

  final int? nth;
  final int of;
  final Plugged as;
  final List<Color> inks;
  final bool isTurned;

  static const _middle = 20.0;
  static const _plug = Size(40, 22);

  double get _gap => of < 2 ? 0 : math.min(8, 32 / (of - 1));
  double get _thick => of < 2 ? 4 : math.min(4, _gap * 0.6);

  /// The strand of the first end stands nearest to it, so that none crosses another.
  double _at(int nth) => _middle + ((of - 1) / 2 - nth) * _gap;

  @override
  void paint(Canvas canvas, Size size) {
    if (isTurned) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    Paint pen(int nth) => Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = as == Plugged.whole ? StrokeCap.butt : StrokeCap.round
      ..strokeWidth = as == Plugged.whole ? _thick : math.min(2, _thick)
      ..color = inks[nth % inks.length];
    void strand(Path path, int nth) {
      if (as == Plugged.whole) return canvas.drawPath(path, pen(nth));
      for (final part in path.computeMetrics()) {
        for (var at = 1.0; at < part.length; at += 9) {
          canvas.drawPath(part.extractPath(at, math.min(at + 4, part.length)), pen(nth));
        }
      }
    }

    void down(int nth, double from) => strand(
      Path()
        ..moveTo(_at(nth), from)
        // A little into the next line, or a seam is seen between the two.
        ..lineTo(_at(nth), size.height + (as == Plugged.whole ? 0.5 : 0)),
      nth,
    );

    final own = nth;
    if (own == null) {
      // Pulled out, the strands begin a good way under the plug.
      final from = _plug.height + (as == Plugged.out ? Space.four : 0);
      for (var each = 0; each < of; each++) {
        down(each, from);
      }
      final body = RRect.fromRectAndRadius(
        Rect.fromCenter(
          center: Offset(_middle, _plug.height / 2),
          width: _plug.width,
          height: _plug.height,
        ).deflate(as == Plugged.whole ? 0 : 1),
        const Radius.circular(Corner.mark),
      );
      canvas.drawRRect(
        body,
        as == Plugged.whole ? (Paint()..color = inks.first) : (pen(0)..strokeWidth = 2),
      );
      return;
    }

    for (var later = own + 1; later < of; later++) {
      down(later, 0);
    }
    final (x, y) = (_at(own), size.height / 2);
    final bend = math.min(12.0, y);
    strand(
      Path()
        ..moveTo(x, 0)
        ..lineTo(x, y - bend)
        ..quadraticBezierTo(x, y, x + bend, y)
        ..lineTo(Cable._wide - 5, y),
      own,
    );
    canvas.drawCircle(
      Offset(Cable._wide - 3, y),
      as == Plugged.whole ? 5 : 4,
      as == Plugged.whole
          ? (Paint()..color = inks[own % inks.length])
          : (pen(own)..strokeWidth = 2),
    );
  }

  @override
  bool shouldRepaint(_Strands old) =>
      old.nth != nth ||
      old.of != of ||
      old.as != as ||
      old.inks.toString() != inks.toString() ||
      old.isTurned != isTurned;
}
