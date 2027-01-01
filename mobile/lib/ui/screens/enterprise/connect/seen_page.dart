/// The first page of an account that was tried: is this what I expected?
///
/// Every row that came is a dot, those that would not be taken in are open. The rows stand under them as the records they
/// would be, the first one open. What nobody told and nobody described is folded.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'connect_parts.dart';

class SeenPage extends StatelessWidget {
  const SeenPage(this.page, {super.key, this.answer});

  final Json page;

  /// Whether it is right: asked where the rows stand, as long as nobody has said it.
  final Widget? answer;

  static String _say(Strings strings, Object? word) =>
      inLanguage(strings, mapOf(word)['text'], mapOf(word)['text_ar']) ?? '';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String say(Object? word) => _say(strings, word);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('enterprise.builder.preview.$key', args);
    final (came, taken) = (idOf(page['came']), idOf(page['taken']));
    final refusedAll = idOf(page['refused_all']);
    final (rows, refused) = (rowsOf(page['rows']), rowsOf(page['refused']));
    final sum = strings.plural('enterprise.builder.preview.sum', came, {
      'came': formats.count(came),
      'taken': formats.count(taken),
      'refused': formats.count(refusedAll),
    });
    final untold = [
      (
        t('unknownWords'),
        [
          for (final one in rowsOf(page['unknown_words']))
            '${isolated('${one['word']}')} (${formats.count(idOf(one['times']))})',
        ],
      ),
      (t('missing'), amidLines([for (final one in rowsOf(page['missing_labels'])) say(one)])),
      (
        t('undescribed'),
        [for (final one in rowsOf(page['undescribed'])) isolated('${one['place']}')],
      ),
      (t('untold'), amidLines([for (final one in rowsOf(page['untold'])) say(one['label'])])),
      (t('without'), amidLines([for (final one in rowsOf(page['without'])) say(one['label'])])),
    ].where((one) => one.$2.isNotEmpty).toList();

    return Tile(
      title: centerSay(strings, 'steps.cameTitle'),
      about: page['dataset_label'] == null ? null : say(page['dataset_label']),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (came > 0)
            CountDots([
              (t('yes'), taken, (hues) => hues.teal),
              (t('no'), refusedAll, (hues) => hues.coral),
            ], says: sum),
          Text(
            page['goes_on'] == true ? '$sum ${t('goesOn')}' : sum,
            style: context.type.titleSmall,
          ),
          if (page['rows_not_shown'] != null) ProseText(centerSay(strings, 'steps.closedRows')),
          if (rows.isEmpty && refused.isEmpty && page['rows_not_shown'] == null)
            ProseText(centerSay(strings, 'phone.noRow')),
          for (final (at, row) in rows.indexed) ...[
            _row(strings, formats, row, isOpen: at == 0),
            if (at == 0) ?answer,
          ],
          if (rows.isEmpty) ?answer,
          if (refused.isNotEmpty)
            FoldRow(
              name: strings.plural('enterprise.builder.preview.refused', refusedAll),
              isOpen: rows.isEmpty,
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  for (final one in refused)
                    EntryRow(
                      name: one['key'] == null ? t('noNumber') : isolated('${one['key']}'),
                      about: [
                        if (one['label'] != null) say(one['label']),
                        say(one['says']),
                      ].join(': '),
                    ),
                ],
              ),
            ),
          if (untold.isNotEmpty)
            FoldRow(
              name: centerSay(strings, 'phone.notTold'),
              about: formats.facts(amidLines([for (final (name, _) in untold) name])),
              isAboutKept: false,
              within: (context) =>
                  Pairs([for (final (name, all) in untold) (name, formats.list(all))]),
            ),
        ],
      ),
    );
  }

  /// A record as it would stand here: its number, when it is of and how it stands, and under it all that was told.
  Widget _row(Strings strings, Formats formats, Json row, {required bool isOpen}) {
    String t(String key) => strings('enterprise.builder.preview.$key');
    String of(Json field, {bool isInList = false}) => switch (field['type']) {
      _ when field['value_label'] != null => _say(strings, field['value_label']),
      'person' || 'private' => t('closed'),
      'flag' => t(field['value'] == true ? 'yes' : 'no'),
      'moment' when isInList => isolated(formats.momentInList('${field['value']}')),
      'day' when isInList => isolated(formats.dayInList('${field['value']}')),
      'moment' => isolated(formats.dateTime('${field['value']}')),
      'day' => isolated(formats.date('${field['value']}')),
      _ => isolated('${field['value']}'),
    };
    final told = [
      for (final field in rowsOf(row['fields']))
        if (field['value'] != null && field['type'] != 'rows') field,
    ];
    final first = [
      for (final field in told)
        if (field['value_label'] != null || field['type'] == 'moment' || field['type'] == 'day')
          field,
    ].take(3);

    return FoldRow(
      name: isolated('${row['key']}'),
      about: first.isEmpty
          ? null
          : formats.facts(amidLines([for (final field in first) of(field, isInList: true)])),
      isAboutKept: false,
      isOpen: isOpen,
      within: (context) => Pairs([
        for (final field in told) (_say(strings, field['label']), of(field)),
        for (final field in rowsOf(row['fields']))
          if (field['type'] == 'rows')
            (
              _say(strings, field['label']),
              [
                for (final inner in listOf(field['value']))
                  [
                    for (final its in rowsOf(inner))
                      if (its['value'] != null) '${_say(strings, its['label'])} ${of(its)}',
                  ].join(strings.isArabic ? '، ' : ', '),
              ].where((line) => line.isNotEmpty).join('\n'),
            ),
      ]),
    );
  }
}
