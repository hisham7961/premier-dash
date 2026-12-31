/// One form for everything the compliance pages record, drawn from the questions it is given.
///
/// The server checks what was entered and says what is wrong in sentences. The ones about a question
/// of this form are printed beside it and the rest above the button, so no rule is kept a second
/// time here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart' show amidLine, amidLines, calledApart;
import '../../../theme/app_theme.dart';
import '../../kit/field.dart' show FindField;
import '../../kit/fold.dart' show FoldRow;
import '../../kit/sheet.dart' show pickDay;
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';

// ─── What a form chooses from ───

/// One thing to choose: the value that is sent, and its name.
typedef Option = (String, String);

/// The list a question chooses from, or null for one that carries its own options.
String? _listOf(Question question) => switch (question.type) {
  'record' || 'records' => 'records:${question.recordKind}',
  'entry' || 'requirement' => '${question.type}:${question.area ?? ''}',
  'place' || 'places' => 'place',
  'jurisdiction' || 'jurisdictions' => 'jurisdiction',
  'document' || 'documents' => 'document',
  // Each step is given to one of them.
  'steps' => 'person',
  'person' when question.area != null => 'person:${question.area}',
  'person' || 'control' || 'duty' || 'risk' || 'area' || 'workflow' => question.type,
  _ => null,
};

/// Every list these questions choose from, each asked for once.
///
/// Asked for when a form opens and not kept: somebody may have added the document this form is
/// about a minute ago, at a desk.
Future<Map<String, List<Option>>> _choices(
  ComplianceRepository repository,
  Strings strings,
  List<Question> questions,
) async {
  final formats = Formats(strings.locale.languageCode);
  List<Option> named(Object? rows, [String key = 'name']) => [
    for (final row in rowsOf(rows)) ('${row['id']}', said(strings, row, key)),
  ];

  Future<List<Option>> ask(String list) async {
    final [name, ...of] = list.split(':');
    final among = of.where((one) => one.isNotEmpty).firstOrNull;

    return switch (name) {
      'records' => named((await repository.records('$among', most: 200))['data'], 'label'),
      // Whatever is on the registers of one area, so each says what kind of entry it is.
      'entry' => [
        for (final row in rowsOf((await repository.entriesOf(among))['data']))
          ('${row['id']}', entryChoice(strings, formats, row)),
      ],
      'requirement' => named((await repository.requirements(area: among))['data'], 'title'),
      'workflow' => named((await repository.workflows())['data'], 'title'),
      'person' => [
        for (final person in await repository.people(area: among))
          ('${person['id']}', calledApart(person)),
      ],
      'jurisdiction' => named((await repository.jurisdictions())['data']),
      'control' => named((await repository.controls())['data'], 'title'),
      'area' => [
        for (final area in await repository.openAreas())
          if (!isTool(area)) ('${area['key']}', said(strings, area)),
      ],
      'place' => [
        for (final row in rowsOf((await repository.places())['data']))
          ('${row['value']}', said(strings, row)),
      ],
      // A replaced copy proves nothing about today, so it is not offered.
      'document' => named([
        for (final row in rowsOf((await repository.documents())['data']))
          if (row['state'] == 'active' && row['superseded_by_id'] == null) row,
      ], 'title'),
      // Nobody can choose a risk whose title they may not read.
      'risk' => named([
        for (final row in rowsOf((await repository.risks())['data']))
          if (row['masked'] != true) row,
      ], 'title'),
      _ => [
        for (final row in rowsOf((await repository.duties())['data']))
          ('${row['id']}', forPeriod(strings, formats, saidOf(strings, row['title']) ?? '', row)),
      ],
    };
  }

  final lists = {for (final question in questions) ?_listOf(question)}.toList();
  final answers = await Future.wait([for (final list in lists) ask(list)]);

  return Map.fromIterables(lists, answers);
}

// ─── The form ───

/// A sheet that puts its questions and hands over the server's answer. It closes with that answer,
/// or with null when it was put away.
class QuestionSheet extends StatefulWidget {
  const QuestionSheet({
    super.key,
    required this.title,
    required this.repository,
    required this.questions,
    required this.save,
    this.held = const [],
    this.about,
    this.note,
    this.action,
    this.danger = false,
  });

  final String title;
  final ComplianceRepository repository;
  final List<Question> questions;

  /// What an entry's fields say, or what the form starts from: `{key, value, withheld}`.
  final List<Json> held;
  final Future<Json> Function(Json sent) save;

  /// What it is done to, by name, under the title.
  final String? about;
  final String? note;

  /// What its button says, where that is more than to save.
  final String? action;
  final bool danger;

  @override
  State<QuestionSheet> createState() => _QuestionSheetState();
}

class _QuestionSheetState extends State<QuestionSheet> with Acts {
  late final Answers _answers = formValues(widget.questions, widget.held);
  late Future<Map<String, List<Option>>> _lists;

  /// What nobody has to say now and nothing was said of yet. Held as the form opened, so that no field moves under the hand.
  late final Set<String> _mayWait = {
    for (final one in widget.questions)
      if (!one.required && !one.completes && !one.isAsked && _isEmpty(_answers[one.key])) one.key,
  };

  static bool _isEmpty(Object? answer) => switch (answer) {
    null => true,
    final String words => words.trim().isEmpty,
    final Iterable<Object?> many => many.isEmpty,
    final Map<Object?, Object?> parts => parts.values.every(_isEmpty),
    _ => false,
  };

  /// Required questions that were open when somebody pressed the button.
  Set<String> _empty = const {};
  bool _asked = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_asked) return;
    _asked = true;
    _lists = _choices(widget.repository, Strings.of(context), widget.questions);
  }

  void _askAgain() => setState(() {
    _lists = _choices(widget.repository, Strings.of(context), widget.questions);
  });

  Future<void> _done() async {
    final open = leftEmpty(widget.questions, _answers);
    setState(() {
      _empty = open;
      refusals = const [];
      refused = null;
    });
    if (open.isNotEmpty) return;

    Json? answer;
    final done = await act(
      () async => answer = await widget.save(formPayload(widget.questions, _answers)),
    );
    if (done && mounted) Navigator.of(context).pop(answer);
  }

  @override
  Widget build(BuildContext context) => FutureBuilder(
    future: _lists,
    builder: (context, lists) {
      final strings = Strings.of(context);
      final questions = asksNow(widget.questions, _answers);
      final beside = besideQuestions(strings, refused, {for (final one in questions) one.key});
      final completes = [
        for (final one in questions)
          if (one.completes && !one.required && _isEmpty(_answers[one.key])) one.label,
      ];
      // What decides stands in sight. In a longer form the rest is one line that names it, until somebody wants it.
      // One that asks for nothing narrows what is shown: there every choice stands in sight.
      final waits = questions.length < 5 || !questions.any((one) => one.required)
          ? const <Question>[]
          : [
              for (final one in questions)
                if (_mayWait.contains(one.key)) one,
            ];
      final isWrong = waits.any((one) => beside[one.key] != null || _empty.contains(one.key));
      Widget asked(Question question) => _Asked(
        key: ValueKey(question.key),
        repository: widget.repository,
        question: question,
        answer: _answers[question.key],
        options: [
          if (_listOf(question) case final list?)
            ...lists.data![list]!
          else
            for (final one in question.options) ('${one['value']}', said(strings, one)),
        ],
        error:
            beside[question.key] ??
            (_empty.contains(question.key) ? strings('legal.compliance.form.needed') : null),
        onChanged: (value) => setState(() {
          _answers[question.key] = value;
          _empty = {..._empty}..remove(question.key);
        }),
      );

      return ActSheet(
        title: widget.title,
        about: widget.about,
        body: widget.note,
        action: widget.action ?? strings('app.save'),
        danger: widget.danger,
        busy: busy,
        refusals: [
          for (final reason in refusals)
            if (!beside.containsValue(reason)) reason,
          if (_empty.isNotEmpty) strings('legal.compliance.form.neededAbove'),
        ],
        onDone: lists.hasData ? _done : null,
        children: [
          if (lists.hasError)
            StateBlock(
              state: Loadable<Object>()
                  .failed(
                    lists.error is ApiException
                        ? lists.error! as ApiException
                        : ApiException(status: 500, code: 'client', message: '${lists.error}'),
                  )
                  .state,
              onRetry: () async => _askAgain(),
            )
          else if (!lists.hasData)
            const PanelSkeleton(rows: 3, panel: false, scrollable: false)
          else ...[
            if (completes.isNotEmpty)
              ProseText(
                strings('legal.compliance.form.completes', {
                  'fields': formatsOf(context).list(completes),
                }),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            for (final question in questions)
              if (!waits.contains(question)) asked(question),
            if (waits.length == 1)
              asked(waits.single)
            else if (waits.isNotEmpty)
              FoldRow(
                // What is wrong in it is seen where it stands.
                key: ValueKey(isWrong),
                isOpen: isWrong,
                name: strings('legal.frame.mayWait'),
                about: isWrong
                    ? null
                    : formatsOf(context).list(amidLines([for (final one in waits) one.label])),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [for (final one in waits) asked(one)],
                ),
              ),
          ],
        ],
      );
    },
  );
}

/// One question, drawn from what it was declared to be. Nothing here knows one by its name.
class _Asked extends StatelessWidget {
  const _Asked({
    super.key,
    required this.repository,
    required this.question,
    required this.answer,
    required this.options,
    required this.error,
    required this.onChanged,
  });

  final ComplianceRepository repository;
  final Question question;
  final Object? answer;
  final List<Option> options;
  final String? error;
  final ValueChanged<Object?> onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final label = question.label;
    final help = question.help == null || question.help!.isEmpty ? null : question.help;
    final chosen = '${answer ?? ''}';

    return switch (question.type) {
      'date' => DayField(
        label: label,
        value: chosen.isEmpty ? null : chosen,
        hint: help,
        error: error,
        required: question.required,
        onChanged: (day) => onChanged(day ?? ''),
      ),
      'moment' => MomentField(
        label: label,
        value: chosen.isEmpty ? null : chosen,
        hint: [?help, strings('legal.compliance.form.businessTime')].join(' '),
        error: error,
        required: question.required,
        onChanged: (moment) => onChanged(moment ?? ''),
      ),
      'yes_no' => _PickField(
        label: label,
        options: [('yes', strings('legal.compliance.yes')), ('no', strings('legal.compliance.no'))],
        chosen: [if (chosen.isNotEmpty) chosen],
        hint: help,
        error: error,
        required: question.required,
        onChanged: (picked) => onChanged(picked.firstOrNull ?? ''),
      ),
      'choice' ||
      'person' ||
      'document' ||
      'jurisdiction' ||
      'place' ||
      'control' ||
      'duty' ||
      'risk' ||
      'area' ||
      'entry' ||
      'requirement' ||
      'workflow' ||
      'record' => _PickField(
        label: label,
        options: options,
        chosen: [if (chosen.isNotEmpty) chosen],
        hint: help,
        error: error,
        required: question.required,
        onChanged: (picked) => onChanged(picked.firstOrNull ?? ''),
      ),
      'choices' || 'places' || 'records' || 'jurisdictions' || 'documents' => _PickField(
        label: label,
        options: options,
        chosen: [for (final one in listOf(answer)) '$one'],
        several: true,
        hint: help,
        error: error,
        required: question.required,
        onChanged: onChanged,
      ),
      'words' => WordsField(
        label: label,
        value: listOf(answer).join('\n'),
        lines: 2,
        hint: [?help, strings('legal.compliance.form.onePerLine')].join(' '),
        error: error,
        onChanged: (written) => onChanged([
          for (final line in written.split('\n'))
            if (line.trim().isNotEmpty) line.trim(),
        ]),
      ),
      'amount' => _AmountField(
        label: label,
        amount: mapOf(answer),
        hint: help,
        error: error,
        onChanged: onChanged,
      ),
      'steps' => _StepsField(
        label: label,
        steps: rowsOf(answer),
        people: options,
        repository: repository,
        error: error,
        onChanged: onChanged,
      ),
      _ => WordsField(
        label: label,
        value: chosen,
        lines: question.type == 'note' ? question.lines : 1,
        number: question.type == 'number',
        hint: help,
        error: error,
        onChanged: onChanged,
      ),
    };
  }
}

/// An amount and the money it is in, side by side.
class _AmountField extends StatelessWidget {
  const _AmountField({
    required this.label,
    required this.amount,
    required this.onChanged,
    this.hint,
    this.error,
  });

  final String label;
  final Json amount;
  final ValueChanged<Object?> onChanged;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: 8,
    children: [
      Expanded(
        flex: 5,
        child: WordsField(
          label: label,
          value: '${amount['amount'] ?? ''}',
          number: true,
          hint: hint,
          error: error,
          onChanged: (written) => onChanged({...amount, 'amount': written}),
        ),
      ),
      Expanded(
        flex: 3,
        child: WordsField(
          label: Strings.of(context)('legal.compliance.form.currency'),
          value: '${amount['currency'] ?? ''}',
          onChanged: (written) => onChanged({...amount, 'currency': written.trim().toUpperCase()}),
        ),
      ),
    ],
  );
}

/// A day and an hour, in the time of the business or of the office in view, wherever this phone is.
class MomentField extends StatelessWidget {
  const MomentField({
    super.key,
    required this.label,
    required this.value,
    required this.onChanged,
    required this.required,
    this.hint,
    this.error,
  });

  final String label;

  /// `2026-07-15T14:30`, or null while none is chosen.
  final String? value;
  final ValueChanged<String?> onChanged;
  final bool required;
  final String? hint;
  final String? error;

  Future<void> _choose(BuildContext context) async {
    final here = formatsOf(context).clock.there(DateTime.now());
    final from = DateTime.tryParse('${value ?? ''}:00Z') ?? here;
    final day = await pickDay(
      context,
      title: label,
      opensOn: from,
      first: DateTime.utc(here.year - 20),
      last: DateTime.utc(here.year + 5, 12, 31),
    );
    if (day == null || !context.mounted) return;

    final hour = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(from));
    if (hour == null) return;

    String two(int n) => n.toString().padLeft(2, '0');
    onChanged('${isoDay(day)}T${two(hour.hour)}:${two(hour.minute)}');
  }

  @override
  Widget build(BuildContext context) => PressField(
    label: label,
    // Read back as the hour that was chosen.
    value: value == null ? null : formatsOf(context).dateTimeThere('$value:00Z'),
    hint: hint,
    error: error,
    icon: Signs.clock,
    onTap: () => _choose(context),
    onClear: required ? null : () => onChanged(null),
  );
}

/// The steps of a workflow in the order they are carried out, each written on a sheet of its own.
class _StepsField extends StatelessWidget {
  const _StepsField({
    required this.label,
    required this.steps,
    required this.people,
    required this.repository,
    required this.onChanged,
    this.error,
  });

  final String label;
  final List<Json> steps;

  /// Who a step can be given to.
  final List<Option> people;
  final ComplianceRepository repository;
  final ValueChanged<List<Json>> onChanged;
  final String? error;

  Future<void> _write(BuildContext context, [int? at]) async {
    final strings = Strings.of(context);
    final step = await showSheet<Json>(
      context,
      QuestionSheet(
        title: at == null
            ? strings('legal.compliance.workflow.addStep')
            : said(strings, steps[at], 'title'),
        repository: repository,
        questions: workflowStepQuestions(strings),
        held: at == null ? const [] : starting(steps[at]),
        action: strings('filters.apply'),
        // Kept with the others until the whole workflow is saved.
        save: (sent) async => sent,
      ),
    );
    if (step == null) return;

    onChanged([
      for (final (index, one) in steps.indexed) index == at ? {...one, ...step} : one,
      if (at == null) step,
    ]);
  }

  void _lift(int at) =>
      onChanged([...steps.take(at - 1), steps[at], steps[at - 1], ...steps.skip(at + 1)]);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    String word(String key) => strings('legal.compliance.workflow.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(label, style: text.titleMedium?.copyWith(fontSize: TypeStep.two)),
        for (final (index, step) in steps.indexed)
          Row(
            children: [
              Expanded(
                child: InkWell(
                  onTap: () => _write(context, index),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        ProseText(
                          '${formats.count(index + 1)}. ${isolated(said(strings, step, 'title'))}',
                          style: text.bodyMedium?.copyWith(color: colors.text),
                        ),
                        ProseText(
                          stepTerms(
                            strings,
                            step,
                            who: people
                                .where((one) => one.$1 == '${step['owner_user_id']}')
                                .firstOrNull
                                ?.$2,
                          ),
                          style: text.bodySmall,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              if (index > 0)
                IconButton(
                  icon: const Icon(Signs.north, size: 20),
                  tooltip: word('earlier'),
                  onPressed: () => _lift(index),
                ),
              IconButton(
                icon: const Icon(Signs.close, size: 20),
                tooltip: strings('legal.compliance.form.removeStep'),
                onPressed: () => onChanged([...steps.take(index), ...steps.skip(index + 1)]),
              ),
            ],
          ),
        const SizedBox(height: 4),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OutlinedButton(onPressed: () => _write(context), child: Text(word('addStep'))),
        ),
        if (error case final words?)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(words, style: text.bodySmall?.copyWith(color: colors.negative)),
          ),
      ],
    );
  }
}

/// Who does a step, when it is due and whether somebody else approves it, in one line.
String stepTerms(Strings strings, Json step, {String? who}) => [
  ?who,
  if (step['due_offset_days'] case final days?)
    strings.plural('legal.compliance.workflow.afterDays', countOf(days)),
  if (step['needs_approval'] == true)
    who == null && step['due_offset_days'] == null
        ? strings('legal.compliance.workflow.needsApproval')
        : amidLine(strings('legal.compliance.workflow.needsApproval')),
].join(strings.isArabic ? '، ' : ', ');

/// One or several of a list, chosen from a sheet that can be searched where the list is long.
class _PickField extends StatelessWidget {
  const _PickField({
    required this.label,
    required this.options,
    required this.chosen,
    required this.onChanged,
    required this.required,
    this.several = false,
    this.hint,
    this.error,
  });

  final String label;
  final List<Option> options;
  final List<String> chosen;
  final ValueChanged<List<String>> onChanged;
  final bool required;
  final bool several;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = [
      for (final (value, name) in options)
        if (chosen.contains(value)) isolated(name),
    ];

    return PressField(
      label: label,
      value: names.isEmpty ? null : formatsOf(context).list(names),
      hint: options.isEmpty ? strings('legal.compliance.form.nothingToChoose') : hint,
      error: error,
      onTap: options.isEmpty
          ? null
          : () async {
              final picked = await showSheet<List<String>>(
                context,
                _PickSheet(title: label, options: options, chosen: chosen, several: several),
              );
              if (picked != null) onChanged(picked);
            },
      onClear: required || several ? null : () => onChanged(const []),
    );
  }
}

class _PickSheet extends StatefulWidget {
  const _PickSheet({
    required this.title,
    required this.options,
    required this.chosen,
    required this.several,
  });

  final String title;
  final List<Option> options;
  final List<String> chosen;
  final bool several;

  @override
  State<_PickSheet> createState() => _PickSheetState();
}

class _PickSheetState extends State<_PickSheet> {
  late final Set<String> _chosen = {...widget.chosen};
  String _search = '';

  void _press(String value) {
    if (!widget.several) return Navigator.of(context).pop([value]);

    setState(() => _chosen.contains(value) ? _chosen.remove(value) : _chosen.add(value));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final wanted = _search.trim().toLowerCase();
    final shown = [
      for (final option in widget.options)
        if (option.$2.toLowerCase().contains(wanted)) option,
    ];

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.8),
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 0, 22, 8),
              child: Text(widget.title, style: theme.textTheme.titleLarge),
            ),
            if (widget.options.length > 10)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                child: FindField(
                  says: strings('app.search'),
                  onChanged: (written) => setState(() => _search = written),
                ),
              ),
            if (shown.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(22, 8, 22, 20),
                child: Text(
                  strings('legal.compliance.noMatch'),
                  style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                ),
              ),
            Flexible(
              child: ListView.builder(
                shrinkWrap: true,
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
                itemCount: shown.length,
                itemBuilder: (context, index) {
                  final (value, name) = shown[index];
                  final on = _chosen.contains(value);

                  return ListTile(
                    title: Text(isolated(name)),
                    dense: true,
                    minTileHeight: 48,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 10),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(Corner.inner),
                    ),
                    selected: on,
                    selectedColor: colors.brand,
                    selectedTileColor: colors.brand.withValues(alpha: 0.10),
                    trailing: on ? const Icon(Signs.check, size: 20) : null,
                    onTap: () => _press(value),
                  );
                },
              ),
            ),
            if (widget.several)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 4, 20, 20),
                child: FilledButton(
                  onPressed: () => Navigator.of(context).pop([
                    // In the order of the list, so that the same choice is always written alike.
                    for (final (value, _) in widget.options)
                      if (_chosen.contains(value)) value,
                  ]),
                  child: Text(strings('filters.apply')),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
