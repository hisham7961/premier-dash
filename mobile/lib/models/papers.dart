/// What the pages about papers and letters read out of an answer: a name in the reader's language,
/// how long is left, where something is written, and what is offered next.
///
/// The rules are the web's (`legalWords.js`, `letterSteps.js`, `letterWriting.js`, `letterPapers.js`
/// in `resources/js/lib`), so that both clients offer the same thing at the same moment.
library;

import 'dart:convert';

import '../core/formats.dart';
import '../core/money.dart';
import '../l10n/strings.dart';
import 'json.dart';
import 'metric.dart';

typedef Json = Map<String, dynamic>;

/// How much a word wants attention. Never said by a colour alone.
enum Urgency { danger, warning, info }

typedef Said = ({String text, Urgency? tone});

List<Json> rowsOf(Object? raw) => [
  for (final row in listOf(raw).whereType<Map<dynamic, dynamic>>()) row.cast<String, dynamic>(),
];

/// The words written for this reader's language, or the other language's where there are none.
String? inLanguage(Strings strings, Object? english, Object? arabic) {
  final (en, ar) = ('${english ?? ''}', '${arabic ?? ''}');
  final said = strings.isArabic ? (ar.isEmpty ? en : ar) : (en.isEmpty ? ar : en);

  return said.isEmpty ? null : said;
}

/// Words of a chip or a heading taken into a line of ours: "2 in force". An abbreviation keeps its
/// capitals, and Arabic has none.
String amidLine(String? words) => words == null || words.isEmpty
    ? ''
    : RegExp(r'^\p{Lu}{2}', unicode: true).hasMatch(words)
    ? words
    : '${words[0].toLowerCase()}${words.substring(1)}';

/// Words of our own joined on one line: the first begins it, the others go on in it. A language or a system keeps the
/// capital of its name.
List<String> amidLines(Iterable<String> all) => [
  for (final (at, one) in all.indexed)
    at == 0 || RegExp(r'^(Arabic|English|Odoo|Premier)\b').hasMatch(one) ? one : amidLine(one),
];

/// The other way round: words written for the middle of a line that begin one here. A name in its own direction and
/// Arabic stay as they are.
String atStart(String words) => RegExp(r'^\p{Ll}', unicode: true).hasMatch(words)
    ? '${words[0].toUpperCase()}${words.substring(1)}'
    : words;

/// A name inside a sentence: kept whole, and in its own direction whichever way the sentence runs.
String named(Object? name) => name == null || '$name'.isEmpty
    ? ''
    : '${Formats.firstStrongIsolate}$name${Formats.popDirectionalIsolate}';

/// Words to be kept as if they had been typed: without the marks that hold a name together in a sentence.
String asTyped(String words) => words.replaceAll(RegExp('[\u2066-\u2069]'), '');

/// Somebody in a list of people. Where two have one name, the server sends what each signs in with.
String calledApart(Json person) => person['sign_in'] == null
    ? named(person['name'])
    : '${named(person['name'])} (${named(person['sign_in'])})';

/// People as a form offers them, what tells two of one name apart on a line of its own.
List<(String, String, String?)> peopleChoices(Iterable<Json> people) => [
  for (final person in people)
    (
      '${person['id']}',
      named(person['name']),
      person['sign_in'] == null ? null : named(person['sign_in']),
    ),
];

String? nameOf(Strings strings, Object? thing) => switch (thing) {
  {'name': final Object? name, 'name_ar': final Object? arabic} => inLanguage(
    strings,
    name,
    arabic,
  ),
  {'name': final Object? name} => inLanguage(strings, name, null),
  _ => null,
};

/// A paper's title, or null where it names a party this reader may not see.
String? titleOf(Strings strings, Json? row) => row == null || row['masked'] == true
    ? null
    : inLanguage(strings, row['title'], row['title_ar']);

/// A letter's subject, or null where it is withheld from this reader.
String? subjectOf(Strings strings, Json? row) => row == null || row['masked'] == true
    ? null
    : inLanguage(strings, row['subject'], row['subject_ar']);

/// A name the server sent in both languages as `{en, ar}`.
String labelOf(Strings strings, Object? label, String fallback) =>
    label is Map ? inLanguage(strings, label['en'], label['ar']) ?? fallback : fallback;

/// Short words about one thing, one after another on a line.
String together(Strings strings, List<String?> words) =>
    words.nonNulls.where((word) => word.isNotEmpty).join(strings.isArabic ? '، ' : ', ');

/// A count the server sent as a plain number, as the figure a strip prints.
Metric counted(Object? number) =>
    number is num ? Metric(state: MetricState.ok, raw: number.toInt()) : Metric.missing;

/// Which of a list's views its filters amount to: the most particular one they satisfy, or null for a
/// list narrowed in some way of the reader's own.
String? viewOf(Map<String, Map<String, String>> views, Map<String, String> filters) {
  final satisfied = [
    for (final MapEntry(key: name, value: asks) in views.entries)
      if (asks.entries.every((ask) => filters[ask.key] == ask.value)) (name, asks.length),
  ]..sort((a, b) => b.$2.compareTo(a.$2));

  return satisfied.firstOrNull?.$1;
}

// ─── Papers ───

/// What became of a paper's file, as the last part of its key in `legal.document.file`.
String fileKey(Json row) =>
    row['bytes_discarded_at'] != null ? 'removed' : '${row['extraction_state'] ?? 'none'}';

/// How a file nobody can read is announced. One whose time ended is as it should be.
Urgency fileTone(String key) => switch (key) {
  'quarantined' => Urgency.danger,
  'waiting' || 'removed' => Urgency.info,
  _ => Urgency.warning,
};

/// Shut for everybody: the malware scan found something in it, or has not looked at it yet.
bool isShut(Json row) => const {'quarantined', 'waiting'}.contains(row['scan_state']);

/// Whether nobody can read its file, so that its words are missing wherever they would be used.
bool isUnread(Json row) => !const {'extracted', 'none', 'withheld'}.contains(fileKey(row));

/// Days to a day, or null where no day is counted to.
int? daysTo(Object? metric) {
  final read = Metric.from(metric);

  return read.isAvailable ? num.tryParse('${read.raw}')?.toInt() : null;
}

/// How long a paper still has, or why nobody can say.
Said endsIn(Strings strings, Json expiry) {
  final none = (text: strings('legal.document.ends.none'), tone: null);

  if (expiry['expires_on'] == null) return none;
  if (expiry['proposed'] == true) {
    return (text: strings('legal.document.ends.unconfirmed'), tone: Urgency.warning);
  }

  final days = daysTo(expiry['days_remaining']);
  final tone = switch (expiry['position']) {
    'lapsed' => Urgency.danger,
    'lapsing' => Urgency.warning,
    _ => null,
  };

  return switch (days) {
    null => none,
    0 => (text: strings('legal.document.ends.today'), tone: tone),
    > 0 => (text: strings.plural('legal.document.ends.in', days), tone: tone),
    _ => (text: strings.plural('legal.document.ends.ago', -days), tone: tone),
  };
}

/// "21 calendar days from the day it was received", for a period a paper states.
String periodText(Strings strings, Json period) {
  final days = (period['days'] as num?)?.toInt() ?? 0;

  return '${strings.plural('legal.document.period.${period['day_type'] ?? 'unstated'}', days)} '
      '${strings('legal.document.runsFrom.${period['runs_from'] ?? 'unstated'}')}';
}

/// What a paper says of one thing, as a reader reads it. Null where the words are withheld.
String? valueText(Strings strings, Json? value) {
  if (value == null) return null;
  if (value['date'] != null) {
    return Formats(strings.locale.languageCode).date('${value['date']}');
  }
  if (value['days'] != null) return periodText(strings, value);
  if (value['amount'] != null) {
    final amount = Decimal.tryParse(value['amount']);

    return '${amount == null ? value['amount'] : const MoneyFormat().format(amount)} ${value['currency'] ?? ''}'
        .trim();
  }

  // Kept whole: the dash of "EX-1234567" is not a sign, and changes ends in Arabic if it is let go.
  final words = named(value['number'] ?? value['name']);

  return words.isEmpty ? null : words;
}

/// Where in a paper something is written: "Clause 2.1: Page 2, line 4".
String? placeOf(Strings strings, Json at) {
  final (page, line, section) = (at['cited_page'], at['cited_line'], at['cited_section']);
  final place = switch ((page, line)) {
    (null, null) => null,
    (_, null) => strings('legal.document.place.page', {'page': page}),
    (null, _) => strings('legal.document.place.onlyLine', {'line': line}),
    _ => strings('legal.document.place.line', {'page': page, 'line': line}),
  };

  return section != null && place != null
      ? strings('legal.document.place.section', {'section': named(section), 'place': place})
      : place;
}

/// What stands under words copied from a paper: where they are in it, and what the mark in them means
/// where a figure could not be read from a picture.
String? aboutQuote(Strings strings, String quote, Json at) {
  final said = [
    ?placeOf(strings, at),
    if (quote.contains('[?]')) strings('legal.document.leftOut'),
  ].join('. ');

  return said.isEmpty ? null : said;
}

/// A form as the fields a file goes up with. What was left blank is not sent, so the server reads it
/// from the paper and marks it as a proposal.
Map<String, String> fieldsOf(Json values) => {
  for (final MapEntry(key: name, :value) in values.entries)
    if (value != null && value != false && '$value'.trim().isNotEmpty)
      name: value == true ? '1' : '$value'.trim(),
};

/// What a person changed on a form, to send and nothing else.
///
/// A date sent back unchanged would be recorded as written by whoever pressed save, in place of the
/// person who confirmed it. An emptied box is an answer: it says there is none.
Json changedFields(Json before, Json after) => {
  for (final MapEntry(key: name, :value) in after.entries)
    if ('${value ?? ''}' != '${before[name] ?? ''}')
      name: value is String && value.isEmpty ? null : value,
};

// ─── Letters ───

/// Where a letter's answer stands: days left, days late, or why no day is counted.
Said answerBy(Strings strings, Json? deadline, {int soon = 14}) {
  final position = deadline?['position'];
  final days = daysTo(deadline?['days_remaining']);

  if (position == 'overdue' && days != null) {
    return (text: strings.plural('legal.letter.position.overdue', -days), tone: Urgency.danger);
  }
  if (position == 'due' && days != null) {
    return (
      text: days == 0
          ? strings('legal.letter.position.today')
          : strings.plural('legal.letter.position.due', days),
      tone: days <= soon ? Urgency.warning : null,
    );
  }

  const open = {'unconfirmed', 'not_counted', 'not_read', 'none_found'};

  return (
    text: strings('legal.letter.position.${position ?? 'not_read'}'),
    tone: open.contains(position) ? Urgency.warning : null,
  );
}

/// The answer to a letter that is still in use, from the letters of its exchange.
Json? replyTo(Json letter) => [
  for (final other in rowsOf(letter['letters']))
    if (other['replies_to_id'] == letter['id'] &&
        other['direction'] == 'outgoing' &&
        other['state'] != 'withdrawn')
      other,
].lastOrNull;

bool isOurs(Json letter) => letter['direction'] == 'outgoing';

/// A letter nothing more is expected of keeps its record as it is.
bool isOver(Json letter) => const {'closed', 'withdrawn'}.contains(letter['state']);

/// Whether its details, its words and its checklist may still be changed.
bool mayChange(Json letter) =>
    isOurs(letter) ? letter['state'] == 'internal_draft' : !isOver(letter);

/// Whether there is something to put before whoever approves: words with nothing left to write, or a
/// paper.
bool isWritten(Json letter) => switch (mapOrNull(letter['draft'])) {
  final draft? => draft['gaps'] == 0 && listOf(draft['paragraphs']).isNotEmpty,
  null => letter['legal_document_id'] != null,
};

/// The one thing to do about a letter next.
enum LetterStep { open, prepare, write, ask, decide, send, revise }

/// Null where the letter waits for somebody else, or for nothing. The server refuses what is out of
/// turn; this decides what is offered, so that no button only ever answers with a refusal.
///
/// Whoever works on letters writes most of them. One about a report of harm is written by whoever may
/// read about the person, and what became of it is recorded by anybody who works on letters.
LetterStep? nextStep(Json letter, {required bool mayFile}) {
  final mayWrite = mayFile && letter['may_be_written'] != false;

  if (!isOurs(letter)) {
    if (replyTo(letter) != null) return LetterStep.open;

    return mayWrite &&
            letter['answered'] != true &&
            letter['masked'] != true &&
            letter['state'] == 'received'
        ? LetterStep.prepare
        : null;
  }

  final approval = mapOrNull(letter['approval']);
  final covers = approval?['covers_this_letter'] == true;
  final lapsed = approval?['has_lapsed'] == true;

  if (letter['state'] == 'internal_draft') {
    if (approval?['status'] == 'pending' && covers) {
      return approval?['may_decide'] == true ? LetterStep.decide : null;
    }
    if (!mayWrite || letter['masked'] == true) return null;

    return isWritten(letter) ? LetterStep.ask : LetterStep.write;
  }

  if (letter['state'] != 'approved' || !mayFile) return null;
  if (approval?['status'] == 'approved' && covers && !lapsed && approval?['consumed_at'] == null) {
    return LetterStep.send;
  }
  if (!mayWrite) return null;

  // Approved, and either time has run out on it or what it covered has changed since.
  return lapsed && covers ? LetterStep.ask : LetterStep.revise;
}

/// What a person may record as having happened to it.
///
/// Approving is done where the request is read, and sending has a step of its own. A letter that came
/// to us is not accepted or refused by anybody: it is answered, or it is closed.
List<String> eventsOf(Json letter) => [
  for (final to in listOf(letter['available_transitions']).map((to) => '$to'))
    if (isOurs(letter) ? !const {'approved', 'sent'}.contains(to) : to == 'closed') to,
];

/// One paragraph of an answer while somebody is writing it.
///
/// What a source says is looked up by the server and not carried here: a paragraph sends which paper
/// it rests on and the words it quotes, and nothing about whether they were found.
class Paragraph {
  Paragraph({
    this.kind = 'statement',
    this.text = '',
    this.textAr = '',
    this.about,
    this.restsOn = const [],
  });

  factory Paragraph.saved(Json row) => Paragraph(
    kind: '${row['kind']}',
    text: '${row['text'] ?? ''}',
    textAr: '${row['text_ar'] ?? ''}',
    about: mapOrNull(row['about']),
    restsOn: rowsOf(row['rests_on']),
  );

  /// The paragraphs of a saved version, to change. A letter with none starts with one to fill in.
  static List<Paragraph> opened(Json? draft) {
    final held = [for (final row in rowsOf(draft?['paragraphs'])) Paragraph.saved(row)];

    return held.isEmpty ? [Paragraph()] : held;
  }

  String kind;
  String text;
  String textAr;
  final Json? about;
  List<Json> restsOn;

  static Json _source(Json source) => switch (source['kind']) {
    'document' => {
      'kind': 'document',
      'document_id': source['document_id'],
      if ('${source['quote'] ?? ''}'.isNotEmpty) 'quote': source['quote'],
    },
    'rule' => {'kind': 'rule', 'rule_version_id': source['rule_version_id']},
    _ => {'kind': source['kind']},
  };

  /// As the server takes it. Only a statement rests on something.
  Json get written => {
    'kind': kind,
    'text': text.trim().isEmpty ? null : text.trim(),
    'text_ar': textAr.trim().isEmpty ? null : textAr.trim(),
    'about': ?about,
    'rests_on': kind == 'wording' ? const <Json>[] : [for (final one in restsOn) _source(one)],
  };
}

/// The letter as it would be sent, to tell what is on screen from what was opened.
String writtenOut(List<Paragraph> paragraphs) =>
    jsonEncode([for (final paragraph in paragraphs) paragraph.written]);

/// What a paragraph still to be written is for.
String gapText(Strings strings, Json? about) => strings
    .or('legal.letter.reply.gapFor.${about?['for']}', strings('legal.letter.reply.gapPlain'))
    .replaceAll('{title}', named(inLanguage(strings, about?['title'], about?['title_ar'])));

/// What a statement rests on, by name: a paper and its version, a rule, the letter being answered, or
/// the case it is about.
String sourceName(Strings strings, Json source) {
  if (source['withheld'] == true) return strings('legal.letter.reply.source.withheld');
  if (source['kind'] == 'letter') return strings('legal.letter.reply.source.letter');

  final title =
      inLanguage(strings, source['title'], source['title_ar']) ??
      strings('legal.letter.reply.source.${source['kind']}');

  return source['version'] == null
      ? title
      : strings('legal.letter.reply.source.version', {
          'title': named(title),
          'version': source['version'],
        });
}
