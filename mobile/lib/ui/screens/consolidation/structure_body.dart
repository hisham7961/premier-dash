/// Who belongs to a group and how each company is taken in, and which of the companies that look
/// like one business kept twice are one. A draft is written one company at a time, each saved as it
/// is stated.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show ReadySheet;
import 'drafting.dart';
import 'group_pieces.dart';

/// The whole of a company, in per cent.
const _whole = 100.0;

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

    return GroupRows(
      title: word('members'),
      about: editable ? word('membersBody') : null,
      rows: [
        for (final member in _members) _member(context, member),
        if (editable)
          for (final company in desk.companies)
            if (!stated.contains(company['id']))
              EntryRow(
                name: named(company['name']),
                state: NewsMark(word('notStated'), news: News.watch),
                figure: Act(
                  word('state'),
                  onPressed: () => askAndSettle(context, _stating(strings, company, null)),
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
    final (investment, basis) = (said(strings, member['investment']), member['basis']);
    final name = companyIn(strings, member['company']);
    final about = together(strings, [
      asCell(strings, member['control']),
      said(strings, member['method']),
      // One that left is not read as one that still belongs to it.
      if (member['left_on'] != null) spell.last,
    ]);
    // How much of it is the group's own is what tells one company from the next, so it is drawn as well as said.
    final share = Bullet(value: double.tryParse('${member['ownership']}'), of: _whole, high: 6);
    if (!editable && spell.isEmpty && investment.isEmpty && basis == null) {
      return EntryRow(
        name: name,
        about: about,
        figureText: percentIn(member['ownership']),
        beneath: share,
      );
    }

    return FoldRow(
      name: name,
      about: about,
      figureText: percentIn(member['ownership']),
      beneath: share,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final line in [
            word('ownership'),
            if (spell.isNotEmpty) '${word('since')} ${together(strings, spell)}',
            if (investment.isNotEmpty) investment,
            if (basis != null) isolated('$basis'),
          ])
            ProseText(line, style: context.type.bodySmall),
          if (editable)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('app.edit'),
                sign: Signs.pencil,
                onPressed: () =>
                    askAndSettle(context, _stating(strings, mapOf(member['company']), member)),
              ),
            ),
        ],
      ),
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

    return Tile(
      title: word('pairs'),
      about: word('pairsBody'),
      beside: editable && desk.companies.length > 1
          ? RoundAct(
              Signs.add,
              says: word('newPair'),
              onPressed: () => askAndSettle(context, _deciding(strings, null)),
            )
          : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final pair in undecided)
            EntryRow(
              name: _pairIn(strings, pair),
              state: NewsMark(word('undecided'), news: News.watch),
              about: strings('consolidation.overview.twiceBody', {
                'signs': formatsOf(context)
                    .list([for (final sign in rowsOf(pair['signs'])) inSentence(strings, sign)]),
              }),
              beneath: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  word('decide'),
                  onPressed: () => askAndSettle(context, _deciding(strings, pair)),
                ),
              ),
            ),
          for (final ruling in _rulings) _ruling(context, ruling, word),
          if (_rulings.isEmpty && undecided.isEmpty) Blank(title: word('noPairs'), room: Room.row),
        ],
      ),
    );
  }

  Widget _ruling(
    BuildContext context,
    Json ruling,
    String Function(String key, [Map<String, Object?>? args]) word,
  ) {
    final strings = Strings.of(context);
    final facts = [
      for (final (company, words) in [
        (ruling['counts'], 'counts'),
        (ruling['left_out'], 'leftOut'),
      ])
        if (company != null) word(words, {'company': companyIn(strings, company)}),
      if (ruling['basis'] case final basis?) isolated('$basis'),
    ];
    final (name, verdict) = (_pairIn(strings, ruling), said(strings, ruling['verdict']));
    if (!editable) return EntryRow(name: name, about: [verdict, ...facts].join('  ·  '));

    return FoldRow(
      name: name,
      about: verdict,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final fact in facts) ProseText(fact, style: context.type.bodySmall),
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              Act(
                strings('app.edit'),
                sign: Signs.pencil,
                onPressed: () => askAndSettle(context, _deciding(strings, ruling)),
              ),
              Act(
                word('forget'),
                harms: true,
                onPressed: () => askAndSettle(context, _forgetting(strings, ruling)),
              ),
            ],
          ),
        ],
      ),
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
            if (pair != null) ProseText(_pairIn(strings, pair), style: context.type.titleMedium),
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
