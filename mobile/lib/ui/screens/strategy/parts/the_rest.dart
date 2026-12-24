/// A list whose first rows came with something else, and the rows after them one press away: how many
/// there are, how many of them are here, and the way to the next ones.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/papers.dart' show Json;
import '../../../../l10n/strings.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';

class WithTheRest extends StatefulWidget {
  const WithTheRest({
    super.key,
    required this.answer,
    required this.first,
    required this.total,
    required this.page,
    required this.builder,
  });

  /// What the first rows came with. Where that is read again the list begins anew.
  final Json answer;
  final List<Json> first;

  /// How many there are in all. A row without an id of its own comes from elsewhere and is none of them.
  final int total;

  /// The rows of one page. The first ones are page 1.
  final Future<List<Json>> Function(int page) page;

  /// Draws every row that is here. What it gets beside them belongs beneath the list, and is nothing where
  /// all of them are here.
  final Widget Function(List<Json> rows, List<Widget> rest) builder;

  @override
  State<WithTheRest> createState() => _WithTheRestState();
}

class _WithTheRestState extends State<WithTheRest> with Acts {
  List<Json> _more = const [];
  int _page = 1;

  @override
  void didUpdateWidget(WithTheRest oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (identical(oldWidget.answer, widget.answer)) return;
    _more = const [];
    _page = 1;
  }

  /// One that moved to a later page in the meantime stands here once.
  List<Json> get _rows {
    final known = <Object?>{};

    return [
      for (final row in [...widget.first, ..._more])
        if (known.add(row['id'] ?? row['key'] ?? row)) row,
    ];
  }

  Future<void> _next() => act(() async {
    final answer = widget.answer;
    final found = await widget.page(_page + 1);
    if (!mounted || !identical(answer, widget.answer)) return;
    setState(() {
      _page += 1;
      _more = [..._more, ...found];
    });
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rows = _rows;
    final shown = rows.where((row) => row['id'] != null).length;

    return widget.builder(rows, [
      if (widget.total > shown) ...[
        ProseText(
          strings('strategy.parts.rest.says', {
            'shown': formats.count(shown),
            'total': formats.count(widget.total),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        FootButton(strings('strategy.parts.rest.next'), busy ? null : _next),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    ]);
  }
}
