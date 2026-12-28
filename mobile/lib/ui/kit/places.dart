/// Every place there is to go, in groups, found by name: the menu of the app and the one of a center.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'field.dart';
import 'signs.dart';

/// One place of a list: its name, its icon where it has one, and what stands at the end of its line.
typedef Way = ({String name, IconData? sign, Widget? end, bool isHere, VoidCallback onTap});

class WaysList extends StatefulWidget {
  const WaysList(this.groups, {super.key, this.isFound = true});

  final List<(String, List<Way>)> groups;

  /// Whether there are enough of them to be looked for by name.
  final bool isFound;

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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.isFound)
          FindField(
            says: Strings.of(context)('kit.findPlace'),
            ground: context.shades.up,
            onChanged: (words) => setState(() => _words = words),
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
              minTileHeight: 48,
              minVerticalPadding: 6,
              minLeadingWidth: 24,
              horizontalTitleGap: Space.three,
              contentPadding: const EdgeInsets.symmetric(horizontal: Space.three),
              leading: way.sign == null ? null : Icon(way.sign, size: 20),
              title: Text(way.name),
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
    this.beside,
  });

  final String group;
  final String page;
  final VoidCallback onTap;
  final Widget? beside;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;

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
              child: InkWell(
                onTap: onTap,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                    child: Row(
                      children: [
                        Icon(Signs.layers, size: 18, color: shades.text2),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Wrap(
                            spacing: Space.two,
                            children: [
                              for (final (words, ink) in [
                                if (group != page) (group, shades.text2),
                                (page, shades.text),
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
        ?beside,
      ],
    );
  }
}
