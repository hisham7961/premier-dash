/// Every place there is to go, in groups, found by name: the menu of the app and the one of a center.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'field.dart';
import 'page/bento.dart';
import 'signs.dart';
import 'tile.dart';

/// One place of a list: its name, its icon where it has one, and what stands at the end of its line. One with a [hue]
/// is a center of its own and stands over the others as a block of that colour.
typedef Way = ({
  String name,
  IconData? sign,
  Widget? end,
  bool isHere,
  VoidCallback onTap,
  HueStep Function(Spectrum hues)? hue,
});

class WaysList extends StatefulWidget {
  const WaysList(this.groups, {super.key, this.isFound = true, this.about});

  final List<(String, List<Way>)> groups;

  /// Whether there are enough of them to be looked for by name.
  final bool isFound;

  /// What the place is for where somebody is now, under its name.
  final String? about;

  @override
  State<WaysList> createState() => _WaysListState();
}

class _WaysListState extends State<WaysList> {
  final _here = GlobalKey();
  String _words = '';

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
    final wanted = _words.trim().toLowerCase();
    final groups = [
      for (final (heading, ways) in widget.groups)
        if ([
              for (final way in ways)
                if (wanted.isEmpty || way.name.toLowerCase().contains(wanted)) way,
            ]
            case final found when found.isNotEmpty)
          (heading, found),
    ];

    final centers = [
      for (final (_, ways) in widget.groups)
        for (final way in ways)
          if (way.hue != null) way,
    ];
    if (wanted.isEmpty) {
      groups.removeWhere((group) => group.$2.every((way) => way.hue != null));
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.isFound)
          FindField(
            says: Strings.of(context)('kit.findPlace'),
            ground: context.shades.up,
            onChanged: (words) => setState(() => _words = words),
          ),
        if (wanted.isEmpty && centers.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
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
            padding: const EdgeInsetsDirectional.fromSTEB(Space.three, 18, Space.three, 6),
            child: Semantics(
              header: true,
              child: Text(
                heading,
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          ),
          for (final way in ways)
            ListTile(
              key: way.isHere ? _here : null,
              minTileHeight: 54,
              minVerticalPadding: 6,
              minLeadingWidth: 38,
              horizontalTitleGap: Space.three,
              contentPadding: const EdgeInsets.symmetric(horizontal: Space.three),
              leading: way.sign == null ? null : SignMark(way.sign!),
              title: Text(way.name),
              subtitle: way.isHere && widget.about != null
                  ? Text(
                      widget.about!,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    )
                  : null,
              trailing: way.end,
              selected: way.isHere,
              onTap: way.onTap,
            ),
        ],
        if (groups.isEmpty)
          Padding(
            padding: const EdgeInsets.all(Space.five),
            child: Text(
              Strings.of(context)('search.nothing', {'term': _words.trim()}),
              textAlign: TextAlign.center,
              style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
            ),
          ),
      ],
    );
  }
}

/// A center among the places there are to go: a block of its colour, as wide as a thumb is sure of.
class _CenterBlock extends StatelessWidget {
  const _CenterBlock(this.way);

  final Way way;

  @override
  Widget build(BuildContext context) => Tile(
    block: way.hue,
    padding: EdgeInsets.zero,
    child: Builder(
      builder: (context) => ListTile(
        contentPadding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Icon(way.sign ?? Signs.layers, size: 30, color: context.shades.text),
                ?way.end,
              ],
            ),
            Text(way.name, style: context.type.titleSmall?.copyWith(height: 1.35)),
          ],
        ),
        selected: way.isHere,
        onTap: way.onTap,
      ),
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
          AreaSwitch(group: group, page: page, onTap: onTap, about: about, beside: beside),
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
                        // Beside a choice of the page a small window has no room for the sign: the words come first.
                        if (held == null || MediaQuery.sizeOf(context).width >= 380) ...[
                          Icon(Signs.layers, size: 18, color: shades.text2),
                          const SizedBox(width: 10),
                        ],
                        Expanded(
                          child: Wrap(
                            spacing: Space.two,
                            children: [
                              for (final (words, ink) in [
                                if (group != page && !saysGroup) (group, shades.text2),
                                (saysGroup ? group : page, shades.text),
                              ])
                                Text(
                                  words,
                                  style: context.type.labelLarge?.copyWith(
                                    fontSize: TypeStep.one,
                                    height: 1.35,
                                    color: ink,
                                  ),
                                ),
                            ],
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
