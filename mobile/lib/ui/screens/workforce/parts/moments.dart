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
import 'states.dart';
import 'who.dart';

/// A moment by the clock of the business, kept in one piece inside a sentence.
String momentOf(BuildContext context, Object? at) =>
    isolated(formatsOf(context).dateTime(at as String?));

/// A day as it was written down. It is a day of the office, whichever clock this phone keeps.
String dayOf(BuildContext context, Object? on) => isolated(formatsOf(context).date(on as String?));

/// Only the moments that are known, and in words when they are too old.
class SinceWhen extends StatelessWidget {
  const SinceWhen({super.key, this.on, this.since, this.heard, this.asOf, this.isStale = false});

  /// When something was made or said, and is over.
  final Object? on;
  final Object? since;
  final Object? heard;
  final Object? asOf;

  /// The server says it is older than it should be.
  final bool isStale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Object? at]) =>
        strings('workforce.parts.when.$key', at == null ? null : {'when': momentOf(context, at)});
    final said = [
      if (on != null) t('on', on),
      if (since != null) t('since', since),
      if (heard != null) t('heard', heard),
      if (asOf != null) t('asOf', asOf),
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
  const EventLine(this.events, {super.key, this.most = 8, this.tap});

  /// `[{seq, type, at, who, about: {title, title_ar, to}, facts: {stage, state, step, steps}}]`, the newest
  /// first as the server sends them.
  final Object? events;
  final int most;
  final VoidCallback? Function(String? link)? tap;

  static (StateOf, Object)? _movedTo(Json event) =>
      switch ((event['type'], mapOf(event['facts']))) {
        ('order.stage', {'stage': final Object stage}) => (StateOf.order, stage),
        ('deployment.stage', {'state': final Object state}) => (StateOf.deployment, state),
        _ => null,
      };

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

    return FewRows([
      for (final event in rows)
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 3,
            children: [
              ProseText(momentOf(context, event['at']), style: theme.bodySmall),
              ProseText(_says(strings, event), style: theme.bodyMedium),
              if (_movedTo(event) case (final of, final state)) StateMark(of, state),
              if (mapOrNull(event['about']) case final about?)
                LinkText(
                  isolated(inLanguage(strings, about['title'], about['title_ar']) ?? ''),
                  onTap: tap?.call(about['to'] as String?),
                ),
            ],
          ),
        ),
    ], most: most);
  }

  String _says(Strings strings, Json event) {
    final facts = mapOf(event['facts']);
    final who = Somebody.from(event['who']);

    return together(strings, [
      if (who != null) isolated(who.name(strings)),
      strings.or(
        'workforce.parts.events.${'${event['type']}'.replaceFirst('.', '_')}',
        strings('workforce.parts.events.other'),
      ),
      if (facts case {'step': final Object step, 'steps': final Object steps})
        strings('workforce.parts.events.step', {'n': step, 'of': steps}),
    ]);
  }
}
