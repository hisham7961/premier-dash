/// The history of a company under its days: one thread from the latest day down, a bead on it for each thing
/// that happened, in the hue of its kind.
library;

import 'package:flutter/foundation.dart' show listEquals;
import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart' show countedOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show LeadsOn;

/// Each kind of record has one hue, on the black piece and on the thread; the web has the same ones.
HueStep Function(Spectrum hues) hueOfKind(String kind) => switch (kind) {
  'consultation' => (hues) => hues.orchid,
  'letter' => (hues) => hues.azure,
  'decision' => (hues) => hues.violet,
  'filing' => (hues) => hues.amber,
  'paper' => (hues) => hues.mute,
  'review' => (hues) => hues.teal,
  _ => (hues) => hues.sky,
};

/// Whether every line that says the same thing happened has the day it was recorded here for its own.
bool _isAlwaysEntered(List<Json> rows, Object? what) => rows
    .where((row) => mapOf(row['what'])['en'] == what)
    .every((row) => row['day_is'] == 'recorded');

/// Which lines stand under the day they were recorded here and not under one of their own, said once for all of them.
String? enteredHere(Strings strings, List<Json> rows) {
  final whats = <String>{
    for (final row in rows)
      if (row['day_is'] == 'recorded' && _isAlwaysEntered(rows, mapOf(row['what'])['en']))
        ?saidOf(strings, row['what']),
  };

  return whats.isEmpty
      ? null
      : countedOf(
          strings,
          strings('legal.workspace.history.entered'),
          together(strings, [...whats]),
        );
}

class HistoryDays extends StatelessWidget {
  const HistoryDays(this.rows, {super.key, required this.open, this.grip});

  final List<Json> rows;
  final VoidCallback? Function(Json row) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final days = <(String, List<Json>)>[];
    for (final row in rows) {
      final on = '${row['on'] ?? ''}';
      if (days.lastOrNull?.$1 != on) days.add((on, []));
      days.last.$2.add(row);
    }

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.five,
        children: [
          for (final (at, (on, lines)) in days.indexed)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (at == 0) BesideGrip(grip, child: _day(context, on)) else _day(context, on),
                _Thread(lines, all: rows, open: open),
              ],
            ),
        ],
      ),
    );
  }

  Widget _day(BuildContext context, String on) => Semantics(
    header: true,
    child: Text(isolated(formatsOf(context).date(on)), style: context.type.titleMedium),
  );
}

/// What happened on one day. Lines one after another that read alike but for the record they open are one line,
/// and the rest of them one press away.
class _Thread extends StatefulWidget {
  const _Thread(this.lines, {required this.all, required this.open});

  final List<Json> lines;
  final List<Json> all;
  final VoidCallback? Function(Json row) open;

  @override
  State<_Thread> createState() => _ThreadState();
}

class _ThreadState extends State<_Thread> {
  /// So many alike are read one by one.
  static const _alike = 3;

  final _opened = <Object?>{};

  static List<Object?> _reading(Json row) => [
    row['kind'],
    mapOf(row['what'])['en'],
    mapOf(row['title'])['en'],
    mapOf(row['detail'])['en'],
    mapOf(row['state'])['en'],
    row['by'],
    row['day_is'],
    row['withheld'],
    row['masked'],
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sets = <List<Json>>[];
    for (final row in widget.lines) {
      final same = sets.lastOrNull;
      if (same != null && listEquals(_reading(same.first), _reading(row))) {
        same.add(row);
      } else {
        sets.add([row]);
      }
    }

    return Stack(
      children: [
        PositionedDirectional(
          start: _Bead.size / 2 - 0.5,
          top: Space.five,
          bottom: Space.five,
          width: 1,
          child: ColoredBox(color: context.shades.line),
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final same in sets) ...[
              for (final row
                  in same.length > _alike && !_opened.contains(same.first['key'])
                      ? same.take(1)
                      : same)
                _line(strings, row),
              if (same.length > _alike && !_opened.contains(same.first['key']))
                Padding(
                  padding: const EdgeInsetsDirectional.only(start: _Bead.size + Space.three),
                  child: LeadsOn.more(
                    strings('legal.compliance.showAll', {
                      'n': formatsOf(context).count(same.length),
                    }),
                    () => setState(() => _opened.add(same.first['key'])),
                  ),
                ),
            ],
          ],
        ),
      ],
    );
  }

  Widget _line(Strings strings, Json row) {
    String said(String key) => strings('legal.workspace.history.$key');
    final isWithheld = row['withheld'] == true;
    final title = saidOf(strings, row['title']);
    final by = row['by'];
    final what = saidOf(strings, row['what']);
    final state = saidOf(strings, row['state']);

    return EntryRow(
      lead: _Bead('${row['kind']}'),
      // What it is about, or why there is no name to read.
      name: switch (title) {
        _ when isWithheld => saidOf(strings, row['note']) ?? '',
        _ when row['masked'] == true => said('masked'),
        final name? => name,
        null => said('untitled'),
      },
      about: together(strings, [
        what != null && state != null ? countedOf(strings, what, amidLine(state)) : what,
        saidOf(strings, row['detail']),
        if (by is String) '${amidLine(said('by'))} ${isolated(by)}',
        if (row['day_is'] == 'recorded' && !_isAlwaysEntered(widget.all, mapOf(row['what'])['en']))
          said('entered'),
      ]),
      onTap: isWithheld ? null : widget.open(row),
    );
  }
}

class _Bead extends StatelessWidget {
  const _Bead(this.kind);

  static const double size = 12;

  final String kind;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: DecoratedBox(decoration: bead(context, hueOfKind(kind)(context.hues).hue)),
  );
}
