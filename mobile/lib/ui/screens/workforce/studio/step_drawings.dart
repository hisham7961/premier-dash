/// What an answer amounts to, drawn as it is given: one drawing for each of the ten steps, on the black head of its
/// question.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/form_asks.dart' show picked;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/academy_words.dart' show Quiet;
import '../parts/who.dart';
import '../skills/skill_drawings.dart';
import 'step_asks.dart';
import 'studio_drawings.dart' show LevelSteps;

/// The answer to a step as it stands on the page now, saved or only typed.
class AnswerDrawn extends StatelessWidget {
  const AnswerDrawn(this.step, this.answers, {super.key, required this.office});

  final String step;
  final Json answers;
  final StepOffice office;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String field(String key) => studioSay(strings, 'fields.$key');

    return switch (step) {
      'who' => _WhoItIs(answers),
      'where' => _Around(answers, office: office),
      'duties' => _Counts([
        (field('duties'), rowsOf(answers['duties']).length, rowsOf(answers['duties']).length),
        // A goal nobody can measure is an empty dot: later it cannot be said whether it was reached.
        (
          field('goals'),
          rowsOf(answers['goals']).length,
          rowsOf(answers['goals']).where((one) => one['measure'] != null).length,
        ),
      ]),
      'skills' => _Learned(answers, office: office),
      'level' => _ByItself(answers, office: office),
      'costs' => _Money(answers, office: office),
      'rhythm' => _DayOfWork(rowsOf(answers['schedules'])),
      'results' => _Brings(answers, office: office),
      'voice' => _Voice(answers, office: office),
      'training' => _LooksCloser(answers, office: office),
      _ => const SizedBox.shrink(),
    };
  }
}

/// The name of a row among the choices of the office, by its key.
String? _named(BuildContext context, StepOffice office, String list, Object? key) => ownWords(
  Strings.of(context),
  rowsOf(office.choices[list]).where((one) => '${one['key']}' == '$key').firstOrNull,
);

/// The face, the name as it is typed and what they are.
class _WhoItIs extends StatelessWidget {
  const _WhoItIs(this.who);

  final Json who;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? typed(String part) {
      final words = inLanguage(strings, who[part], who['${part}_ar'])?.trim() ?? '';

      return words.isEmpty ? null : isolated(words);
    }

    return Row(
      spacing: Space.four,
      children: [
        WhoFace(
          Somebody.from({
            'being': 'ai',
            'look': who['look'],
            'name': who['name'],
            'name_ar': who['name_ar'],
          })!,
          size: 84,
          isMarked: false,
        ),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              Text(
                typed('name') ?? studioSay(strings, 'new.noName'),
                style: context.type.titleLarge,
              ),
              Text(typed('title') ?? studioSay(strings, 'new.noTitle')),
            ],
          ),
        ),
      ],
    );
  }
}

/// Those who stand around somebody at work, each by their face, and an empty place where nobody is named.
class _Around extends StatelessWidget {
  const _Around(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  static const _face = 58.0;

  /// `u7` is a person of the office, `d12` an employee. The one who answers for it is always a person.
  Somebody? _called(Object? said) {
    final called = '${said ?? ''}';
    if (called.isEmpty) return null;
    final isAi = called.startsWith('d');
    final id = called.replaceFirst(RegExp('^[ud]'), '');
    final row = (isAi ? office.words.employees : office.words.people)
        .where((one) => '${one['id']}' == id)
        .firstOrNull;

    return row == null ? null : Somebody.from({...row, 'being': isAi ? 'ai' : 'human'});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Widget place(String role, Somebody? who) => Expanded(
      child: MergeSemantics(
        child: Column(
          spacing: Space.two,
          children: [
            if (who == null)
              ExcludeSemantics(
                child: Container(
                  width: _face,
                  height: _face,
                  decoration: BoxDecoration(color: context.hues.track, shape: BoxShape.circle),
                ),
              )
            else
              WhoFace(who, size: _face),
            Column(
              children: [
                Text(
                  studioSay(strings, 'fields.$role'),
                  textAlign: TextAlign.center,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                Text(
                  who == null
                      ? strings('workforce.phone.studio.nobody')
                      : isolated(who.name(strings)),
                  textAlign: TextAlign.center,
                  style: context.type.labelMedium,
                ),
              ],
            ),
          ],
        ),
      ),
    );

    if (office.termsOnly) {
      return _Counts([
        for (final what in const ['activities', 'brands'])
          (
            studioSay(strings, 'fields.$what'),
            picked(answers[what]).length,
            picked(answers[what]).length,
          ),
      ]);
    }

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        place('responsible', _called(answers['responsible_user_id'])),
        place('reviewer', _called(answers['reviewer'])),
        place('manager', _called(answers['manager'])),
      ],
    );
  }
}

/// How many there are of each, large, and a dot for each of them: whole for those that hold, empty for the others.
class _Counts extends StatelessWidget {
  const _Counts(this.counts);

  final List<(String name, int all, int hold)> counts;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.four,
    children: [
      for (final (name, all, hold) in counts)
        Expanded(
          child: MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(countOf(context, all), style: FigureSize.head.style(context)),
                Text(name, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
                if (all > 0) Dots(done: hold, of: all),
              ],
            ),
          ),
        ),
    ],
  );
}

/// A book for each skill, one in the way where it is not ready, and how much of what there is they may see at most.
class _Learned extends StatelessWidget {
  const _Learned(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final chosen = picked(answers['skills']);
    final ready = {
      for (final one in office.skills)
        if (one['ready'] == true) '${one['key']}',
    };
    Widget figure(String key, int n) => Expanded(
      child: MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(countOf(context, n), style: FigureSize.head.style(context)),
            Quiet(studioSay(strings, 'stand.$key')),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (chosen.isNotEmpty)
          BookShelf([
            for (final (at, key) in chosen.indexed)
              (
                stands: ready.contains(key) ? BookStands.held : BookStands.inWay,
                tall: const [0.9, 0.6, 1.0, 0.75][at % 4],
              ),
          ], high: 52),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.four,
          children: [
            figure('skills', chosen.length),
            figure('sees', picked(answers['permissions']).length),
          ],
        ),
      ],
    );
  }
}

/// How high the level is, and how many pieces of work at once.
class _ByItself extends StatelessWidget {
  const _ByItself(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final level = answers['level'] as int? ?? 1;
    final limit = rowsOf(office.choices['limits'])
        .where((one) => one['key'] == 'at_once')
        .firstOrNull;
    final most = limit?['most'] as int? ?? 0;
    final atOnce = int.tryParse('${answers['at_once'] ?? ''}') ?? 1;

    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      spacing: Space.five,
      children: [
        LevelSteps(level, of: rowsOf(office.choices['levels']).length, high: 84),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Text(countOf(context, atOnce), style: FigureSize.head.style(context)),
              Quiet(ownWords(strings, limit) ?? ''),
              if (most > 0) Dots(done: atOnce.clamp(0, most), of: most),
            ],
          ),
        ),
      ],
    );
  }
}

/// What it may cost at most in a month, and in a day and for one piece of it. Without a budget that is said in words.
class _Money extends StatelessWidget {
  const _Money(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final policies = rowsOf(office.choices['models']);
    final policy = policies.indexWhere((one) => one['key'] == answers['policy']);
    final name = _named(context, office, 'models', answers['policy']);
    final currency = '${answers['currency'] ?? ''}'.trim();
    final said = [
      for (final span in const ['month', 'day', 'run'])
        if ('${answers[span] ?? ''}'.trim() case final amount when amount.isNotEmpty)
          (studioSay(strings, 'fields.budget.$span'), amount),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (!office.withoutMoney)
          if (answers['pays'] != 'yes' || said.isEmpty)
            Text(studioSay(strings, 'told.budget.none'), style: context.type.titleLarge)
          else
            for (final (at, (span, amount)) in said.indexed)
              MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Quiet(span),
                    Text(
                      isolated('$amount $currency'.trim()),
                      style: at == 0 ? FigureSize.head.style(context) : context.type.titleMedium,
                    ),
                  ],
                ),
              ),
        if (name != null)
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.four,
            children: [
              LevelSteps(policy, of: policies.length - 1, high: 40),
              Expanded(
                child: MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Quiet(studioSay(strings, 'fields.policy')),
                      Text(name, style: context.type.labelLarge),
                    ],
                  ),
                ),
              ),
            ],
          ),
      ],
    );
  }
}

/// The hours of a day, low while nothing begins, and a tall one where something begins by itself. A day runs from left
/// to right in both languages.
class _DayOfWork extends StatelessWidget {
  const _DayOfWork(this.schedules);

  final List<Json> schedules;

  static const _high = 72.0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final own = InHue.of(context).hue;
    final hours = <int, int>{};
    for (final one in schedules) {
      if (int.tryParse('${one['at'] ?? ''}'.split(':').first) case final hour?
          when hour >= 0 && hour < 24) {
        hours[hour] = (hours[hour] ?? 0) + 1;
      }
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (schedules.isEmpty)
          Text(studioSay(strings, 'told.noSchedule'), style: context.type.titleLarge)
        else
          MergeSemantics(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.center,
              spacing: Space.three,
              children: [
                Text(countOf(context, schedules.length), style: FigureSize.head.style(context)),
                Expanded(child: Quiet(studioSay(strings, 'fields.schedules'))),
              ],
            ),
          ),
        ExcludeSemantics(
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                SizedBox(
                  height: _high,
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    spacing: 3,
                    children: [
                      for (var hour = 0; hour < 24; hour++)
                        Expanded(
                          child: Container(
                            height: hours.containsKey(hour) ? _high : 10,
                            decoration: BoxDecoration(
                              color: hours.containsKey(hour) ? own : context.hues.track,
                              borderRadius: BorderRadius.circular(Corner.mark),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
                Row(
                  children: [
                    for (final hour in const ['00', '06', '12', '18'])
                      Expanded(
                        child: Text(
                          '$hour:00',
                          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// Whoever receives something, with a sheet for each of the results that come to them.
class _Brings extends StatelessWidget {
  const _Brings(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  static const _sheet = (wide: 40.0, high: 52.0, step: 11.0);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final own = InHue.of(context);
    final to = <String, int>{};
    for (final one in rowsOf(answers['results'])) {
      if (one['to'] != null) to['${one['to']}'] = (to['${one['to']}'] ?? 0) + 1;
    }
    String name(String key) =>
        _named(context, office, 'recipients', key) ??
        isolated(
          ownWords(
                strings,
                office.words.people.where((one) => '${one['id']}' == key).firstOrNull,
              ) ??
              '…',
        );
    if (to.isEmpty) {
      return Text(studioSay(strings, 'build.nothingSaid'), style: context.type.titleLarge);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        for (final MapEntry(:key, value: n) in to.entries)
          MergeSemantics(
            child: Row(
              spacing: Space.four,
              children: [
                ExcludeSemantics(
                  child: SizedBox(
                    width: _sheet.wide + _sheet.step * (n.clamp(1, 5) - 1),
                    height: _sheet.high,
                    child: Stack(
                      children: [
                        for (var at = n.clamp(1, 5) - 1; at >= 0; at--)
                          PositionedDirectional(
                            start: at * _sheet.step,
                            top: 0,
                            bottom: 0,
                            width: _sheet.wide,
                            child: _Sheet(isFirst: at == 0, own: own),
                          ),
                      ],
                    ),
                  ),
                ),
                UprightIcon(Signs.goOn, color: context.shades.text3),
                Expanded(child: Text(name(key), style: context.type.titleMedium)),
                if (to.length > 1 || n > 1)
                  Text(countOf(context, n), style: FigureSize.row.style(context)),
              ],
            ),
          ),
      ],
    );
  }
}

class _Sheet extends StatelessWidget {
  const _Sheet({required this.isFirst, required this.own});

  final bool isFirst;
  final HueStep own;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.three),
    decoration: BoxDecoration(
      color: isFirst ? own.hue : own.deep,
      borderRadius: BorderRadius.circular(Corner.mark),
    ),
    child: isFirst
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.one,
            children: [
              for (final share in const [1.0, 0.8, 0.5])
                FractionallySizedBox(
                  widthFactor: share,
                  child: Container(height: 3, color: own.on),
                ),
            ],
          )
        : null,
  );
}

/// The letters it writes in, the chosen ones on the hue, and its tone beside them.
class _Voice extends StatelessWidget {
  const _Voice(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  static const _side = 76.0;

  @override
  Widget build(BuildContext context) {
    final own = InHue.of(context);
    final language = answers['language'];
    Widget letters(String key, String signs) {
      final isOn = language == key || language == 'both';

      return ExcludeSemantics(
        child: Container(
          width: _side,
          height: _side,
          decoration: BoxDecoration(
            color: isOn ? own.hue : context.hues.track,
            borderRadius: BorderRadius.circular(Corner.inner),
          ),
          child: Center(
            child: MediaQuery.withNoTextScaling(
              child: Text(
                signs,
                style: context.type.headlineLarge?.copyWith(
                  color: isOn ? own.on : context.shades.text3,
                ),
              ),
            ),
          ),
        ),
      );
    }

    return Row(
      spacing: Space.two,
      children: [
        letters('ar', 'ض'),
        letters('en', 'Aa'),
        const SizedBox(width: Space.two),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              Text(
                _named(context, office, 'tones', answers['tone']) ?? '',
                style: context.type.titleLarge,
              ),
              Quiet(_named(context, office, 'languages', language) ?? ''),
            ],
          ),
        ),
      ],
    );
  }
}

/// The three weights of work, each as high as somebody looks closely at it: rules, whoever reviews it, a person, a
/// person who is qualified for it.
class _LooksCloser extends StatelessWidget {
  const _LooksCloser(this.answers, {required this.office});

  final Json answers;
  final StepOffice office;

  static const _high = 92.0;

  @override
  Widget build(BuildContext context) {
    final own = InHue.of(context);
    final ways = rowsOf(office.choices['reviews']);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        for (final risk in const ['routine', 'moderate', 'sensitive'])
          () {
            final at = ways.indexWhere((one) => one['key'] == answers[risk]) + 1;

            return Expanded(
              child: MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    ExcludeSemantics(
                      child: SizedBox(
                        height: _high,
                        child: Column(
                          verticalDirection: VerticalDirection.up,
                          spacing: 3,
                          children: [
                            for (var step = 1; step <= ways.length; step++)
                              Expanded(
                                child: Container(
                                  decoration: BoxDecoration(
                                    color: step <= at ? own.hue : context.hues.track,
                                    borderRadius: BorderRadius.circular(Corner.mark),
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                    Text(
                      _named(context, office, 'risks', risk) ?? risk,
                      style: context.type.labelMedium,
                    ),
                  ],
                ),
              ),
            );
          }(),
      ],
    );
  }
}
