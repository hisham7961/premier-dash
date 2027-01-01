/// The months of a year of a company's books, drawn and told: which year is looked at, the months that
/// say the same as one line, and what came in and went out in each of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import 'act_sheet.dart' show formatsOf;

/// The year that is looked at, and the way to another one.
class YearPick extends StatelessWidget {
  const YearPick({super.key, required this.year, required this.years, required this.onYear});

  /// Null where the server names no other year to look at.
  static Widget? among(Json meta, ValueChanged<int> onYear) => switch (listOf(meta['years'])) {
    final years when years.length > 1 => YearPick(
      year: countOf(meta['year']),
      years: [for (final one in years) countOf(one)],
      onYear: onYear,
    ),
    _ => null,
  };

  final int year;
  final List<int> years;
  final ValueChanged<int> onYear;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final says = strings('legal.books.months.year');

    return ScopePick(
      label: says,
      value: '$year',
      onTap: () async {
        final chosen = await showChoiceSheet<int>(
          context,
          title: says,
          value: year,
          choices: [for (final one in years) (one, '$one', null)],
        );
        if (chosen != null && chosen != year) onYear(chosen);
      },
    );
  }
}

/// Months that follow each other and say the same, kept together in the order they came in.
List<List<Json>> runsOf(List<Json> months, Object? Function(Json month) says) {
  final runs = <List<Json>>[];
  Object? last;
  for (final month in months) {
    final now = says(month);
    if (runs.isNotEmpty && now != null && now == last) {
      runs.last.add(month);
    } else {
      runs.add([month]);
    }
    last = now;
  }

  return runs;
}

/// What a run of months is called: one by its name, several by the first and the last of them.
String runName(BuildContext context, List<Json> run) {
  final names = [for (final one in run) '${one['month']}']..sort();

  return names.length == 1
      ? formatsOf(context).bucket('${names.single}-01', 'month')
      : formatsOf(context).monthRange(names.first, names.last);
}

/// The year with what came in over the line and what went out under it, a place for each month: hatched
/// where nobody has said anything, an outline where the month is not over. The finger reads a month.
class CameAndWent extends StatefulWidget {
  const CameAndWent(this.months, {super.key, required this.says, required this.tells});

  /// As the server sends them, in any order.
  final List<Json> months;
  final String says;

  /// What a month came to, or how it stands.
  final String Function(Json month) tells;

  @override
  State<CameAndWent> createState() => _CameAndWentState();
}

class _CameAndWentState extends State<CameAndWent> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final months = [...widget.months]
      ..sort((one, other) => '${one['month']}'.compareTo('${other['month']}'));
    final at = _at == null || _at! >= months.length ? null : _at;
    String named(Json one) => formats.bucket('${one['month']}-01', 'month');
    final quiet = context.type.labelSmall?.copyWith(color: context.shades.text2);

    return Drawing(
      says: widget.says,
      hasTable: false,
      rows: [for (final one in months) (named(one), widget.tells(one))],
      readout: at == null
          ? Padding(
              padding: const EdgeInsetsDirectional.only(top: Space.two),
              child: DrawingKey([
                (strings('legal.books.months.in'), context.hues.violet.hue),
                (strings('legal.books.months.out'), context.hues.coral.hue),
              ]),
            )
          : Readout(
              named(months[at]),
              Text(widget.tells(months[at]), style: context.type.titleSmall),
            ),
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            Finger(
              count: months.length,
              chosen: at,
              onChoose: (index) => setState(() => _at = index),
              child: CustomPaint(
                painter: _Year(context, months, at),
                size: const Size(double.infinity, 112),
              ),
            ),
            ExcludeSemantics(
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  for (final end in {months.first, months.last})
                    Text(formats.bucketShort('${end['month']}-01', 'month'), style: quiet),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

double? _amount(Object? metric) {
  final one = Metric.from(metric);

  return metric != null && one.isAvailable ? double.tryParse('${one.raw}') : null;
}

class _Year extends Painted {
  _Year(super.context, List<Json> months, this.at)
    : months = [
        for (final one in months)
          (
            state: '${one['state']}',
            came: _amount(one['income'])?.abs(),
            went: _amount(one['expenses'])?.abs(),
          ),
      ];

  final List<({String state, double? came, double? went})> months;
  final int? at;

  @override
  List<Object?> get drawn => [at, ...months];

  @override
  void paint(Canvas canvas, Size size) {
    double most(double? Function(({String state, double? came, double? went})) of) =>
        months.fold(0, (most, one) => (of(one) ?? 0) > most ? of(one)! : most);
    final (up, down) = (most((one) => one.came), most((one) => one.went));
    const least = 12.0;
    final room = size.height - 2 * least - 2;
    final all = up + down;
    final over = all == 0 ? room / 2 : room * up / all;
    final floor = least + over;
    final wide = size.width / months.length;
    const gap = 5.0;

    for (final (index, one) in months.indexed) {
      final (from, until) = (index * wide + gap / 2, (index + 1) * wide - gap / 2);
      Color shown(Color color) =>
          color.withValues(alpha: color.a * (at != null && at != index ? 0.4 : 1));
      if (one.came == null && one.went == null) {
        final bed = RRect.fromRectAndRadius(
          Rect.fromLTRB(from, floor - least, until, floor + least + 2),
          const Radius.circular(6),
        );
        if (one.state == 'unknown') {
          notYet(canvas, bed, color: shown(hues.amber.hue));
        } else {
          canvas.drawRRect(
            bed.deflate(0.75),
            Paint()
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5
              ..color = shown(shades.text3),
          );
        }
        continue;
      }
      void post(double? amount, double most, double span, {required bool isUp}) {
        final tall = amount == null || most == 0 ? 0.0 : span * amount / most;
        final high = tall < 3 ? 3.0 : tall;
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            isUp
                ? Rect.fromLTRB(from, floor - high, until, floor)
                : Rect.fromLTRB(from, floor + 2, until, floor + 2 + high),
            Radius.circular(high < 8 ? 1.5 : 5),
          ),
          Paint()
            ..color = shown(tall == 0 ? shades.text3 : (isUp ? hues.violet.hue : hues.coral.hue)),
        );
      }

      post(one.came, up, over, isUp: true);
      post(one.went, down, room - over, isUp: false);
    }
  }
}
