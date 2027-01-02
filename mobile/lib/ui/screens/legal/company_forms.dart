/// The forms a company's record is changed with, made from the list of fields the server keeps.
///
/// Nothing here knows what a shareholder or a licence is: the server names each kind of record, each
/// field of it and what may be chosen, in both languages, and refuses what does not fit. So a field
/// added there appears on this phone by itself. The rules are the web's (`lib/entityForms.js` and
/// `composables/useRecordActs.js`).
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/legal_choices.dart';
import '../../../l10n/country_names.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../kit/field.dart' show FindField;
import '../../kit/fold.dart' show FoldRow;
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart' show NothingToAsk;
import 'company_pieces.dart';
import 'company_words.dart';

// ─── A form as a list of boxes ───

/// One of several things to choose.
class Choice {
  const Choice(this.key, this.name, {this.detail, Object? sent}) : sent = sent ?? key;

  final String key;
  final String name;
  final String? detail;

  /// What the server is told: a number for a record, a yes or a no, and [key] for a word of its own.
  final Object sent;
}

enum _Asks { words, long, figure, day, choice, own }

/// One thing a form asks for.
class Box {
  const Box.words(
    this.key,
    this.label, {
    this.hint,
    this.required = false,
    this.when,
    this.offers = const [],
  }) : _asks = _Asks.words,
       sentAs = null,
       choices = null,
       find = null,
       follows = null,
       notAs = null,
       ask = null;

  const Box.long(this.key, this.label, {this.required = false, this.when})
    : _asks = _Asks.long,
      offers = const [],
      sentAs = null,
      hint = null,
      choices = null,
      find = null,
      follows = null,
      notAs = null,
      ask = null;

  const Box.figure(this.key, this.label, {this.hint, this.required = false, this.when})
    : _asks = _Asks.figure,
      offers = const [],
      sentAs = null,
      choices = null,
      find = null,
      follows = null,
      notAs = null,
      ask = null;

  const Box.day(this.key, this.label, {this.hint, this.required = false, this.when, this.sentAs})
    : _asks = _Asks.day,
      offers = const [],
      choices = null,
      find = null,
      follows = null,
      notAs = null,
      ask = null;

  const Box.choice(
    this.key,
    this.label, {
    this.choices,
    this.find,
    this.follows,
    this.notAs,
    this.hint,
    this.required = false,
    this.when,
  }) : _asks = _Asks.choice,
       offers = const [],
       ask = null,
       sentAs = null;

  /// A question another part of the center draws: several of a list, or rows of something. It is
  /// answered in its own shape, which the form's `send` puts as the server reads it.
  Box.asked(FormAsk this.ask, {this.when})
    : _asks = _Asks.own,
      key = ask.name,
      label = ask.label,
      required = ask.required,
      hint = null,
      offers = const [],
      sentAs = null,
      choices = null,
      find = null,
      follows = null,
      notAs = null;

  final _Asks _asks;
  final String key;
  final String label;
  final String? hint;
  final bool required;

  /// What words are usually answered with: what is written, and the name it goes by.
  final List<(String, String)> offers;

  /// The server's name for it, where that is not [key].
  final String? sentAs;

  /// Leaves the box out until another answer asks for it.
  final bool Function(Json answers)? when;

  /// Everything it can be, or null where [find] has to look for it.
  final List<Choice>? choices;

  /// Looks for what it can be, once somebody opens the list, by the words they have typed.
  final Future<List<Choice>> Function(String words, Json answers)? find;

  /// The box that says what this one can be. Another answer there takes this one away.
  final String? follows;

  /// The box whose answer is not offered here a second time.
  final String? notAs;

  /// The question of [Box.asked].
  final FormAsk? ask;

  /// A value on record as this box opens with it. One that is offered no more stays as it is, or a
  /// change to the rest of the record would take it away.
  Object? opened(Object? value) => switch (value) {
    null || Choice() => value,
    _ when _asks == _Asks.own => value,
    _ when _asks != _Asks.choice => '$value',
    _ =>
      (choices ?? const []).where((choice) => choice.key == '$value').firstOrNull ??
          Choice('$value', '$value', sent: value),
  };
}

/// Whether the box [key] was answered with one of [said], for a box that hangs on it.
bool Function(Json answers) answered(String key, Set<String> said) =>
    (answers) => said.contains((answers[key] as Choice?)?.key);

/// Why each box was not taken, by its key, and what is left to say about the whole of it.
///
/// The server names the field after the reason (`missing:percentage`), or gives a line for each
/// field. What is about a box that is not on show stays with the rest, so that no reason is lost.
(Map<String, String>, List<String>) refusedBoxes(
  Strings strings,
  ApiException cause,
  List<Box> shown,
) {
  final said = [
    for (final reason in rowsOf(cause.payload['details']))
      (
        '${reason['code']}'.split(':').skip(1).join(':'),
        inLanguage(strings, reason['en'], reason['ar']) ?? '',
      ),
    for (final MapEntry(:key, value: lines) in cause.errors.entries)
      for (final line in lines) (key, line),
  ].where((reason) => reason.$2.isNotEmpty);
  final beside = <String, String>{};
  final rest = <String>{};

  // `value.percentage` is the percentage, and `checklist.0.what` is about the box of that list.
  Box? boxOf(String field) => {field, field.split('.').last, field.split('.').first}
      .map((name) => shown.where((box) => box.key == name || box.sentAs == name).firstOrNull)
      .nonNulls
      .firstOrNull;

  for (final (field, sentence) in said) {
    final box = boxOf(field);
    if (box == null) {
      rest.add(sentence);
    } else {
      beside.update(box.key, (before) => '$before $sentence', ifAbsent: () => sentence);
    }
  }

  return (beside, rest.toList());
}

/// The boxes, what is typed in them, sending it, and why each was not taken. What was typed stays
/// when the server refuses.
class BoxSheet extends StatefulWidget {
  const BoxSheet({
    super.key,
    required this.title,
    required this.action,
    required this.send,
    this.boxes = const [],
    this.mayWait = const {},
    this.held = const {},
    this.about,
    this.body,
    this.danger = false,
  });

  final String title;

  /// What it is done to, by name.
  final String? about;
  final String? body;
  final String action;
  final List<Box> boxes;

  /// The keys of the boxes that are seldom needed at once: they stand together behind one line at the foot, which names them.
  final Set<String> mayWait;

  /// What is already on record, by the key of its box.
  final Json held;
  final Future<Object?> Function(Json said) send;
  final bool danger;

  @override
  State<BoxSheet> createState() => _BoxSheetState();
}

class _BoxSheetState extends State<BoxSheet> with Acts {
  late final Json _answers = {
    for (final box in widget.boxes) box.key: ?box.opened(widget.held[box.key]),
  };
  Map<String, String> _wrong = const {};

  List<Box> get _shown => [
    for (final box in widget.boxes)
      if (box.when?.call(_answers) ?? true) box,
  ];

  static Object? _sent(Box box, Object? answer) => switch (answer) {
    null => null,
    final Choice choice => choice.sent,
    final String words => switch (box._asks == _Asks.figure ? figureTyped(words) : words.trim()) {
      '' => null,
      final said => said,
    },
    List(isEmpty: true) => null,
    _ => answer,
  };

  /// Only what is on show, and only what was filled in or taken away.
  Json get _said => {
    for (final box in _shown)
      if (_sent(box, _answers[box.key]) case final said?)
        box.sentAs ?? box.key: said
      else if (widget.held[box.key] != null)
        box.sentAs ?? box.key: null,
  };

  Future<void> _send() async {
    final strings = Strings.of(context);
    final needed = [
      for (final box in _shown)
        if (box.required && _sent(box, _answers[box.key]) == null) box,
    ];

    setState(() {
      _wrong = {for (final box in needed) box.key: strings('legal.frame.needed')};
      refusals = needed.isEmpty ? const [] : [_named('legal.form.needed', needed)];
    });
    if (needed.isNotEmpty) return;

    Object? answer;
    final done = await act(() async => answer = await widget.send(_said));
    if (!mounted) return;
    if (done) {
      // A change that waits for somebody else has not happened yet, so it is not left to look done.
      if (answer case {'meta': {'waits': final Object said}}) {
        sayDone(context, textIn(strings, said));
      }

      return Navigator.of(context).pop(answer ?? true);
    }

    final (beside, rest) = refusedBoxes(strings, refused!, _shown);
    if (beside.isEmpty) return;

    setState(() {
      _wrong = beside;
      // The box may be out of sight above the button, so the foot of the form says which it is.
      refusals = [
        _named('legal.form.lookAgain', [
          for (final box in _shown)
            if (beside.containsKey(box.key)) box,
        ]),
        ...rest,
      ];
    });
  }

  String _named(String key, List<Box> boxes) => Strings.of(context)(key, {
    'fields': formatsOf(context).list([for (final box in boxes) isolated(box.label)]),
  });

  void _answer(Box box, Object? answer) {
    final before = _answers[box.key];
    final isAnother = before is! Choice || answer is! Choice || before.key != answer.key;

    setState(() {
      _answers[box.key] = answer;
      _wrong = {
        for (final MapEntry(:key, :value) in _wrong.entries)
          if (key != box.key) key: value,
      };
      if (!isAnother) return;
      for (final other in widget.boxes) {
        if (other.follows == box.key) _answers.remove(other.key);
      }
    });
  }

  Widget _field(Box box) {
    final value = _answers[box.key];
    final error = _wrong[box.key];

    return switch (box._asks) {
      _Asks.words || _Asks.long || _Asks.figure => WordsField(
        key: ValueKey(box.key),
        label: box.label,
        value: value as String? ?? '',
        hint: box.hint,
        error: error,
        lines: box._asks == _Asks.long ? 3 : 1,
        number: box._asks == _Asks.figure,
        offers: box.offers,
        onChanged: (words) => _answer(box, words),
      ),
      _Asks.day => DayField(
        label: box.label,
        value: value as String?,
        hint: box.hint,
        error: error,
        required: box.required,
        onChanged: (day) => _answer(box, day),
      ),
      _Asks.choice => PressField(
        label: box.label,
        value: switch (value) {
          final Choice choice => isolated(choice.name),
          _ => null,
        },
        hint: box.hint,
        error: error,
        onTap: () async {
          final chosen = await showSheet<Choice>(
            context,
            _ChoiceSheet(box: box, answers: _answers, chosen: (value as Choice?)?.key),
          );
          if (chosen != null) _answer(box, chosen);
        },
        onClear: box.required ? null : () => _answer(box, null),
      ),
      _Asks.own => box.ask!.field(value, (answer) => _answer(box, answer), error: error),
    };
  }

  @override
  Widget build(BuildContext context) => ActSheet(
    title: widget.title,
    about: widget.about,
    body: widget.body,
    action: widget.action,
    danger: widget.danger,
    busy: busy,
    refusals: refusals,
    onDone: _send,
    children: [
      for (final box in _shown)
        if (!_waits(box)) _field(box),
      if (_shown.where(_waits).toList() case final later when later.isNotEmpty) _later(later),
    ],
  );

  bool _waits(Box box) => widget.mayWait.contains(box.key) && !box.required;

  /// What can be added later: what is filled in already with what it says, and the names of the others.
  Widget _later(List<Box> boxes) {
    final strings = Strings.of(context);
    final isWrong = boxes.any((box) => _wrong[box.key] != null);
    String? told(Box box) => switch (_sent(box, _answers[box.key])) {
      null => null,
      _ when box._asks == _Asks.own => '',
      final said => switch (_answers[box.key]) {
        final Choice choice => choice.name,
        _ when box._asks == _Asks.day => formatsOf(context).date('$said'),
        _ => '$said',
      },
    };
    final empty = [
      for (final box in boxes)
        if ((told(box) ?? '').isEmpty) box.label,
    ];

    return FoldRow(
      // What is wrong in it is seen where it stands.
      key: ValueKey(('later', isWrong)),
      isOpen: isWrong,
      name: strings('legal.frame.mayWait'),
      about: [
        for (final box in boxes)
          if (told(box) case final said? when said.isNotEmpty) '${box.label}: ${isolated(said)}',
        if (empty.isNotEmpty) formatsOf(context).list(amidLines(empty)),
      ].join('\n'),
      isAboutKept: false,
      within: (_) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [for (final box in boxes) _field(box)],
      ),
    );
  }
}

/// What a box can be, with a place to type where the list is long or has to be looked up.
class _ChoiceSheet extends StatefulWidget {
  const _ChoiceSheet({required this.box, required this.answers, required this.chosen});

  final Box box;
  final Json answers;
  final String? chosen;

  @override
  State<_ChoiceSheet> createState() => _ChoiceSheetState();
}

class _ChoiceSheetState extends State<_ChoiceSheet> with Acts {
  static const _short = 10;

  late List<Choice>? _found = widget.box.choices
      ?.where((choice) => choice.key != (widget.answers[widget.box.notAs] as Choice?)?.key)
      .toList();
  String _words = '';
  Timer? _typing;

  bool get _looks => widget.box.find != null;

  @override
  void initState() {
    super.initState();
    if (_looks) unawaited(WidgetsBinding.instance.endOfFrame.then((_) => _look()));
  }

  @override
  void dispose() {
    _typing?.cancel();
    super.dispose();
  }

  Future<void> _look() async {
    if (!mounted) return;
    final words = _words;
    await act(() async {
      final found = await widget.box.find!(words.trim(), widget.answers);
      // What was asked before somebody typed on is not the answer to what stands there now.
      if (mounted && words == _words) _found = found;
    });
    if (mounted && words != _words) unawaited(_look());
  }

  void _type(String words) {
    setState(() => _words = words);
    if (!_looks) return;
    _typing?.cancel();
    _typing = Timer(const Duration(milliseconds: 300), _look);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final wanted = _words.trim().toLowerCase();
    final shown = [
      for (final choice in _found ?? const <Choice>[])
        if ('${choice.name} ${choice.detail ?? ''}'.toLowerCase().contains(wanted)) choice,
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
              padding: const EdgeInsets.fromLTRB(22, 0, 22, 10),
              child: Text(widget.box.label, style: theme.textTheme.titleLarge),
            ),
            if (_looks || (_found?.length ?? 0) > _short)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                child: FindField(says: strings('app.search'), onChanged: _type),
              ),
            if (refusals.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 4, 20, 20),
                child: RefusalNote(refusals),
              )
            else if (busy && shown.isEmpty)
              const Padding(
                padding: EdgeInsets.fromLTRB(20, 8, 20, 28),
                child: LinearProgressIndicator(),
              )
            else if (shown.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(22, 8, 22, 28),
                child: Text(
                  strings('app.none'),
                  style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                ),
              ),
            Flexible(
              child: ListView.builder(
                shrinkWrap: true,
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 16),
                itemCount: shown.length,
                itemBuilder: (context, index) {
                  final choice = shown[index];
                  final on = choice.key == widget.chosen;

                  return ListTile(
                    title: Text(isolated(choice.name)),
                    subtitle: choice.detail == null ? null : Text(choice.detail!),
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
                    onTap: () => Navigator.of(context).pop(choice),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// What the server says about something that was done, where it is more than that it was.
Future<void> tell(BuildContext context, String title, List<String> said) =>
    showSheet<void>(context, NothingToAsk(title: title, why: said.join('\n')));

// ─── Everything that may be written about a company from a phone ───

/// What the forms offer, fetched once.
typedef Offered = ({
  List<Json> places,
  List<Json> people,
  List<Json> decisions,
  List<Json> formsOfCompany,
});

List<Choice> _byName(Iterable<Choice> choices) =>
    [...choices]..sort((a, b) => a.name.compareTo(b.name));

List<Choice> namedChoices(Strings strings, Object? rows) => [
  for (final row in rowsOf(rows)) Choice('${row['key']}', nameOf(strings, row) ?? '${row['key']}'),
];

Choice recordChoice(Strings strings, Json row) =>
    Choice('${row['id']}', nameOf(strings, row) ?? '', sent: idOf(row['id']));

/// A record that a value on file refers to, by the name it had then: it may be out of this
/// reader's reach by now, or no longer offered.
Object? _called(Strings strings, Object? value, Object? row) => row is! Map
    ? value
    : Choice(
        '$value',
        row['withheld'] == true
            ? strings('legal.shared.withheld')
            : nameOf(strings, row) ?? '$value',
        sent: value,
      );

List<Choice> _yesOrNo(Strings strings) => [
  Choice('true', strings('app.yes'), sent: true),
  Choice('false', strings('app.no'), sent: false),
];

List<Choice> countryChoices(Strings strings) =>
    _byName([for (final code in countryNames.keys) Choice(code, countryIn(strings, code))]);

/// Places by their id, or by the code a fact names them with. One inside another says which, for
/// two countries can each have a free zone of the same name.
List<Choice> placeChoices(Strings strings, List<Json> places, {bool byCode = false}) => _byName([
  for (final place in places)
    Choice(
      '${place[byCode ? 'code' : 'id']}',
      nameOf(strings, place) ?? '${place['code']}',
      detail: nameOf(strings, place['parent']),
      sent: byCode ? null : idOf(place['id']),
    ),
]);

/// Whether what is entered is a change or the mending of a mistake, and what each then asks.
///
/// "It changed" keeps the earlier record for the days it held. "It was written down wrong" says it
/// never held, and has to say why.
///
/// These boxes stand among the record's own, so [_how] and [_since] are names no record uses: a
/// market has a day of its own called `since`.
List<Box> _howItDiffers(Strings strings, String date) {
  bool Function(Json) how(String said) => answered(_how, {said});

  return [
    Box.choice(
      _how,
      strings('legal.record.how.label'),
      required: true,
      choices: [
        for (final how in const ['changed', 'wrong']) Choice(how, strings('legal.record.how.$how')),
      ],
    ),
    Box.day(date, strings('legal.record.changedOn'), required: true, when: how('changed')),
    Box.day(
      _since,
      strings('legal.record.trueFrom'),
      required: true,
      when: how('wrong'),
      sentAs: date,
    ),
    Box.words('reason', strings('legal.record.whyWrong'), required: true, when: how('wrong')),
  ];
}

const _how = 'how_differs';

const _since = 'held_since';

/// The answers of [_howItDiffers] as the server reads them.
Json _asChange(Json said) => {...said, if (said[_how] == 'wrong') 'correction': true}..remove(_how);

bool Function(Json) _cameOf(Json kind) =>
    (act) => listOf(act['may_cause']).contains(kind['key']);

/// What was answered, as the body of a fact: its own fields in `value`, and what stands behind it.
Json _fact(Json kind, Json said, [Json kept = const {}]) {
  final own = {for (final field in rowsOf(kind['fields'])) '${field['key']}'};

  return {
    'fact_key': kind['key'],
    'value': {
      for (final MapEntry(:key, :value) in {...kept, ...said}.entries)
        if (own.contains(key) && value != null) key: value,
    },
    for (final MapEntry(:key, :value) in said.entries)
      if (!own.contains(key)) key: value,
  };
}

/// Of a row, what its boxes open with. What stands behind it is said anew with every change.
Json _heldOf(Json row) =>
    {...row}..removeWhere((key, _) => const {'source_note', 'caused_by_act_id'}.contains(key));

Json _said(Json company) =>
    {...company, 'jurisdiction_id': mapOf(company['jurisdiction'])['id']}
      ..removeWhere((_, value) => value == null || value == '');

/// Everything a reader may write in one company's record, each as the sheet it opens.
///
/// Every record says since when it is true and what bears it out: a document from the company's own
/// archive, or where the writer had it from.
class RecordForms {
  RecordForms(this.desk, [this.catalogue = const {}]);

  final CompanyDesk desk;

  /// The whole answer of `/legal/fact-keys`. Only the forms about facts, places and registrations
  /// need it, and passing shares on.
  final Json catalogue;

  Json get _offers => mapOf(catalogue['meta']);

  Offered? _known;

  /// What the forms offer. It is asked for when the first of them opens, and not with the page.
  Future<Offered> ready() async {
    if (_known case final known?) return known;

    final [places, people, decisions, formsOfCompany] = await Future.wait([
      desk.record.jurisdictions(),
      LegalChoices(desk.auth.api).holders('lifecycle_stage', entity: desk.company['id']),
      desk.record.decisions(state: 'recorded'),
      _formsOfCompany(),
    ]);

    return _known = (
      places: places,
      people: people,
      decisions: decisions,
      formsOfCompany: formsOfCompany,
    );
  }

  /// The forms of company the rules of its place describe. They are only suggested, so a form opens
  /// without them.
  Future<List<Json>> _formsOfCompany() async {
    try {
      return rowsOf((await desk.record.formOfCompany())['offered']);
    } on ApiException {
      return const [];
    }
  }

  Future<Object?> open(
    BuildContext context,
    BoxSheet Function(Strings strings, Offered offered) sheet,
  ) async {
    final offered = await ready();
    if (!context.mounted) return null;

    return showSheet<Object>(context, sheet(Strings.of(context), offered));
  }

  /// Who can be given something to do, with what tells two of one name apart.
  List<Choice> people(Offered offered) => [
    for (final (id, name, signIn) in peopleChoices(offered.people))
      Choice(id, name, detail: signIn, sent: int.parse(id)),
  ];

  /// Those the reader's companies keep their books in come first.
  List<Choice> currencies(Strings strings) {
    final near = {
      for (final company in desk.companies)
        if (company['functional_currency'] case final String code) code,
    };

    return [
      for (final code in near) Choice(code, currencyIn(strings, code)),
      ..._byName([
        for (final code in currencyNames.keys)
          if (!near.contains(code)) Choice(code, currencyIn(strings, code)),
      ]),
    ];
  }

  /// The boxes for one kind of fact.
  ///
  /// A reference nobody could type, such as the version of a rule, has no box. What it holds is kept
  /// when the rest of the record is changed.
  List<Box> _boxesFor(Strings strings, Json kind, Offered offered) {
    final fields = rowsOf(kind['fields']);
    final saysWhether = fields.any((field) => field['key'] == 'is_entity');

    return [
      for (final field in fields)
        ?switch ((kind['key'], '${field['key']}')) {
          // What there is none of in one country is said of a country, and may be said of a part of it.
          ('has_none', final key && 'country') => Box.choice(
            key,
            nameOf(strings, field) ?? key,
            required: true,
            when: _inOneCountry,
            choices: countryChoices(strings),
          ),
          ('has_none', final key && 'jurisdiction_code') => Box.choice(
            key,
            nameOf(strings, field) ?? key,
            follows: 'country',
            when: (answers) => _inOneCountry(answers) && answers['country'] != null,
            find: (_, answers) async => placeChoices(strings, byCode: true, [
              for (final place in offered.places)
                if (place['country_code'] == (answers['country'] as Choice?)?.key) place,
            ]),
          ),
          _ => boxFor(strings, field, offered, saysWhether: saysWhether),
        },
    ];
  }

  static final _inOneCountry = answered('where', const {'in_one_country'});

  /// One field the server describes, as the box that asks for it, or nothing where no form can.
  Box? boxFor(Strings strings, Json field, Offered offered, {bool saysWhether = false}) {
    final key = '${field['key']}';
    final label = nameOf(strings, field) ?? key;
    final required = field['required'] == true;

    Box choice(List<Choice> choices, {bool Function(Json)? when}) =>
        Box.choice(key, label, choices: choices, required: required, when: when);

    return switch (field['type']) {
      'amount' || 'day' || 'whole' => Box.figure(key, label, required: required),
      'percentage' => Box.figure(key, '$label (%)', required: required),
      'date' => Box.day(key, label, required: required),
      'long_text' => Box.long(key, label, required: required),
      'yes_no' => choice(_yesOrNo(strings)),
      'choice' => choice(namedChoices(strings, field['choices'])),
      'country' => choice(countryChoices(strings)),
      'currency' => choice(currencies(strings)),
      'jurisdiction' => choice(placeChoices(strings, offered.places, byCode: true)),
      'month' => choice([
        for (var month = 1; month <= 12; month++)
          Choice('$month', monthIn(strings, month), sent: month),
      ]),
      'entity' when desk.companies.length < 2 => null,
      'entity' => choice([
        for (final company in desk.companies)
          if (company['id'] != desk.company['id']) recordChoice(strings, company),
      ], when: saysWhether ? (answers) => (answers['is_entity'] as Choice?)?.sent == true : null),
      'user' when offered.people.isEmpty => null,
      'user' => choice(people(offered)),
      'rule_version' => null,
      _ => Box.words(key, label, required: required),
    };
  }

  /// A document out of the company's own archive.
  Box paper(
    Strings strings, {
    String? hint,
    bool required = false,
    bool Function(Json answers)? when,
  }) => Box.choice(
    'evidence_document_id',
    strings('legal.record.paper'),
    hint: hint ?? strings('legal.record.${required ? 'paperNeeded' : 'paperHint'}'),
    required: required,
    when: when,
    find: (words, _) async => [
      for (final paper in await desk.record.documents(words))
        if (titleOf(strings, paper) case final title? when paper['withheld'] != true)
          Choice(
            '${paper['id']}',
            title,
            detail: dayIn(strings, paper['issued_on']),
            sent: idOf(paper['id']),
          ),
    ],
  );

  /// The decisions on record a change can have come of, or no box where there is none.
  List<Box> decision(
    Strings strings,
    Offered offered,
    bool Function(Json act) fits, {
    String key = 'caused_by_act_id',
    bool required = false,
    bool Function(Json answers)? when,
  }) {
    final rows = [
      for (final act in offered.decisions)
        if (act['masked'] != true && fits(act)) act,
    ];

    return [
      if (rows.isNotEmpty)
        Box.choice(
          key,
          strings('legal.record.decision'),
          required: required,
          when: when,
          choices: [
            for (final act in rows)
              Choice(
                '${act['id']}',
                titleOf(strings, act) ?? '',
                detail: dayIn(strings, act['decided_on']),
                sent: idOf(act['id']),
              ),
          ],
        ),
    ];
  }

  bool Function(Json) decided(String about) =>
      (act) => listOf(mapOf(_offers['decided_by'])[about]).contains(act['kind']);

  Box source(Strings strings, {String? hint, bool Function(Json answers)? when}) => Box.words(
    'source_note',
    strings('legal.record.source'),
    hint: hint ?? strings('legal.record.sourceHint'),
    when: when,
  );

  /// What stands behind a record: a document, a sentence, and the decision it came of.
  List<Box> _behind(
    Strings strings,
    Offered offered,
    bool Function(Json act) fits, {
    Object? wants,
  }) => [
    paper(strings, hint: wants == 'paper' ? strings('legal.record.paperWanted') : null),
    source(strings, hint: wants == 'source' ? strings('legal.record.sourceWanted') : null),
    ...decision(strings, offered, fits),
  ];

  /// Puts aside what never held. [send] is the request it is told with.
  Future<Object?> neverTrue(
    BuildContext context,
    Future<Object?> Function(Json said) send, {
    required String about,
  }) {
    final strings = Strings.of(context);

    return because(
      context,
      title: strings('legal.record.never.title'),
      about: about,
      body: strings('legal.record.never.body'),
      action: strings('legal.record.never.action'),
      send: send,
    );
  }

  /// The kinds of fact a part of the record is made of, in the server's order.
  List<Json> kindsIn(String section) => [
    for (final kind in rowsOf(catalogue['data']))
      if (kind['section'] == section) kind,
  ];

  /// Asks for nothing but the reason: taking something back, giving it up, putting it aside.
  Future<Object?> because(
    BuildContext context, {
    required String title,
    String? about,
    required String body,
    required String action,
    required Future<Object?> Function(Json said) send,
    bool danger = true,
  }) => showSheet<Object>(
    context,
    BoxSheet(
      title: title,
      about: about,
      body: body,
      action: action,
      danger: danger,
      boxes: [Box.long('reason', Strings.of(context)('legal.shared.why'), required: true)],
      send: send,
    ),
  );

  /// Asks for nothing, and says what is done before it is.
  Future<Object?> sure(
    BuildContext context, {
    required String title,
    String? about,
    required String body,
    required String action,
    required Future<Object?> Function() send,
    bool danger = false,
  }) => showSheet<Object>(
    context,
    BoxSheet(
      title: title,
      about: about,
      body: body,
      action: action,
      danger: danger,
      send: (_) => send(),
    ),
  );

  /// Somebody has held the record against its document. [send] is the request it is told with.
  Future<Object?> check(
    BuildContext context,
    Future<Object?> Function() send, {
    required String about,
  }) {
    final strings = Strings.of(context);

    return sure(
      context,
      title: strings('legal.record.check.title'),
      about: about,
      body: strings('legal.record.check.body'),
      action: strings('legal.record.check.action'),
      send: send,
    );
  }
}

/// What is known of a company, a kind at a time.
extension FactForms on RecordForms {
  Future<Object?> addFact(BuildContext context, Json kind) => open(
    context,
    (strings, offered) => BoxSheet(
      title: nameOf(strings, kind) ?? '',
      action: strings('legal.record.add'),
      boxes: [
        ..._boxesFor(strings, kind, offered),
        Box.day('effective_from', strings('legal.record.trueFrom'), required: true),
        ..._behind(strings, offered, _cameOf(kind), wants: kind['evidence']),
      ],
      send: (said) => desk.record.writeFact(_fact(kind, said)),
    ),
  );

  Future<Object?> changeFact(BuildContext context, Json kind, Json fact) =>
      open(context, (strings, offered) {
        final boxes = _boxesFor(strings, kind, offered);
        final value = mapOf(fact['value']);
        final names = mapOf(fact['names']);
        final asked = {for (final box in boxes) box.key};

        return BoxSheet(
          title: nameOf(strings, kind) ?? '',
          action: strings('app.save'),
          boxes: [
            ..._howItDiffers(strings, 'effective_from'),
            ...boxes,
            ..._behind(strings, offered, _cameOf(kind), wants: kind['evidence']),
          ],
          held: {
            for (final MapEntry(key: name, value: held) in value.entries)
              name: _called(strings, held, names[name]),
            _how: 'changed',
            _since: fact['effective_from'],
          },
          send: (said) => desk.record.writeFact({
            // A change that left out what no box shows would take it away.
            ..._fact(kind, _asChange(said), {
              for (final MapEntry(key: name, value: held) in value.entries)
                if (!asked.contains(name)) name: held,
            }),
            'supersedes': fact['id'],
          }),
        );
      });

  Future<Object?> endFact(BuildContext context, Json fact, {required String about}) {
    final strings = Strings.of(context);

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.record.end.title'),
        about: about,
        body: strings('legal.record.end.body'),
        action: strings('legal.record.end.action'),
        boxes: [
          Box.day('effective_to', strings('legal.record.end.lastDay'), required: true),
          Box.words('source_note', strings('legal.record.source')),
        ],
        send: (said) => desk.record.endFact(idOf(fact['id']), said),
      ),
    );
  }

  Future<Object?> setFactAside(BuildContext context, Json fact, {required String about}) =>
      neverTrue(context, (said) => desk.record.setFactAside(idOf(fact['id']), said), about: about);
}

/// Where it is.
extension PlaceForms on RecordForms {
  List<Box> _placeBoxes(Strings strings, Offered offered, List<Json> warehouses) => [
    Box.choice(
      'kind',
      strings('legal.record.place.kind'),
      required: true,
      choices: namedChoices(strings, _offers['establishment_kinds']),
    ),
    Box.choice(
      'jurisdiction_id',
      strings('legal.record.place.where'),
      hint: strings('legal.record.place.whereHint'),
      choices: placeChoices(strings, offered.places),
    ),
    Box.choice(
      'country_code',
      strings('legal.record.place.country'),
      choices: countryChoices(strings),
      when: (answers) => answers['jurisdiction_id'] == null,
    ),
    Box.words('name', strings('legal.record.particulars.name'), required: true),
    Box.words('name_ar', strings('legal.record.particulars.name_ar')),
    Box.long('address', strings('legal.record.place.address')),
    Box.words('licence_number', strings('legal.record.place.licence')),
    if (warehouses.isNotEmpty)
      Box.choice(
        'warehouse_id',
        strings('legal.record.place.warehouse'),
        choices: [for (final warehouse in warehouses) recordChoice(strings, warehouse)],
      ),
  ];

  Future<Object?> addPlace(BuildContext context, List<Json> warehouses) => open(
    context,
    (strings, offered) => BoxSheet(
      title: strings('legal.record.place.title'),
      action: strings('legal.record.add'),
      boxes: [
        ..._placeBoxes(strings, offered, warehouses),
        Box.day('opened_on', strings('legal.record.place.opened'), required: true),
        ..._behind(strings, offered, decided('establishment')),
      ],
      send: desk.record.writePlace,
    ),
  );

  Future<Object?> changePlace(BuildContext context, Json place, List<Json> warehouses) => open(
    context,
    (strings, offered) => BoxSheet(
      title: nameOf(strings, place) ?? '',
      action: strings('app.save'),
      boxes: [
        ..._howItDiffers(strings, 'effective_on'),
        ..._placeBoxes(strings, offered, warehouses),
        ..._behind(strings, offered, decided('establishment')),
      ],
      held: {..._heldOf(place), _how: 'changed', _since: place['opened_on']},
      send: (said) => desk.record.changePlace(idOf(place['id']), _asChange(said)),
    ),
  );

  Future<Object?> closePlace(BuildContext context, Json place) => open(
    context,
    (strings, offered) => BoxSheet(
      title: strings('legal.record.place.close'),
      about: nameOf(strings, place),
      body: strings('legal.record.place.closeBody'),
      action: strings('legal.record.place.close'),
      boxes: [
        Box.day('closed_on', strings('legal.record.place.closed'), required: true),
        ..._behind(strings, offered, decided('establishment')),
      ],
      send: (said) => desk.record.closePlace(idOf(place['id']), said),
    ),
  );
}

/// Whom it is registered with.
extension RegistrationForms on RecordForms {
  /// Whether this reader keeps the record of [registration], or of one of that kind: those for a tax
  /// take a permission of their own, and the others are the company's file.
  bool keeps(Json registration) => registration['is_tax'] == true ? desk.keepsTaxes : desk.mayWrite;

  /// The kinds this reader may add one of.
  List<Json> get registrationKinds => rowsOf(_offers['registration_kinds']).where(keeps).toList();

  List<Box> _registrationBoxes(Strings strings, Offered offered, [Json held = const {}]) => [
    Box.words('number', strings('legal.record.registration.number')),
    Box.choice(
      'status',
      strings('legal.record.registration.status'),
      required: true,
      choices: namedChoices(strings, _offers['registration_statuses']),
    ),
    Box.choice(
      'jurisdiction_id',
      strings('legal.record.place.where'),
      required: true,
      choices: placeChoices(strings, offered.places),
    ),
    Box.choice(
      'authority_id',
      strings('legal.record.registration.authority'),
      follows: 'jurisdiction_id',
      when: (answers) => answers['jurisdiction_id'] != null,
      find: (_, answers) async => [
        for (final authority in await desk.record.authoritiesOf(
          (answers['jurisdiction_id'] as Choice).sent as int,
        ))
          recordChoice(strings, authority),
      ],
    ),
    Box.day('registered_on', strings('legal.record.registration.registered')),
    Box.day('effective_from', strings('legal.record.registration.from')),
    Box.day(
      'effective_to',
      strings('legal.record.registration.to'),
      required: true,
      when: answered('status', const {'deregistered', 'expired'}),
    ),
    Box.choice(
      'filing_frequency',
      strings('legal.record.registration.cycleEvery'),
      hint: strings('legal.record.registration.cycleHint'),
      choices: namedChoices(strings, _offers['filing_frequencies']),
    ),
    Box.figure(
      'filing_period_days',
      strings('legal.record.registration.cycleDays'),
      hint: strings('legal.record.registration.cycleDaysHint'),
      when: (answers) => answers['filing_frequency'] == null,
    ),
    Box.day(
      'filing_periods_from',
      strings('legal.record.registration.cycleFrom'),
      hint: strings('legal.record.registration.cycleFromHint'),
      when: (answers) =>
          answers['filing_frequency'] != null ||
          '${answers['filing_period_days'] ?? ''}'.trim().isNotEmpty ||
          held['filing_periods_from'] != null,
    ),
    Box.choice(
      'group_registration',
      strings('legal.record.registration.group'),
      choices: _yesOrNo(strings),
    ),
    Box.long('notes', strings('legal.shared.note')),
  ];

  Future<Object?> addRegistration(BuildContext context) => open(
    context,
    (strings, offered) => BoxSheet(
      title: strings('legal.record.registration.title'),
      action: strings('legal.record.add'),
      boxes: [
        Box.choice(
          'kind',
          strings('legal.record.registration.kind'),
          required: true,
          choices: namedChoices(strings, registrationKinds),
        ),
        ..._registrationBoxes(strings, offered),
        ..._behind(strings, offered, decided('registration')),
      ],
      send: desk.record.writeRegistration,
    ),
  );

  /// What it is for never changes: that would be another registration.
  Future<Object?> changeRegistration(BuildContext context, Json registration) => open(
    context,
    (strings, offered) => BoxSheet(
      title: nameOf(strings, registration['kind_name']) ?? '',
      action: strings('app.save'),
      boxes: [
        ..._howItDiffers(strings, 'effective_on'),
        ..._registrationBoxes(strings, offered, registration),
        ..._behind(strings, offered, decided('registration')),
      ],
      held: {
        ..._heldOf(registration),
        'authority_id': _called(strings, registration['authority_id'], registration['authority']),
        _how: 'changed',
        _since: registration['effective_from'],
      },
      send: (said) => desk.record.changeRegistration(idOf(registration['id']), _asChange(said)),
    ),
  );
}

/// Who the company is.
extension ParticularsForms on RecordForms {
  /// Its figures are read from this Odoo company from then on, so a second person says that the two
  /// are one.
  Future<Object?> confirmCompany(BuildContext context, Json link) {
    final strings = Strings.of(context);

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.record.companies.confirm'),
        body: strings('legal.record.companies.confirmBody', {
          'company': named(link['company_name'] ?? strings('legal.shared.companyOutside')),
        }),
        action: strings('legal.record.companies.confirm'),
        send: (_) => desk.record.confirmCompany(idOf(link['id'])),
      ),
    );
  }

  List<Box> _particulars(Strings strings, Json company, [Offered? offered]) {
    final forms = [
      for (final form in offered?.formsOfCompany ?? const <Json>[]) ?nameOf(strings, form),
    ];
    String label(String key) => strings('legal.record.particulars.$key');

    return [
      Box.words('name', label('name'), required: true),
      Box.words('name_ar', label('name_ar')),
      Box.choice(
        'country_code',
        label('country_code'),
        required: true,
        choices: countryChoices(strings),
      ),
      Box.choice(
        'jurisdiction_id',
        label('within'),
        follows: 'country_code',
        find: (_, answers) async {
          final country = (answers['country_code'] as Choice?)?.key ?? company['country_code'];

          return placeChoices(strings, [
            for (final place in offered?.places ?? const <Json>[])
              if (place['country_code'] == country) place,
          ]);
        },
      ),
      Box.words(
        'entity_form',
        label('entity_form'),
        hint: forms.isEmpty ? null : strings('legal.place.form.suggested'),
        offers: [for (final name in forms) (name, name)],
      ),
      Box.words('registration_number', label('registration_number')),
      // Another number waits for somebody else, and is written by whoever manages tax registrations.
      if (desk.keepsTaxes)
        Box.words('tax_identification_number', label('tax_identification_number')),
      Box.day('formation_date', label('formation_date')),
      Box.choice('functional_currency', label('functional_currency'), choices: currencies(strings)),
      Box.choice(
        'tax_residency_country',
        label('tax_residency_country'),
        choices: countryChoices(strings),
      ),
    ];
  }

  /// Whether there is anything nobody has said yet. Filling it in departs from nothing, so it needs
  /// no decision.
  bool hasBlanks(Strings strings, Json company) =>
      _particulars(strings, company).any((box) => !_said(company).containsKey(box.key));

  Future<Object?> fillIn(BuildContext context, Json company) => open(
    context,
    (strings, offered) => BoxSheet(
      title: strings('legal.record.particulars.fillIn'),
      action: strings('app.save'),
      boxes: [
        for (final box in _particulars(strings, company, offered))
          if (!_said(company).containsKey(box.key)) box,
        Box.day('effective_on', strings('legal.record.trueFrom'), required: true),
        source(strings),
      ],
      send: desk.record.changeParticulars,
    ),
  );

  Future<Object?> changeParticulars(BuildContext context, Json company) => open(
    context,
    (strings, offered) => BoxSheet(
      title: strings('legal.record.particulars.change'),
      body: strings('legal.record.particulars.changeBody'),
      action: strings('app.save'),
      boxes: [
        ..._howItDiffers(strings, 'effective_on'),
        for (final box in _particulars(strings, company, offered))
          if (_said(company).containsKey(box.key)) box,
        source(strings),
        ...decision(strings, offered, decided('particulars')),
      ],
      held: {
        ..._said(company),
        'jurisdiction_id': _called(
          strings,
          _said(company)['jurisdiction_id'],
          company['jurisdiction'],
        ),
        _how: 'changed',
        _since: company['formation_date'],
      },
      send: (said) => desk.record.changeParticulars(_asChange(said)),
    ),
  );
}
