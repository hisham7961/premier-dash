/// The offices of the center beside each other as their doors: whose office it is, how it stands, and what can be done
/// about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/workforce_view.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/choice_menu.dart' show legalEntityName, showChoiceSheet;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../parts/moments.dart' show momentOf;
import '../parts/states.dart';

/// Something that may be done about an office, and what it brings about: two of them can bear nearly the same name.
typedef OfficeAct = ({PageAct act, String means});

/// It rests or was stopped, and somebody has to let it go on.
bool isHeldOffice(Json office) => const {'paused', 'stopped'}.contains(office['state']);

/// An office as its door: it stands open with the light on while the office works, shut while it is off, barred while it
/// rests or is stopped, and is drawn as a plan where none was opened yet. The office of a group has two leaves. What it
/// says is said in words beside it.
class DoorMark extends StatelessWidget {
  const DoorMark(this.state, {super.key, this.isDouble = false, this.size = 84});

  final String? state;
  final bool isDouble;
  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: Size.square(size),
      painter: _Door(
        state,
        isDouble: isDouble,
        hue: switch (state) {
          'paused' => context.hues.amber,
          'stopped' => context.hues.coral,
          _ => context.hues.sky,
        },
        leaf: context.shades.line,
        line: context.shades.text3,
      ),
    ),
  );
}

class _Door extends CustomPainter {
  const _Door(
    this.state, {
    required this.isDouble,
    required this.hue,
    required this.leaf,
    required this.line,
  });

  final String? state;
  final bool isDouble;
  final HueStep hue;

  /// What a shut door is made of, and the ink of a plan.
  final Color leaf;
  final Color line;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 120);
    final frame = Path()
      ..moveTo(22, 108)
      ..lineTo(22, 28)
      ..arcToPoint(const Offset(36, 14), radius: const Radius.circular(14))
      ..lineTo(84, 14)
      ..arcToPoint(const Offset(98, 28), radius: const Radius.circular(14))
      ..lineTo(98, 108);
    final fill = Paint();
    final stroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..color = line
      ..strokeWidth = 2;

    if (state == 'on') {
      canvas
        ..drawPath(frame..close(), fill..color = hue.hue)
        ..drawPath(
          Path()..addPolygon(const [
            Offset(22, 108),
            Offset(98, 108),
            Offset(116, 120),
            Offset(4, 120),
          ], true),
          fill..color = hue.hue.withValues(alpha: 0.28),
        );
      for (final isTurned in [false, if (isDouble) true]) {
        double at(double x) => isTurned ? 120 - x : x;
        canvas
          ..drawPath(
            Path()
              ..moveTo(at(22), 28)
              ..arcToPoint(
                Offset(at(24), 21),
                radius: const Radius.circular(14),
                clockwise: !isTurned,
              )
              ..lineTo(at(46), 32)
              ..lineTo(at(46), 120)
              ..lineTo(at(22), 108)
              ..close(),
            fill..color = hue.deep,
          )
          ..drawCircle(Offset(at(40), 76), 3, fill..color = hue.lit);
      }

      return;
    }

    if (state == null || state == 'none') {
      for (final part in frame.computeMetrics()) {
        for (var at = 0.0; at < part.length; at += 9) {
          canvas.drawPath(part.extractPath(at, at + 5), stroke);
        }
      }
    } else {
      canvas.drawPath(frame, fill..color = leaf);
    }
    canvas.drawLine(const Offset(4, 108), const Offset(116, 108), stroke);
    if (isDouble) canvas.drawLine(const Offset(60, 16), const Offset(60, 108), stroke);
    for (final x in isDouble ? const [50.0, 70.0] : const [84.0]) {
      canvas.drawCircle(Offset(x, 66), 3, fill..color = line);
    }
    if (state == 'paused' || state == 'stopped') {
      canvas.drawLine(
        const Offset(10, 46),
        const Offset(110, 46),
        stroke
          ..color = hue.hue
          ..strokeWidth = 12,
      );
    }
  }

  @override
  bool shouldRepaint(_Door old) =>
      old.state != state || old.isDouble != isDouble || old.hue != hue || old.leaf != leaf;
}

/// Every office that was opened. One that rests or is off comes first, with why it does and the act it waits for on it;
/// the others are pressed for what can be done about them.
class OfficeDoors extends StatelessWidget {
  const OfficeDoors(this.offices, {super.key, required this.actsOf, required this.isOn});

  final List<Json> offices;

  /// What this reader may do about one, the likeliest first.
  final List<OfficeAct> Function(Json office) actsOf;

  /// The center is on. While it is off nobody works behind any of them, whatever they are set to.
  final bool isOn;

  static int _rank(Json one) => isHeldOffice(one)
      ? 0
      : one['state'] != 'on'
      ? 1
      : WorkforceView.isGroup(one)
      ? 3
      : 2;

  @override
  Widget build(BuildContext context) {
    final all = [...offices.indexed]
      ..sort((one, other) {
        final by = _rank(one.$2).compareTo(_rank(other.$2));

        return by == 0 ? one.$1.compareTo(other.$1) : by;
      });
    final small = [
      for (final (_, one) in all)
        if (_rank(one) == 2) one,
    ];
    // Large letters want the whole line for a name.
    final isPaired = MediaQuery.textScalerOf(context).scale(1) <= 1.3;
    final isAllOn = isOn && all.every((one) => one.$2['state'] == 'on');
    // Where they do not come out even, the first of them takes the line for itself.
    final wide = isPaired && small.length.isOdd ? small.firstOrNull : null;
    final pieces = <Widget>[];
    for (var at = 0; at < all.length; at++) {
      final one = all[at].$2;
      Widget door(Json one, {required bool isWide}) => _OfficeDoor(
        one,
        acts: actsOf(one),
        isOn: isOn,
        isWide: isWide,
        isStateSaid: !isAllOn,
        isFirst: identical(one, all.first.$2),
      );
      if (_rank(one) != 2 || !isPaired || identical(one, wide)) {
        pieces.add(door(one, isWide: true));
        continue;
      }
      pieces.add(
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Expanded(child: door(one, isWide: false)),
              Expanded(child: door(all[++at].$2, isWide: false)),
            ],
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: pieces,
    );
  }
}

class _OfficeDoor extends StatelessWidget {
  const _OfficeDoor(
    this.office, {
    required this.acts,
    required this.isOn,
    required this.isWide,
    required this.isStateSaid,
    required this.isFirst,
  });

  final Json office;
  final List<OfficeAct> acts;
  final bool isOn;

  /// It has the line for itself, with its words beside the door and not under it.
  final bool isWide;
  final bool isStateSaid;

  /// It comes before the others: the one act on lime is on it.
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // The sheets stand on the page, and take its clothes and not those of the black piece.
    final page = context.findAncestorStateOfType<ScaffoldState>()?.context ?? context;
    final name = legalEntityName(strings, office);
    final state = office['state'] as String?;
    final isGroup = WorkforceView.isGroup(office);
    final isHeld = isHeldOffice(office);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    // What waits is an act in sight. What is open and well keeps its acts behind one press on it.
    final first = state == 'on' ? null : acts.firstOrNull;
    final rest = [
      for (final one in acts)
        if (one != first) one,
    ];

    Future<void> choose() async {
      final chosen = await showChoiceSheet<int>(
        page,
        title: isolated(name),
        value: null,
        choices: [for (final (at, one) in rest.indexed) (at, one.act.label, one.means)],
      );
      if (chosen != null && page.mounted) await rest[chosen].act.form!(page);
    }

    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      spacing: 3,
      children: [
        NameText(name, style: isWide ? context.type.titleMedium : context.type.titleSmall),
        if (isGroup)
          Text(
            together(strings, [
              strings('workforce.shell.settings.kinds.group'),
              for (final one in WorkforceView.companiesOf(office))
                isolated(legalEntityName(strings, one)),
            ]),
            style: quiet,
          ),
        if (isStateSaid)
          StateMark(StateOf.office, state)
        else
          Semantics(
            label: stateWord(strings, StateOf.office, state),
            child: const SizedBox.shrink(),
          ),
        if (isHeld && office['state_at'] != null)
          Text(
            strings('workforce.parts.when.since', {'when': momentOf(context, office['state_at'])}),
            style: quiet,
          ),
        if (isHeld)
          if (office['state_reason'] case final String why when why.isNotEmpty)
            Text(
              why,
              textDirection: directionOf(why),
              textAlign: readersEdge(context),
              style: context.type.bodyMedium,
            ),
        if (first != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: Act(
                first.act.label,
                kind: isOn && isFirst ? ActKind.main : ActKind.usual,
                onPressed: () => first.act.form!(page),
              ),
            ),
          ),
      ],
    );
    final door = DoorMark(isOn || state != 'on' ? state : 'off', isDouble: isGroup);
    final more = rest.isEmpty ? null : Icon(Signs.moreDown, size: 20, color: context.shades.text2);

    final body = isWide
        ? Row(
            crossAxisAlignment: isHeld ? CrossAxisAlignment.start : CrossAxisAlignment.center,
            spacing: Space.three,
            children: [
              door,
              Expanded(child: words),
              ?more,
            ],
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [door, const Spacer(), ?more],
              ),
              words,
            ],
          );
    if (rest.isEmpty) return body;

    return Tooltip(
      message: strings('legal.compliance.actions'),
      child: Semantics(
        button: true,
        child: InkWell(
          onTap: choose,
          borderRadius: BorderRadius.circular(Corner.inner),
          child: body,
        ),
      ),
    );
  }
}
