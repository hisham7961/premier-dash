/// What the page of what the employees may do is made of: the levels as steps one stands on, the rules that narrow them,
/// and what is lent for a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../people/team_now.dart' show Portraits;
import 'approval_parts.dart' show NamedBeads;
import 'gov_words.dart';

/// The four levels as steps. The one that is stood on tells underneath who works there and what it adds: what they begin
/// by themselves is filled, what they do when asked an outline. An act a rule narrows carries the sign of that rule.
class LevelsToStandOn extends StatefulWidget {
  const LevelsToStandOn(this.now, {super.key, required this.tap, this.grip});

  final Json now;
  final VoidCallback? Function(String link) tap;
  final Cuts? grip;

  @override
  State<LevelsToStandOn> createState() => _LevelsToStandOnState();
}

class _LevelsToStandOnState extends State<LevelsToStandOn> {
  /// Null until somebody chose: the highest at which anybody works.
  int? _chosen;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: widget.grip,
    child: Builder(builder: _inside),
  );

  Widget _inside(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'levels.$key', args);
    final levels = rowsOf(widget.now['levels']);
    final acts = rowsOf(widget.now['acts']);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    if (levels.isEmpty) return Headline(t('title'));

    final one =
        levels.where((its) => its['level'] == _chosen).firstOrNull ??
        levels.where((its) => rowsOf(its['employees']).isNotEmpty).lastOrNull ??
        levels.last;
    final staff = rowsOf(one['employees']);
    // Which rule of this office holds for an act, said with the act.
    final ruled = {
      for (final rule in rowsOf(widget.now['policies']))
        mapOf(rule['act'])['key']: [
          amidLine(nameIn(strings, rule['rule'])),
          // It holds for one department, brand, activity or class of data, and the act stands open for the rest.
          if (const ['department', 'brand', 'activity', 'data'].any((key) => rule[key] != null))
            t('inPart'),
        ].join(' '),
    };
    List<String> from(String key) => [
      for (final act in acts)
        if (act[key] == one['level'])
          switch (ruled[act['key']]) {
            final String rule => '${nameIn(strings, act)}: $rule',
            null => nameIn(strings, act) ?? '',
          },
    ];
    final onlyAsked = [
      for (final act in acts)
        if (act['by_itself_from'] == null) act,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        Headline(t('title')),
        _steps(context, levels, one),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            // With its number: the note under it and a request for approval call a level by that.
            Text(
              '${one['level']}. ${nameIn(strings, one) ?? ''}',
              style: FigureSize.high.words(context),
            ),
            Text(
              inLanguage(strings, one['says'], one['says_ar']) ?? '',
              style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
            ),
          ],
        ),
        if (staff.isEmpty)
          Text(t('nobody'), style: quiet)
        else
          Semantics(
            label: t('who'),
            container: true,
            child: Portraits(
              staff,
              open: (link) => link == null ? null : widget.tap(link.split('?').first),
            ),
          ),
        for (final (label, key, isOwn) in const [
          ('itself', 'by_itself_from', true),
          ('asked', 'from', false),
        ])
          if (from(key) case final many when many.isNotEmpty)
            NamedBeads(t(label), many, hue: isOwn ? context.hues.sky : null),
        if (onlyAsked.isNotEmpty)
          Text(t('onlyAsked', {'acts': namesIn(context, onlyAsked)}), style: quiet),
        Padding(
          padding: EdgeInsetsDirectional.only(end: widget.grip?.bottomEnd?.width ?? 0),
          child: Text(t('note'), style: quiet),
        ),
      ],
    );
  }

  Widget _steps(BuildContext context, List<Json> levels, Json chosen) {
    final strings = Strings.of(context);
    final sky = context.hues.sky;

    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      spacing: Space.one,
      children: [
        for (final (index, one) in levels.indexed)
          Expanded(
            child: Semantics(
              button: true,
              selected: identical(one, chosen),
              label: [
                '${one['level']}. ${nameIn(strings, one)}',
                strings.plural('workforce.parts.rest.employees', rowsOf(one['employees']).length, {
                  'n': '${rowsOf(one['employees']).length}',
                }),
              ].join(strings.isArabic ? '، ' : ', '),
              excludeSemantics: true,
              onTap: () => setState(() => _chosen = one['level'] as int?),
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => setState(() => _chosen = one['level'] as int?),
                child: Column(
                  spacing: Space.one,
                  children: [
                    Text(
                      '${rowsOf(one['employees']).length}',
                      style: context.type.titleSmall?.copyWith(
                        color: identical(one, chosen) ? context.shades.text : context.shades.text2,
                      ),
                    ),
                    Container(
                      constraints: BoxConstraints(minHeight: 44.0 + index * 22),
                      alignment: AlignmentDirectional.bottomStart,
                      padding: const EdgeInsets.all(Space.two),
                      decoration: bead(
                        context,
                        identical(one, chosen)
                            ? sky.hue
                            : context.shades.text.withValues(alpha: 0.12),
                        corner: Corner.small,
                      ),
                      // With large letters a name of one word grows smaller and is never broken in two.
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        alignment: AlignmentDirectional.bottomStart,
                        child: Text(
                          nameIn(strings, one) ?? '',
                          style: context.type.bodySmall?.copyWith(
                            color: identical(one, chosen) ? sky.on : context.shades.text,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }
}

/// Words that somebody wrote, in their own direction, at the edge where the reader begins.
class Because extends StatelessWidget {
  const Because(this.words, {super.key});

  final Object? words;

  @override
  Widget build(BuildContext context) => switch (words) {
    final String said when said.isNotEmpty => Text(
      isolateFiguresInProse(said),
      textDirection: directionOf(said),
      textAlign: readersEdge(context),
      style: context.type.bodyMedium,
    ),
    _ => const SizedBox.shrink(),
  };
}

/// One rule: the act, what holds for it as its sign and word, whom it is for where that is not everybody, and why.
class RuleRow extends StatelessWidget {
  const RuleRow({
    super.key,
    required this.act,
    required this.rule,
    required this.isForbidden,
    required this.lines,
    required this.because,
    this.onEnd,
  });

  final String act;
  final String rule;
  final bool isForbidden;
  final List<String> lines;
  final List<Object?> because;
  final PageAct? onEnd;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.three,
    children: [
      Padding(
        padding: const EdgeInsets.only(top: Space.one),
        child: Icon(isForbidden ? Signs.ban : Signs.shield, size: 20),
      ),
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(act, style: context.type.titleMedium),
            Text(rule, style: context.type.titleSmall),
            for (final one in because) Because(one),
            for (final one in lines)
              Text(one, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
            if (onEnd case final act?) ActBar(first: act, firm: false),
          ],
        ),
      ),
    ],
  );
}

/// How much of the time something was lent for is left. Nothing is filled while it was only asked for.
class TimeLeft extends StatelessWidget {
  const TimeLeft({super.key, required this.from, required this.until});

  final Object? from;
  final Object? until;

  @override
  Widget build(BuildContext context) {
    final (begun, ends) = (DateTime.tryParse('$from'), DateTime.tryParse('$until'));
    final whole = begun == null || ends == null ? 0 : ends.difference(begun).inMinutes;
    final left = whole <= 0
        ? 0.0
        : (ends!.difference(DateTime.now()).inMinutes / whole).clamp(0.0, 1.0);

    return ExcludeSemantics(
      child: SizedBox(
        height: 8,
        child: DecoratedBox(
          decoration: begun == null
              ? bead(context, null, edge: context.shades.text)
              : bead(context, context.shades.text.withValues(alpha: 0.2)),
          child: FractionallySizedBox(
            alignment: AlignmentDirectional.centerStart,
            widthFactor: left,
            child: DecoratedBox(decoration: bead(context, context.shades.text)),
          ),
        ),
      ),
    );
  }
}
