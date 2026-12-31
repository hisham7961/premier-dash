/// A part of a place's page that fetches for itself: one line with how it stands, and all of it under the line.
library;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';
import 'paper_pieces.dart' show NamedAbove;

class PartOfPlace extends StatefulWidget {
  const PartOfPlace({
    super.key,
    required this.name,
    this.stands,
    this.act,
    this.isOpen = false,
    required this.child,
  });

  final String name;

  /// How it stands, in a few words.
  final String? stands;

  /// The one thing to do about all of it.
  final (String, VoidCallback)? act;

  /// Something in it waits for the reader.
  final bool isOpen;
  final Widget child;

  @override
  State<PartOfPlace> createState() => _PartOfPlaceState();
}

class _PartOfPlaceState extends State<PartOfPlace> {
  late bool _isOpen = widget.isOpen;

  @override
  Widget build(BuildContext context) => Unfold(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        Padding(
          padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
          child: Semantics(
            expanded: _isOpen,
            child: EntryRow(
              name: widget.name,
              about: widget.stands,
              way: _isOpen ? Signs.up : Signs.down,
              onTap: () => setState(() => _isOpen = !_isOpen),
            ),
          ),
        ),
        if (_isOpen) ...[
          NamedAbove(widget.name, child: widget.child),
          if (widget.act case (final words, final press)?)
            Padding(
              padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.four),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(words, onPressed: press),
              ),
            ),
        ],
      ],
    ),
  );
}
