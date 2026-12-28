/// Who belongs to a group and how each company is taken in, and which of the companies that look
/// like one business kept twice are one. A draft is written one company at a time, each saved as it
/// is stated.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show ReadySheet;
import '../legal/compliance_pieces.dart' show FactRow, PageAct, RowTile, RowsCard, StateChip;
import 'drafting.dart';
import 'group_pieces.dart';

class StructureBody extends StatelessWidget {
  const StructureBody(this.desk, this.paper, {super.key, this.editable = false});

  final GroupDesk desk;
  final Json paper;

  /// A draft this reader may change.
  final bool editable;

  List<Json> get _members => rowsOf(paper['members']);
  List<Json> get _rulings => rowsOf(paper['rulings']);

  Object? _id(Object? company) => mapOf(company)['id'];

  bool _areTheSame(Json one, Json other) =>
      isAbout(one, idOf(_id(other['company'])), idOf(_id(other['other'])));

  /// The whole structure goes back each time, with one company or one pair put right in it.
  Future<String> _save(Strings strings, {List<Json>? members, List<Json>? rulings}) async {
    await desk.repository.change(
      GroupPart.structures,
      idOf(paper['id']),
      structureSent(paper, members: members, rulings: rulings),
    );

    return strings('consolidation.structure.saved');
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [_companies(context), ?_pairs(context)],
  );

  // ─── The companies ───

  Widget _companies(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.structure.$key');
    final stated = {for (final member in _members) _id(member['company'])};

    return RowsCard(
      title: word('members'),
      note: editable ? word('membersBody') : null,
      rows: [
        for (final member in _members) _member(context, member),
        if (editable)
          for (final company in desk.companies)
            if (!stated.contains(company['id']))
              RowTile(
                title: named(company['name']),
                chips: [StateChip(word('notStated'), Signal.warning)],
                action: (
                  word('state'),
                  () => askAndSettle(context, _stating(strings, company, null)),
                ),
              ),
      ],
      empty: word('none'),
    );
  }

  Widget _member(BuildContext context, Json member) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.structure.$key', args);
    final spell = [
      for (final (day, words) in [(member['joined_on'], 'joined'), (member['left_on'], 'left')])
        if (day != null) word(words, {'on': isolated(formats.date('$day'))}),
    ];

    return RowTile(
      title: companyIn(strings, member['company']),
      lines: [
        together(strings, [asCell(strings, member['control']), said(strings, member['method'])]),
        if (spell.isNotEmpty) '${word('since')} ${together(strings, spell)}',
        said(strings, member['investment']),
        if (member['basis'] case final basis?) isolated('$basis'),
      ],
      action: editable
          ? (
              strings('app.edit'),
              () => askAndSettle(context, _stating(strings, mapOf(member['company']), member)),
            )
          : null,
      children: [FactRow(word('ownership'), value: percentIn(member['ownership']))],
    );
  }

  /// How one company is taken in. What can be chosen follows from who controls it.
  Widget _stating(Strings strings, Json company, Json? member) {
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.structure.$key', args);
    final isHead = company['id'] == _id(desk.group['head']);

    return ReadySheet<Json>(
      load: GroupsRepository(desk.auth.api).options,
      builder: (context, options) {
        final controls = [
          for (final control in rowsOf(options['controls']))
            if ((control['code'] == 'head') == isHead) control,
        ];
        List<Named> methodsOf(Object? control) => [
          for (final one in controls)
            if (one['code'] == control) ...choicesOf(strings, one['methods']),
        ];
        List<FormAsk> asks(Json answers) => [
          FormAsk.choice('control', word('control'), choicesOf(strings, controls), required: true),
          FormAsk.choice(
            'method',
            word('method'),
            methodsOf(answers['control']),
            hint: word('methodHint'),
            required: true,
          ),
          FormAsk.words(
            'ownership',
            '${word('ownership')} (%)',
            hint: word('ownershipHint'),
            number: true,
            required: true,
          ),
          if (!isHead) ...[
            FormAsk.day('joined_on', word('joinedOn'), hint: word('joinedHint')),
            FormAsk.day('left_on', word('leftOn')),
            if (answers['method'] case final method? when method != 'excluded')
              FormAsk.choice(
                'investment',
                word('investment'),
                choicesOf(strings, options['investments']),
                hint: word('investmentHint'),
              ),
          ],
          FormAsk.words('basis', word('basis'), hint: word('basisHint'), lines: 3),
        ];

        return FormSheet(
          title: word('stateTitle', {'company': named(company['name'])}),
          action: strings('app.save'),
          held: {
            if (isHead) ...const {'ownership': '100', 'control': 'head', 'method': 'full'},
            if (member != null) ...memberSent(member),
          },
          asks: asks,
          settle: (name, answers) {
            if (name != 'control') return;
            final methods = [for (final (code, _, _) in methodsOf(answers['control'])) code];
            if (!methods.contains(answers['method'])) {
              answers['method'] = methods.length == 1 ? methods.single : null;
            }
          },
          send: (answers) {
            final stated = {'company_id': company['id'], ...answersOf(asks(answers), answers)};

            return _save(
              strings,
              members: [
                for (final one in _members)
                  _id(one['company']) == company['id'] ? stated : memberSent(one),
                if (member == null) stated,
              ],
            );
          },
        );
      },
    );
  }

  // ─── One business kept twice ───

  Widget? _pairs(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.structure.$key', args);
    final undecided = [
      if (editable)
        for (final pair in rowsOf(desk.group['one_company_twice']))
          if (!_rulings.any((ruling) => _areTheSame(ruling, pair))) pair,
    ];
    if (_rulings.isEmpty && !editable) return null;

    return RowsCard(
      title: word('pairs'),
      note: word('pairsBody'),
      action: editable && desk.companies.length > 1
          ? (word('newPair'), () => askAndSettle(context, _deciding(strings, null)))
          : null,
      rows: [
        for (final ruling in _rulings)
          RowTile(
            title: _pairIn(strings, ruling),
            chips: [StateChip(said(strings, ruling['verdict']), Signal.none)],
            lines: [
              for (final (company, words) in [
                (ruling['counts'], 'counts'),
                (ruling['left_out'], 'leftOut'),
              ])
                if (company != null) word(words, {'company': companyIn(strings, company)}),
              if (ruling['basis'] case final basis?) isolated('$basis'),
            ],
            acts: [
              if (editable) ...[
                PageAct.asking(
                  strings('app.edit'),
                  (context) => askAndSettle(context, _deciding(strings, ruling)),
                ),
                PageAct.asking(
                  word('forget'),
                  (context) => askAndSettle(context, _forgetting(strings, ruling)),
                ),
              ],
            ],
          ),
        for (final pair in undecided)
          RowTile(
            title: _pairIn(strings, pair),
            chips: [StateChip(word('undecided'), Signal.warning)],
            lines: [
              strings('consolidation.overview.twiceBody', {
                'signs': formatsOf(context)
                    .list([for (final sign in rowsOf(pair['signs'])) inSentence(strings, sign)]),
              }),
            ],
            action: (word('decide'), () => askAndSettle(context, _deciding(strings, pair))),
          ),
      ],
      empty: word('noPairs'),
    );
  }

  String _pairIn(Strings strings, Json pair) => strings('consolidation.structure.pair', {
    'company': companyIn(strings, pair['company']),
    'other': companyIn(strings, pair['other']),
  });

  List<Json> _othersThan(Json? pair) => [
    for (final ruling in _rulings)
      if (pair == null || !_areTheSame(ruling, pair)) rulingSent(ruling),
  ];

  /// Whether two companies are one, and then whose books count. [pair] is null where the reader
  /// names the two.
  Widget _deciding(Strings strings, Json? pair) {
    String word(String key) => strings('consolidation.structure.$key');
    final all = companyChoices(strings, desk.companies);

    return ReadySheet<Json>(
      load: GroupsRepository(desk.auth.api).options,
      builder: (context, options) {
        List<Named> bothOf(Json answers) => pair == null
            ? [
                for (final one in all)
                  if (one.$1 == answers['company_id'] || one.$1 == answers['other_company_id']) one,
              ]
            : companyChoices(strings, [mapOf(pair['company']), mapOf(pair['other'])]);
        List<FormAsk> asks(Json answers) => [
          if (pair == null) ...[
            FormAsk.choice('company_id', word('oneCompany'), all, required: true),
            FormAsk.choice('other_company_id', word('otherCompany'), [
              for (final one in all)
                if (one.$1 != answers['company_id']) one,
            ], required: true),
          ],
          FormAsk.choice(
            'verdict',
            word('verdict'),
            choicesOf(strings, options['verdicts']),
            required: true,
          ),
          if (answers['verdict'] == 'same')
            FormAsk.choice(
              'counts_company_id',
              word('whichCounts'),
              bothOf(answers),
              hint: word('whichCountsHint'),
              required: true,
            ),
          FormAsk.words('basis', word('basis'), lines: 3),
        ];

        return FormSheet(
          title: word(pair == null ? 'newPair' : 'pairTitle'),
          body: word('pairBody'),
          action: strings('app.save'),
          head: [
            if (pair != null)
              ProseText(_pairIn(strings, pair), style: Theme.of(context).textTheme.titleMedium),
          ],
          held: {
            if (pair?['verdict'] case final verdict?) 'verdict': codeOf(verdict),
            if (pair?['counts'] case final company?) 'counts_company_id': '${_id(company)}',
            'basis': ?pair?['basis'],
          },
          asks: asks,
          settle: (name, answers) {
            if (answers['company_id'] == answers['other_company_id']) {
              answers['other_company_id'] = null;
            }
            if (!bothOf(answers).any((one) => one.$1 == answers['counts_company_id'])) {
              answers['counts_company_id'] = null;
            }
          },
          send: (answers) => _save(
            strings,
            rulings: [
              ..._othersThan(pair),
              {
                if (pair != null) ...{
                  'company_id': _id(pair['company']),
                  'other_company_id': _id(pair['other']),
                },
                ...answersOf(asks(answers), answers),
              },
            ],
          ),
        );
      },
    );
  }

  Widget _forgetting(Strings strings, Json ruling) => FormSheet(
    title: strings('consolidation.structure.forgetTitle'),
    body: _pairIn(strings, ruling),
    action: strings('consolidation.structure.forget'),
    danger: true,
    send: (_) => _save(strings, rulings: _othersThan(ruling)),
  );
}
