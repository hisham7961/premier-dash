/// Every place there is to go, in groups, found by name: the map of the app and the one of a center.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'draw/pattern.dart';
import 'field.dart';
import 'light.dart';
import 'page/bento.dart';
import 'sheet.dart';
import 'signs.dart';
import 'tile.dart';

/// One place of a list: its name, its icon where it has one, and what stands at the end of its line.
class Way {
  const Way(
    this.name, {
    this.sign,
    this.end,
    this.isHere = false,
    this.hue,
    this.center,
    this.isPlace = false,
    this.tint,
    this.within,
    required this.onTap,
  });

  final String name;
  final IconData? sign;
  final Widget? end;

  /// Where the reader is now.
  final bool isHere;
  final VoidCallback onTap;

  /// One with a hue is a center of its own and stands over the others as a block of that colour, with the light of [center]
  /// in it.
  final HueStep Function(Spectrum hues)? hue;
  final HouseCenter? center;

  /// It is one of the few that the bar holds as well: a small block, over the centers.
  final bool isPlace;

  /// The hue of its sign, where it stands in a list.
  final HueStep Function(Spectrum hues)? tint;

  /// Where it stands, for one that was found by its name.
  final String? within;
}

/// Opens the map: every place there is to go, and at the foot, under the thumb, the field that finds one by its name.
///
/// [finds] answers what is typed with more than the names on the map; without it the names on the map are looked through.
Future<T?> openWays<T>(
  BuildContext context, {
  required String title,
  required List<(String, List<Way>)> Function(BuildContext sheet) groups,
  List<Way> Function(BuildContext sheet, String words)? finds,
  bool isFound = true,
  String? says,
  String? about,
  String? purpose,
}) {
  final words = ValueNotifier('');

  return openSheet<T>(
    context,
    title: title,
    about: about,
    half: 0.9,
    below: isFound
        ? Builder(
            builder: (context) => FindField(
              says: says ?? Strings.of(context)('kit.findPlace'),
              ground: context.shades.up,
              onChanged: (typed) => words.value = typed,
            ),
          )
        : null,
    builder: (sheet) => ValueListenableBuilder(
      valueListenable: words,
      builder: (context, typed, _) => WaysList(
        groups(sheet),
        words: typed,
        about: purpose,
        found: finds == null || typed.trim().isEmpty ? null : finds(sheet, typed.trim()),
      ),
    ),
  );
}

/// The places of the map: the few of the bar as small blocks, each center as a block of its colour, and the pages in
/// two columns under the name of their group.
class WaysList extends StatefulWidget {
  const WaysList(this.groups, {super.key, this.about, this.words = '', this.found});

  final List<(String, List<Way>)> groups;

  /// What the place is for where somebody is now, under its name.
  final String? about;

  /// What is looked for by name.
  final String words;

  /// What answers to it, where more is looked through than what stands here.
  final List<Way>? found;

  @override
  State<WaysList> createState() => _WaysListState();
}

class _WaysListState extends State<WaysList> {
  final _here = GlobalKey();

  /// How wide a name needs its column to be.
  static const double _column = 150;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final here = _here.currentContext;
      if (here != null) Scrollable.ensureVisible(here, alignment: 0.35);
    });
  }

  @override
  Widget build(BuildContext context) {
    final wanted = widget.words.trim().toLowerCase();
    final all = [for (final (_, ways) in widget.groups) ...ways];
    final places = wanted.isEmpty ? all.where((way) => way.isPlace).toList() : const <Way>[];
    final centers = wanted.isEmpty ? all.where((way) => way.hue != null).toList() : const <Way>[];
    final groups = [
      if (widget.found == null)
        for (final (heading, ways) in widget.groups)
          if ([
                for (final way in ways)
                  if (wanted.isEmpty
                      ? way.hue == null && !way.isPlace
                      : way.name.toLowerCase().contains(wanted))
                    way,
              ]
              case final found when found.isNotEmpty)
            (heading, found),
    ];
    final found = widget.found;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (places.isNotEmpty) _Places(places),
        if (centers.isNotEmpty)
          Padding(
            padding: EdgeInsets.only(top: places.isEmpty ? 0 : Space.two),
            child: Bento([
              for (final (at, way) in centers.indexed)
                Span(
                  centers.length.isOdd && at == 0 ? Wide.whole : Wide.pair,
                  child: _CenterBlock(way),
                ),
            ]),
          ),
        for (final (heading, ways) in groups) ...[
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(Space.two, 22, Space.two, 6),
            child: Semantics(
              header: true,
              child: Text(
                heading,
                style: context.type.titleSmall?.copyWith(fontWeight: FontWeight.w700),
              ),
            ),
          ),
          _columns(context, ways),
        ],
        if (found != null)
          for (final way in found) _row(context, way),
        if (groups.isEmpty && centers.isEmpty && places.isEmpty && (found?.isEmpty ?? true))
          Padding(
            padding: const EdgeInsets.all(Space.five),
            child: Text(
              Strings.of(context)('search.nothing', {'term': widget.words.trim()}),
              textAlign: TextAlign.center,
              style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
            ),
          ),
      ],
    );
  }

  /// As many beside each other as have room for their names.
  Widget _columns(BuildContext context, List<Way> ways) => LayoutBuilder(
    builder: (context, room) {
      final asked = MediaQuery.textScalerOf(context).scale(_column);
      final many = (room.maxWidth / asked).floor().clamp(1, 4);
      final lines = <List<Way>>[[]];
      for (final way in ways) {
        // The one whose purpose is told has the line to itself.
        final isTold = way.isHere && widget.about != null;
        if (lines.last.isNotEmpty && (isTold || lines.last.length == many)) lines.add([]);
        lines.last.add(way);
        if (isTold) lines.add([]);
      }

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final line in lines.where((line) => line.isNotEmpty))
            if (line.length == 1 && line.single.isHere && widget.about != null)
              _row(context, line.single)
            else
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  for (var n = 0; n < many; n++)
                    Expanded(
                      child: n < line.length ? _row(context, line[n]) : const SizedBox.shrink(),
                    ),
                ],
              ),
        ],
      );
    },
  );

  Widget _row(BuildContext context, Way way) => ListTile(
    key: way.isHere ? _here : null,
    minTileHeight: 52,
    minVerticalPadding: 6,
    minLeadingWidth: 34,
    horizontalTitleGap: 10,
    contentPadding: const EdgeInsets.symmetric(horizontal: Space.two),
    leading: way.sign == null ? null : SignMark(way.sign!, hue: way.tint ?? way.hue, size: 34),
    title: Text(
      way.name,
      style: way.within == null
          ? context.type.bodyMedium?.copyWith(
              color: way.isHere ? context.shades.onBone : context.shades.text,
            )
          : null,
    ),
    subtitle: switch (way.isHere ? widget.about : way.within) {
      final words? => Text(
        words,
        style: context.type.bodySmall?.copyWith(
          color: way.isHere ? context.shades.onBone.withValues(alpha: 0.72) : context.shades.text2,
        ),
      ),
      null => null,
    },
    trailing: way.end,
    selected: way.isHere,
    selectedColor: context.shades.onBone,
    onTap: way.onTap,
  );
}

/// Whose block is open now: a ring round the whole of it, since its colour is taken.
class _Ringed extends StatelessWidget {
  const _Ringed({required this.isHere, required this.child});

  final bool isHere;
  final Widget child;

  @override
  Widget build(BuildContext context) => isHere
      ? DecoratedBox(
          position: DecorationPosition.foreground,
          decoration: BoxDecoration(
            border: Border.all(color: context.shades.bone, width: 3),
            borderRadius: BorderRadius.circular(Corner.tile),
          ),
          child: child,
        )
      : child;
}

/// The places of the bar beside each other, two in a line where the letters are large.
class _Places extends StatelessWidget {
  const _Places(this.ways);

  final List<Way> ways;

  @override
  Widget build(BuildContext context) {
    final many = MediaQuery.textScalerOf(context).scale(10) > 12 ? 2 : 4;

    return Column(
      spacing: Space.two,
      children: [
        for (var at = 0; at < ways.length; at += many)
          Row(
            spacing: Space.two,
            children: [
              for (final way in ways.skip(at).take(many))
                Expanded(
                  child: _Ringed(
                    isHere: way.isHere,
                    child: _Block(
                      way,
                      room: const EdgeInsets.fromLTRB(
                        Space.three,
                        Space.three,
                        Space.two,
                        Space.two,
                      ),
                      child: (context) => [
                        Align(
                          alignment: AlignmentDirectional.centerStart,
                          child: Icon(
                            way.sign ?? Signs.layers,
                            size: 22,
                            color: context.shades.text,
                          ),
                        ),
                        Text(
                          way.name,
                          maxLines: 1,
                          softWrap: false,
                          overflow: TextOverflow.fade,
                          style: context.type.labelLarge?.copyWith(fontSize: TypeStep.one),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// A block of colour that is pressed as a whole, with the light of its center behind what is read.
class _Block extends StatelessWidget {
  const _Block(this.way, {required this.room, required this.child, this.apart = Space.three});

  final Way way;
  final EdgeInsets room;
  final double apart;
  final List<Widget> Function(BuildContext context) child;

  @override
  Widget build(BuildContext context) => Theme(
    data: AppTheme.block((way.hue ?? way.tint)!(context.hues)),
    child: Builder(
      builder: (context) => Skinned(
        skin: Skin.of(context, stuff: Stuff.block, hue: context.hues.block),
        child: Ground(
          // As high as the block beside it, and pressed over the whole of it.
          child: Stack(
            fit: StackFit.passthrough,
            children: [
              if (way.center case final center?) Positioned.fill(child: CenterPattern(center)),
              ListTile(
                contentPadding: room,
                minVerticalPadding: 0,
                // The ring says where the reader is, and the colour stays that of the matter.
                selectedTileColor: const Color(0x00000000),
                title: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: apart,
                  children: child(context),
                ),
                selected: way.isHere,
                onTap: way.onTap,
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

/// A center among the places there are to go: a block of its colour, as wide as a thumb is sure of.
class _CenterBlock extends StatelessWidget {
  const _CenterBlock(this.way);

  final Way way;

  @override
  Widget build(BuildContext context) => _Ringed(
    isHere: way.isHere,
    child: _Block(
      way,
      room: const EdgeInsets.all(Space.four),
      apart: Space.four,
      child: (context) => [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Icon(way.sign ?? Signs.layers, size: 28, color: context.shades.text),
            ?way.end,
          ],
        ),
        Text(way.name, style: context.type.titleSmall?.copyWith(height: 1.35)),
      ],
    ),
  );
}

/// The icon of a row on a ground of its own, so that a list of places is seen and not only read.
class SignMark extends StatelessWidget {
  const SignMark(this.sign, {super.key, this.hue, this.size = 38});

  final IconData sign;
  final HueStep Function(Spectrum hues)? hue;
  final double size;

  @override
  Widget build(BuildContext context) {
    final own = hue?.call(context.hues);

    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: own == null ? context.shades.up : Color.lerp(context.shades.tile, own.hue, 0.2),
        borderRadius: BorderRadius.circular(size * 0.36),
      ),
      child: Icon(sign, size: size * 0.5, color: own?.ink ?? context.shades.text),
    );
  }
}

/// How much waits behind a place. Nothing is drawn where nothing waits: a nought would only be one more
/// thing to read.
class WaitingCount extends StatelessWidget {
  const WaitingCount(this.count, {super.key, required this.says});

  final int count;
  final String says;

  @override
  Widget build(BuildContext context) => count <= 0
      ? const SizedBox.shrink()
      : DecoratedBox(
          decoration: BoxDecoration(
            color: context.shades.up,
            borderRadius: BorderRadius.circular(Corner.pill),
          ),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 2),
            child: Text(
              count > 99 ? '99+' : '$count',
              textDirection: TextDirection.ltr,
              style: context.type.labelMedium,
              semanticsLabel: says,
            ),
          ),
        );
}

/// The one way through an area: where the page stands, and a press for every other page of it.
class AreaSwitch extends StatelessWidget {
  const AreaSwitch({
    super.key,
    required this.group,
    required this.page,
    required this.onTap,
    this.about,
    this.beside,
    this.scope,
    this.isNamedAbove = false,
  });

  final String group;
  final String page;
  final VoidCallback onTap;

  /// What the page is for, said to whoever hears this button and written in the sheet it opens.
  final String? about;
  final Widget? beside;

  /// Whom or what the page is shown for, where that is one short choice. It takes the place of the name of the page, which
  /// stands over this line already.
  final Widget? scope;

  /// The page is called in the head by the name it has here, so its group alone is told beside [beside].
  final bool isNamedAbove;

  /// How much smaller the names are set where the longest word of them would break in the room there is.
  static double _whole(
    BuildContext context,
    List<(String, Color)> said,
    TextStyle? style,
    double room,
  ) {
    var widest = 0.0;
    for (final (words, _) in said) {
      for (final word in words.split(' ')) {
        final line = TextPainter(
          text: TextSpan(text: word, style: style),
          textDirection: Directionality.of(context),
          textScaler: MediaQuery.textScalerOf(context),
        )..layout();
        widest = math.max(widest, line.width);
        line.dispose();
      }
    }

    // A hair less than the room, for what rounding adds.
    return widest <= room || widest == 0 ? 1 : math.max(0.6, (room - 1) / widest);
  }

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final held = scope;
    final saysGroup = held != null || isNamedAbove;

    // Letters that are much larger need the line for the names of the pages alone.
    if (held != null && MediaQuery.textScalerOf(context).scale(10) > 13) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          AreaSwitch(
            group: group,
            page: page,
            onTap: onTap,
            about: about,
            beside: beside,
            isNamedAbove: true,
          ),
          held,
        ],
      );
    }

    return Row(
      spacing: 6,
      children: [
        Expanded(
          child: Material(
            color: shades.tile,
            borderRadius: BorderRadius.circular(Corner.tile),
            clipBehavior: Clip.antiAlias,
            child: Semantics(
              button: true,
              hint: about,
              child: InkWell(
                onTap: onTap,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                    child: Row(
                      children: [
                        // Beside a choice of the page, or in letters that are much larger, a small window has no room for
                        // the sign: the words come first.
                        if ((held == null && MediaQuery.textScalerOf(context).scale(10) <= 13) ||
                            MediaQuery.sizeOf(context).width >= 380) ...[
                          Icon(Signs.layers, size: 18, color: shades.text2),
                          const SizedBox(width: 10),
                        ],
                        Expanded(
                          child: LayoutBuilder(
                            builder: (context, room) {
                              final said = [
                                if (group != page && !saysGroup) (group, shades.text2),
                                (saysGroup ? group : page, shades.text),
                              ];
                              final style = context.type.labelLarge?.copyWith(
                                fontSize: TypeStep.one,
                                height: 1.35,
                              );
                              final scale = _whole(context, said, style, room.maxWidth);

                              return Wrap(
                                spacing: Space.two,
                                children: [
                                  for (final (words, ink) in said)
                                    Text(
                                      words,
                                      style: style?.copyWith(
                                        fontSize: TypeStep.one * scale,
                                        color: ink,
                                      ),
                                    ),
                                ],
                              );
                            },
                          ),
                        ),
                        const SizedBox(width: Space.two),
                        Icon(Signs.upDown, size: 16, color: shades.text2),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
        if (held != null)
          ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.35),
            child: held,
          ),
        ?beside,
      ],
    );
  }
}
