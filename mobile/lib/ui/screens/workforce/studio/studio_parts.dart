/// Pieces the pages of the studio share: what an employee may do in sentences, how a role stands here, the
/// fields of a step, and what differs between two versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, FormStep;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../academy/academy_words.dart' show Quiet;
import '../parts/asking.dart';
import '../parts/ways_out.dart';
import '../workforce_links.dart';
import 'step_asks.dart';

/// Opens a page from this one and reads this one again once the reader is back: what was done there shows.
Future<void> thenAgain(BuildContext context, Future<Object?> Function() go) async {
  await go();
  if (context.mounted) await SectionedPage.refresh(context);
}

/// Takes somebody on to the next stage, or refuses them. [reads] fetches what is sent where the page has not read it: it is
/// asked for before it is confirmed, so that nothing goes on that changed since.
PageAct moveAct(
  Strings strings, {
  required String name,
  required String to,
  Future<void> Function()? reads,
  required Future<void> Function(String? reason) send,
}) {
  String word(String key) => studioSay(strings, 'acts.$to.$key', {'name': isolated(name)});

  return askAct(
    word('act'),
    title: word('title'),
    body: word('body'),
    danger: to == 'refused',
    asks: () async {
      await reads?.call();

      return (_) => [
        if (to == 'refused')
          noteAsk(
            'reason',
            studioSay(strings, 'acts.reason'),
            hint: studioSay(strings, 'acts.reasonHint'),
          ),
      ];
    },
    send: (answers) => send(reasonIn(answers)),
    done: word('done'),
  );
}

/// The way to another page of the center, or null where it is not the reader's.
VoidCallback? wayTo(
  BuildContext context,
  String link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final go = workforceLink(context, link, auth: auth, filters: filters);

  return go == null ? null : () => thenAgain(context, go);
}

/// What an employee may do, see and cost, in whole sentences of the server.
class SaysPart extends StatelessWidget {
  const SaysPart(this.says, {super.key});

  /// `{en: [...], ar: [...]}`.
  final Object? says;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      for (final line in listOf(mapOf(says)[Strings.of(context).isArabic ? 'ar' : 'en']))
        ProseText('$line'),
    ],
  );
}

/// A line with a mark before it that the words say as well.
class MarkedLine extends StatelessWidget {
  const MarkedLine(this.icon, this.words, {super.key, this.color, this.means});

  final IconData icon;
  final String words;
  final Color? color;

  /// What the mark says to whoever hears the page, where the words alone do not.
  final String? means;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [
        Padding(
          // On the middle of the first line, however large the letters are.
          padding: EdgeInsets.only(top: MediaQuery.textScalerOf(context).scale(22) / 2 - 8),
          child: Semantics(
            label: means,
            child: UprightIcon(icon, size: 16, color: color ?? PremierColors.of(context).muted),
          ),
        ),
        Expanded(child: ProseText(words)),
      ],
    ),
  );
}

/// What a role needs and how it stands here: whether all of it is there, and by name what lacks or what this reader may
/// not look up. What is there needs no line of its own.
class RoleStands extends StatelessWidget {
  const RoleStands(this.role, {super.key, this.tap, this.isTold = true});

  /// The way to where something its skills need is given.
  final VoidCallback? Function(String? link)? tap;

  /// `role` of a beginning or of a builder, `here` of a role.
  final Json role;

  /// The first sentence, where the piece it stands on does not say it already.
  final bool isTold;

  /// Nothing it needs lacks here, as far as this reader may know.
  static bool isWhole(Json role) =>
      role['fits'] != false &&
      rowsOf(role['needs']).every((one) => one['there'] == true) &&
      rowsOf(mapOf(role['skills'])['not_ready']).isEmpty;

  static bool lacks(Json role) =>
      role['fits'] == false ||
      rowsOf(role['needs']).any((one) => one['there'] == false) ||
      rowsOf(mapOf(role['skills'])['not_ready']).isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'role.$key', args);
    Widget line(bool? there, String words) => MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: 3),
            child: UprightIcon(
              switch (there) {
                true => Signs.check,
                false => Signs.close,
                _ => Signs.remove,
              },
              size: 18,
              color: there == null ? context.shades.text2 : null,
            ),
          ),
          Expanded(child: ProseText(words)),
        ],
      ),
    );
    final (needs, skills) = (rowsOf(role['needs']), mapOf(role['skills']));
    final notReady = rowsOf(skills['not_ready']);
    final there = [
      for (final one in needs)
        if (one['there'] == true) ownWords(strings, one) ?? '',
    ];
    final whole = [
      if (role['fits'] == true) word('fits'),
      if (there.isNotEmpty) word('there', {'name': there.join(strings.isArabic ? '، ' : ', ')}),
      if ((skills['of'] as num? ?? 0) > 0 && notReady.isEmpty) word('allReady'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isTold && isWhole(role)) line(true, strings('workforce.phone.studio.allHere')),
        if (role['fits'] == false) line(false, word('doesNotFit')),
        for (final one in needs)
          if (one['there'] != true)
            line(
              one['there'] as bool?,
              word(one['there'] == false ? 'lacks' : 'notKnown', {'name': ownWords(strings, one)}),
            ),
        for (final one in notReady)
          line(
            false,
            word('skill', {
              'name': ownWords(strings, one) ?? one['key'],
              'why': ownWords(strings, one, 'said') ?? '',
            }),
          ),
        if (tap case final tap?)
          WaysOut([for (final one in notReady) ...rowsOf(one['ways'])], tap: tap, onlyTheWay: true),
        if (whole.isNotEmpty) Quiet(whole.map((one) => '$one.').join(' ')),
      ],
    );
  }
}

/// Who approves an employee of a field that weighs most, or that nobody was named for it.
String approvedByLine(Strings strings, Json approvedBy) {
  final named = [
    for (final one in rowsOf(approvedBy['named'])) isolated(ownWords(strings, one) ?? ''),
  ];

  return studioSay(strings, named.isEmpty ? 'new.approvedByGoverning' : 'new.approvedBy', {
    'field': ownWords(strings, approvedBy['field']),
    'who': named.join(strings.isArabic ? '، ' : ', '),
  });
}

/// The questions of one step, drawn into a page. What is typed stays with whoever holds [answers].
class StepFields extends StatelessWidget {
  const StepFields({
    super.key,
    required this.asks,
    required this.answers,
    required this.onChanged,
    this.errors = const {},
  });

  final List<FormAsk> asks;
  final Json answers;
  final void Function(String name, Object? answer) onChanged;
  final Map<String, String> errors;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 16,
    children: [
      for (final ask in asks)
        ask.field(
          answers[ask.name],
          (answer) => onChanged(ask.name, answer),
          error: errors[ask.name],
        ),
    ],
  );
}

/// What is different between two versions, step by step. What has to be tested and approved anew is said with a
/// word beside each change it is true of.
class VersionChanges extends StatelessWidget {
  const VersionChanges(this.changes, {super.key, this.isFirst = false});

  /// `changes` of `GET versions/{v}/compare`, or `about.compared` of an approval.
  final List<Json> changes;

  /// Beside nothing: a first version, where everything came.
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final steps = {for (final one in changes) '${one['step']}'};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 18,
      children: [
        for (final step in steps)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Semantics(
                header: true,
                child: Text(
                  strings('workforce.parts.changes.steps.$step'),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
              ),
              for (final one in changes)
                if ('${one['step']}' == step) _Change(one, isFirst: isFirst),
            ],
          ),
      ],
    );
  }
}

class _Change extends StatelessWidget {
  const _Change(this.one, {required this.isFirst});

  final Json one;
  final bool isFirst;

  /// A value is a word of the server, a figure, or words of somebody. Nothing said is said so.
  static String _says(BuildContext context, Object? value) {
    final strings = Strings.of(context);

    return switch (value) {
      null || '' || [] => strings('workforce.parts.changes.unsaid'),
      final List<dynamic> all => [
        for (final one in all) _says(context, one),
      ].join(strings.isArabic ? '، ' : ', '),
      final Map<dynamic, dynamic> named => ownWords(strings, named) ?? '${named['key'] ?? ''}',
      final num figure => countOf(context, figure),
      _ => isolated('$value'),
    };
  }

  /// The same on a strip of its own, where the house's own words begin as a line does. Words of somebody stay as typed.
  static String _alone(BuildContext context, Object? value) {
    final said = _says(context, value);

    return switch (value) {
      null || '' || [] => '${said[0].toUpperCase()}${said.substring(1)}',
      _ => said,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    String word(String key) => strings('workforce.parts.changes.$key');
    final parts = [
      if (one['parts'] case final List<dynamic> parts) ...rowsOf(parts),
      if (one['parts'] == null && one.containsKey('to'))
        <String, dynamic>{'part': null, 'from': one['from'], 'to': one['to']},
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Wrap(
          spacing: Space.three,
          runSpacing: Space.one,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(
              ownWords(strings, one['what']) ?? '',
              style: context.type.labelMedium?.copyWith(color: context.shades.text2),
            ),
            if (one['material'] == true && !isFirst)
              NewsMark(word('material'), news: News.watch, isQuiet: true),
          ],
        ),
        if (one['kept_from_you'] == true) QuietLine(word('kept')),
        for (final part in parts)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              if (ownWords(strings, part['part']) case final name?)
                Text(name, style: context.type.bodySmall),
              if (isFirst)
                ProseText(_says(context, part['to']))
              else ...[
                _Said(_alone(context, part['from']), means: word('from'), isNow: false),
                _Said(_alone(context, part['to']), means: word('to')),
              ],
            ],
          ),
        for (final said in listOf(one['added']))
          isFirst
              ? ProseText(_says(context, said))
              : MarkedLine(
                  Signs.add,
                  _says(context, said),
                  color: colors.positive,
                  means: word('added'),
                ),
        for (final said in listOf(one['taken_away']))
          MarkedLine(
            Signs.remove,
            _says(context, said),
            color: colors.negative,
            means: word('takenAway'),
          ),
      ],
    );
  }
}

/// What stood there, and close under it what stands there now: the later one in the hue, as its version is.
class _Said extends StatelessWidget {
  const _Said(this.words, {required this.means, this.isNow = true});

  final String words;
  final String means;
  final bool isNow;

  @override
  Widget build(BuildContext context) {
    const outer = Radius.circular(Corner.inner);
    const inner = Radius.circular(Corner.mark);
    final sky = context.hues.sky;

    return MergeSemantics(
      child: Semantics(
        label: means,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.three),
          decoration: BoxDecoration(
            color: isNow ? sky.hue : context.hues.track,
            borderRadius: isNow
                ? const BorderRadius.vertical(top: inner, bottom: outer)
                : const BorderRadius.vertical(top: outer, bottom: inner),
          ),
          child: ProseText(
            words,
            style: context.type.bodyMedium?.copyWith(color: isNow ? sky.on : context.shades.text2),
          ),
        ),
      ),
    );
  }
}

/// A card that is folded no further: a heading and lines under one another.
Widget linesCard(String title, List<Widget> children, {String? subtitle}) => SectionCard(
  title: title,
  subtitle: subtitle,
  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 10, children: children),
);

/// A fact with its value, or nothing where nothing is said.
Widget? factOr(String label, String? value) =>
    value == null || value.isEmpty ? null : FactRow(label, value: value);
