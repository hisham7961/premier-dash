/// What the pages of work make of the answers of the server: one row for every piece of work, whichever center
/// it stands in, the fields a kind of work asks for, and what is sent back.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' show RowSides;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show wordsAsk, yesNoAsk;
import '../../legal/compliance_pieces.dart' show RowTile;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/work.dart';
import '../quality/quality_words.dart' show saidIn;

String workSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.work.$key', args);

/// What only this app says about work.
String workPhone(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.phone.work.$key', args);

/// Opens an address of this app, or null where it is not the reader's or not here.
typedef Tap = VoidCallback? Function(String? link);

/// The parts of the board, in the order they are read in.
const boardParts = ['now', 'held_up', 'next', 'done'];

/// Where a piece of work comes from.
const workFrom = ['workforce', 'law', 'strategy'];

/// The states of a result, those that count first, and its kinds.
const resultStates = ['passed', 'in_review', 'made', 'sent_back', 'refused', 'kept_back'];
const resultForms = ['answer', 'report', 'table', 'draft', 'list', 'decision_paper'];

/// Whether something of it goes on by itself now. A page asks again only while it does.
bool isMoving(Json order) =>
    const {'queued', 'running', 'stopping', 'retry_scheduled'}.contains(order['stage']) ||
    const {'running', 'stopping'}.contains(mapOf(order['run'])['state']);

/// A piece of work as [OrderRow] draws it: by its order in this office, or, where another center has it, by its
/// task. A title is said only where the record behind it is open to the reader.
Json rowOfWork(Strings strings, Json row) {
  final order = mapOrNull(row['order']);
  final from = row['from'];
  final isKept = row['is_closed_to_you'] == true || order?['is_closed_to_you'] == true;
  final named = <String, dynamic>{
    'title': isKept ? workSay(strings, 'closedTitle') : row['title'],
    'title_ar': null,
    if (from != 'workforce') 'from': workSay(strings, 'from.$from'),
  };

  return order != null
      ? {...order, ...named, 'no_steps': order['steps_known'] == null}
      : {
          ...named,
          'of': 'task',
          'id': row['id'],
          'stage': row['state'],
          'why': row['reason'],
          'who': row['who'],
          'due': row['due'],
          'to': row['to'],
          'no_steps': true,
        };
}

/// An order as a line, with a title in any case and no word about steps nobody counts.
Json lineOf(Strings strings, Json order) => {
  ...order,
  if (order['is_closed_to_you'] == true) ...{
    'title': workSay(strings, 'closedTitle'),
    'title_ar': null,
  },
  'no_steps': order['steps_known'] == null,
};

/// The name a field has in a form, apart from the others that stand there.
String _boxOf(Object? field) => 'asks_$field';

/// The fields a kind of work or a question asks for.
List<FormAsk> fieldAsks(Strings strings, List<Json> fields) => [
  for (final field in fields)
    () {
      final name = _boxOf(field['name']);
      final label = saidIn(strings, field['label']) ?? '${field['name']}';
      final isNeeded = field['is_needed'] == true;
      final choices = rowsOf(field['choices']);

      return switch (field['type']) {
        'choice' => FormAsk.choice(name, label, [
          for (final one in choices)
            ('${one['value']}', saidIn(strings, one['label']) ?? '${one['value']}', null),
        ], required: isNeeded),
        'day' => FormAsk.day(name, label, required: isNeeded),
        'number' => FormAsk.words(name, label, required: isNeeded, number: true),
        'yes_or_no' => yesNoAsk(strings, name, label, required: isNeeded),
        'list' => wordsAsk(name, label, required: isNeeded),
        _ => FormAsk.words(name, label, required: isNeeded, lines: 2),
      };
    }(),
];

/// What was filled in, by the names the server asked with and in the values it offered.
Json fieldAnswers(List<Json> fields, Json answers) => {
  for (final field in fields)
    if (answers[_boxOf(field['name'])] case final Object said when said != '')
      '${field['name']}': switch (field['type']) {
        'choice' =>
          rowsOf(field['choices'])
              .map((one) => one['value'] as Object?)
              .firstWhere((value) => '$value' == '$said', orElse: () => said),
        'number' => int.tryParse(figureTyped(said)) ?? said,
        _ => said,
      },
};

/// Which of [asks] still have to be answered, each with what is said beside it.
Map<String, String> neededOf(Strings strings, List<FormAsk> asks, Json answers) => {
  for (final ask in asks)
    if (ask.required && isBlank(answers[ask.name])) ask.name: strings('legal.frame.needed'),
};

bool isBlank(Object? said) => switch (said) {
  null => true,
  final String words => words.trim().isEmpty,
  final Iterable<Object?> many => many.isEmpty,
  _ => false,
};

/// The beginning of what somebody wrote, as a title: its first sentence or line, cut at a word.
String titleFrom(String words, [int most = 80]) {
  final first = words
      .trim()
      .split(RegExp(r'\n|(?<=[.!?؟])\s'))
      .first
      .replaceFirst(RegExp(r'[.!?؟]+$'), '')
      .trim();
  if (first.length <= most) return first;
  final cut = first.substring(0, most);
  final space = cut.lastIndexOf(' ');

  return '${cut.substring(0, space > 20 ? space : most).trim()}…';
}

/// One piece of work as a line, with whatever else is said in it.
class WorkLine extends StatelessWidget {
  const WorkLine(this.row, {super.key, required this.tap, this.children = const []});

  /// A row of `GET tasks` or of its board.
  final Json row;
  final Tap tap;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => RowSides(
    18,
    child: OrderRow(rowOfWork(Strings.of(context), row), tap: tap, children: children),
  );
}

/// One result in a line: what it says first, whether it counts yet, who made it and when.
class ResultRow extends StatelessWidget {
  const ResultRow(this.result, {super.key, required this.tap, this.isOwn = false});

  /// A line of `GET results`.
  final Json result;
  final Tap tap;

  /// On the page of its work, where the title and who made it stand already.
  final bool isOwn;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isClosed = result['is_closed_to_you'] == true;
    final number = workSay(strings, 'results.number', {'n': result['number']});
    final says = mapOf(result['first_line']);

    return RowTile(
      title: isClosed
          ? workSay(strings, 'results.closed')
          : isOwn
          ? number
          : isolated('${result['title'] ?? number}'),
      onTap: isClosed ? null : tap(result['to'] as String?),
      quiet: isClosed,
      lines: [
        inLanguage(strings, says['text'], says['text_ar']),
        if (!isOwn)
          if (mapOrNull(result['who']) case final who?)
            isolated(inLanguage(strings, who['name'], who['name_ar']) ?? ''),
      ],
      children: [
        StateMark(StateOf.result, result['state'], why: result['why']),
        QuietLine(
          together(strings, [
            strings.or('workforce.work.form.${result['form']}', ''),
            if (result['is_of_a_former_aim'] == true) workSay(strings, 'results.former'),
          ]),
        ),
        SinceWhen(on: result['at']),
      ],
    );
  }
}

/// Whom an address names, `d12` or `u7`, or null.
String? whomIn(String? named) =>
    named != null && RegExp(r'^[du][1-9]\d*$').hasMatch(named) ? named : null;

/// The number of a piece of work an address names, or null.
int? workIn(String? named) => switch (int.tryParse(named ?? '')) {
  final id? when id > 0 => id,
  _ => null,
};
