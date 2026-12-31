/// What the pages of a question about the business are drawn with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../views/figures.dart';
import '../views/view_block.dart';
import '../views/view_scope.dart';
import 'cases_drawn.dart';

String whatIfSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.whatif.$key', args);

/// A sentence of the server, in the language of the reader.
String saidIn(Strings strings, Object? said) {
  final one = mapOf(said);

  return inLanguage(strings, one['text'] ?? one['en'], one['text_ar'] ?? one['ar']) ?? '';
}

/// When a kept one is for, and whose it is.
String aboutKept(Strings strings, Json one) =>
    '${saidIn(strings, one['question'])} ${daysOfKept(strings, one) ?? ''}. ${whoseKept(strings, one)}.';

/// The days an answer is for.
String? daysOfKept(Strings strings, Json one) =>
    Formats(strings.locale.languageCode).range('${one['starts_on']}', '${one['ends_on']}');

String whoseKept(Strings strings, Json one) => one['is_mine'] == true
    ? whatIfSay(strings, 'mine')
    : whatIfSay(strings, 'of', {'name': isolated('${one['author'] ?? ''}')});

/// The parts of an answer, each drawn as on every page of the center.
class ToldBlocks extends StatelessWidget {
  const ToldBlocks(this.blocks, {super.key, required this.auth, required this.filters});

  final List<Json> blocks;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => ViewScope(
    auth: auth,
    filters: filters,
    companies: const [],
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [for (final one in blocks) ViewBlockCard(ViewBlock.from(one))],
    ),
  );
}

/// A list of an answer whose figures leave out that they are estimates: the figure that decides carries the mark for all.
Json _withoutMarks(Json block) => {
  ...block,
  if (block['kind'] == 'table')
    'rows': [
      for (final row in rowsOf(block['rows']))
        {
          ...row,
          'cells': {
            for (final MapEntry(:key, :value) in mapOf(row['cells']).entries)
              key: value is Map && value['state'] == 'estimated'
                  ? {...value, 'state': 'ok', 'basis': null, 'basis_ar': null}
                  : value,
          },
        },
    ],
};

/// All of an answer but its lead and what speaks against it: its other lines, what moves it most, what it rests on, and
/// what is to be known of it.
List<Widget> restOfAnswer(
  BuildContext context,
  Json answer, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final strings = Strings.of(context);
  final blocks = rowsOf(answer['blocks']);
  final came = rowsOf(answer['came']).where((one) => one['kind'] == 'table').firstOrNull;
  final cases = CasesOf.of(blocks, [?came]);
  bool isOwn(Json one) =>
      const {'against', 'to_know'}.contains(one['key']) || (one['key'] == 'cases' && cases != null);
  final toKnow = blocks.where((one) => one['key'] == 'to_know').firstOrNull;

  return [
    if (cases != null)
      LinesOfCases(cases, says: came == null ? null : saidIn(strings, came['says'])),
    for (final one in blocks)
      if (!isOwn(one))
        one['key'] == 'moves' && one['kind'] == 'table'
            ? WhatMoves(one, cases?.first.middle)
            : ToldBlocks([_withoutMarks(one)], auth: auth, filters: filters),
    Tile(
      title: toKnow == null ? null : saidIn(strings, toKnow['title']),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final one in rowsOf(toKnow?['sentences'])) ProseText(saidIn(strings, one['said'])),
          // True of every figure of the answer, so it is said here and not beside each.
          if (cases?.first.middle case final figure? when figure.isEstimate)
            if ((strings.isArabic ? figure.basisAr : null) ?? figure.basis case final basis?)
              ProseText(basis),
          ProseText(saidIn(strings, answer['method'])),
        ],
      ),
    ),
  ];
}

/// What speaks against an answer, where something does: the piece that stands with it.
Json? againstIt(Json answer) =>
    rowsOf(answer['blocks']).where((one) => one['key'] == 'against').firstOrNull;

class AgainstIt extends StatelessWidget {
  const AgainstIt(this.block, {super.key, this.grip});

  final Json block;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(saidIn(strings, block['title']))),
            for (final one in rowsOf(block['sentences']))
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  ToneMark(one['tone'] as String? ?? 'watch'),
                  Expanded(child: ProseText(saidIn(strings, one['said']))),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

/// Whether something was typed that has not been worked out yet.
bool isAnother(Json? worked, TriedForm form) =>
    worked != null && '${worked['sent']}' != '${form.body()}';
