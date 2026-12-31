/// How one paper is named in a list, and what is out of the ordinary about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'law_pieces.dart' show IfAny;
import 'paper_words.dart';

/// What every paper of a list agrees on, where there are several: their kind, and that none of them has a file, or one
/// nobody could read. It is said once under them and in no row.
List<String> usualOf(Strings strings, PaperWords words, List<Json> rows) {
  final open = [
    for (final row in rows)
      if (row['withheld'] != true) row,
  ];
  String? shared(String? Function(Json row) of) {
    final said = {for (final row in open) of(row)};

    return open.length < 2 || said.length > 1 ? null : said.single;
  }

  return [?shared((row) => words.kindOf(strings, row)), ?shared((row) => fileSaid(strings, row))];
}

/// What has to be said of the file of a paper. Null for one that was read, and for one set aside, which has its mark.
String? fileSaid(Strings strings, Json row) => switch (fileKey(row)) {
  'extracted' || 'quarantined' => null,
  final file => strings('legal.document.file.$file'),
};

/// One paper of a list: its name with the day it ends or how far off that is, and beneath it what it is and what sets
/// it apart. What is true of all of them stands under the list.
class PaperRow extends StatelessWidget {
  const PaperRow(
    this.row, {
    super.key,
    required this.words,
    required this.onTap,
    this.company,
    this.usual = const [],
  });

  final Json row;
  final PaperWords words;

  /// Whose it is, in a list of several companies.
  final String? company;

  /// Null for one this reader may not open.
  final VoidCallback? onTap;

  /// What [usualOf] says of the whole list.
  final List<String> usual;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    if (row['withheld'] == true) {
      return EntryRow(
        name: inLanguage(strings, row['reason'], row['reason_ar']) ?? '',
        about: company,
      );
    }

    final title = titleOf(strings, row);
    final expiry = mapOf(row['expiry']);
    final toCheck = (row['to_check'] as num?)?.toInt() ?? 0;
    final places = listOf(row['matched_in']);
    final ends = words.mayEnd(row) && expiry['expires_on'] != null ? endsIn(strings, expiry) : null;
    final about = [
      if (words.kindOf(strings, row) case final kind when !usual.contains(kind)) kind,
      if (row['reference'] != null && row['masked'] != true) named(row['reference']),
      if (nameOf(strings, row['authority']) case final authority?) named(authority),
      if (words.mayEnd(row) && ends == null) strings('legal.document.ends.none'),
      if (fileSaid(strings, row) case final file? when !usual.contains(file)) file,
    ];
    // A day somebody has still to confirm is not counted to: it stands alone, and its sentence under the name.
    final isCounted = expiry['proposed'] != true;
    final day = ends == null ? null : formats.date('${expiry['expires_on']}');
    final marks = [
      if (ends != null && !isCounted) NewsMark(ends.text, news: News.watch),
      ...paperMarks(strings, row),
    ];

    return EntryRow(
      name: title == null ? strings('legal.document.nameWithheld') : isolated(title),
      about: [
        ?company,
        if (about.isNotEmpty)
          together(strings, [about.first, for (final one in about.skip(1)) amidLine(one)]),
        if (places.isNotEmpty)
          strings('legal.document.matched', {
            'places': formats.list([
              for (final place in places) strings('legal.document.matchedIn.$place'),
            ]),
          }),
      ].join('\n').ifAny,
      figure: ends == null
          ? null
          : Text(
              isCounted ? ends.text : day!,
              textAlign: TextAlign.end,
              style: EntryRow.figureStyle(context)
                  ?.copyWith(color: isCounted ? toneColor(context, ends.tone) : null),
            ),
      under: isCounted ? day : null,
      beneath: toCheck == 0 && marks.isEmpty
          ? null
          : Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                if (toCheck > 0)
                  NewsMark(strings.plural('legal.document.waitIn', toCheck), news: News.watch),
                ...marks,
              ],
            ),
      onTap: onTap,
    );
  }
}

/// What is out of the ordinary about a paper, a mark each.
List<NewsMark> paperMarks(Strings strings, Json row) => [
  if (row['extraction_state'] == 'quarantined')
    NewsMark(strings('legal.document.file.quarantined'), news: News.critical)
  else if (row['scan_state'] == 'waiting')
    NewsMark(strings('legal.document.file.unscanned'), news: News.watch),
  if (row['is_privileged'] == true)
    NewsMark(strings('legal.document.privileged.chip'), sign: Signs.lock),
  if (row['legal_hold'] == true) NewsMark(strings('legal.document.file.held'), sign: Signs.lock),
  if (listOf(row['content_flags']).isNotEmpty)
    NewsMark(strings('legal.document.file.instructions'), news: News.watch),
  if (row['state'] != 'active') NewsMark(strings('legal.document.state.${row['state']}')),
];
