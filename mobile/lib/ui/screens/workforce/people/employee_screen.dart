/// One employee of an office: where it stands and why, its place, what it may do and up to which limit,
/// what hangs on it, and the moves its reader may make, each with what it would change before it is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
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
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/amounts.dart';
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'move_sheet.dart';
import 'people_screen.dart' show departmentChoices;
import 'staff_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'employee.$key', args);

class EmployeeScreen extends StatefulWidget {
  const EmployeeScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<EmployeeScreen> createState() => _EmployeeScreenState();
}

class _EmployeeScreenState extends State<EmployeeScreen> {
  final _foot = FootActs();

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
          builder: (context, one) => SaysItsActs(
            _foot,
            acts: _EmployeeActs(staff, one, subject, widget.filters.workforce).of(context),
            child: _Record(one, tap: _tap(context, subject)),
          ),
        ),
      ];
    },
  );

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
  const _Record(this.one, {required this.tap});

  final Json one;
  final VoidCallback? Function(String? link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        _head(context, strings),
        _place(context, strings),
        if (mapOrNull(one['in_force']) case final version?)
          _version(context, strings, version, _t(strings, 'inForce')),
        if (mapOrNull(one['open_version']) case final version?)
          _version(context, strings, version, _t(strings, 'openVersion')),
        _skills(context, strings),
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
      ],
    );
  }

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
                : strings.plural('workforce.people.person.orders', orders),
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
        borderRadius: BorderRadius.circular(8),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: Center(
            widthFactor: 1,
            heightFactor: 1,
            child: ProseText(
              words,
              style: Theme.of(context).textTheme.bodyMedium
                  ?.copyWith(color: PremierColors.of(context).brand, fontWeight: FontWeight.w600),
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

  /// Whoever works in the office and could take over.
  Future<List<(String, String, String?)>> _successors(Strings strings) async => whoChoices(
    strings,
    rowsOf((await _staff.employees({'per_page': '100'}, 1))['data'])
        .where((other) => other['id'] != _id),
  );

  PageAct _sheet(
    Strings strings,
    String label, {
    required Widget Function(BuildContext page) sheet,
    required String done,
  }) => PageAct.asking(label, (page) async {
    final isDone = await showSheet<bool>(page, sheet(page));
    if (isDone == true && page.mounted) await settledOn(page, done);
  });

  PageAct _move(Strings strings, String to) {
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
      done: t('done'),
      sheet: (page) => MoveSheet(
        page: page,
        title: t('title'),
        body: t('body'),
        action: t('act'),
        isDanger: const {'suspended', 'retired'}.contains(to),
        successors: to == 'retired' ? () => _successors(strings) : null,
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
      sheet: (page) => MoveSheet(
        page: page,
        title: t('title'),
        body: t('body'),
        action: t('act'),
        isDanger: true,
        offices: [
          for (final office in others)
            ('${office['id']}', isolated(legalEntityName(strings, office)), null),
        ],
        successors: () => _successors(strings),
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
      Json? answers = held;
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
        if (answers == null || !page.mounted) return;
        final place = _changedIn(answers, held);
        // Nothing was changed, so there is nothing to read or to send.
        if (place.isEmpty) return;
        final isDone = await showSheet<bool>(
          page,
          MoveSheet(
            page: page,
            title: t('title'),
            action: t('act'),
            ask: (_, _) => _staff.wouldPlace(_id, place),
            send: (_) => _staff.place(_id, _seen, place),
          ),
        );
        if (isDone == true) {
          if (page.mounted) await settledOn(page, t('done'));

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
        whoChoices(strings, all, valueOf: (one) => _whoIs(one)!);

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

String? _whoIs(Object? said) => switch (Somebody.from(said)) {
  final who? => '${who.isAi ? 'd' : 'u'}${mapOf(said)['id']}',
  null => null,
};

/// Where an employee stands, as the form about it is answered.
Json _placeOf(Json one) => {
  'department': switch (mapOrNull(one['department'])?['id']) {
    final id? => '$id',
    null => null,
  },
  'manager': _whoIs(one['manager']),
  'reviewer': _whoIs(one['reviewer']),
  'responsible': _whoIs(one['responsible']),
  'from': one['from_on'],
  'until': one['until_on'],
};

/// Only what is another than before, by its names on the server.
Json _changedIn(Json answers, Json held) {
  int? numbered(Object? value, String mark) =>
      value is String && value.startsWith(mark) ? int.tryParse(value.substring(1)) : null;
  bool isNew(String key) => (answers[key] ?? '') != (held[key] ?? '');

  return {
    if (isNew('department')) 'department_id': int.tryParse('${answers['department']}'),
    for (final line in const ['manager', 'reviewer'])
      if (isNew(line)) ...{
        '${line}_user_id': numbered(answers[line], 'u'),
        '${line}_deployment_id': numbered(answers[line], 'd'),
      },
    if (isNew('responsible')) 'responsible_user_id': numbered(answers['responsible'], 'u'),
    if (isNew('from')) 'from_on': answers['from'],
    if (isNew('until')) 'until_on': answers['until'],
  };
}
