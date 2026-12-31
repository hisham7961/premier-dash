/// Dated records about one thing: what each says, for how long, who stands behind it, and what a
/// person can do to it once it exists.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/papers.dart';
import '../../kit/mark.dart';
import '../../kit/rows.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart' show today;
import 'paper_pieces.dart';

/// Who stands behind a record: a person who checked it, a person who only said it, or a model.
({String words, Signal signal}) provenanceOf(Strings strings, Json record) => switch (record) {
  {'is_confirmed': true} => (words: strings('legal.shared.confirmed'), signal: Signal.positive),
  {'provenance': 'ai_proposed'} => (words: strings('legal.shared.suggested'), signal: Signal.info),
  _ => (words: strings('legal.shared.stated'), signal: Signal.warning),
};

/// How far a record can be relied on: the usual, that somebody checked it, belongs into its quiet line, and anything less is
/// news beside its name.
({String? quiet, NewsMark? news}) reliedOn(Strings strings, Json record) {
  final (:words, :signal) = provenanceOf(strings, record);

  return signal == Signal.positive
      ? (quiet: words, news: null)
      : (quiet: null, news: NewsMark(words, news: signal == Signal.info ? News.calm : News.watch));
}

/// "Since 1 January 2025", or the days it began and stopped. Empty where neither is on record.
String periodOf(BuildContext context, Json record) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return switch ((record['effective_from'], record['effective_to'])) {
    (final String from, final String to) => formats.range(from, to) ?? '',
    (final String from, _) => strings(
      from.compareTo(today) > 0 ? 'legal.shared.starting' : 'legal.shared.since',
      {'on': formats.date(from)},
    ),
    (_, final String to) => '${strings('legal.shared.until')} ${formats.date(to)}',
    _ => '',
  };
}

/// One of them as a row: what it is about, then on one line what is said of it, since when and that somebody checked it. Only
/// one that nobody checked has a mark, and stands with the act that settles it.
class DatedRecord extends StatelessWidget {
  const DatedRecord(
    this.record, {
    super.key,
    required this.name,
    required this.says,
    this.note,
    this.acts = const [],
    this.done,
  });

  final Json record;
  final String name;
  final String says;

  /// What was written beside it, or what a reader has to know about it.
  final String? note;

  /// None for somebody who may only read.
  final List<RecordAct?> acts;

  /// What becomes of an answer on a page that is not one record.
  final Future<void> Function(Object answer)? done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (:quiet, :news) = reliedOn(strings, record);

    return EntryRow(
      name: name,
      state: news,
      about: [
        together(strings, [says, amidLine(periodOf(context, record)), amidLine(quiet)]),
        if (note case final note? when note.isNotEmpty) note,
      ].join('\n'),
      beneath: acts.nonNulls.isEmpty ? null : ActRow(acts, done: done),
    );
  }
}

/// What is done to a record once it exists. [send] takes what the form was answered with.
class RecordActs {
  const RecordActs(this.strings);

  final Strings strings;

  /// Says what it was checked against, which is what lets a rule read it.
  RecordAct confirm(
    Future<Object?> Function(Json body) send, {
    bool proposed = false,
    bool isMain = false,
    String? about,
  }) => RecordAct.asking(
    strings(proposed ? 'legal.shared.accept' : 'legal.shared.confirm'),
    () => AskSheet(
      title: strings('legal.shared.confirmTitle'),
      about: about,
      body: strings('legal.shared.confirmIntro'),
      action: strings('legal.shared.confirm'),
      asks: (_) => [
        FormAsk.words('checked_against', strings('legal.shared.checkedAgainst'), required: true),
      ],
      send: send,
    ),
    primary: isMain,
  );

  RecordAct end(Future<Object?> Function(Json body) send, {String? about}) => RecordAct.asking(
    strings('legal.shared.end'),
    () => AskSheet(
      title: strings('legal.shared.endTitle'),
      about: about,
      body: strings('legal.shared.endIntro'),
      action: strings('legal.shared.end'),
      held: {'last_day': today},
      asks: (_) => [FormAsk.day('last_day', strings('legal.shared.lastDay'), required: true)],
      send: send,
    ),
    quiet: true,
  );

  /// A suggestion nobody accepts stops on the day it is refused, or on its first day if that is
  /// later.
  RecordAct refuse(Json record, Future<Object?> Function(Json body) send, {String? about}) =>
      RecordAct.asking(
        strings('legal.shared.refuse'),
        () => AskSheet(
          title: strings('legal.shared.refuseTitle'),
          about: about,
          body: strings('legal.shared.refuseIntro'),
          action: strings('legal.shared.refuse'),
          send: (_) {
            final from = '${record['effective_from'] ?? ''}';

            return send({'last_day': from.compareTo(today) > 0 ? from : today});
          },
        ),
        quiet: true,
      );
}
