/// Moments and days of an office, in words: since when something is so, when it was last heard of, and what
/// happened, the newest first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show FewRows;
import '../../legal/paper_pieces.dart' show LinkText;
import '../quality/quality_words.dart' show saidIn;
import 'states.dart';
import 'who.dart';

/// A moment, kept in one piece inside a sentence: by the clock of the place where the server wrote beside it what
/// that clock shows ([there], `2026-12-26T01:30`), for this app knows no time zones, and else by
/// that of the office in view (`OfficeTime`).
String momentOf(BuildContext context, Object? at, [Object? there]) => isolated(switch (there) {
  final String wall when wall.isNotEmpty => formatsOf(context).dateTimeThere('$wall:00Z'),
  _ => formatsOf(context).dateTime(at as String?),
});

/// A day as it was written down. It is a day of the office, whichever clock this phone keeps.
String dayOf(BuildContext context, Object? on) => isolated(formatsOf(context).date(on as String?));

/// [momentOf] in a row of a list, where the year that runs would say the same in every row.
String momentInRow(BuildContext context, Object? at, [Object? there]) => isolated(switch (there) {
  final String wall when wall.isNotEmpty => formatsOf(
    context,
  ).dateTimeThere('$wall:00Z', isInList: true),
  _ => formatsOf(context).momentInList(at as String?),
});

/// [dayOf] in a row of a list.
String dayInRow(BuildContext context, Object? on) =>
    isolated(formatsOf(context).dayInList(on as String?));

/// Only the moments that are known, and in words when they are too old.
class SinceWhen extends StatelessWidget {
  const SinceWhen({
    super.key,
    this.on,
    this.since,
    this.sinceThere,
    this.heard,
    this.heardThere,
    this.asOf,
    this.asOfThere,
    this.isStale = false,
  });

  /// When something was made or said, and is over.
  final Object? on;
  final Object? since;
  final Object? heard;
  final Object? asOf;

  /// The same moments as the clock of the office shows them, where the server says so.
  final Object? sinceThere;
  final Object? heardThere;
  final Object? asOfThere;

  /// The server says it is older than it should be.
  final bool isStale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Object? at, Object? there]) => strings(
      'workforce.parts.when.$key',
      at == null ? null : {'when': momentOf(context, at, there)},
    );
    final said = [
      if (on != null) t('on', on),
      if (since != null) t('since', since, sinceThere),
      if (heard != null) t('heard', heard, heardThere),
      if (asOf != null) t('asOf', asOf, asOfThere),
    ];

    return ProseText(
      [
        if (said.isEmpty) t('unknown') else ...said,
        if (isStale) t('stale'),
      ].join(strings.isArabic ? '، ' : ', '),
      style: Theme.of(context).textTheme.bodySmall,
    );
  }
}

/// What happened. The words are ours by the type of the event, and a type this app does not know is told as
/// something recorded.
class EventLine extends StatelessWidget {
  const EventLine(this.events, {super.key, this.most = 8, this.tap, this.isOfItsDay = false});

  /// Under the day it happened on, so that its hour is enough.
  final bool isOfItsDay;

  /// `[{seq, type, at, who, about: {title, title_ar, to}, facts: {to, steps_done, steps_known, why}}]`, the newest
  /// first as the server sends them.
  final Object? events;
  final int most;
  final VoidCallback? Function(String? link)? tap;

  static (StateOf, Object)? _movedTo(Json event) {
    final facts = mapOf(event['facts']);
    final (of, to) = switch (event['type']) {
      'order.stage' => (StateOf.order, facts['stage']),
      'deployment.stage' => (StateOf.deployment, facts['state']),
      'version.stage' => (StateOf.version, facts['state']),
      'project.stage' => (StateOf.project, facts['state']),
      _ => (null, null),
    };
    final Object? state = to ?? facts['to'];

    return of == null || state == null ? null : (of, state);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final rows = rowsOf(events);
    if (rows.isEmpty) {
      return Padding(
        padding: const EdgeInsets.all(16),
        child: ProseText(strings('workforce.parts.events.none')),
      );
    }

    String when(int index) => isOfItsDay
        ? isolated(formatsOf(context).time(rows[index]['at'] as String?))
        : momentInRow(context, rows[index]['at']);
    // What happened in the same minute stands under it once.
    bool isWithBefore(int index) => index > 0 && when(index) == when(index - 1);

    return FewRows([
      for (final (index, event) in rows.indexed)
        Padding(
          padding: EdgeInsets.fromLTRB(16, isWithBefore(index) ? 0 : 10, 16, 10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 3,
            children: [
              if (!isWithBefore(index)) ProseText(when(index), style: theme.bodySmall),
              ProseText(
                _says(strings, event, isWithBefore(index) ? rows[index - 1] : null),
                style: theme.bodyMedium,
              ),
              if (_movedTo(event) case (final of, final state))
                StateMark(of, state, why: event['why']),
              if (mapOrNull(event['about']) case final about?)
                LinkText(
                  isolated(inLanguage(strings, about['title'], about['title_ar']) ?? ''),
                  onTap: tap?.call(about['to'] as String?),
                ),
              if (mapOrNull(event['advice']) case final advice?)
                LinkText(
                  strings('workforce.parts.events.advised', {
                    'advice': saidIn(strings, advice['kind']) ?? '',
                  }),
                  onTap: tap?.call(advice['to'] as String?),
                ),
              // Why, in the words of whoever did it.
              if (event['said'] case final String said when said.isNotEmpty)
                ProseText(isolated(said), style: theme.bodySmall),
            ],
          ),
        ),
    ], most: most);
  }

  /// [before] is what stands above it in the same minute: whoever did both, and the level both speak of, is said there.
  String _says(Strings strings, Json event, Json? before) {
    final facts = mapOf(event['facts']);
    final who = Somebody.from(event['who']);
    final isOfTheSame =
        who != null &&
        before != null &&
        who.told(strings) == Somebody.from(before['who'])?.told(strings);

    return together(strings, [
      if (who != null && !isOfTheSame) isolated(who.name(strings)),
      strings.or(
        'workforce.parts.events.${'${event['type']}'.replaceFirst('.', '_')}',
        strings('workforce.parts.events.other'),
      ),
      if ((facts['steps_done'], facts['steps_known']) case (final num done, final num known)
          when done > 0 && known > 0)
        strings('workforce.parts.events.step', {'n': done, 'of': known}),
      if (event['type'] == 'deployment.placed') ..._placed(strings, event),
      if (event['level'] case final Object level when !isOfTheSame || before['level'] != level)
        strings('workforce.parts.events.to_level', {'n': level}),
      if (facts['why'] case final Object why) strings.or('workforce.parts.events.because.$why', ''),
    ]);
  }

  /// What of a place changed. Whoever leads a department stays in it, and is told of that department alone.
  static Iterable<String> _placed(Strings strings, Json event) sync* {
    String? named(Object? department, String key) => mapOrNull(department) == null
        ? null
        : strings('workforce.parts.events.$key', {
            'name': isolated(
              inLanguage(strings, mapOf(department)['name'], mapOf(department)['name_ar']) ?? '',
            ),
          });
    final facts = mapOf(event['facts']);
    final (from, to) = (event['department_from'], event['department']);
    final leads = facts['leads'];

    if (named(from, 'from_department') case final words?) yield words;
    if (leads != true && (leads is! bool || from != null)) {
      if (named(to, 'to_department') case final words?) yield words;
    }
    for (final what in const [
      'manager_changed',
      'reviewer_changed',
      'responsible_changed',
      'days_changed',
    ]) {
      if (facts[what] == true) yield strings('workforce.parts.events.$what');
    }
    if (leads is bool) {
      final of = leads ? to : from ?? to;
      if (named(of, leads ? 'leads' : 'leads_no_more') case final words?) yield words;
    }
  }
}
