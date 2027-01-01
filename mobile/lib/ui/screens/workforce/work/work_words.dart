/// What the pages of work make of the answers of the server: one row for every piece of work, whichever center
/// it stands in, the fields a kind of work asks for, and what is sent back.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' show Blank, Headline, Room, RowSides, Signs, Space, Tile;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show wordsAsk, yesNoAsk;
import '../parts/faced_row.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show Somebody;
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
  const WorkLine(this.row, {super.key, required this.tap, this.usual});

  /// A row of `GET tasks` or of its board.
  final Json row;
  final Tap tap;

  /// What the list these rows stand in says once under them.
  final UsualWork? usual;

  @override
  Widget build(BuildContext context) => RowSides(
    18,
    child: OrderRow(
      rowOfWork(Strings.of(context), row),
      tap: tap,
      usualStage: usual?.stage,
      usualWhy: usual?.why,
    ),
  );
}

/// How nearly all of some pieces of work stand, and why: said once under them by [WorkLines].
typedef UsualWork = ({Object? stage, String? why});

/// Pieces of work in one piece, with what most of them agree on said once under them.
class WorkLines extends StatelessWidget {
  const WorkLines(this.rows, {super.key, required this.tap, this.title, this.none, this.foot});

  final List<Json> rows;
  final Tap tap;
  final String? title;

  /// Said where there are none.
  final String? none;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final told = [for (final row in rows) rowOfWork(strings, row)];
    String? stateOf(Json one) => '${one['of'] == 'task' ? 'task' : 'order'} ${one['stage']}';
    final most = usualOf([for (final one in told) stateOf(one)]);
    final like = told.where((one) => stateOf(one) == most).firstOrNull;
    // The words of a task and of an order are not the same: a stage is only left out where all that carry it are alike.
    final isOne =
        like != null && told.every((one) => one['stage'] != like['stage'] || stateOf(one) == most);
    final usual = (
      stage: isOne ? like['stage'] : null,
      why: usualOf([for (final one in told) sentenceOf(strings, one['why'])]),
    );

    return Tile(
      padding: EdgeInsets.fromLTRB(0, title == null ? Space.one : 18, 0, Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (title case final name?)
            Padding(padding: const EdgeInsets.symmetric(horizontal: 18), child: Headline(name)),
          if (rows.isEmpty)
            if (none case final said?) Blank(title: said, room: Room.row, sign: Signs.check),
          for (final row in rows) WorkLine(row, tap: tap, usual: usual),
          if (usual.stage != null || usual.why != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(18, Space.two, 18, Space.two),
              child: UsualLine([
                if (usual.stage != null)
                  stateWord(
                    strings,
                    like!['of'] == 'task' ? StateOf.task : StateOf.order,
                    usual.stage,
                  ),
                usual.why,
              ]),
            ),
          if (foot case final more?)
            Padding(padding: const EdgeInsets.symmetric(horizontal: 18), child: more),
        ],
      ),
    );
  }
}

/// One result in a line: what it says first, then who made it, what it is and when. Whether it counts is said where the
/// list has not said it for all.
class ResultRow extends StatelessWidget {
  const ResultRow(
    this.result, {
    super.key,
    required this.tap,
    this.isOwn = false,
    this.isTheirs = false,
    this.isWithin = false,
    this.isOfItsDay = false,
    this.usualState,
  });

  /// A line of `GET results`.
  final Json result;
  final Tap tap;

  /// On the page of its work, where the title and who made it stand already.
  final bool isOwn;

  /// On the page of whoever made it, so that neither their face nor their name stands in every row.
  final bool isTheirs;

  /// First of a panel that says more under it: its sign begins where the words of the panel begin.
  final bool isWithin;

  /// Under the day it was made on, so that its hour is enough.
  final bool isOfItsDay;

  /// How nearly every row of this list stands. The list says it once.
  final Object? usualState;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isClosed = result['is_closed_to_you'] == true;
    final number = workSay(strings, 'results.number', {'n': result['number']});
    final says = mapOf(result['first_line']);
    final who = isOwn || isTheirs ? null : Somebody.from(result['who']);
    final at = result['at'];

    return RowSides(
      // The panel of whoever made it keeps the sides of its rows itself.
      isTheirs || isWithin ? 0 : 18,
      child: FacedRow(
        name: isClosed
            ? workSay(strings, 'results.closed')
            : isOwn
            ? number
            : isolated('${result['title'] ?? number}'),
        who: who,
        sign: isClosed
            ? Signs.lock
            : isTheirs
            ? null
            : Signs.paper,
        onTap: isClosed ? null : tap(result['to'] as String?),
        isQuiet: isClosed,
        states: [
          if (result['state'] != usualState || result['why'] != null)
            StateMark(StateOf.result, result['state'], why: result['why']),
        ],
        lines: [
          inLanguage(strings, says['text'], says['text_ar']),
          together(strings, [
            if (who != null) isolated(who.name(strings)),
            strings.or('workforce.work.form.${result['form']}', ''),
            if (result['is_of_a_former_aim'] == true) workSay(strings, 'results.former'),
            if (at != null)
              isOfItsDay ? isolated(formatsOf(context).time(at as String?)) : momentOf(context, at),
          ]),
        ],
      ),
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

/// A sentence that stands large: an amount and its currency go into the next line together. With large letters the two
/// are longer than a line, and the currency would break inside.
String amountsWhole(BuildContext context, String words) =>
    MediaQuery.textScalerOf(context).scale(10) > 12
    ? words
    : words.replaceAllMapped(RegExp(r'(\d) (?=[A-Z]{3}\b)'), (found) => '${found[1]}\u00a0');
