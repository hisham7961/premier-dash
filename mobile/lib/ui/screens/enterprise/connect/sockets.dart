/// The providers of an area as sockets: what is read here, what was begun, what can be connected, what cannot yet.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

/// In the order they stand in a row.
enum Socket { read, begun, ready, not }

/// One socket: filled where it can be used, a ring where its plug is in it (lime while it waits for
/// somebody), an outline where it is not yet there.
class SocketMark extends StatelessWidget {
  const SocketMark(this.look, {super.key, this.size = 10});

  final Socket look;
  final double size;

  @override
  Widget build(BuildContext context) {
    final teal = context.hues.teal.hue;

    return SizedBox.square(
      dimension: size,
      child: DecoratedBox(
        decoration: switch (look) {
          Socket.read => bead(context, null, edge: teal, width: size / 3.4),
          Socket.begun => bead(context, null, edge: context.hues.lime.hue, width: size / 3.4),
          Socket.ready => bead(context, teal),
          Socket.not => bead(context, null),
        },
      ),
    );
  }
}

/// An area: its name, its sockets, how many they are. Pressed, the list is about it.
class SocketRow extends StatelessWidget {
  const SocketRow({
    super.key,
    required this.name,
    required this.sockets,
    required this.says,
    required this.isChosen,
    required this.isAside,
    required this.onTap,
  });

  final String name;
  final List<Socket> sockets;
  final String says;
  final bool isChosen;

  /// Another one is chosen, and this one steps back.
  final bool isAside;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;
    final words = Text(
      name,
      style: context.type.bodyMedium?.copyWith(
        color: isAside ? context.shades.text3 : context.shades.text,
        fontWeight: isChosen ? FontWeight.w600 : null,
      ),
    );
    final dots = Opacity(
      opacity: isAside ? 0.4 : 1,
      child: Wrap(
        spacing: Space.one - 1,
        runSpacing: Space.one,
        children: [for (final one in sockets) SocketMark(one)],
      ),
    );
    final count = ConstrainedBox(
      constraints: const BoxConstraints(minWidth: Space.five),
      child: Text('${sockets.length}', textAlign: TextAlign.end, style: context.type.titleSmall),
    );

    return Semantics(
      button: true,
      selected: isChosen,
      label: '$name: $says',
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.small),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: Row(
            spacing: Space.three,
            children: [
              if (isLarge)
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: Space.two),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.one,
                      children: [words, dots],
                    ),
                  ),
                )
              else ...[
                Expanded(flex: 5, child: words),
                Expanded(flex: 6, child: dots),
              ],
              count,
            ],
          ),
        ),
      ),
    );
  }
}

/// What each look of a socket says, and how many there are of it.
class SocketKey extends StatelessWidget {
  const SocketKey(this.looks, {super.key});

  final List<(Socket, String, int)> looks;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.three,
    runSpacing: Space.one,
    children: [
      for (final (look, words, count) in looks)
        Row(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.one,
          children: [
            SocketMark(look),
            Flexible(child: Text('$words $count', style: context.type.bodySmall)),
          ],
        ),
    ],
  );
}
