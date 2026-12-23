/// The forms the papers of a group are written in: a new version of its structure, policy or
/// accounts, an entry of the group, and each of them changed while it is a draft.
///
/// What a form offers is fetched on the sheet itself, so that the press is answered at once.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show Choice, ReadySheet, pickAsk, sendable;
import '../legal/form_asks.dart' show rowsAsk, saidOf, today;
import '../legal/paper_pieces.dart' show RecordAct;
import '../legal/searched_list.dart' show bothOf;
import 'group_pieces.dart';
import 'paper_screen.dart';

/// What was asked and answered, as the server reads it: a company or a version by its number, and
/// nothing at all for what was left empty.
Json answersOf(List<FormAsk> asked, Json answers) => {
  for (final MapEntry(key: name, :value) in sendable(asked, answers).entries)
    name: name.endsWith('_id') ? int.parse('$value') : value,
};

/// Says that a draft was begun and opens it, until its reader comes back.
Future<void> showBegun(BuildContext context, GroupDesk desk, GroupPart kind, Json paper) {
  sayDone(context, Strings.of(context)('consolidation.drafting.begun'));

  return openPage<void>(context, PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id'])));
}

/// The button that begins a paper of one kind.
class NewPaper extends StatelessWidget {
  const NewPaper(this.desk, this.kind, {super.key});

  final GroupDesk desk;
  final GroupPart kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final forms = _Forms(strings, desk);

    return GroupActs(
      [
        RecordAct.asking(
          strings('consolidation.drafting.new.${kind.name}'),
          () => switch (kind) {
            GroupPart.structures => forms.newStructure(),
            GroupPart.policies => forms.newPolicy(),
            GroupPart.charts => forms.newChart(),
            _ => forms.newEntry(),
          },
          primary: true,
        ),
      ],
      fill: true,
      done: (paper) async {
        await showBegun(context, desk, kind, paper as Json);
        if (context.mounted) await SectionedPage.refresh(context);
      },
    );
  }
}

/// The form a draft is changed in. The companies of a structure and the accounts of the group are
/// changed on its page, one at a time, and here only its day and its note.
Widget changing(Strings strings, GroupDesk desk, GroupPart kind, Json paper) {
  final forms = _Forms(strings, desk);

  return switch (kind) {
    GroupPart.policies => forms.changedPolicy(paper),
    GroupPart.entries when paper['reverses'] != null => forms.changedReversal(paper),
    GroupPart.entries => forms.changedEntry(paper),
    _ => forms.changedDay(kind, paper),
  };
}

/// Asks for the entry that undoes an approved one, which stays as it is.
Widget reversing(Strings strings, GroupDesk desk, Json entry) =>
    _Forms(strings, desk).reversal(entry);

class _Forms {
  const _Forms(this.strings, this.desk);

  final Strings strings;
  final GroupDesk desk;

  GroupsRepository get _groups => GroupsRepository(desk.auth.api);

  String _word(String key, [Map<String, Object?>? args]) =>
      strings('consolidation.drafting.$key', args);

  /// The number of the version in force today. Null where there is none yet.
  int? _inForce(GroupPart kind) => switch (mapOrNull(mapOf(desk.group['governs'])[kind.governs])) {
    final paper? => idOf(paper['id']),
    null => null,
  };

  /// The same, whole.
  Future<Json?> _governing(GroupPart kind) async {
    final paper = _inForce(kind);

    return paper == null ? null : await desk.repository.paper(kind, paper);
  }

  /// Whatever begins most often begins with a year.
  Json get _start => {'effective_from': '${today().substring(0, 4)}-01-01'};

  FormAsk get _from =>
      FormAsk.day('effective_from', _word('from'), hint: _word('fromHint'), required: true);

  FormAsk get _note => FormAsk.words('note', _word('note'), hint: _word('noteHint'), lines: 3);

  // ─── The structure ───

  Widget newStructure() => ReadySheet<({Json? current})>(
    load: () async => (current: await _governing(GroupPart.structures)),
    builder: (context, known) {
      List<FormAsk> asks(Json _) => [_from, _note];

      return FormSheet(
        title: _word('new.structures'),
        body: _word(known.current == null ? 'structureFirst' : 'structureFrom'),
        action: _word('begin'),
        held: _start,
        asks: asks,
        send: (answers) => desk.repository.begin(GroupPart.structures, {
          ...structureToBeginWith(known.current, mapOrNull(desk.group['head'])),
          ...answersOf(asks(answers), answers),
        }),
      );
    },
  );

  /// From when a structure or a list of accounts is to be in force, and what is said of it.
  Widget changedDay(GroupPart kind, Json paper) {
    List<FormAsk> asks(Json _) => [_from, _note];

    return FormSheet(
      title: _word('changeDay'),
      action: strings('app.save'),
      held: {'effective_from': paper['effective_from'], 'note': paper['note']},
      asks: asks,
      send: (answers) => desk.repository.change(kind, idOf(paper['id']), {
        if (kind == GroupPart.structures) ...structureSent(paper),
        // A note that was cleared is no longer said.
        'note': null,
        ...answersOf(asks(answers), answers),
      }),
    );
  }

  // ─── The policy ───

  Widget newPolicy() => ReadySheet<(Json, Json?)>(
    load: () => bothOf(_groups.options(), _governing(GroupPart.policies)),
    builder: (context, known) {
      final (options, current) = known;

      return _policy(
        options,
        title: _word('new.policies'),
        body: _word(current == null ? 'policyFirst' : 'policyFrom'),
        action: _word('begin'),
        held: {..._start, if (current != null) ..._policyHeld(options, current)},
        send: (policy) => desk.repository.begin(GroupPart.policies, policy),
      );
    },
  );

  Widget changedPolicy(Json paper) => ReadySheet<Json>(
    load: _groups.options,
    builder: (context, options) => _policy(
      options,
      title: _word('changePolicy'),
      action: strings('app.save'),
      held: {
        ..._policyHeld(options, paper),
        'effective_from': paper['effective_from'],
        'note': paper['note'],
      },
      send: (policy) => desk.repository.change(GroupPart.policies, idOf(paper['id']), policy),
    ),
  );

  Widget _policy(
    Json options, {
    required String title,
    String? body,
    required String action,
    required Json held,
    required Future<Json> Function(Json policy) send,
  }) {
    FormAsk choice(String key, String list, {String? hint, bool required = true}) => FormAsk.choice(
      key,
      strings('consolidation.policy.$key'),
      choicesOf(strings, options[list]),
      hint: hint,
      required: required,
    );
    List<FormAsk> asks(Json answers) => [
      _from,
      FormAsk.choice('currency_code', strings('consolidation.policy.currency'), [
        for (final code in listOf(options['currencies'])) ('$code', '$code', null),
      ], required: true),
      choice('flows_rate', 'flows_rates', hint: _word('flowsHint')),
      choice('equity_rate', 'equity_rates', hint: _word('equityHint')),
      choice('rate_source', 'rate_sources'),
      if (answers['rate_source'] == 'company')
        FormAsk.choice(
          'rate_company_id',
          _word('rateCompany'),
          companyChoices(strings, desk.companies),
          required: true,
        ),
      choice('period_alignment', 'period_alignments'),
      choice('minority_method', 'minority_methods', hint: _word('minorityHint'), required: false),
      _note,
    ];

    return FormSheet(
      title: title,
      body: body,
      action: action,
      held: held,
      asks: asks,
      send: (answers) => send(answersOf(asks(answers), answers)),
    );
  }

  Json _policyHeld(Json options, Json policy) {
    final minority = codeOf(policy['minority_method']);

    return {
      'currency_code': policy['currency'],
      for (final key in const ['flows_rate', 'equity_rate', 'rate_source', 'period_alignment'])
        key: codeOf(policy[key]),
      if (mapOrNull(policy['rate_company']) case final company?)
        'rate_company_id': '${company['id']}',
      // A policy that says nothing of other owners is answered with a word for that, which is none of
      // the choices.
      if (rowsOf(options['minority_methods']).any((one) => one['code'] == minority))
        'minority_method': minority,
    };
  }

  // ─── The accounts ───

  Widget newChart() => ReadySheet<(Json, Json)>(
    load: () => bothOf(_groups.options(), desk.repository.papers(GroupPart.charts)),
    builder: (context, known) {
      final (options, versions) = known;
      final formats = formatsOf(context);
      final current = _inForce(GroupPart.charts);
      final earlier = [
        for (final version in rowsOf(versions['data']))
          if (codeOf(version['status']) != 'discarded')
            (
              '${version['id']}',
              _word('versionLine', {
                'n': isolated(formats.count(countOf(version['number']))),
                'from': isolated(formats.date('${version['effective_from']}')),
              }),
              null,
            ),
      ];
      List<FormAsk> asks(Json answers) => [
        FormAsk.choice(
          'start',
          _word('start'),
          [
            for (final start in choicesOf(strings, options['starts']))
              if (start.$1 != 'version' || earlier.isNotEmpty) start,
          ],
          hint: _word('startHint'),
          required: true,
        ),
        if (answers['start'] == 'version')
          FormAsk.choice('from_id', _word('fromVersion'), earlier, required: true),
        _from,
        _note,
      ];

      return FormSheet(
        title: _word('new.charts'),
        body: _word('chartNew'),
        action: _word('begin'),
        held: {
          ..._start,
          'start': current == null ? 'types' : 'version',
          if (current != null) 'from_id': '$current',
        },
        asks: asks,
        send: (answers) =>
            desk.repository.begin(GroupPart.charts, answersOf(asks(answers), answers)),
      );
    },
  );

  // ─── Entries of the group ───

  Widget newEntry() => _entry(
    title: _word('new.entries'),
    body: _word('entryBody'),
    action: _word('saveEntry'),
    held: const {},
    send: (entry) => desk.repository.begin(GroupPart.entries, entry),
  );

  Widget changedEntry(Json entry) => _entry(
    title: _word('changeEntry'),
    action: strings('app.save'),
    held: {
      'kind': codeOf(entry['kind']),
      'effective_on': entry['effective_from'],
      'lines': [for (final line in rowsOf(entry['lines'])) _lineHeld(line)],
      'reason': entry['reason'],
      'evidence': entry['evidence'],
    },
    send: (written) => desk.repository.change(GroupPart.entries, idOf(entry['id']), written),
  );

  /// The lines of a reversal are those of what it reverses, so only its day and its reasons change.
  Widget changedReversal(Json entry) => _undoing(
    title: _word('changeEntry'),
    action: strings('app.save'),
    held: {
      'effective_on': entry['effective_from'],
      'reason': entry['reason'],
      'evidence': entry['evidence'],
    },
    send: (why) => desk.repository.change(GroupPart.entries, idOf(entry['id']), why),
  );

  Widget reversal(Json entry) => _undoing(
    title: _word('reverse', {'n': '${entry['number']}'}),
    action: _word('reverseAction'),
    held: {'effective_on': today()},
    send: (why) => desk.repository.reverse(idOf(entry['id']), why),
  );

  Widget _undoing({
    required String title,
    required String action,
    required Json held,
    required Future<Json> Function(Json why) send,
  }) {
    List<FormAsk> asks(Json _) => [
      FormAsk.day('effective_on', _word('entryOn'), required: true),
      ..._why,
    ];

    return FormSheet(
      title: title,
      body: _word('reversalBody'),
      action: action,
      held: held,
      asks: asks,
      send: (answers) => send(answersOf(asks(answers), answers)),
    );
  }

  List<FormAsk> get _why => [
    for (final what in const ['reason', 'evidence'])
      FormAsk.words(what, _word(what), hint: _word('${what}Hint'), required: true, lines: 3),
  ];

  /// An entry is written on the accounts in force, whatever day it is of.
  Widget _entry({
    required String title,
    String? body,
    required String action,
    required Json held,
    required Future<Json> Function(Json entry) send,
  }) => ReadySheet<(Json, Json?)>(
    load: () => bothOf(_groups.options(), _governing(GroupPart.charts)),
    builder: (context, known) {
      final (options, chart) = known;
      final accounts = [
        for (final account in rowsOf(chart?['accounts'])) _accountChoice(account['code'], account),
      ];
      final companies = companyChoices(strings, desk.companies);

      return FormSheet(
        title: title,
        body: body,
        action: action,
        held: held,
        asks: (_) => [
          FormAsk.choice(
            'kind',
            _word('entryKind'),
            choicesOf(strings, options['entry_kinds']),
            required: true,
          ),
          FormAsk.day('effective_on', _word('entryOn'), hint: _word('entryOnHint'), required: true),
          rowsAsk(
            'lines',
            _word('lines'),
            hint: _word('linesHint'),
            add: _word('addLine'),
            required: true,
            of: (_) => [
              pickAsk('account', _word('account'), choices: accounts, required: true),
              FormAsk.words('debit', _word('debit'), number: true),
              FormAsk.words('credit', _word('credit'), number: true),
              FormAsk.choice(
                'company_id',
                _word('forCompany'),
                companies,
                hint: _word('forCompanyHint'),
              ),
              FormAsk.words('description', _word('description')),
            ],
            said: (line) => (line['account'] as Choice).$2,
            detail: (line) => _lineSaid(line, companies),
          ),
          ..._why,
        ],
        send: (answers) => send({
          ...saidOf(answers, const ['kind', 'effective_on', 'reason', 'evidence']),
          'lines': [for (final line in rowsOf(answers['lines'])) _lineSent(line)],
        }),
      );
    },
  );

  Choice _accountChoice(Object? code, Json account) =>
      ('$code', accountIn({'code': code, 'name': nameOf(strings, account)}), null);

  Json _lineHeld(Json line) {
    String? amount(Object? figure) => switch (mapOrNull(figure)) {
      final given? => '${mapOf(given['meta'])['exact'] ?? given['value']}',
      null => null,
    };

    return {
      'account': _accountChoice(line['account_code'], {
        'name': line['account_name'],
        'name_ar': line['account_name_ar'],
      }),
      'debit': ?amount(line['debit']),
      'credit': ?amount(line['credit']),
      if (mapOrNull(line['company']) case final company?) 'company_id': '${company['id']}',
      'description': ?line['description'],
    };
  }

  /// A line on the form: which side it is on and with how much, about whom, and what is said of it.
  String _lineSaid(Json line, List<Named> companies) => together(strings, [
    for (final side in const ['debit', 'credit'])
      if (_typed(line[side]) case final amount?) '${_word(side)} ${isolated(amount)}',
    [
      for (final (id, name, _) in companies)
        if (id == line['company_id']) name,
    ].firstOrNull,
    if (line['description'] case final words?) isolated('$words'),
  ]);

  Json _lineSent(Json line) => {
    'account_code': (line['account'] as Choice).$1,
    for (final side in const ['debit', 'credit']) side: ?_typed(line[side]),
    if (line['company_id'] case final company?) 'company_id': int.parse('$company'),
    ...saidOf(line, const ['description']),
  };

  String? _typed(Object? amount) => switch (figureTyped(amount)) {
    '' => null,
    final figure => figure,
  };
}
