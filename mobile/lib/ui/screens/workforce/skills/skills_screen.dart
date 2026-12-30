/// The library of skills on its shelves: who has them, and what is in the way of one. A shelf that is pressed is read
/// alone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/skills_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../academy/academy_words.dart' show Quiet;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../parts/few_rows.dart';
import '../studio/step_asks.dart' show ownWords, saysOf;
import '../studio/studio_parts.dart' show wayTo;
import '../workforce_page.dart';
import 'skill_drawings.dart';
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
      AsyncSection<Json>(
        load: SkillsRepository(subject.desk).here,
        shape: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [const LeadShape(), Shape.rows(4)],
        ),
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

int _heldBy(Json skill) => (skill['held_by'] as num? ?? 0).toInt();

bool _isInWay(Json skill) => standingOf(skill) != 'ready';

/// The most employees any of [skills] has.
int _mostOf(List<Json> skills) =>
    skills.fold(1, (most, one) => _heldBy(one) > most ? _heldBy(one) : most);

/// A skill as its book: how it stands, and the taller the more employees have it.
({BookStands stands, double tall}) _bookOf(Json one, int most) => (
  stands: _isInWay(one)
      ? BookStands.inWay
      : _heldBy(one) == 0
      ? BookStands.free
      : BookStands.held,
  tall: _heldBy(one) == 0 ? 0.24 : 0.36 + 0.64 * _heldBy(one) / most,
);

/// The name of a shelf. One this app does not know is called as the server calls it.
String _nameOf(Strings strings, String shelf) =>
    strings.or('workforce.skills.shelves.$shelf', shelf);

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
  late final Map<String, String> _by = {
    for (final name in const ['q', 'shelf', 'field', 'leaves', 'stands']) name: ?widget.start[name],
  };

  void _narrow(String name, String? value) =>
      setState(() => value == null || value.isEmpty ? _by.remove(name) : _by[name] = value);

  List<Json> get _all => rowsOf(widget.answer['skills']);

  /// What everything that is chosen leaves, but for [without].
  List<Json> _among({String? without}) {
    String? by(String name) => name == without ? null : _by[name];

    return [
      for (final one in _all)
        if ((by('shelf') == null || one['shelf'] == by('shelf')) &&
            (by('field') == null || listOf(one['departments']).contains(by('field'))) &&
            (by('leaves') == null || one['effect'] == by('leaves')) &&
            standsAmong(one, by('stands')) &&
            saysAll(by('q'), [one['name'], one['name_ar'], one['purpose'], one['purpose_ar']]))
          one,
    ];
  }

  /// One choice of the line over the rows: what it is called, and what can be chosen with how many each leaves.
  Widget _pick(
    Strings strings,
    String name,
    String called,
    String every,
    List<(String, String)> choices,
    bool Function(Json one, String value) fits,
  ) {
    final chosen = choices.where((one) => one.$1 == _by[name]).firstOrNull;
    final among = _among(without: name);

    return ScopePick(
      label: called,
      value: chosen?.$2 ?? called,
      onClear: chosen == null ? null : () => _narrow(name, null),
      onTap: () => openSheet<void>(
        context,
        title: called,
        builder: (sheet) => Choices<String>(
          choices: [
            ('', '$every (${among.length})', null),
            for (final (value, words) in choices)
              (value, '$words (${among.where((one) => fits(one, value)).length})', null),
          ],
          chosen: chosen?.$1 ?? '',
          onChoose: (value) {
            Navigator.of(sheet).pop();
            _narrow(name, value);
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => skillSay(strings, key);
    final all = _all;
    if (all.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Blank(title: word('list.none')),
      );
    }
    final found = _among();
    final most = _mostOf(all);
    final waiting = [
      for (final one in all)
        if (const {'waiting', 'failed'}.contains(standingOf(one))) one,
    ];
    final toReview = waiting.isEmpty ? null : widget.to('/workforce/skills/review');
    final inWay = [
      for (final one in all)
        if (_isInWay(one)) one,
    ];
    final shelves = {
      ...skillShelves,
      for (final one in all) '${one['shelf']}',
    }.where((shelf) => found.any((one) => one['shelf'] == shelf)).toList();
    Widget lead(Cuts? grip) => _Shelves(
      all,
      grip: grip,
      chosen: _by['shelf'],
      onChoose: (shelf) => _narrow('shelf', shelf == _by['shelf'] ? null : shelf),
    );

    return Sides([
      if (toReview != null)
        LedPair(
          above: lead,
          below: (grip) => _ToRead(waiting, grip: grip, open: toReview),
        )
      else if (inWay.isNotEmpty)
        LedPair(
          above: lead,
          below: (grip) => _InWay(inWay, grip: grip, open: _open),
        )
      else
        lead(null),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            RegisterLine(
              shown: found.length,
              total: found.length,
              counts: found.isEmpty ? null : strings.plural('list.count', found.length),
              picks: [
                FindPick(
                  term: _by['q'] ?? '',
                  says: word('filters.q'),
                  onFind: (words) => _narrow('q', words),
                ),
                _pick(strings, 'stands', word('stands.label'), word('stands.all'), [
                  for (final key in skillStands.keys) (key, word('stands.$key')),
                ], standsAmong),
                if (_by['shelf'] case final shelf?)
                  ScopePick(
                    label: word('filters.shelf'),
                    value: _nameOf(strings, shelf),
                    onClear: () => _narrow('shelf', null),
                    onTap: () => _narrow('shelf', null),
                  ),
                _pick(strings, 'field', word('filters.field'), word('filters.any.field'), [
                  for (final one in rowsOf(widget.answer['departments']))
                    ('${one['key']}', ownWords(strings, one) ?? ''),
                ], (one, value) => listOf(one['departments']).contains(value)),
                _pick(strings, 'leaves', word('terms.leaves'), word('filters.any.leaves'), [
                  for (final one in skillEffects) (one, word('leaves.$one')),
                ], (one, value) => one['effect'] == value),
              ],
            ),
            if (found.isEmpty)
              Blank(title: word('list.noneFits'), sign: Signs.search)
            else ...[
              Padding(
                padding: const EdgeInsets.fromLTRB(6, 0, 6, Space.three),
                child: Quiet(strings('workforce.phone.skills.usual')),
              ),
              for (final (at, shelf) in shelves.indexed)
                Padding(
                  padding: EdgeInsets.only(top: at == 0 ? 0 : Space.two),
                  child: PanelOfFew(
                    key: ValueKey(shelf),
                    title: _nameOf(strings, shelf),
                    // A shelf that is read alone is read whole.
                    few: shelves.length == 1 ? found.length : 4,
                    rows: [
                      for (final one in _ordered(found, shelf)) _row(context, strings, one, most),
                    ],
                  ),
                ),
            ],
          ],
        ),
      ),
    ]);
  }

  /// What is in the way of one first, then the ones most of the office have.
  static List<Json> _ordered(List<Json> found, String shelf) {
    final here = [
      for (final one in found)
        if (one['shelf'] == shelf) one,
    ];
    int before(Json one, Json other) {
      if (_isInWay(one) != _isInWay(other)) return _isInWay(one) ? -1 : 1;
      final held = _heldBy(other).compareTo(_heldBy(one));

      return held != 0 ? held : here.indexOf(one).compareTo(here.indexOf(other));
    }

    return [...here]..sort(before);
  }

  VoidCallback? _open(Json one) =>
      widget.to('/workforce/skills/${one['key']}?office=${widget.office}');

  Widget _row(BuildContext context, Strings strings, Json one, int most) {
    final held = _heldBy(one);
    final unusual = unusualOf(strings, one);
    final isReady = !_isInWay(one);

    return EntryRow(
      // The same book as on its shelf over the list.
      lead: InHue(
        (hues) => hues.sky,
        child: SizedBox(width: 18, child: BookShelf([_bookOf(one, most)], high: 40, most: 14)),
      ),
      name: ownWords(strings, one) ?? '',
      about: ownWords(strings, one, 'purpose'),
      figure: held == 0
          ? null
          : Text(
              strings.plural('workforce.skills.list.holders', held),
              style: EntryRow.figureStyle(context),
            ),
      beneath: isReady && unusual.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (!isReady) skillMark(strings, standingOf(one)),
                if (_missingOf(strings, one) case final missing?) Quiet(missing),
                if (unusual.isNotEmpty) Quiet(together(strings, unusual)),
              ],
            ),
      goesOn: true,
      onTap: _open(one),
    );
  }
}

/// What is missing for it, in one line, or null.
String? _missingOf(Strings strings, Json skill) {
  final all = [for (final what in rowsOf(skill['missing'])) ?saysOf(strings, what['said'])];

  return all.isEmpty ? null : all.join(strings.isArabic ? '، ' : ', ');
}

/// The whole library: how many of its skills can be used here, and each of them as a book on its shelf.
class _Shelves extends StatelessWidget {
  const _Shelves(this.all, {required this.chosen, required this.onChoose, this.grip});

  final List<Json> all;
  final String? chosen;
  final ValueChanged<String> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = _mostOf(all);
    final ready = all.where((one) => !_isInWay(one)).length;
    final shelves = {
      ...skillShelves,
      for (final one in all) '${one['shelf']}',
    }.where((shelf) => all.any((one) => one['shelf'] == shelf)).toList();

    return Tile(
      title: skillSay(strings, 'pages.skills'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.four,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('$ready', style: FigureSize.lead.style(context)),
                        Quiet(strings('workforce.phone.skills.readyOf', {'n': all.length})),
                      ],
                    ),
                  ),
                  Expanded(
                    child: _key(context, strings, [
                      if (all.any((one) => _heldBy(one) > 0)) (BookStands.held, 'taller'),
                      if (all.any((one) => _heldBy(one) == 0 && !_isInWay(one)))
                        (BookStands.free, 'free'),
                    ]),
                  ),
                ],
              ),
              LayoutBuilder(
                builder: (context, room) {
                  final beside = room.maxWidth > 560 ? 3 : 2;
                  final wide = (room.maxWidth - Space.three * (beside - 1)) / beside;

                  return Wrap(
                    spacing: Space.three,
                    runSpacing: Space.one,
                    children: [
                      for (final shelf in shelves)
                        SizedBox(width: wide, child: _shelf(context, strings, shelf, most)),
                    ],
                  );
                },
              ),
              InFoot(
                grip,
                child: _key(context, strings, [
                  if (ready < all.length) (BookStands.inWay, 'inWay'),
                ]),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _shelf(BuildContext context, Strings strings, String shelf, int most) {
    final skills = _LibraryState._ordered(all, shelf);
    final isChosen = shelf == chosen;

    return Semantics(
      button: true,
      selected: isChosen,
      child: InkWell(
        onTap: () {
          Feel.choose();
          onChoose(shelf);
        },
        borderRadius: BorderRadius.circular(Corner.small),
        child: Ink(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(Corner.small),
            color: isChosen ? context.shades.text.withValues(alpha: 0.18) : null,
          ),
          padding: const EdgeInsets.symmetric(vertical: Space.two, horizontal: Space.one),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              BookShelf([for (final one in skills) _bookOf(one, most)], high: 46),
              // Large letters put the count under the name, before a word of it is broken.
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                spacing: Space.two,
                children: [
                  Text(_nameOf(strings, shelf), style: context.type.titleSmall),
                  Text('${skills.length}', style: context.type.titleSmall),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// What the books say, for those there are.
  Widget _key(BuildContext context, Strings strings, List<(BookStands, String)> kinds) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.one,
    children: [
      for (final (stands, key) in kinds)
        Row(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.two,
          children: [
            SizedBox(width: 9, child: BookShelf([(stands: stands, tall: 1)], high: 16, most: 7)),
            Flexible(child: Quiet(strings('workforce.phone.skills.$key'))),
          ],
        ),
    ],
  );
}

/// The skills that wait for this reader to read them, by their names, and the way to them.
class _ToRead extends StatelessWidget {
  const _ToRead(this.skills, {required this.open, this.grip});

  final List<Json> skills;
  final VoidCallback open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(skillSay(strings, 'list.review'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              Text(
                together(strings, [for (final one in skills.take(4)) ownWords(strings, one)]),
                style: context.type.titleLarge,
              ),
              ActBar(
                first: PageAct.taking(
                  strings.plural('workforce.skills.list.toReview', skills.length),
                  (_) async => open(),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// The skills that cannot be used here, each with what is missing.
class _InWay extends StatelessWidget {
  const _InWay(this.skills, {required this.open, this.grip});

  final List<Json> skills;
  final VoidCallback? Function(Json one) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(skillSay(strings, 'list.inWay'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              for (final one in skills.take(3))
                EntryRow(
                  name: ownWords(strings, one) ?? '',
                  about: _missingOf(strings, one) ?? saysOf(strings, one['said']),
                  state: skillMark(strings, standingOf(one)),
                  goesOn: true,
                  onTap: open(one),
                ),
            ],
          );
        },
      ),
    );
  }
}
