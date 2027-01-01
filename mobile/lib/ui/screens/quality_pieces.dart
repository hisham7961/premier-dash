/// What the page of the data quality is drawn from, and how its findings are put together.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../kit/kit.dart';

/// Worst first. `none` is not here: a check that is well or could not run carries it.
const gradesOfFindings = ['critical', 'high', 'medium', 'low'];

/// One of the API's pairs of languages in the one that is read, or null when it holds nothing. English stands in for an
/// Arabic that is absent: a paragraph in the other language still says what was found, and a blank says nothing.
String? inOneOf(Object? pair, bool isArabic) {
  final map = mapOrNull(pair);
  if (map == null) return null;
  final text = isArabic ? (map['ar'] ?? map['en']) : map['en'];
  final said = text is String ? text.trim() : '';

  return said.isEmpty ? null : said;
}

int _rank(Map<String, dynamic> row) {
  final at = gradesOfFindings.indexOf('${row['severity']}');

  return at < 0 ? gradesOfFindings.length : at;
}

/// One thing to do: a finding, or one cause that was found many times.
class QualityMatter {
  const QualityMatter(this.rows, {required this.name, this.names = const []});

  final List<Map<String, dynamic>> rows;
  final String name;

  /// What each of [rows] is about, where they stand together.
  final List<String> names;

  Map<String, dynamic> get first => rows.first;
  bool get isTogether => rows.length > 1;

  /// Null where it was never graded.
  String? get grade =>
      gradesOfFindings.contains('${first['severity']}') ? '${first['severity']}' : null;

  /// The figures any of [rows] spoils, each once: a table that is missing takes others with it than the next one does.
  List<Map<String, dynamic>> get spoils => {
    for (final row in rows)
      for (final one in listOf(row['affected_figures']).map(mapOf)) '${one['key']}': one,
  }.values.toList();

  Iterable<String> get figures => spoils.map((one) => '${one['key']}');

  /// From so many on they are one matter. Two are read as quickly as they are counted.
  static const _from = 3;

  /// Checks that find one thing once for each model, and say the model within the sentence.
  static const _perModel = {'missing_optional_fields', 'missing_fields'};
  static const _named = {'stale_records', ..._perModel};

  /// What all of [rows] say under [key], or null where one of them says something else.
  Object? shared(String key) =>
      rows.every((row) => '${row[key]}' == '${first[key]}') ? first[key] : null;

  /// Where all of [rows] were found, as far as that is one place.
  Map<String, dynamic> get where => {
    for (final key in const ['dataset', 'company', 'connection']) key: shared(key),
  };

  /// The findings, worst first, with those of one cause as one. Rows of one check, one account and one company, as grave as
  /// each other, stand together where the check says the same of each: the web joins them by the same rule
  /// (`lib/qualityMatters.js`). Here those of one title stand together as well, each by what was found.
  static List<QualityMatter> of(Object? findings, Strings strings) {
    final rows = [for (final row in listOf(findings).whereType<Map>()) row.cast<String, dynamic>()];
    final titles = [
      for (final row in rows) inOneOf(row['title'], strings.isArabic) ?? '${row['check']}',
    ];
    final held = <String, ({String? says, List<Map<String, dynamic>> rows, List<String> names})>{};

    for (final (at, row) in rows.indexed) {
      final title = titles[at];
      final detail = inOneOf(row['detail'], strings.isArabic);
      final model = mapOf(row['evidence'])['model'];
      final cut = title.indexOf(': ');
      final part = _perModel.contains(row['check']) && model is String
          ? (name: model, says: null)
          : detail != null && titles.where((one) => one == title).length >= _from
          ? (name: _sentence(detail), says: title)
          : cut < 1
          ? null
          : (name: title.substring(0, cut), says: title.substring(cut + 2));
      final key = part == null
          ? '$at'
          : [
              row['check'],
              if (part.says != title) ...[row['connection_id'], row['company_id']],
              row['state'],
              row['severity'],
              part.says,
            ].join('|');
      held.putIfAbsent(key, () => (says: part?.says, rows: [], names: []))
        ..rows.add(row)
        ..names.add(part?.name ?? title);
    }

    final matters = [
      for (final one in held.values)
        if (one.rows.length < _from)
          for (final row in one.rows)
            QualityMatter([row], name: inOneOf(row['title'], strings.isArabic) ?? '${row['check']}')
        else
          QualityMatter(
            one.rows,
            names: one.names,
            name: [
              strings.plural(
                'quality.together.${_named.contains(one.rows.first['check']) ? one.rows.first['check'] : 'any'}',
                one.rows.length,
              ),
              ?one.says,
            ].join(': '),
          ),
    ];

    // Each grade keeps the order the server gave.
    return [
      for (var rank = 0; rank <= gradesOfFindings.length; rank++)
        ...matters.where((one) => _rank(one.first) == rank),
    ];
  }
}

/// The first sentence of a long one. An abbreviation ends in a letter of its own and is no end.
String _sentence(String words) =>
    words.length < 140 ? words : words.split(RegExp(r'(?<=[\p{L}\d]{2})\. ', unicode: true)).first;

/// A figure of the house that confirmed faults spoil, with how grave each of its causes is.
typedef SpoiltFigure = ({String key, String name, List<String?> causes});

/// The gravest first, then the one with the most causes.
List<SpoiltFigure> spoiltBy(List<QualityMatter> matters, bool isArabic) {
  final figures = <String, SpoiltFigure>{};
  for (final matter in matters) {
    for (final one in matter.spoils) {
      final name = (isArabic ? one['name_ar'] : null) ?? one['name'];
      figures
          .putIfAbsent('${one['key']}', () => (key: '${one['key']}', name: '$name', causes: []))
          .causes
          .add(matter.grade);
    }
  }
  int rank(SpoiltFigure one) {
    final at = gradesOfFindings.indexOf('${one.causes.first}');

    return at < 0 ? gradesOfFindings.length : at;
  }

  return figures.values.toList()..sort((a, b) {
    final graver = rank(a) - rank(b);

    return graver != 0 ? graver : b.causes.length - a.causes.length;
  });
}

/// The hue of a grade. A low one is drawn open.
Color hueOfGrade(BuildContext context, String? grade) => switch (grade) {
  'critical' || 'high' => context.hues.coral.hue,
  'medium' || 'low' => context.hues.amber.hue,
  _ => context.shades.text3,
};

/// The figures that confirmed faults spoil: a stone for each fault under the name of the figure, as grave as it is coloured.
/// Pressed, a figure leaves only what spoils it in the list.
class SpoiltFigures extends StatelessWidget {
  const SpoiltFigures(this.figures, {super.key, required this.chosen, required this.onChoose});

  final List<SpoiltFigure> figures;
  final String? chosen;
  final ValueChanged<String?> onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = figures.fold(1, (so, one) => math.max(so, one.causes.length));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in figures)
          Semantics(
            button: true,
            selected: one.key == chosen,
            label: '${one.name}: ${strings.plural('quality.together.any', one.causes.length)}',
            onTap: () => onChoose(one.key == chosen ? null : one.key),
            excludeSemantics: true,
            child: InkWell(
              borderRadius: BorderRadius.circular(Corner.mark),
              onTap: () => onChoose(one.key == chosen ? null : one.key),
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 48),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              one.name,
                              style: one.key == chosen
                                  ? context.type.titleSmall
                                  : context.type.bodyMedium,
                            ),
                          ),
                          if (one.key == chosen)
                            Icon(Signs.check, size: 18, color: context.shades.signalInk)
                          else
                            Text(
                              formatsIn(context).count(one.causes.length),
                              style: context.type.bodySmall,
                            ),
                        ],
                      ),
                      SizedBox(
                        height: 8,
                        child: CustomPaint(
                          painter: _Stones(
                            [
                              for (final grade in one.causes)
                                (color: hueOfGrade(context, grade), isOpen: grade == 'low'),
                            ],
                            most: most,
                            isRight: Directionality.of(context) == TextDirection.rtl,
                            isQuiet: chosen != null && one.key != chosen,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

/// The clock and the digits of the language that is read.
Formats formatsIn(BuildContext context) => Formats(Localizations.localeOf(context).languageCode);

typedef _Stone = ({Color color, bool isOpen});

class _Stones extends CustomPainter {
  const _Stones(this.stones, {required this.most, required this.isRight, required this.isQuiet});

  final List<_Stone> stones;
  final int most;
  final bool isRight;
  final bool isQuiet;

  @override
  void paint(Canvas canvas, Size size) {
    const gap = 3.0;
    final wide = (size.width - gap * (most - 1)) / most;
    for (final (at, one) in stones.indexed) {
      final from = at * (wide + gap);
      final rect = RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - from - wide : from, 0, wide, size.height),
        Radius.circular(size.height / 2),
      );
      final color = one.color.withValues(alpha: isQuiet ? 0.4 : 1);
      if (one.isOpen) {
        canvas.drawRRect(
          rect.deflate(0.75),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5
            ..color = color,
        );
      } else {
        canvas.drawRRect(rect, Paint()..color = color);
      }
    }
  }

  @override
  bool shouldRepaint(_Stones old) =>
      '$stones' != '${old.stones}' ||
      most != old.most ||
      isRight != old.isRight ||
      isQuiet != old.isQuiet;
}

/// What the checks came to: a bead for each finding, heaped by its state. The heap that is pressed is the one read below.
typedef Heap = ({String key, String name, int count, List<String?> grades});

class FoundHeaps extends StatelessWidget {
  const FoundHeaps(this.heaps, {super.key, required this.chosen, required this.onChoose});

  final List<Heap> heaps;
  final String chosen;
  final ValueChanged<String> onChoose;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      // Two beside each other once the letters are large: a name is not broken.
      final across = MediaQuery.textScalerOf(context).scale(10) > 12 ? 2 : heaps.length;
      final wide = (room.maxWidth - Space.one * (across - 1)) / across;
      final most = heaps.fold(1, (so, one) => math.max(so, one.count));

      return Wrap(
        spacing: Space.one,
        runSpacing: Space.one,
        children: [
          for (final one in heaps) SizedBox(width: wide, child: _heap(context, one, most)),
        ],
      );
    },
  );

  Widget _heap(BuildContext context, Heap one, int most) {
    final isChosen = one.key == chosen;
    final count = formatsIn(context).count(one.count);

    return Semantics(
      button: true,
      selected: isChosen,
      label: '${one.name}: $count',
      onTap: () => onChoose(one.key),
      excludeSemantics: true,
      child: Material(
        color: isChosen ? context.hues.track : Colors.transparent,
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => onChoose(one.key),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(Space.two, Space.two, Space.two, Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  height: 52,
                  width: double.infinity,
                  child: CustomPaint(
                    painter: _Beads(
                      [
                        for (final grade in one.grades)
                          (
                            color: switch (one.key) {
                              'healthy' => context.hues.teal.hue,
                              'unknowns' => context.shades.text3,
                              _ => hueOfGrade(context, grade),
                            },
                            isOpen: one.key == 'unknowns' || grade == 'low',
                          ),
                      ],
                      most: most,
                      isRight: Directionality.of(context) == TextDirection.rtl,
                    ),
                  ),
                ),
                const SizedBox(height: Space.two),
                Text(count, textDirection: TextDirection.ltr, style: context.type.titleMedium),
                Text(one.name, style: isChosen ? context.type.labelMedium : context.type.bodySmall),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Beads extends CustomPainter {
  const _Beads(this.beads, {required this.most, required this.isRight});

  final List<_Stone> beads;
  final int most;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    // As large as the fullest heap leaves them, and the same in all of them.
    var high = 4;
    double step() => size.height / high;
    while ((most / high).ceil() * step() > size.width && high < 16) {
      high++;
    }
    final full = (size.width / step()).floor() * high;
    for (final (at, one) in beads.take(full).indexed) {
      final x = (at ~/ high + 0.5) * step();
      final centre = Offset(isRight ? size.width - x : x, size.height - (at % high + 0.5) * step());
      final paint = Paint()..color = one.color;
      if (one.isOpen) {
        canvas.drawCircle(
          centre,
          step() * 0.36 - 0.5,
          paint
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.25,
        );
      } else {
        canvas.drawCircle(centre, step() * 0.38, paint);
      }
    }
  }

  @override
  bool shouldRepaint(_Beads old) =>
      '$beads' != '${old.beads}' || most != old.most || isRight != old.isRight;
}
