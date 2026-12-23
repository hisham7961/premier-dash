/// What every part of a paper's page has at hand: the paper, its words and the way to act on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

abstract class PaperPart {
  PaperPart(this.context, this.desk, this.paper, this.words) : strings = Strings.of(context);

  /// Another part of a page that is open.
  PaperPart.of(PaperPart page) : this(page.context, page.desk, page.paper, page.words);

  final BuildContext context;
  final Desk desk;
  final Json paper;
  final PaperWords words;
  final Strings strings;

  int get id => idOf(paper['id']);

  bool get active => paper['state'] == 'active';

  /// The draft of a contract whose words are on this paper. Null on every other one.
  Json? get draft => mapOrNull(paper['drafted_as']);

  Json? get file => mapOrNull(paper['file']);

  /// Its time ended and the file was removed. The record of it stays.
  bool get gone => paper['bytes_discarded_at'] != null;

  TextTheme get textTheme => Theme.of(context).textTheme;

  String dayOf(Object? value) => formatsOf(context).date(value as String?);

  String w(String key, [Map<String, Object?>? args]) => strings('legal.document.$key', args);

  Widget line(String words) => ProseText(words, style: textTheme.bodyMedium);

  Future<Json> onPaper(String name, [Json body = const {}]) =>
      desk.papers.onDocument(id, name, body);

  String decided(Object? who, Object? when) =>
      w('decided', {'who': named(who), 'when': dayOf(when)});

  /// Who decided something about keeping it, when and why, in the sentence [words] names.
  String whoDecided(String words, Json decision) => w('keep.$words', {
    'who': named(decision['by']),
    'date': dayOf(decision['at']),
    'reason': named(decision['reason']),
  });
}
