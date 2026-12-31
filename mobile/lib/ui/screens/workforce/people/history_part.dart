/// Everything that was done to an employee in this office: what, by whom, when and why, the latest first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/history.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show Acts, RefusalNote;
import '../../legal/compliance_pieces.dart' show FootButton, RowsCard;
import '../parts/moments.dart';

class HistoryPart extends StatelessWidget {
  const HistoryPart({super.key, required this.desk, required this.deployment, this.tap});

  final WorkforceDesk desk;
  final int deployment;
  final VoidCallback? Function(String? link)? tap;

  @override
  Widget build(BuildContext context) {
    final title = Strings.of(context)('workforce.people.employee.history');

    return AsyncSection<({List<Json> events, bool more})>(
      title: title,
      load: () => historyOf(desk, deployment),
      rows: 3,
      panel: true,
      builder: (context, read) => RowsCard(
        title: title,
        empty: Strings.of(context)('workforce.people.employee.historyNone'),
        rows: [
          if (read.events.isNotEmpty) _Events(read, desk: desk, deployment: deployment, tap: tap),
        ],
      ),
    );
  }
}

class _Events extends StatefulWidget {
  const _Events(this.read, {required this.desk, required this.deployment, this.tap});

  final ({List<Json> events, bool more}) read;
  final WorkforceDesk desk;
  final int deployment;
  final VoidCallback? Function(String? link)? tap;

  @override
  State<_Events> createState() => _EventsState();
}

class _EventsState extends State<_Events> with Acts {
  late List<Json> _events = widget.read.events;
  late bool _more = widget.read.more;

  @override
  void didUpdateWidget(_Events old) {
    super.didUpdateWidget(old);
    if (identical(old.read, widget.read)) return;
    _events = widget.read.events;
    _more = widget.read.more;
  }

  Future<void> _earlier() => act(() async {
    final read = widget.read;
    final next = await historyOf(widget.desk, widget.deployment, earlier: _events.last['seq']);
    // Read again meanwhile: these belong to a line that is no longer here.
    if (!mounted || !identical(read, widget.read)) return;
    setState(() {
      _events = [..._events, ...next.events];
      _more = next.more;
    });
  });

  Map<String, List<Json>> _byDay(BuildContext context) {
    final days = <String, List<Json>>{};
    for (final event in _events) {
      (days[dayOf(context, event['at'])] ??= []).add(event);
    }

    return days;
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      // The day stands once over all that happened on it.
      for (final MapEntry(key: day, value: events) in _byDay(context).entries) ...[
        Padding(
          padding: const EdgeInsets.fromLTRB(16, Space.four, 16, 0),
          child: Semantics(header: true, child: Text(day, style: context.type.titleSmall)),
        ),
        EventLine(events, most: events.length, tap: widget.tap, isOfItsDay: true),
      ],
      if (refusals.isNotEmpty) RefusalNote(refusals),
      if (_more)
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: FootButton(
            Strings.of(context)('workforce.people.employee.earlier'),
            busy ? null : _earlier,
          ),
        ),
    ],
  );
}
