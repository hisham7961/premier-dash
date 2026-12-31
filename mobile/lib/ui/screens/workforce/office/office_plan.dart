/// The plan of the office: the same floors, rooms, people, signs and counts as the picture, drawn flat and made of
/// buttons. It needs no pictures and does everything the picture does. A whole house is its floors, from the
/// roof down.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/office/plan.dart';
import '../../../../theme/app_theme.dart';
import '../../../office/hq_colors.dart';
import '../../../office/office_session.dart';
import '../../../office/plan_drawing.dart';
import '../../../office/sign_mark.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../parts/who.dart';
import 'office_words.dart';

class OfficePlan extends StatelessWidget {
  const OfficePlan(this.session, {super.key, this.near = 1});

  final OfficeSession session;

  /// 1 fits the page; more is nearer.
  final double near;

  @override
  Widget build(BuildContext context) {
    final house = session.house!;
    final at = session.floor;
    final floors = at == null ? house.floors.reversed.toList() : [house.floor(at)!];

    return LayoutBuilder(
      builder: (context, box) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          for (final floor in floors)
            _Floor(session, floor, isOfHouse: at == null, wide: box.maxWidth, near: near),
        ],
      ),
    );
  }
}

class _Floor extends StatelessWidget {
  const _Floor(
    this.session,
    this.floor, {
    required this.isOfHouse,
    required this.wide,
    required this.near,
  });

  final OfficeSession session;
  final FloorPlan floor;
  final bool isOfHouse;
  final double wide;
  final double near;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = HqColors.of(Theme.of(context).brightness);
    final picture = session.picture!;
    final house = session.house!;
    const rim = PlanPainter.rim;
    final width = wide * near;
    final metre = width / (floor.width + 2 * rim);
    final height = (floor.depth + 2 * rim) * metre;
    final face = (metre * 1.75).clamp(20.0, 40.0);
    final loose = <String, int>{};
    final only = session.onlyRooms;

    final people = <(Figure, Offset)>[];
    for (final one in picture.figures) {
      final (seat, room) = (house.seats[one['seat']], house.rooms[one['room']]);
      if (one['room'] == null || (seat?.floor ?? room?.floor) != floor.id) continue;
      final Offset spot;
      if (seat != null) {
        spot = Offset(seat.x, seat.z);
      } else {
        final n = loose.update(room!.id, (n) => n + 1, ifAbsent: () => 0);
        spot = Offset(room.centre.x + (n % 4 - 1.5) * 1.1, room.centre.z + (n ~/ 4) * 1.1);
      }
      people.add((one, (spot + const Offset(rim, rim)) * metre));
    }

    final sheet = SizedBox(
      width: width,
      height: height,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          ExcludeSemantics(
            child: CustomPaint(
              size: Size(width, height),
              painter: PlanPainter(
                floor,
                colors,
                chosen: session.picked,
                quiet: only,
                held: picture.held,
                lit: {
                  for (final one in picture.figures)
                    if (one['is_at_work'] == true &&
                        one['seat'] != null &&
                        one['posture'] != 'stands_by')
                      '${one['seat']}',
                },
              ),
            ),
          ),
          for (final (one, at) in people)
            Positioned(
              left: at.dx - math.max(face, 36) / 2,
              top: at.dy - math.max(face, 36) / 2,
              child: _Face(
                session,
                one,
                face,
                isQuiet: only != null && !only.contains(roomOf(one)),
              ),
            ),
          if (!isOfHouse)
            for (final room in floor.rooms)
              Positioned(
                left: (room.x + rim) * metre,
                width: room.w * metre,
                top: (room.z + rim) * metre + 2,
                child: Center(
                  child: _Plate(
                    labelOf(strings, room.row),
                    [
                      ?manyOf(strings, picture.countOf('rooms', room.id)),
                      if (othersMeeting(picture.gatherings, room.id) case final n when n > 0)
                        isolated('+$n'),
                    ].join(' '),
                    isChosen: session.picked == room.id,
                    onTap: () => session.choose(room.id),
                  ),
                ),
              ),
          if (!isOfHouse)
            for (final (one, at) in people)
              if (session.showsNames || one['id'] == session.picked)
                Positioned(
                  left: at.dx - 50,
                  width: 100,
                  top: at.dy + face / 2 + 1,
                  child: IgnorePointer(
                    child: ExcludeSemantics(
                      child: Center(
                        child: _Plate(
                          nameOfFigure(strings, one),
                          null,
                          isChosen: one['id'] == session.picked,
                        ),
                      ),
                    ),
                  ),
                ),
        ],
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (isOfHouse)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: _Plate(
              labelOf(strings, floor.row),
              manyOf(strings, picture.countOf('floors', floor.id)),
              onTap: () => session.go(floor.id),
              isLarge: true,
            ),
          ),
        // A plan is drawn from the left in every language, as the house stands.
        Directionality(
          textDirection: TextDirection.ltr,
          child: near > 1
              ? SingleChildScrollView(scrollDirection: Axis.horizontal, child: sheet)
              : sheet,
        ),
      ],
    );
  }
}

class _Face extends StatelessWidget {
  const _Face(this.session, this.figure, this.size, {required this.isQuiet});
  final OfficeSession session;
  final Figure figure;
  final double size;
  final bool isQuiet;

  @override
  Widget build(BuildContext context) {
    final colors = HqColors.of(Theme.of(context).brightness);
    final id = '${figure['id']}';
    final sign = signOf(figure);
    final isChosen = session.picked == id;
    final around = math.max(size, 36.0);

    return Semantics(
      button: true,
      selected: isChosen,
      label: toldOf(Strings.of(context), figure),
      onTap: () => session.choose(id),
      child: ExcludeSemantics(
        child: GestureDetector(
          onTap: () => session.choose(id),
          behavior: HitTestBehavior.opaque,
          child: Opacity(
            opacity: isQuiet ? 0.45 : 1,
            child: SizedBox.square(
              dimension: around,
              child: Stack(
                alignment: Alignment.center,
                clipBehavior: Clip.none,
                children: [
                  Container(
                    padding: const EdgeInsets.all(1.5),
                    decoration: BoxDecoration(
                      color: colors.card,
                      borderRadius: BorderRadius.circular(
                        size * (figure['being'] == 'ai' ? 0.3 : 0.6),
                      ),
                      border: Border.all(
                        color: isChosen ? colors.lead : colors.plateEdge,
                        width: isChosen ? 2.5 : 1,
                      ),
                    ),
                    child: WhoFace(Somebody.from(figure)!, size: size - 5),
                  ),
                  if (sign != OfficeSign.none)
                    Positioned(
                      top: (around - size) / 2 - 5,
                      right: (around - size) / 2 - 5,
                      child: SignMark(sign, size: 16),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Plate extends StatelessWidget {
  const _Plate(this.name, this.count, {this.isChosen = false, this.onTap, this.isLarge = false});
  final String name;
  final String? count;
  final bool isChosen;
  final VoidCallback? onTap;
  final bool isLarge;

  @override
  Widget build(BuildContext context) {
    final colors = HqColors.of(Theme.of(context).brightness);
    final style = (Theme.of(context).textTheme.labelMedium ?? const TextStyle()).copyWith(
      fontSize: isLarge ? 14 : 10.5,
      height: 1.25,
      fontWeight: FontWeight.w500,
      color: isChosen ? colors.onChosen : colors.ink,
    );
    final plate = Container(
      padding: EdgeInsets.symmetric(horizontal: isLarge ? 12 : 6, vertical: isLarge ? 6 : 2),
      decoration: BoxDecoration(
        color: isChosen ? colors.chosen : colors.plate.withValues(alpha: 0.94),
        borderRadius: BorderRadius.circular(Corner.mark),
        border: Border.all(color: colors.plateEdge),
      ),
      // Where a room is narrow its name is cut, and never the count.
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: isLarge ? 8 : 5,
        textDirection: Directionality.of(Navigator.of(context).context),
        children: [
          Flexible(child: _words(context, name, style)),
          if (count case final said? when said.isNotEmpty) _words(context, said, style),
        ],
      ),
    );

    return onTap == null
        ? plate
        : Semantics(
            button: true,
            selected: isChosen,
            child: GestureDetector(onTap: onTap, child: plate),
          );
  }

  Widget _words(BuildContext context, String said, TextStyle style) => Text(
    said,
    maxLines: 1,
    overflow: TextOverflow.ellipsis,
    textDirection: Directionality.of(Navigator.of(context).context),
    textScaler: isLarge ? null : TextScaler.noScaling,
    style: style,
  );
}
