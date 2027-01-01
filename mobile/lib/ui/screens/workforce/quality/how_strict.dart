/// How strictly results are looked at, drawn as stairs: for each kind of work and each risk how high it goes from the
/// checks alone to a qualified person, with how many of a hundred are drawn for a second look under the risks.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;
import 'quality_words.dart';

const risksOfWork = ['routine', 'moderate', 'sensitive'];

/// What holds for some kinds of work: their names, and by risk who looks (a word of the server) and how many of a
/// hundred are drawn.
typedef HowStrict = ({List<String> names, Map<String, Json?> look, Map<String, num?> sample});

/// Kinds of work under the same rule are one line.
List<HowStrict> strictnessOf(Strings strings, List<Json> holds) {
  final lines = <String, HowStrict>{};
  for (final one in holds) {
    final (look, sample) = (mapOf(one['look']), mapOf(one['sample']));
    final rule = [for (final risk in risksOfWork) '${mapOf(look[risk])['code']} ${sample[risk]}']
        .join('|');
    (lines[rule] ??= (
      names: [],
      look: {for (final risk in risksOfWork) risk: mapOrNull(look[risk])},
      sample: {for (final risk in risksOfWork) risk: sample[risk] as num?},
    )).names.add(saidIn(strings, one) ?? '');
  }

  return lines.values.toList();
}

class StrictStairs extends StatelessWidget {
  const StrictStairs(this.lines, {super.key, required this.levels});

  final List<HowStrict> lines;

  /// From the least to the most, in the words of the server.
  final List<Json> levels;

  int _of(Json? level) => levels.indexWhere((one) => one['code'] == level?['code']) + 1;

  static String _risk(Strings strings, String risk) => strings('workforce.parts.risk.$risk');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final samples = {
      for (final one in lines) [for (final risk in risksOfWork) one.sample[risk]].join(' '),
    };
    Widget across(Widget Function(String risk) of) => Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [for (final risk in risksOfWork) Expanded(child: of(risk))],
    );
    Widget drawn(HowStrict one) => across(
      (risk) => one.sample[risk] == null
          ? const SizedBox.shrink()
          : Text(
              isolated('${countOf(context, one.sample[risk])}%'),
              style: FigureSize.head.style(context),
            ),
    );
    String heard(HowStrict one) => [
      formatsOf(context).list(one.names),
      for (final risk in risksOfWork)
        together(strings, [
          '${_risk(strings, risk)}: ${saidIn(strings, one.look[risk]) ?? ''}',
          if (one.sample[risk] case final many?)
            qualitySay(strings, 'rules.drawn', {'n': countOf(context, many)}),
        ]),
    ].join('. ');
    final used = {
      for (final one in lines)
        for (final risk in risksOfWork) _of(one.look[risk]),
    }..remove(0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        ExcludeSemantics(child: across((risk) => Text(_risk(strings, risk), style: quiet))),
        for (final one in lines)
          Semantics(
            label: heard(one),
            excludeSemantics: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(formatsOf(context).list(one.names), style: context.type.titleSmall),
                across(
                  (risk) => _of(one.look[risk]) == 0
                      ? const SizedBox(height: _Stairs.high)
                      : _Stairs(_of(one.look[risk]), of: levels.length),
                ),
                if (samples.length > 1 && one.sample.values.any((many) => many != null)) ...[
                  Text(qualitySay(strings, 'rules.sample'), style: quiet),
                  drawn(one),
                ],
              ],
            ),
          ),
        // How many are drawn is mostly the same for every kind of work, and is then said once.
        if (samples.length == 1 && lines.first.sample.values.any((one) => one != null))
          ExcludeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(qualitySay(strings, 'rules.sample'), style: quiet),
                drawn(lines.first),
              ],
            ),
          ),
        // What each height means.
        ExcludeSemantics(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final (at, one) in levels.indexed)
                if (used.contains(at + 1))
                  Row(
                    spacing: Space.three,
                    children: [
                      SizedBox(width: 44, child: _Stairs(at + 1, of: levels.length, isKey: true)),
                      Expanded(child: Text(saidIn(strings, one) ?? '', style: quiet)),
                    ],
                  ),
            ],
          ),
        ),
      ],
    );
  }
}

/// So many steps out of so many. From the third on a person looks.
class _Stairs extends StatelessWidget {
  const _Stairs(this.step, {required this.of, this.isKey = false});

  final int step;
  final int of;
  final bool isKey;

  static const double high = 40;

  @override
  Widget build(BuildContext context) {
    final tall = isKey ? high / 2 : high;
    final hue = step > 2 ? context.hues.orchid : context.hues.sky;

    return SizedBox(
      height: tall,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: isKey ? 2 : Space.one,
        children: [
          for (var at = 1; at <= of; at++)
            Expanded(
              child: SizedBox(
                height: tall * at / of,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: at <= step ? hue.hue : context.hues.track,
                    borderRadius: BorderRadius.circular(isKey ? 2 : Corner.mark),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
