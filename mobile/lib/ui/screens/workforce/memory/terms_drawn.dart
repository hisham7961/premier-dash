/// How long things are kept, as a way: the days they hold, then the days their text still stands once they ended,
/// hatched where it goes by itself. Kinds with the same terms share one drawing and stand under it by name.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import 'memory_words.dart';

class TermsDrawn extends StatelessWidget {
  const TermsDrawn(this.terms, {super.key, required this.changeOf});

  /// `[{kind, by_rule, may_be_by_rule, stays_days, forget_after_days}]`.
  final List<Json> terms;

  /// The change of one kind, or null for a reader who may not agree on terms.
  final PageAct? Function(Json one) changeOf;

  @override
  Widget build(BuildContext context) {
    final groups = <(Object?, Object?), List<Json>>{};
    for (final one in terms) {
      (groups[(one['stays_days'], one['forget_after_days'])] ??= []).add(one);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (at, some) in groups.values.indexed)
          Tile(
            rank: at == 0 ? Rank.lead : Rank.usual,
            title: at == 0 ? memorySay(Strings.of(context), 'parts.terms') : null,
            child: Builder(builder: (context) => _group(context, some, isFirst: at == 0)),
          ),
      ],
    );
  }

  Widget _group(BuildContext context, List<Json> some, {required bool isFirst}) {
    final strings = Strings.of(context);
    final (stays, forget) = (some.first['stays_days'], some.first['forget_after_days']);
    final teal = context.hues.teal.hue;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    String word(String key) => memorySay(strings, 'terms.$key');
    String days(Object? n, String none) =>
        n is num ? strings.plural('workforce.memory.terms.days', n.toInt()) : word(none);
    Widget stretch(String name, String said, {required bool isWhole}) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Container(
          height: 28,
          margin: const EdgeInsets.only(bottom: Space.two),
          decoration: bead(context, isWhole ? teal : null, edge: isWhole ? null : teal, width: 2),
        ),
        Text(name, style: quiet),
        Text(said, style: context.type.titleLarge),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            Expanded(flex: 3, child: stretch(word('stays'), days(stays, 'noEnd'), isWhole: true)),
            Expanded(
              flex: 2,
              child: stretch(word('forget'), days(forget, 'noForget'), isWhole: false),
            ),
          ],
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final entry in {
              for (final one in some) _entersOf(strings, one): one['by_rule'] == true,
            }.entries) ...[
              // Who lets them in is said once over those it is true of.
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: Row(
                  spacing: Space.three,
                  children: [
                    SignMark(entry.value ? Signs.robot : Signs.personCheck, size: 30),
                    Expanded(child: Text(entry.key, style: context.type.titleSmall)),
                  ],
                ),
              ),
              for (final one in some)
                if (_entersOf(strings, one) == entry.key) _kind(context, one),
            ],
          ],
        ),
        if (isFirst) ProseText(word('subtitle'), style: quiet),
      ],
    );
  }

  /// Who lets one of its kind in: always a person, or a rule where that was agreed on.
  static String _entersOf(Strings strings, Json one) {
    String word(String key) => memorySay(strings, 'terms.$key');

    return one['may_be_by_rule'] != true
        ? word('never')
        : '${word('byRule')}: ${amidLine(word(one['by_rule'] == true ? 'yes' : 'no'))}';
  }

  Widget _kind(BuildContext context, Json one) {
    final name = memoryWord(Strings.of(context), 'kind', one['kind']);
    final change = changeOf(one);

    return EntryRow(
      name: name,
      figure: change == null
          ? null
          : MergeSemantics(
              child: Semantics(
                label: name,
                child: WordLink(change.label, onPressed: () => change.form!(context)),
              ),
            ),
    );
  }
}
