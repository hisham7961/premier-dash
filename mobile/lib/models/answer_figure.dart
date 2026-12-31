/// A figure of an answer, as the server wrote it, taken apart into what it is and how it moved. The server writes the
/// movement in brackets behind the figure ("1,204.500 KWD (9.12% vs. compared period)"): the words stay its own, and
/// a sign is put before them. The same reading as on the web (`lib/answerFigure.js`).
library;

import 'assistant.dart' show AnswerBlock, AnswerSource;

final _moved = RegExp(r'^(.*\S)\s\(([-−+]?)([\d.,]+)([%٪])([^()]*)\)$', unicode: true);
final _whole = RegExp(r'^([-−+]?[\d,]+)((?:\.\d+)?(?:\s.*)?)$', unicode: true);
final _measured = RegExp(r'^([\d,]+(?:\.\d+)?)(?: ([A-Z]{3}))?((?: \([^()]*\))*)$', unicode: true);

/// [figure] is what was measured, [moved] by how much it differs with its sign, [against] what it was held against.
/// [isUp] is not known where nothing moved.
typedef AnswerFigure = ({String figure, bool? isUp, String? moved, String? against});

AnswerFigure figureOf(String value) {
  final parts = _moved.firstMatch(value);
  if (parts == null) return (figure: value, isUp: null, moved: null, against: null);
  final (sign, much) = (parts.group(2)!, parts.group(3)!);
  final isUp = RegExp(r'^[0.,]*$').hasMatch(much) ? null : sign.isEmpty || sign == '+';

  return (
    figure: parts.group(1)!,
    isUp: isUp,
    moved: '${sign.isEmpty && isUp == true ? '+' : sign}$much${parts.group(4)}',
    against: parts.group(5)!.trim(),
  );
}

/// The figure as it is read: its whole part first, and its places and its currency quieter beside it.
(String, String) readAs(String figure) => switch (_whole.firstMatch(figure)) {
  final parts? => (parts.group(1)!, parts.group(2)!),
  null => (figure, ''),
};

/// How long the bar of each row of a table is, against the longest: of its first measured column, where every row was
/// measured in one unit and none is below nought. Null where the rows cannot be laid beside each other so.
List<({double share, bool isEstimate})>? barsOf(AnswerBlock block) {
  final key = block.columns.where((one) => one.kind == 'metric').firstOrNull?.key;
  if (key == null || block.columns.first.kind == 'metric' || block.rows.length < 2) return null;
  final read = [for (final row in block.rows) _measured.firstMatch(row[key] ?? '')];
  if (read.contains(null) || {for (final one in read) one!.group(2)}.length > 1) return null;
  // The length of a line and no figure: what is read stands beside it as it was written.
  final worth = [for (final one in read) double.parse(one!.group(1)!.replaceAll(',', ''))];
  final most = worth.reduce((a, b) => a > b ? a : b);
  if (most <= 0) return null;

  return [
    for (final (at, one) in worth.indexed)
      (share: one / most, isEstimate: RegExp('تقدير|estimate').hasMatch(read[at]!.group(3)!)),
  ];
}

/// What an answer is about.
enum AnswerMatter { sold, owed, money, goods, people, other }

/// By the first page the server read it from.
AnswerMatter matterOf(List<AnswerSource> sources) => switch (sources.firstOrNull?.href ?? '') {
  final to
      when RegExp(r'^/(sales|orders|quotations|products|brands|subscriptions|targets)\b')
          .hasMatch(to) =>
    AnswerMatter.sold,
  final to when RegExp(r'^/(receivables|payables|collections)\b').hasMatch(to) => AnswerMatter.owed,
  final to when RegExp(r'^/(cash|bank|finance|expenses|profit|budget)').hasMatch(to) =>
    AnswerMatter.money,
  final to when RegExp(r'^/(inventory|stock|purchases|suppliers|shipments)').hasMatch(to) =>
    AnswerMatter.goods,
  final to when RegExp(r'^/(customers|people|workforce|team)').hasMatch(to) => AnswerMatter.people,
  _ => AnswerMatter.other,
};
