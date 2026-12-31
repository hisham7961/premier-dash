/// What the pages of approvals, rules, emergencies and the trail read out of the answers of the server.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid;
import '../parts/moments.dart' show dayOf;

String govSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.gov.$key', args);

/// `{name, name_ar}` in the reader's language, or null.
String? nameIn(Strings strings, Object? one) =>
    one is Map ? inLanguage(strings, one['name'], one['name_ar']) : null;

/// Whoever signed something, by the name alone: only people set a rule, lend a permission or stop work.
String signedBy(Strings strings, Object? who) => isolated(nameIn(strings, who) ?? '');

/// Several of them as one run.
String namesIn(BuildContext context, Object? many) =>
    formatsOf(context)
        .list([for (final one in rowsOf(many)) nameIn(Strings.of(context), one) ?? '']);

/// A request is called by its title, or by what it asks for where another center asks it.
String requestCalled(Strings strings, Json request) =>
    inLanguage(strings, request['title'], request['title_ar']) ??
    nameIn(strings, request['operation']) ??
    '';

/// Why the reader may not answer: what they did in it, or the permission they lack. Null where they may, or
/// where nothing waits.
String? whyNotIn(Strings strings, Json request) {
  if (request['status'] != 'pending' || request['waits_for_you'] == true) return null;
  if (mapOrNull(request['why_not_yours']) case final why?) {
    return inLanguage(strings, why['en'], why['ar']);
  }
  final lacks = nameIn(strings, request['takes']);

  return lacks == null
      ? govSay(strings, 'approvals.notYours')
      : govSay(strings, 'approvals.takes', {'permission': isolated(lacks)});
}

/// One line of what is asked for, as text: a sentence, a number, a day, a list or an amount. What it does not know is
/// said to be nothing here, never nought.
String askedValue(BuildContext context, Json line) {
  final strings = Strings.of(context);
  final nothing = strings('workforce.phone.gov.nothingThere');

  return switch (line['kind']) {
    'count' => line['count'] == null ? nothing : countOf(context, line['count']),
    'money' =>
      line['amount'] == null
          ? nothing
          : amountSaid(context, line['amount'], line['currency'], digits: line['decimals'] as int?),
    'day' => line['on'] == null ? nothing : dayOf(context, line['on']),
    'days' => switch ((line['from'], line['to'])) {
      (final Object from, final Object to) => strings('legal.record.heldBetween', {
        'from': dayOf(context, from),
        'to': dayOf(context, to),
      }),
      (final Object from, null) => strings('legal.approval.withNoEnd', {
        'from': dayOf(context, from),
      }),
      (null, final Object to) => strings('legal.record.heldUntil', {'on': dayOf(context, to)}),
      _ => nothing,
    },
    'list' => switch ([
      for (final one in rowsOf(line['items'])) inLanguage(strings, one['en'], one['ar']) ?? '',
      if (line['more'] case final int more when more > 0)
        more == 1
            ? govSay(strings, 'decides.moreOne')
            : govSay(strings, 'decides.more', {'n': countOf(context, more)}),
    ]) {
      [] => nothing,
      final items => formatsOf(context).list(items),
    },
    _ => switch (mapOrNull(line['text'])) {
      final text? => inLanguage(strings, text['en'], text['ar']) ?? nothing,
      null => nothing,
    },
  };
}

String askedLabel(Strings strings, Json line) =>
    inLanguage(strings, mapOf(line['label'])['en'], mapOf(line['label'])['ar']) ?? '';

/// What is asked for now and was not, or not so, when it was read. Compared by what each line says, so that
/// only what a reader would see as new is shown to them.
List<({String label, String before, String now})> whatIsNew(
  BuildContext context,
  Json read,
  Json now,
) {
  final strings = Strings.of(context);
  Map<String, String> said(Json request) => {
    for (final line in rowsOf(request['asked']))
      askedLabel(strings, line): askedValue(context, line),
  };
  final (before, after) = (said(read), said(now));
  final nothing = strings('workforce.phone.gov.nothingThere');

  return [
    for (final label in {...after.keys, ...before.keys})
      if (before[label] != after[label])
        (label: label, before: before[label] ?? nothing, now: after[label] ?? nothing),
  ];
}
