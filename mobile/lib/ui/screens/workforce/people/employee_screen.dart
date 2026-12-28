/// One employee of an office: where it stands and why, its place, what it may do and up to which limit,
/// what hangs on it, and the moves its reader may make, each with what it would change before it is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../data/workforce/memory_repository.dart';
import '../../../../data/workforce/staff_repository.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/choice_menu.dart' show legalEntityName;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice, bothAsks;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/tested_part.dart';
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../parts/amounts.dart';
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../talk/talk_with.dart';
import '../talk/talk_words.dart' show talkSay;
import '../quality/advised.dart';
import '../work/give_work.dart' show giveWork;
import '../work/work_of_somebody.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'employee_parts.dart';
import 'hand_over.dart';
import 'history_part.dart';
import 'move_sheet.dart';
import 'people_screen.dart' show departmentChoices;
import 'staff_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'employee.$key', args);

class EmployeeScreen extends StatefulWidget {
  const EmployeeScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.part,
    this.act,
    this.advice,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// The part a link asks for, as `talk`.
  final String? part;

  /// The act a link opens, as `retired` or `hand_over`, and the advice that fills it in.
  final String? act;
  final String? advice;

  @override
  State<EmployeeScreen> createState() => _EmployeeScreenState();
}

class _EmployeeScreenState extends State<EmployeeScreen> {
  final _foot = FootActs();
  late String _part = widget.part ?? 'now';

  /// The act of an advice is opened once, and not again when the page is read again.
  late bool _isToOpen = widget.act != null && widget.advice != null;

  void _openAdvised(BuildContext page, _EmployeeActs acts, OfficeSubject subject) {
    if (!_isToOpen) return;
    _isToOpen = false;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!page.mounted) return;
      Advised.open(page, subject.desk, widget.advice!, (advice) async {
        await acts.advised(page, widget.act!, advice)?.form!(page);
      });
    });
  }

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.employee',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final staff = StaffRepository(subject.desk);

      return [
        RecordSection(
          missing: _t(Strings.of(context), 'notHere'),
          load: () => staff.employee(widget.id),
          builder: (context, one) {
            final acts = _EmployeeActs(staff, one, subject, widget.filters.workforce);
            _openAdvised(context, acts, subject);

            return SaysItsActs(
              _foot,
              acts: [
                if (one['state'] != 'retired' &&
                    (widget.auth.user?.can('workforce.assign') ?? false))
                  PageAct.taking(
                    _t(Strings.of(context), 'give'),
                    (page) => giveWork(
                      page,
                      auth: widget.auth,
                      filters: widget.filters,
                      to: 'd${widget.id}',
                    ),
                  ),
                // An assistant is spoken with and written to by whoever it assists, on their own page.
                if (_isForAll(one) && widget.auth.opensPage('workforce.messages'))
                  if (_tap(context, subject)('/workforce/messages?to=d${widget.id}')
                      case final write?)
                    PageAct.taking(
                      talkSay(Strings.of(context), 'write.open'),
                      (_) async => write(),
                    ),
                if (widget.auth.opensPage('workforce.employee.look'))
                  if (_tap(context, subject)('/workforce/employees/${widget.id}/look')
                      case final change?)
                    PageAct.taking(
                      Strings.of(context)('workforce.arrange.look.change'),
                      (_) async => change(),
                    ),
                ...acts.of(context),
              ],
              child: _Record(
                one,
                staff: staff,
                desk: subject.desk,
                tap: _tap(context, subject),
                ofWork: [
                  WorkOfSomebody(
                    'd${widget.id}',
                    words: 'employee',
                    office: subject,
                    auth: widget.auth,
                    filters: widget.filters,
                  ),
                  ResultsOfSomebody(
                    'd${widget.id}',
                    office: subject,
                    auth: widget.auth,
                    filters: widget.filters,
                  ),
                ],
                cost: CostOf(
                  'deployment',
                  widget.id,
                  office: subject,
                  auth: widget.auth,
                  filters: widget.filters,
                ),
                talk: _isForAll(one) && (widget.auth.user?.can('workforce.use_ai') ?? false)
                    ? TalkWith(
                        widget.id,
                        office: subject,
                        auth: widget.auth,
                        filters: widget.filters,
                      )
                    : null,
                isPart: _part,
                onPart: (part) => setState(() => _part = part),
              ),
            );
          },
        ),
      ];
    },
  );

  static bool _isForAll(Json one) => one['state'] != 'retired' && one['assistant_of'] == null;

  VoidCallback? Function(String? link) _tap(BuildContext context, OfficeSubject subject) =>
      (link) => link == null
      ? null
      : workforceLink(
          context,
          link.contains('?') ? link : '$link?office=${subject.desk.office}',
          auth: widget.auth,
          filters: widget.filters,
        );
}

class _Record extends StatelessWidget {
  const _Record(
    this.one, {
    required this.staff,
    required this.desk,
    required this.tap,
    required this.ofWork,
    required this.cost,
    required this.talk,
    required this.isPart,
    required this.onPart,
  });

  final Json one;
  final StaffRepository staff;
  final WorkforceDesk desk;

  /// `now`, `terms`, `talk`, `learned` or `history`.
  final String isPart;
  final ValueChanged<String> onPart;
  final VoidCallback? Function(String? link) tap;

  /// What it has in hand and what came of it, and what its work cost.
  final List<Widget> ofWork;
  final Widget cost;

  /// Speaking with it, for whoever may.
  final Widget? talk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _head(context, strings),
        CenterTabs(
          tabs: [
            for (final part in ['now', 'terms', if (talk != null) 'talk', 'learned', 'history'])
              (part, _t(strings, 'part.$part')),
          ],
          value: isPart == 'talk' && talk == null ? 'now' : isPart,
          onChanged: onPart,
        ),
        // Each part asks for itself, so that one that fails or is closed never takes the page with it.
        ...switch (isPart) {
          'talk' when talk != null => [talk!],
          'terms' => _terms(context, strings),
          'learned' => [
            TestedPart(AcademyRepository(desk), deployment: idOf(one['id']), tap: tap),
            PerformancePart(staff, deployment: idOf(one['id']), tap: tap),
            LearnedPart(MemoryRepository(desk), deployment: idOf(one['id']), tap: tap),
          ],
          'history' => [HistoryPart(desk: desk, deployment: idOf(one['id']), tap: tap)],
          _ => _now(context, strings),
        },
      ],
    );
  }

  List<Widget> _terms(BuildContext context, Strings strings) => [
    if (mapOrNull(one['in_force']) case final version?)
      _version(context, strings, version, _t(strings, 'inForce')),
    if (mapOrNull(one['open_version']) case final version?)
      _version(context, strings, version, _t(strings, 'openVersion')),
    _skills(context, strings),
    cost,
  ];

  List<Widget> _now(BuildContext context, Strings strings) => [
    if (one['officer'] != null) OfficerPart(staff, deployment: idOf(one['id']), tap: tap),
    ...ofWork,
    _place(context, strings),
    for (final part in const ['manages', 'reviews'])
      if (listOf(one[part]).isNotEmpty)
        RowsCard(
          title: _t(strings, part),
          most: 5,
          rows: [
            for (final other in rowsOf(one[part]))
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                child: WhoLine(other, size: 32, onTap: tap(Somebody.from(other)?.to)),
              ),
          ],
        ),
  ];

  Widget _head(BuildContext context, Strings strings) {
    final about = inLanguage(strings, one['about'], one['about_ar']);
    final held = [
      for (final line in rowsOf(one['held_back'])) ?inLanguage(strings, line['en'], line['ar']),
    ];

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          WhoLine(
            one,
            size: 56,
            beneath: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: StateMark(StateOf.deployment, one['state'], why: whyOf(one)),
            ),
          ),
          if (one['state_at'] != null) SinceWhen(since: one['state_at']),
          if (held.isNotEmpty)
            NoteBox(tone: Urgency.warning, title: _t(strings, 'heldBack'), lines: held),
          if (about != null) ProseText(isolated(about)),
        ],
      ),
    );
  }

  Widget _place(BuildContext context, Strings strings) {
    final responsible = mapOrNull(one['responsible']);
    final orders = idOf(one['open_orders'] ?? 0);
    FactRow who(String key) => FactRow(
      _t(strings, key),
      child: LinkOrWords(
        nameOrNobody(strings, one[key]),
        onTap: tap(Somebody.from(one[key])?.to),
        isQuiet: one[key] == null,
      ),
    );
    FactRow named(String key, String? value) =>
        FactRow(_t(strings, key), value: value ?? _t(strings, 'none'), quiet: value == null);

    return SectionCard(
      title: _t(strings, 'place'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          named('department', namedIn(strings, one['department'])),
          if (listOf(one['leads']).isNotEmpty)
            named(
              'leads',
              together(strings, [for (final led in listOf(one['leads'])) ?namedIn(strings, led)]),
            ),
          who('manager'),
          who('reviewer'),
          who('responsible'),
          if (responsible?['reaches_the_office'] == false)
            NoteBox(tone: Urgency.warning, lines: [peopleSay(strings, 'person.noReach')]),
          named('kind', kindTold(strings, one)),
          if (one['from_on'] != null) named('from', dayOf(context, one['from_on'])),
          if (one['until_on'] != null) named('until', dayOf(context, one['until_on'])),
          FactRow(
            _t(strings, 'openWork'),
            value: orders == 0
                ? peopleSay(strings, 'person.noWork')
                : strings.plural('workforce.phone.people.person.orders', orders),
            quiet: orders == 0,
          ),
          if (one['next_turn'] != null) named('nextTurn', momentOf(context, one['next_turn'])),
        ],
      ),
    );
  }

  /// What a version lets it do. Every word of it is written and approved in the Studio.
  Widget _version(BuildContext context, Strings strings, Json version, String title) {
    final terms = mapOf(version['terms']);
    final limits = mapOf(terms['limits']);
    final budget = mapOf(terms['budget']);
    final trial = mapOf(version['trial']);
    final missing = [
      for (final line in rowsOf(version['missing'])) ?inLanguage(strings, line['en'], line['ar']),
    ];
    final duties = [
      for (final duty in rowsOf(terms['duties'])) ?inLanguage(strings, duty['en'], duty['ar']),
    ];

    return SectionCard(
      title: title,
      subtitle: together(strings, [
        strings('workforce.parts.result.version', {'n': countOf(context, version['number'])}),
        if (const {'draft', 'testing', 'in_review', 'approved'}.contains(version['state']))
          stateWord(strings, StateOf.deployment, version['state']),
      ]),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          ProseText(levelTold(strings, terms['level'])),
          if (missing.isNotEmpty) NoteBox(title: _t(strings, 'missing'), lines: missing),
          if (duties.isNotEmpty)
            Folded(
              bare: true,
              title: _t(strings, 'duties'),
              children: [for (final duty in duties) ProseText('• ${isolated(duty)}')],
            ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(
                _t(strings, 'trial.title'),
                value: _t(
                  strings,
                  'trial.${switch (trial['passed']) {
                    true => 'passed',
                    false => 'failed',
                    _ => 'none',
                  }}',
                ),
                quiet: trial['passed'] == null,
              ),
              FactRow(_t(strings, 'atOnce'), value: countOf(context, limits['at_once'])),
              for (final span in const ['run', 'day', 'month'])
                if (budget[span] case final Object amount)
                  FactRow(
                    _t(strings, 'budget.$span'),
                    child: MoneyText(amount, currency: budget['currency'] as String?),
                  ),
              // No budget named is no money at all, and not one without an end.
              if (const ['run', 'day', 'month'].every((span) => budget[span] == null))
                FactRow(
                  _t(strings, 'budget.title'),
                  value: _t(strings, 'budget.none'),
                  quiet: true,
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _skills(BuildContext context, Strings strings) => RowsCard(
    title: _t(strings, 'skills'),
    empty: _t(strings, 'noSkills'),
    most: 6,
    rows: [
      for (final skill in rowsOf(one['skills']))
        RowTile(
          title: isolated(
            inLanguage(strings, skill['name'], skill['name_ar']) ?? '${skill['key']}',
          ),
          chips: [StateMark(StateOf.skill, skill['ready'] == true ? 'ready' : 'missing')],
          onTap: tap('/workforce/skills/${skill['key']}'),
        ),
    ],
  );
}

/// Words that lead somewhere where they can.
class LinkOrWords extends StatelessWidget {
  const LinkOrWords(this.words, {super.key, this.onTap, this.isQuiet = false});

  final String words;
  final VoidCallback? onTap;
  final bool isQuiet;

  @override
  Widget build(BuildContext context) => switch (onTap) {
    // As wide as its words, so that it stands beside its name like every other fact.
    final open? => Semantics(
      link: true,
      child: InkWell(
        onTap: open,
        borderRadius: BorderRadius.circular(Corner.mark),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: Center(
            widthFactor: 1,
            heightFactor: 1,
            child: ProseText(
              words,
              style: Theme.of(context).textTheme.bodyMedium
                  ?.copyWith(color: PremierColors.of(context).brand, fontWeight: FontWeight.w500),
            ),
          ),
        ),
      ),
    ),
    null => ProseText(words, style: isQuiet ? Theme.of(context).textTheme.bodySmall : null),
  };
}

/// What its reader may do with an employee as it stands, by the server's own list.
class _EmployeeActs {
  const _EmployeeActs(this._staff, this._one, this._subject, this._view);

  final StaffRepository _staff;
  final Json _one;
  final OfficeSubject _subject;
  final WorkforceView _view;

  int get _id => idOf(_one['id']);
  int get _seen => idOf(_one['lock_version']);

  /// The states it can be brought to, in the order they are thought of. An approval is given to a version
  /// after reading it, and so stands where that is read.
  static const _moves = [
    'testing',
    'in_review',
    'active',
    'limited',
    'draft',
    'suspended',
    'retired',
  ];

  List<PageAct> of(BuildContext context) {
    final strings = Strings.of(context);
    final may = listOfActs(_one);
    final to = [
      for (final state in _moves)
        if (may.contains(state)) state,
    ];
    final others = _others;
    final isEnding = may.contains('retired');
    // At work it waits for nothing, and what is likeliest is to change its place.
    final isAtWork = const {'active', 'limited'}.contains(_one['state']);
    final place = [if (may.contains('place')) _place(strings)];

    return [
      if (isAtWork) ...place,
      for (final state in to)
        if (state != 'retired') _move(strings, state),
      if (!isAtWork) ...place,
      // Moving and promoting are asked for with the same right.
      if (may.contains('place')) _promote(strings),
      if (may.contains('rename')) _rename(strings),
      if (isEnding && others.isNotEmpty && _one['kind'] != 'personal') _transfer(strings, others),
      if (isEnding) _move(strings, 'retired'),
    ];
  }

  /// The offices of other companies that are open to the reader.
  List<Json> get _others => [
    for (final office in _view.offices)
      if (office['id'] != null &&
          office['id'] != _subject.desk.office &&
          !WorkforceView.isGroup(office) &&
          _view.isOpenFor(office))
        office,
  ];

  /// Whoever works in the office or reaches it, and could take over.
  Future<({List<Choice> employees, List<Choice> people})> Function() _successors(Strings strings) =>
      () => whoTakesOver(strings, _staff, butNot: 'd$_id');

  LeftBehind get _leaves {
    int many(String key) => (_one[key] as num? ?? 0).toInt();

    return (
      inHand: many('in_hand'),
      toReview: many('to_review'),
      open: many('open_orders'),
      stands: const ['reviews', 'manages', 'leads'].any((line) => listOf(_one[line]).isNotEmpty),
    );
  }

  Future<List<String>> Function({String? to, String? reviews, required String done}) _handOver(
    Strings strings,
  ) =>
      ({to, reviews, required done}) async =>
          whatStayed(strings, await _staff.handOver(_id, to: to, reviews: reviews, done: done));

  PageAct _sheet(
    Strings strings,
    String label, {
    required Widget Function(BuildContext page, Json typed) sheet,
    required String done,
    Advised? advice,
  }) => PageAct.asking(label, (page) async {
    final isDone = await askedOver<bool>(page, label, (typed) => sheet(page, typed));
    if (isDone != true) return;
    await advice?.done();
    if (page.mounted) await settledOn(page, done);
  });

  /// The act an advice means, filled in. Null where the reader may not do it here.
  PageAct? advised(BuildContext context, String act, Advised advice) {
    final strings = Strings.of(context);
    if (act == 'hand_over') return adviceHandOver(strings, _staff, _one, advice);

    return const {'suspended', 'retired'}.contains(act) && listOfActs(_one).contains(act)
        ? _move(strings, act, advice: advice)
        : null;
  }

  PageAct _move(Strings strings, String to, {Advised? advice}) {
    // Out of a suspension it goes on, and out of retirement it comes back.
    final key = switch ((_one['state'], to)) {
      ('suspended', 'active') => 'goOn',
      ('retired', 'draft') => 'back',
      _ => to,
    };
    String t(String name) =>
        peopleSay(strings, 'move.to.$key.$name', {'name': namedIn(strings, _one)});

    return _sheet(
      strings,
      t('act'),
      advice: advice,
      done: t('done'),
      sheet: (page, typed) => MoveSheet(
        page: page,
        typed: typed,
        title: t('title'),
        body: t('body'),
        action: t('act'),
        isDanger: const {'suspended', 'retired'}.contains(to),
        head: advice?.reasons(strings),
        takesOver: to == 'retired' ? advice?.filled['successor'] as String? : null,
        successors: to == 'retired' ? _successors(strings) : null,
        leaves: to == 'retired' ? _leaves : null,
        handOver: _handOver(strings),
        ask: (_, successor) => _staff.wouldChange(_id, to, successor: successor),
        send: (chosen) =>
            _staff.move(_id, _seen, to, reason: chosen.reason, successor: chosen.successor),
      ),
    );
  }

  PageAct _transfer(Strings strings, List<Json> others) {
    String t(String name) =>
        peopleSay(strings, 'move.transfer.$name', {'name': namedIn(strings, _one)});

    return _sheet(
      strings,
      t('act'),
      done: t('done'),
      sheet: (page, typed) => MoveSheet(
        page: page,
        typed: typed,
        title: t('title'),
        body: t('body'),
        action: t('act'),
        isDanger: true,
        offices: [
          for (final office in others)
            ('${office['id']}', isolated(legalEntityName(strings, office)), null),
        ],
        successors: _successors(strings),
        leaves: _leaves,
        handOver: _handOver(strings),
        ask: (office, successor) =>
            _staff.wouldChange(_id, 'transfer', office: office, successor: successor),
        send: (chosen) => _staff.transfer(
          _id,
          _seen,
          office: chosen.office!,
          reason: chosen.reason ?? '',
          successor: chosen.successor,
        ),
      ),
    );
  }

  /// First where it is to stand, and then what that changes. Whoever turns back there is on the form again,
  /// with what they had chosen.
  PageAct _place(Strings strings) {
    String t(String key) => peopleSay(strings, 'move.place.$key');

    return PageAct.asking(t('act'), (page) async {
      final (departments, employees, people) = await (
        _staff.departments(),
        _staff.employees({'per_page': '100'}, 1),
        _staff.candidates(),
      ).wait;
      final held = _placeOf(_one);
      Json? answers = {...held, ...typedBefore(page, t('act'))};
      while (true) {
        if (!page.mounted) return;
        answers = await showSheet<Json>(
          page,
          FormSheet(
            title: t('act'),
            body: t('body'),
            action: t('next'),
            held: answers!,
            asks: (_) => _placeAsks(strings, departments, rowsOf(employees['data']), people),
            send: (answers) async => answers,
          ),
        );
        if (!page.mounted) return;
        keepTyped(page, t('act'), answers == null ? const {} : newlyTyped(answers, held));
        if (answers == null) return;
        final place = _changedIn(answers, held);
        // Nothing was changed, so there is nothing to read or to send.
        if (place.isEmpty) return;
        final isDone = await askedOver<bool>(
          page,
          '${t('act')}\n${t('title')}',
          (typed) => MoveSheet(
            page: page,
            typed: typed,
            title: t('title'),
            action: t('act'),
            ask: (_, _) => _staff.wouldPlace(_id, place),
            send: (chosen) => _staff.place(_id, _seen, place, reason: chosen.reason),
          ),
        );
        if (isDone == true) {
          if (!page.mounted) return;
          keepTyped(page, t('act'), const {});
          await settledOn(page, t('done'));

          return;
        }
      }
    });
  }

  /// Another title, the lead of its department, another level. What it changes is read before it is done.
  PageAct _promote(Strings strings) {
    String t(String key) =>
        strings('workforce.parts.move.$key.promotion', {'name': namedIn(strings, _one)});
    String field(String key, [Map<String, Object?>? args]) =>
        strings('workforce.parts.move.field.$key', args);
    final department = mapOrNull(_one['department']);
    final leadsIt = rowsOf(_one['leads']).any((one) => one['id'] == department?['id']);
    final held = {
      'title': _one['title'],
      'title_ar': _one['title_ar'],
      'level': _one['level']?.toString(),
    };

    return PageAct.asking(t('act'), (page) async {
      Json? answers = {...held, ...typedBefore(page, t('act'))};
      while (true) {
        if (!page.mounted) return;
        answers = await showSheet<Json>(
          page,
          FormSheet(
            title: t('title'),
            body: t('body'),
            action: peopleSay(strings, 'move.place.next'),
            held: answers!,
            asks: (_) => [
              ...bothAsks(strings, 'title', field('title')),
              FormAsk.choice('level', field('level'), [
                for (final level in const ['1', '2', '3', '4'])
                  (level, strings('workforce.parts.level.names.$level'), null),
              ], hint: strings('workforce.parts.move.levelHint')),
              if (department != null && !leadsIt)
                FormAsk.yes('leads', field('leads', {'name': namedIn(strings, department)})),
            ],
            send: (answers) async => answers,
          ),
        );
        if (!page.mounted) return;
        keepTyped(page, t('act'), answers == null ? const {} : newlyTyped(answers, held));
        if (answers == null) return;
        bool isNew(String key) =>
            '${answers![key] ?? ''}'.isNotEmpty && '${answers[key]}' != '${held[key] ?? ''}';
        final to = {
          if (isNew('title')) 'title_en': answers['title'],
          if (isNew('title_ar')) 'title_ar': answers['title_ar'],
          if (answers['leads'] == true) 'leads': true,
          if (isNew('level')) 'level': int.parse('${answers['level']}'),
        };
        if (to.isEmpty) return;
        final isDone = await askedOver<bool>(
          page,
          '${t('act')}\n${t('title')}',
          (typed) => MoveSheet(
            page: page,
            typed: typed,
            title: t('title'),
            action: t('act'),
            needsAReason: true,
            ask: (_, _) => _staff.wouldPromote(_id, to),
            send: (chosen) => _staff.promote(_id, _seen, to, reason: chosen.reason!),
          ),
        );
        if (isDone == true) {
          if (!page.mounted) return;
          keepTyped(page, t('act'), const {});
          await settledOn(page, peopleSay(strings, 'move.place.done'));

          return;
        }
      }
    });
  }

  List<FormAsk> _placeAsks(
    Strings strings,
    Json departments,
    List<Json> employees,
    List<Json> people,
  ) {
    final others = [
      for (final other in employees)
        if (other['id'] != _id) other,
    ];
    List<(String, String, String?)> who(List<Json> all) =>
        whoChoices(strings, all, valueOf: (one) => whoIs(one)!);

    return [
      FormAsk.choice(
        'department',
        _t(strings, 'department'),
        departmentChoices(strings, departments),
      ),
      // An employee and a person are chosen from one list, and told apart in it.
      FormAsk.choice('manager', _t(strings, 'manager'), who([...people, ...others])),
      FormAsk.choice(
        'reviewer',
        _t(strings, 'reviewer'),
        who([
          for (final one in people)
            if (one['may_review'] != false) one,
          ...others,
        ]),
      ),
      FormAsk.choice(
        'responsible',
        _t(strings, 'responsible'),
        who(people),
        hint: _t(strings, 'responsibleHint'),
      ),
      FormAsk.day('from', _t(strings, 'from')),
      FormAsk.day('until', _t(strings, 'until')),
    ];
  }

  PageAct _rename(Strings strings) => askAct(
    _t(strings, 'rename'),
    held: {
      for (final key in const ['name', 'title', 'about']) ...{
        key: _one[key],
        '${key}_ar': _one['${key}_ar'],
      },
    },
    asks: () async =>
        (_) => [
          ...bothAsks(strings, 'name', _t(strings, 'name'), required: true),
          ...bothAsks(strings, 'title', _t(strings, 'title'), required: true),
          ...bothAsks(strings, 'about', _t(strings, 'about'), lines: 3),
        ],
    send: (answers) => _staff.rename(_id, _seen, {
      for (final key in const ['name', 'title', 'about']) ...{
        '${key}_en': answers[key],
        '${key}_ar': answers['${key}_ar'],
      },
    }),
    done: _t(strings, 'renamed'),
  );
}

/// Where an employee stands, as the form about it is answered.
Json _placeOf(Json one) => {
  'department': switch (mapOrNull(one['department'])?['id']) {
    final id? => '$id',
    null => null,
  },
  'manager': whoIs(one['manager']),
  'reviewer': whoIs(one['reviewer']),
  'responsible': whoIs(one['responsible']),
  'from': one['from_on'],
  'until': one['until_on'],
};

/// Only what is another than before, by its names on the server.
Json _changedIn(Json answers, Json held) {
  bool isNew(String key) => (answers[key] ?? '') != (held[key] ?? '');

  return {
    if (isNew('department')) 'department_id': int.tryParse('${answers['department']}'),
    for (final line in const ['manager', 'reviewer'])
      if (isNew(line)) ...{
        '${line}_user_id': numberIn(answers[line], 'u'),
        '${line}_deployment_id': numberIn(answers[line], 'd'),
      },
    if (isNew('responsible')) 'responsible_user_id': numberIn(answers['responsible'], 'u'),
    if (isNew('from')) 'from_on': answers['from'],
    if (isNew('until')) 'until_on': answers['until'],
  };
}
