/// Where each of several companies works and how it earns, as marks in one field; where they meet; and what is still
/// missing in the profile of each.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/law_pieces.dart' show IfAny;
import '../parts/charts.dart' show Bead, Beads;
import '../parts/said.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'portfolio_drawn.dart' show NamesOver;

/// A country, a kind of business or a way to earn, and how each company holds it.
class _Held {
  _Held(this.name);

  final String name;
  final Set<Object?> has = {};
  final Set<Object?> means = {};
}

/// The countries, the kinds of business and the ways to earn, each with a mark for every company: full where it is, a
/// ring where it means to go. Who wrote nothing down is named under it and never stands there as one that is nowhere.
class WhereEachWorks extends StatelessWidget {
  const WhereEachWorks(this.companies, {super.key, required this.called});

  final List<Json> companies;
  final Called called;

  Map<String, List<_Held>> _groups(BuildContext context) {
    final strings = Strings.of(context);
    final groups = <String, Map<String, _Held>>{'country': {}, 'activity': {}, 'model': {}};
    void hold(String by, String? name, Object? company, {bool isMeant = false}) {
      if (name == null || name.isEmpty) return;
      final held = groups[by]!.putIfAbsent(name, () => _Held(name));
      (isMeant ? held.means : held.has).add(company);
    }

    for (final one in companies) {
      final (places, id) = (mapOf(one['places']), one['id']);
      for (final code in listOf(places['countries'])) {
        hold('country', countryName(strings, code), id);
      }
      for (final code in listOf(places['planned_countries'])) {
        hold('country', countryName(strings, code), id, isMeant: true);
      }
      for (final row in rowsOf(places['activities'])) {
        hold('activity', nameOf(strings, row), id);
      }
      for (final row in rowsOf(places['models'])) {
        hold('model', nameOf(strings, row), id);
      }
    }

    return {
      for (final MapEntry(key: by, value: held) in groups.entries)
        if (held.isNotEmpty) by: [...held.values],
    };
  }

  /// Without a profile nobody can say that a company is nowhere, only that nothing is known of it.
  static bool _isWhole(Json one) {
    final places = mapOf(one['places']);

    return places['is_known'] == true && listOf(places['withheld']).isEmpty;
  }

  static bool _isKnown(Json one) => const [
    'countries',
    'planned_countries',
    'activities',
    'models',
  ].any((key) => listOf(mapOf(one['places'])[key]).isNotEmpty);

  List<Widget> _alone(BuildContext context, Json one, Map<String, List<_Held>> groups) {
    String? names(String by, [bool isMeant = false]) => formatsOf(context).list([
      for (final held in groups[by] ?? const <_Held>[])
        if ((isMeant ? held.means : held.has).isNotEmpty) held.name,
    ]).ifAny;

    return [
      const SizedBox(height: Space.one),
      NameText(called(one['id']), style: context.type.titleSmall),
      const SizedBox(height: Space.one),
      Pairs([
        for (final (key, words) in [
          ('countries', names('country')),
          ('planned', names('country', true)),
          ('activities', names('activity')),
          ('models', names('model')),
        ])
          (
            told(context, 'lines.$key'),
            words ?? told(context, _isWhole(one) ? 'lines.noneWritten' : 'lines.notKnown'),
          ),
      ]),
    ];
  }

  String? _books(BuildContext context, Json one) => switch (mapOrNull(one['books'])) {
    {'currency': final currency?} => isolated('$currency'),
    _ => null,
  };

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final known = [
        for (final one in companies)
          if (_isKnown(one)) one,
      ];
      final groups = _groups(context);
      final isBeside =
          known.length <= 3 &&
          (room.maxWidth - Tile.room.horizontal) / known.length >=
              104 * MediaQuery.textScalerOf(context).scale(1);
      final foot = _foot(context, known.length == 1 ? known.single : null);

      return RowPanel(
        title: told(context, 'lines.who'),
        foot: foot.isEmpty ? null : SaidLines(foot, isQuiet: true),
        children: [
          // One alone is read and not compared, and whoever is not known takes no column of its own.
          if (known.length == 1) ..._alone(context, known.single, groups),
          if (known.length > 1 && isBeside) NamesOver([for (final one in known) called(one['id'])]),
          if (known.length > 1)
            for (final MapEntry(key: by, value: held) in groups.entries) ...[
              if (by == 'country')
                _Key(hasMeant: held.any((one) => one.means.isNotEmpty))
              else
                _heading(context, by),
              for (final one in held) _row(context, by, one, known, isBeside),
            ],
          _heading(context, 'books'),
          if (isBeside && known.length > 1 && known.length == companies.length)
            Row(
              spacing: Space.four,
              children: [
                for (final one in companies)
                  Expanded(
                    child: Text(
                      _books(context, one) ?? told(context, 'lines.notKnown'),
                      style: context.type.titleSmall?.copyWith(
                        color: _books(context, one) == null ? context.shades.text3 : null,
                      ),
                    ),
                  ),
              ],
            )
          else
            for (final one in companies)
              EntryRow(
                name: called(one['id']),
                figure: Text(_books(context, one) ?? told(context, 'lines.notKnown')),
              ),
        ],
      );
    },
  );

  Widget _heading(BuildContext context, String by) => Padding(
    padding: const EdgeInsets.only(top: Space.two),
    child: Semantics(
      header: true,
      child: Text(
        told(context, by == 'books' ? 'lines.books' : 'ground.by.$by'),
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      ),
    ),
  );

  Widget _row(BuildContext context, String by, _Held one, List<Json> known, bool isBeside) {
    final strings = Strings.of(context);
    String said(Iterable<Object?> ids) => namesOf(context, ids, called);
    final words = by != 'country'
        ? said(one.has)
        : [
            if (one.has.isNotEmpty) '${told(context, 'stand.sells')}: ${said(one.has)}',
            if (one.means.isNotEmpty) '${told(context, 'stand.plans')}: ${said(one.means)}',
          ].join(strings.isArabic ? '، ' : ', ');
    if (!isBeside) return EntryRow(name: one.name, about: words);

    final hue = by == 'country' ? context.hues.sky : context.hues.violet;

    return Semantics(
      label: '${one.name}: $words',
      excludeSemantics: true,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            NameText(one.name, style: context.type.titleSmall),
            Row(
              spacing: Space.four,
              children: [
                for (final company in known)
                  Expanded(
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: one.has.contains(company['id'])
                          ? Beads([(hue, Bead.done)])
                          : one.means.contains(company['id'])
                          ? Beads([(hue, Bead.ahead)])
                          : const SizedBox(height: 20),
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  /// Who wrote nothing down, and why the books of one are not read or not added.
  List<String> _foot(BuildContext context, Json? alone) {
    final strings = Strings.of(context);

    return [
      for (final one in companies) ...[
        if (listOf(mapOf(one['places'])['countries']).isEmpty &&
            listOf(mapOf(one['places'])['planned_countries']).isEmpty)
          '${called(one['id'])}: ${told(context, _isWhole(one) ? 'stand.noPlaceWritten' : 'stand.noPlaceKnown')}',
        // An empty place in a column could be either: that nothing was written down, or that it is not known. Of one that
        // is read alone it stands in its own lines.
        if ([
              if (one != alone)
                for (final key in const ['activities', 'models'])
                  if (listOf(mapOf(one['places'])[key]).isEmpty) told(context, 'lines.$key'),
            ]
            case final names when names.isNotEmpty)
          '${called(one['id'])}${strings.isArabic ? '،' : ','} ${formatsOf(context).list(names)}: '
              '${amidLine(told(context, _isWhole(one) ? 'lines.noneWritten' : 'lines.notKnown'))}',
        if (sentenceOf(strings, mapOf(one['books'])['why_not_read']) ??
                sentenceOf(strings, mapOf(one['books'])['why_not_added'])
            case final why?)
          '${called(one['id'])}: $why',
      ],
    ];
  }
}

/// What a full mark and a ring say, over the first rows that have them.
class _Key extends StatelessWidget {
  const _Key({required this.hasMeant});

  final bool hasMeant;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.four,
    runSpacing: Space.one,
    children: [
      for (final (mark, word) in [
        (Bead.done, told(context, 'stand.sells')),
        if (hasMeant) (Bead.ahead, told(context, 'stand.plans')),
      ])
        Row(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.one,
          children: [
            Beads([(context.hues.sky, mark)], size: 12),
            Text(word, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          ],
        ),
    ],
  );
}

/// What is still missing before anybody can plan with one: open for a company that is only planned, folded for the
/// others.
class MissingInEach extends StatelessWidget {
  const MissingInEach(this.desk, this.companies, {super.key, required this.called});

  final GroupDesk desk;
  final List<Json> companies;
  final Called called;

  static List<Object?> _gaps(Json one) => listOf(mapOf(one['planning'])['gaps']);
  static bool _isShown(Json one) =>
      one['is_planned'] == true ||
      mapOf(one['planning'])['state'] != 'ready' && _gaps(one).isNotEmpty;

  static bool isFor(List<Json> companies) => companies.any(_isShown);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: told(context, 'planning.title'),
      about: told(context, 'planning.note'),
      children: [
        for (final one in [
          ...companies.where((one) => one['is_planned'] == true),
          ...companies.where((one) => one['is_planned'] != true && _isShown(one)),
        ])
          FoldRow(
            name: called(one['id']),
            about: [
              if (one['is_planned'] == true) told(context, 'lines.isPlanned'),
              if (_sections(strings, one) case final names when names.isNotEmpty)
                told(context, 'stand.lacks', {'what': formatsOf(context).list(names)}),
            ].join('\n').ifAny,
            isAboutKept: one['is_planned'] == true,
            isOpen: one['is_planned'] == true,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (_gaps(one).isNotEmpty)
                  SaidLines(_gaps(one))
                else
                  ProseText(
                    // One whose profile could not be read is not one that has all it needs.
                    told(
                      context,
                      mapOf(one['planning'])['state'] == 'ready'
                          ? 'planning.ready'
                          : 'lines.notKnown',
                    ),
                  ),
                if (desk.into(context, '/strategy/onboarding', one['id']) case final open?)
                  WordLink.on(told(context, 'planning.fill'), onPressed: open),
              ],
            ),
          ),
      ],
    );
  }

  /// What is missing by the names of the parts of a profile; a part this app has no word for says itself when opened.
  List<String> _sections(Strings strings, Json one) => [
    for (final gap in _gaps(one).whereType<Map<Object?, Object?>>())
      ?strings.or('strategy.look.sections.${gap['section']}', '').ifAny,
  ];
}

/// Where they meet. Each is a question somebody has to answer and no result. Whose profile says nothing is always
/// named, because an empty list would read as if they had nothing in common.
class WhereTheyMeet extends StatelessWidget {
  const WhereTheyMeet(this.desk, this.answer, {super.key});

  final GroupDesk desk;
  final Json answer;

  static const _news = {
    'chance': News.good,
    'double': News.watch,
    'dependency': News.watch,
    'conflict': News.critical,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final called = calledIn(context, answer.scope['companies']);
    final findings = rowsOf(data['findings']);
    final notKnown = [
      for (final one in rowsOf(data['not_known']))
        '${called(one['company_id'])}: ${sentenceOf(strings, one['said']) ?? ''}',
    ];
    final capital = desk.tap(context, '/strategy/portfolio/capital');

    return RowPanel(
      title: told(context, 'portfolio.ground'),
      about: findings.isEmpty ? null : told(context, 'portfolio.groundNote'),
      foot: notKnown.isEmpty && !(desk.writesFigures && findings.isNotEmpty)
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (notKnown.isNotEmpty)
                  SaidLines(notKnown, title: told(context, 'ground.notKnown')),
                if (desk.writesFigures && findings.isNotEmpty)
                  ProseText(told(context, 'phone.together'), style: context.type.bodySmall),
              ],
            ),
      children: [
        if (findings.isEmpty)
          Blank(
            title: told(context, notKnown.isEmpty ? 'ground.none' : 'ground.noneAmongKnown'),
            room: Room.row,
          ),
        for (final one in findings)
          EntryRow(
            name: one['country'] != null
                ? countryName(strings, one['country'])!
                : nameOf(strings, one) == null
                ? told(context, 'ground.reads.${one['reads_as']}')
                : isolated(nameOf(strings, one)!),
            about: [
              ?sentenceOf(strings, one['said']),
              namesOf(context, listOf(one['company_ids']), called),
            ].join('\n'),
            state: NewsMark(
              told(context, 'ground.reads.${one['reads_as']}'),
              news: _news[one['reads_as']] ?? News.calm,
            ),
            beneath: const {'double', 'conflict'}.contains(one['reads_as']) && capital != null
                ? WordLink.on(told(context, 'ground.toCapital'), onPressed: capital)
                : null,
          ),
      ],
    );
  }
}
