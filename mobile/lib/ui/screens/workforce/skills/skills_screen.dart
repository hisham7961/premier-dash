/// The library of what an employee can do, and how each skill stands in this office for whoever reads.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/skills_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show NarrowedBy, SearchField;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../../strategy/parts/words.dart' show beside;
import '../parts/asking.dart' show QuietLine;
import '../parts/states.dart';
import '../studio/step_asks.dart' show ownWords, saysOf;
import '../studio/studio_parts.dart' show wayTo;
import '../workforce_page.dart';
import 'skill_parts.dart';
import 'skill_words.dart';

class SkillsScreen extends StatelessWidget {
  const SkillsScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What an address narrowed the library to: `q, shelf, field, leaves, stands`.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.skills',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      QuietLine(skillSay(Strings.of(context), 'subtitle')),
      AsyncSection<Json>(
        load: SkillsRepository(subject.desk).here,
        rows: 8,
        panel: true,
        builder: (context, answer) => _Library(
          answer,
          start: start,
          to: (path) => wayTo(context, path, auth: auth, filters: filters),
          office: subject.desk.office!,
        ),
      ),
    ],
  );
}

class _Library extends StatefulWidget {
  const _Library(this.answer, {required this.start, required this.to, required this.office});

  final Json answer;
  final Map<String, String> start;
  final VoidCallback? Function(String path) to;
  final int office;

  @override
  State<_Library> createState() => _LibraryState();
}

class _LibraryState extends State<_Library> {
  late Map<String, String> _by = {
    for (final name in const ['q', 'shelf', 'field', 'leaves', 'stands']) name: ?widget.start[name],
  };

  void _narrow(String name, String? value) => setState(
    () => _by = {
      for (final MapEntry(:key, value: held) in _by.entries)
        if (key != name) key: held,
      if (value != null && value.isNotEmpty) name: value,
    },
  );

  List<FormAsk> _asks(Strings strings) => [
    FormAsk.choice('shelf', skillSay(strings, 'filters.shelf'), [
      for (final one in skillShelves) (one, skillSay(strings, 'shelves.$one'), null),
    ]),
    FormAsk.choice('field', skillSay(strings, 'filters.field'), [
      for (final one in rowsOf(widget.answer['departments']))
        ('${one['key']}', ownWords(strings, one) ?? '', null),
    ]),
    FormAsk.choice('leaves', skillSay(strings, 'terms.leaves'), [
      for (final one in skillEffects) (one, skillSay(strings, 'leaves.$one'), null),
    ]),
  ];

  Future<void> _more(Strings strings) async {
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _by,
        asks: (_) => _asks(strings),
        send: (answers) async => answers,
      ),
    );
    if (answers == null || !mounted) return;
    for (final name in const ['shelf', 'field', 'leaves']) {
      _narrow(name, answers[name] as String?);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = rowsOf(widget.answer['skills']);
    // What the filters leave, before whether it can be used is asked: the tabs count among these.
    final among = [
      for (final one in all)
        if ((_by['shelf'] == null || one['shelf'] == _by['shelf']) &&
            (_by['field'] == null || listOf(one['departments']).contains(_by['field'])) &&
            (_by['leaves'] == null || one['effect'] == _by['leaves']) &&
            saysAll(_by['q'], [one['name'], one['name_ar'], one['purpose'], one['purpose_ar']]))
          one,
    ];
    final found = [
      for (final one in among)
        if (standsAmong(one, _by['stands'])) one,
    ];
    final shelves = {
      ...skillShelves,
      for (final one in found) '${one['shelf']}',
    }.where((shelf) => found.any((one) => one['shelf'] == shelf));
    final waiting = all
        .where((one) => const {'waiting', 'failed'}.contains(standingOf(one)))
        .length;
    final toReview = widget.to('/workforce/skills/review');
    final asks = _asks(strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SearchField(
          label: skillSay(strings, 'filters.q'),
          hint: '',
          value: _by['q'] ?? '',
          onChanged: (words) => _narrow('q', words),
        ),
        NarrowedBy(
          said: {
            for (final ask in asks)
              if (_by[ask.name] case final value?)
                ask.name: ask.choices.where((one) => one.$1 == value).firstOrNull?.$2 ?? value,
          },
          onDrop: (name) => _narrow(name, null),
          onMore: () => _more(strings),
        ),
        CenterTabs(
          tabs: [
            for (final key in ['', ...skillStands.keys])
              (
                key,
                '${skillSay(strings, 'stands.${key.isEmpty ? 'all' : key}')} '
                    '(${among.where((one) => standsAmong(one, key.isEmpty ? null : key)).length})',
              ),
          ],
          value: _by['stands'] ?? '',
          onChanged: (key) => _narrow('stands', key),
        ),
        if (waiting > 0 && toReview != null)
          LinkLine(strings.plural('workforce.skills.list.toReview', waiting), toReview),
        if (found.isEmpty)
          StateBlock(
            state: LoadState.empty,
            title: skillSay(strings, all.isEmpty ? 'list.none' : 'list.noneFits'),
          ),
        for (final shelf in shelves)
          RowsCard(
            key: ValueKey(shelf),
            title: strings.or('workforce.skills.shelves.$shelf', shelf),
            rows: [
              for (final one in found)
                if (one['shelf'] == shelf) _row(context, strings, one),
            ],
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json one) {
    final missing = [for (final what in rowsOf(one['missing'])) ?saysOf(strings, what['said'])];
    final held = (one['held_by'] as num? ?? 0).toInt();

    return RowTile(
      title: ownWords(strings, one) ?? '',
      lines: [
        ownWords(strings, one, 'purpose'),
        // What it costs and who looks at it, where that is more than nothing and the automatic checks.
        [
          '${skillSay(strings, 'terms.leaves')}: ${skillSay(strings, 'leaves.${one['effect']}')}',
          if (one['cost'] != 'none')
            skillSay(strings, 'list.costs', {'what': skillSay(strings, 'costs.${one['cost']}')}),
          if (!const {'none', 'checks'}.contains(one['review']))
            skillSay(strings, 'list.looks', {'who': skillSay(strings, 'looks.${one['review']}')}),
        ].join('. '),
        beside(strings, [
          '${skillSay(strings, 'list.held')}: '
              '${held == 0 ? skillSay(strings, 'list.nobody') : strings.plural('workforce.skills.list.holders', held)}',
        ]),
      ],
      onTap: widget.to('/workforce/skills/${one['key']}?office=${widget.office}'),
      children: [
        StateMark(
          StateOf.skill,
          standingOf(one),
          why: missing.isEmpty ? null : missing.join(strings.isArabic ? '، ' : ', '),
        ),
      ],
    );
  }
}
