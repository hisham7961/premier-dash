/// What one file holds, as the file itself: a stroke for its lines, by what becomes of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated, readersEdge;
import '../../legal/act_sheet.dart' show formatsOf;
import '../area_screen.dart' show countOf;
import 'file_words.dart';

typedef _Part = ({String key, int count, bool isCounted});

/// The black piece: what the file is, how many lines were read and what becomes of each. Before it is taken in, a line
/// that is neither there already nor left out stands as an outline and without a figure: the server counts it only then.
class FileLines extends StatelessWidget {
  const FileLines(this.file, {super.key, this.grip});

  final Json file;
  final Cuts? grip;

  /// What was found in it while it waits. Once it went in, the server has counted each line by what became of it.
  static Json _seenOf(Json file) =>
      countOf(mapOf(file['rows'])['read']) > 0 ? const {} : mapOf(file['seen']);

  static List<_Part> _partsOf(Json file) {
    final seen = _seenOf(file);
    final rows = mapOf(file['rows']);
    _Part part(String key, Object? count) => (key: key, count: countOf(count), isCounted: true);
    if (seen.isEmpty) {
      return [
        for (final key in const ['fresh', 'changed', 'same', 'older', 'refused'])
          if (countOf(rows[key]) > 0) part(key, rows[key]),
      ];
    }
    final there = countOf(seen['there']);
    final refused = countOf(seen['refused']);
    final rest = countOf(seen['read']) - there - refused;

    return [
      if (rest > 0) (key: 'rest', count: rest, isCounted: false),
      if (there > 0) part('same', there),
      if (refused > 0) part('refused', refused),
    ];
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    title:
        nameOf(Strings.of(context), file['kind']) ??
        Strings.of(context)('enterprise.files.file.holds'),
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        String t(String key, [Map<String, Object?>? args]) =>
            strings('enterprise.files.file.$key', args);
        final seen = _seenOf(file);
        final rows = mapOf(file['rows']);
        final read = countOf(seen.isEmpty ? rows['read'] : seen['read']);
        final parts = _partsOf(file);
        final gone = countOf(rows['gone']);
        final isUnseen = file['may_read'] == false;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(
              isolated('${file['name']}'),
              style: context.type.titleLarge,
              textAlign: readersEdge(context),
            ),
            Text(
              [
                isolated('${mapOf(file['source'])['name'] ?? ''}'),
                formats.facts([
                  daysHeld(context, file),
                  if (file['account'] case final String hint)
                    t('accountEnding', {'hint': isolated(hint)}),
                ]),
              ].where((line) => line.isNotEmpty).join('\n'),
            ),
            if (isUnseen) Text(t('notYours')),
            if (read == 0 && !isUnseen && !isUnderWay(file)) Text(t('unread')),
            if (read > 0) ...[
              MergeSemantics(
                child: Row(
                  spacing: Space.three,
                  children: [
                    Digits(Decimal.tryParse(read), style: FigureSize.lead.style(context)),
                    Expanded(child: Text(t('rows.read'), style: context.type.titleSmall)),
                  ],
                ),
              ),
              LayoutBuilder(
                builder: (context, room) {
                  final most = (room.maxWidth / 7).floor() * 2;
                  final each = (read / most).ceil();

                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      ExcludeSemantics(
                        child: SizedBox(
                          height: read / each > most / 2 ? 72 : 40,
                          width: double.infinity,
                          child: CustomPaint(
                            painter: _Strokes(
                              context,
                              parts,
                              each,
                              isGone: gone >= read,
                              isTurned: Directionality.of(context) == TextDirection.rtl,
                            ),
                          ),
                        ),
                      ),
                      if (each > 1)
                        Text(
                          t('stroke', {'n': formats.count(each)}),
                          style: context.type.bodySmall,
                        ),
                    ],
                  );
                },
              ),
              for (final one in [
                ...parts,
                if (gone > 0) (key: 'gone', count: gone, isCounted: true),
              ])
                EntryRow(
                  lead: HueMark(_hueOf(one.key)),
                  name: t(one.isCounted ? 'rows.${one.key}' : one.key),
                  figureText: one.isCounted ? formats.count(one.count) : null,
                  under: one.isCounted ? null : t('ahead'),
                ),
            ],
            AboveGrip(grip),
          ],
        );
      },
    ),
  );
}

HueStep Function(Spectrum) _hueOf(String key) => switch (key) {
  'fresh' => (hues) => hues.teal,
  'changed' => (hues) => hues.sky,
  'rest' => (hues) => hues.lime,
  'refused' => (hues) => hues.coral,
  _ => (hues) => hues.mute,
};

class _Strokes extends Painted {
  _Strokes(super.context, this.parts, this.each, {required this.isTurned, required this.isGone});

  /// All of it was taken back: no stroke has a hue any more.
  final bool isGone;

  final bool isTurned;

  final List<_Part> parts;

  /// The lines one stroke stands for.
  final int each;

  @override
  List<Object?> get drawn => [...parts, each, isTurned, isGone];

  @override
  void paint(Canvas canvas, Size size) {
    final strokes = [
      for (final one in parts)
        for (var nth = 0; nth < (one.count / each).ceil(); nth += 1) one.key,
    ];
    if (strokes.isEmpty) return;
    final lines = size.height > 40 ? 2 : 1;
    final across = (strokes.length / lines).ceil();
    final pitch = (size.width / across).clamp(0.0, 22.0);
    final wide = pitch * 0.55;
    const high = 32.0;
    for (final (nth, key) in strokes.indexed) {
      final at = nth % across;
      // A file has no days: its lines follow the reading.
      final left = isTurned ? size.width - pitch * at - wide : pitch * at;
      final box = RRect.fromRectAndRadius(
        Rect.fromLTWH(left, 2 + (nth ~/ across) * (high + 4), wide, high),
        Radius.circular(wide / 2),
      );
      final colour = (isGone ? hues.mute : _hueOf(key)(hues)).hue;
      canvas.drawRRect(
        key == 'rest' ? box.deflate(1) : box,
        Paint()
          ..color = colour
          ..style = key == 'rest' ? PaintingStyle.stroke : PaintingStyle.fill
          ..strokeWidth = 1.5,
      );
    }
  }
}
