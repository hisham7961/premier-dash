/// Who looked or was told, day by day and the last first: the hour, what was asked, what was told of it, by whom and
/// through whom. The same look again right after is one row with how often and since when.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../studio/step_asks.dart' show ownWords;
import 'memory_words.dart';

/// What was told before the others are only counted.
const _first = 3;

typedef _Look = ({Json row, int times, Object? since});

class ReadsByDay extends StatelessWidget {
  const ReadsByDay(this.reads, {super.key, required this.open});

  /// Lines of `GET knowledge/reads`, the last first.
  final List<Json> reads;
  final VoidCallback? Function(Object? id) open;

  static bool _isSame(Json a, Json b) {
    String told(Json one) => [
      one['purpose'],
      one['about'],
      mapOf(one['by'])['name'],
      mapOf(one['through'])['id'],
      for (final item in rowsOf(one['items'])) '${item['kind']} ${item['id']}',
    ].join('\n');

    return told(a) == told(b);
  }

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    final days = <String, List<_Look>>{};
    for (final one in reads) {
      final looks = days[formats.date(one['at'] as String?)] ??= [];
      final last = looks.lastOrNull;
      if (last != null && _isSame(last.row, one)) {
        looks.last = (row: last.row, times: last.times + 1, since: one['at']);
      } else {
        looks.add((row: one, times: 1, since: one['at']));
      }
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final MapEntry(key: day, value: looks) in days.entries)
          RowPanel(
            title: day,
            children: [for (final look in looks) _LookedAt(look, open: open)],
          ),
      ],
    );
  }
}

/// One look. What was told is named in one line, and opens to the way to each; a look at one thing leads there at once.
class _LookedAt extends StatelessWidget {
  const _LookedAt(this.look, {required this.open});

  final _Look look;
  final VoidCallback? Function(Object? id) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (:row, :times, :since) = look;
    final comma = strings.isArabic ? '، ' : ', ';
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'reads.$key', args);
    String hour(Object? at) => isolated(formats.time(at as String?));
    final items = rowsOf(row['items']);
    final named = {
      for (final item in items)
        if (item['kind'] == 'knowledge' && item['id'] != null)
          item['id']: switch (item['about']) {
            final String about => isolated(about),
            _ => memorySay(strings, 'list.removed'),
          },
    };
    // What came from a record is no item of the memory, and what stays closed is told by its number alone.
    final others = {
      'records': items.where((item) => item['kind'] != 'knowledge').length,
      'closed': items.where((item) => item['kind'] == 'knowledge' && item['id'] == null).length,
    };
    final through = mapOrNull(row['through']);
    final asked = row['about'] as String?;
    final purpose = word('purposes.${row['purpose']}');
    final isShort = named.length > _first + 1;
    final name = asked == null ? purpose : isolated(asked);
    final about = [
      if (asked != null) purpose,
      isolated('${mapOf(row['by'])['name'] ?? memorySay(strings, 'item.nobody')}'),
      if (through != null)
        amidLine(word('through', {'name': isolated(ownWords(strings, through) ?? '')})),
      if (times > 1)
        hour(since) == hour(row['at'])
            ? strings.plural('workforce.memory.reads.often', times)
            : strings.plural('workforce.memory.reads.again', times, {'at': hour(since)}),
    ].join(comma);
    final told = ProseText(
      [
        [
          ...isShort ? named.values.take(_first) : named.values,
          for (final MapEntry(:key, :value) in others.entries)
            if (value > 0) strings.plural('workforce.memory.reads.$key', value),
          if (items.isEmpty) word('nothing'),
        ].join(comma),
        if (isShort) strings.plural('workforce.memory.reads.more', named.length - _first),
      ].join(' '),
      style: context.type.bodyMedium,
    );

    return named.length > 1
        ? FoldRow(
            name: name,
            about: about,
            figureText: hour(row['at']),
            beneath: told,
            isBeneathKept: false,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final MapEntry(key: id, value: name) in named.entries)
                  switch (open(id)) {
                    final open? => WordLink.on(name, onPressed: open),
                    _ => NameText(name),
                  },
                for (final MapEntry(:key, :value) in others.entries)
                  if (value > 0) Text(strings.plural('workforce.memory.reads.$key', value)),
              ],
            ),
          )
        : EntryRow(
            name: name,
            about: about,
            figureText: hour(row['at']),
            beneath: told,
            onTap: named.isEmpty ? null : open(named.keys.single),
          );
  }
}
