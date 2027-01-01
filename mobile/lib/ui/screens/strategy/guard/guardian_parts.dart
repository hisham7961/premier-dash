/// Two parts of a guardian: what it asks, by what came of it, and what came before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart' hide Choice, Statement;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/said.dart';
import 'guard_words.dart';

/// What it asks: one group for each outcome of the last look, with the limits something is told from.
class GuardianQuestions extends StatelessWidget {
  const GuardianQuestions(this.one, {super.key});

  final Json one;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'guardian.$key', args);

  @override
  Widget build(BuildContext context) {
    final checks = rowsOf(mapOrNull(one['latest'])?['checks']);

    (String, Signal, String?) resultOf(Json question) {
      if (question['is_asked'] != true) return (_t(context, 'leftOut'), Signal.none, null);
      if (question['set_aside'] == true) return (_t(context, 'setAside'), Signal.warning, null);

      return switch (checks.where((one) => one['question'] == question['key']).firstOrNull) {
        final check? => (
          sentence(context, check['state_said']) ?? '',
          signalOfCheck(check['state']),
          sentence(context, check['why']),
        ),
        null => (_t(context, 'notLooked'), Signal.none, null),
      };
    }

    String limit(Json one) {
      final name = sentence(context, one['name']) ?? '';
      final said = '$name: ${valueText(Strings.of(context), one['value']) ?? notKnown(context)}';
      final usual = valueText(Strings.of(context), one['usual']);

      return '${one['value']}' == '${one['usual']}' || usual == null
          ? said
          : '$said (${_t(context, 'usual', {'value': usual})})';
    }

    // One group for each outcome: what it found stands open, the others are a line of names each.
    final groups = <String, List<(Json, Signal, String?)>>{};
    for (final question in rowsOf(mapOf(one['settings'])['questions'])) {
      final (words, signal, why) = resultOf(question);
      (groups[words] ??= []).add((question, signal, why));
    }
    final outcomes = groups.entries.toList()
      ..sort((a, b) => _weight(a.value.first.$2).compareTo(_weight(b.value.first.$2)));

    // Questions that came to the same for the same reason and share their limits stand together: a name each, and what
    // they share once under them.
    List<Widget> asked(List<(Json, Signal, String?)> all) {
      final alike = <String, List<String>>{};
      for (final (question, _, why) in all) {
        final limits = rowsOf(question['limits']);
        final shared = [
          ?why,
          limits.isEmpty
              ? _t(context, 'noLimits')
              : together(Strings.of(context), [for (final one in limits) limit(one)]),
        ].join('\n');
        (alike[shared] ??= []).add(sentence(context, question['name']) ?? '');
      }

      return [
        for (final MapEntry(key: shared, value: names) in alike.entries)
          EntryRow(name: names.join('\n'), about: shared),
      ];
    }

    return RowPanel(
      title: _t(context, 'questions'),
      about: _t(context, 'questionsNote'),
      children: [
        // What held the whole look back stands above the questions, which were then not asked.
        for (final held in checks)
          if (held['question'] == null)
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                NewsMark(
                  sentence(context, held['state_said']) ?? '',
                  news: newsOfSignal(signalOfCheck(held['state'])),
                ),
                SaidLines(held['why']),
              ],
            ),
        for (final MapEntry(key: words, value: all) in outcomes)
          FoldRow(
            key: ValueKey('outcome-$words'),
            name: words,
            lead: switch (newsOfSignal(all.first.$2)) {
              News.calm => null,
              final news => Icon(news.sign, size: 20, color: news.of(context.shades)),
            },
            figureText: countOf(context, all.length),
            about: together(Strings.of(context), [
              for (final (question, _, _) in all) sentence(context, question['name']) ?? '',
            ]),
            isAboutKept: false,
            isOpen: all.any((one) => _tells(checks, one.$1)),
            within: (context) =>
                Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: asked(all)),
          ),
      ],
    );
  }

  /// The last look has something to say of it, good or not.
  static bool _tells(List<Json> checks, Json question) =>
      question['set_aside'] == true ||
      checks.any(
        (one) =>
            one['question'] == question['key'] &&
            const {'good', 'found', 'held', 'failed', 'set_aside'}.contains(one['state']),
      );

  /// What asks for a look first, then what is well, then what was not asked.
  static int _weight(Signal signal) => switch (signal) {
    Signal.danger => 0,
    Signal.warning => 1,
    Signal.info => 2,
    Signal.positive => 3,
    Signal.none => 4,
  };
}

/// What came before, a line each: its looks, how it was set, and what was asked for. Only what still
/// waits stands open.
class GuardianPast extends StatelessWidget {
  const GuardianPast(this.one, {super.key, required this.desk});

  final Json one;
  final GuardDesk desk;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'guardian.$key', args);

  String _who(BuildContext context, Json change) =>
      say(context, change['by'] == null ? 'incident.byCenter' : 'incident.by', {
        'name': named(change['by']),
        'at': isolated(moment(context, change['at']) ?? notKnown(context)),
      });

  @override
  Widget build(BuildContext context) {
    final asked = [
      for (final change in rowsOf(one['proposals']))
        if (change['state'] != 'suggested') change,
    ];
    final versions = rowsOf(one['versions']);
    final runs = rowsOf(one['runs']);
    // Why it looked is said once where it was the same each time.
    final whys = {for (final run in runs) sentence(context, run['because_said'])};
    final always = whys.length == 1 ? whys.first : null;
    String changes(Json one) => sentencesOf(Strings.of(context), one['changes']).join('\n');
    Widget within(List<Widget> rows) =>
        Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows);

    return RowPanel(
      children: [
        if (asked.isNotEmpty)
          FoldRow(
            name: _t(context, 'asked'),
            figureText: countOf(context, asked.length),
            isOpen: asked.any((change) => change['state'] == 'proposed'),
            within: (context) => within([
              for (final change in asked)
                EntryRow(
                  name: changes(change),
                  about: _who(context, change),
                  state: NewsMark(
                    sentence(context, change['state_said']) ?? '',
                    news: newsOfSignal(signalOfProposal(change['state'])),
                  ),
                  beneath: _besides(context, change, isAsked: change['state'] == 'proposed'),
                ),
            ]),
          ),
        if (runs.isEmpty)
          EntryRow(name: _t(context, 'runs'), about: _t(context, 'noRuns'))
        else
          FoldRow(
            name: _t(context, 'runs'),
            about: always,
            figureText: countOf(context, runs.length),
            within: (context) =>
                within([for (final run in runs) _run(context, run, tellsWhy: always == null)]),
          ),
        if (versions.isNotEmpty)
          FoldRow(
            name: _t(context, 'versions'),
            figureText: countOf(context, versions.length),
            within: (context) => within([
              for (final version in versions)
                EntryRow(
                  name: changes(version),
                  about: _who(context, version),
                  beneath: _besides(context, version),
                ),
            ]),
          ),
      ],
    );
  }

  /// The reason somebody wrote, and the way to where it is decided.
  Widget? _besides(BuildContext context, Json change, {bool isAsked = false}) {
    final because = change['because'];
    final open = isAsked ? desk.toDecisions(context) : null;
    if (because is! String && open == null) return null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (because is String) QuoteText(because),
        if (open != null) LinkLine(say(context, 'work.toDecisions'), open),
      ],
    );
  }

  Widget _run(BuildContext context, Json run, {required bool tellsWhy}) {
    final counts = mapOf(run['counts']);

    return EntryRow(
      name: isolated(moment(context, run['started_at']) ?? notKnown(context)),
      state: run['state'] == 'done'
          ? null
          : NewsMark(
              sentence(context, run['state_said']) ?? '',
              news: run['state'] == 'held' ? News.watch : News.calm,
            ),
      // A look that was held back asked nothing, and none found is not said of it.
      figureText: (shareOf(counts['withheld']) ?? 0) > 0
          ? _t(context, 'countedWithheld')
          : const {'done', 'partly'}.contains(run['state'])
          ? sayMany(context, 'guardian.countedOf', counts['found'] ?? 0)
          : null,
      about: [
        if (tellsWhy) ?sentence(context, run['because_said']),
        ?spanOf(context, run['days']),
      ].join('\n'),
    );
  }
}
