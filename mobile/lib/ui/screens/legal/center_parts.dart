/// Which parts of the center are on: for everybody, for a place, or for one company; and what all of
/// them need from outside.
///
/// The nearest decision holds. Turning a part off hides its page and stops what it does by itself,
/// and what was recorded in it is kept, so turning it on again brings everything back. A tax register
/// that is off is read as before, and turning one off takes a reason and shows first what stays owed.
/// It is turned off or on once somebody else who may approve tax settings agrees, and waits here
/// until then. The rules are the web's (`PartsOfTheCenter.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/legal_choices.dart';
import '../../../data/repositories.dart' show LegalRepository;
import '../../../data/settings_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/center_settings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice, Figure;
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords;
import 'choosing.dart';
import 'compliance_pieces.dart' show Folded;
import 'form_asks.dart' show byNumber, placeChoices;
import 'market_pieces.dart' show inTurn;
import 'paper_pieces.dart';
import 'searched_list.dart' show bothOf;
import 'tax_pieces.dart' show AmountLine;
import 'waiting_changes.dart';
import 'what_it_needs.dart' show NeedStanding, needSentences;

class CenterParts extends StatelessWidget {
  const CenterParts({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  Future<void> _change(BuildContext context, Json part) async {
    final answer = await showSheet<Object>(context, _ChangePart(part, auth: auth));
    if (answer == null || !context.mounted) return;

    final strings = Strings.of(context);
    final waits = waitingFor(strings, answer);
    sayDone(context, waits ?? strings('app.saved'));
    await _readAgain(context, turned: waits == null);
  }

  /// The menu and the entities say which parts are on, so they are read again once one was [turned].
  Future<void> _readAgain(BuildContext context, {bool turned = true}) async {
    filters.legal.parts = null;

    if (turned) {
      filters.legal.forgetDirectory();
      try {
        await auth.renewParts();
      } catch (_) {
        // It was turned. The menu says so the next time it is read.
      }
    }

    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    // Asked for on every visit, because this is where they are decided. The other pages keep it.
    load: () async => filters.legal.parts = await LegalRepository(auth.api).parts(),
    called: Strings.of(context)('legal.switches.title'),
    rows: 8,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final parts = rowsOf(answer['data']);
      final waiting = [for (final part in parts) ...rowsOf(part['waiting'])];

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          // What waits for a second person comes before what stands.
          if (waiting.isNotEmpty)
            WaitingChanges(
              waiting,
              desk: Desk(auth: auth, filters: filters, entity: const {}),
              onDecided: () => _readAgain(context),
            ),
          _standing(context, strings, parts),
          _onAndOff(context, strings, parts),
          _needed(context, strings, parts),
        ],
      );
    },
  );

  /// How many of those that can be turned off are on: a dot for each.
  Widget _standing(BuildContext context, Strings strings, List<Json> parts) {
    final turned = parts.where((part) => part['may_be_turned_off'] == true);
    final on = turned.where((part) => part['on'] == true).length;
    if (turned.isEmpty) return const SizedBox.shrink();

    return Tile(
      title: strings('legal.switches.title'),
      block: (hues) => hues.teal,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(
              '${strings('legal.switches.on')} '
              '${strings('kit.step', {'at': on, 'all': turned.length})}',
              style: FigureSize.high.words(context),
            ),
            CountDots(
              [
                (strings('legal.switches.on'), on, (hues) => hues.mute),
                (strings('legal.switches.off'), turned.length - on, (hues) => hues.mute),
              ],
              // A ring for one that is off.
              unsure: const {1},
              says: strings('legal.switches.title'),
            ),
          ],
        ),
      ),
    );
  }

  /// Those that are off or about which somebody decided something, then all the others behind one line.
  Widget _onAndOff(BuildContext context, Strings strings, List<Json> parts) {
    String? because(Object? decision) => switch (mapOf(decision)['reason']) {
      null || '' => null,
      final reason => strings('legal.switches.whyRecorded', {'reason': named(reason)}),
    };
    List<String> decidedOf(Json part) {
      final decided = mapOf(part['decided']);

      return [
        ?because(decided['everywhere_because']),
        for (final one in [...rowsOf(decided['places']), ...rowsOf(decided['entities'])])
          inTurn([
            strings(one['on'] == true ? 'legal.switches.onFor' : 'legal.switches.offFor', {
              'name': named(nameOf(strings, one)),
            }),
            because(one),
          ]),
      ];
    }

    final rows = [
      for (final part in parts)
        if (part['may_be_turned_off'] == true) (part, decidedOf(part)),
    ];
    bool isNews((Json, List<String>) one) => one.$1['on'] != true || one.$2.isNotEmpty;
    Widget row((Json, List<String>) one) => EntryRow(
      name: nameOf(strings, one.$1) ?? '${one.$1['key']}',
      about: one.$2.isEmpty ? null : one.$2.join('\n'),
      // One that is on for everybody is as usual: the piece over them says how many are.
      figureText: isNews(one)
          ? strings(one.$1['on'] == true ? 'legal.switches.on' : 'legal.switches.off')
          : null,
      goesOn: true,
      onTap: () => _change(context, one.$1),
    );
    final usual = rows.where((one) => !isNews(one)).toList();

    return RowPanel(
      children: [
        for (final one in rows)
          if (isNews(one)) row(one),
        if (usual.isNotEmpty)
          FoldRow(
            name: strings('legal.switches.turn'),
            figureText: formatsOf(context).count(usual.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SmallWords([strings('legal.switches.intro')]),
                for (final one in usual) row(one),
              ],
            ),
          ),
        FoldRow(
          name: strings('legal.switches.always'),
          figureText: formatsOf(context).count(parts.length - rows.length),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.only(bottom: Space.three),
                child: ProseText(
                  together(strings, [
                    for (final part in parts)
                      if (part['may_be_turned_off'] != true) nameOf(strings, part),
                  ]),
                  style: context.type.bodyMedium,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  /// What no software supplies: an approved rule, a paid service, an authority's connection, a
  /// qualified person. What is missing comes first, with the parts that wait for it.
  Widget _needed(BuildContext context, Strings strings, List<Json> parts) {
    final needs = needsOfAll(parts).toList();
    if (needs.isEmpty) return const SizedBox.shrink();

    return RowPanel(
      children: [
        FoldRow(
          name: strings('legal.needs.all'),
          about: strings('legal.needs.intro'),
          figureText: formatsOf(context).count(needs.length),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (:need, :waiting, :better) in needs)
                EntryRow(
                  name: saidOf(strings, need['name']) ?? '',
                  about: [
                    ...needSentences(strings, need),
                    strings(waiting.isEmpty ? 'legal.needs.better' : 'legal.needs.waiting', {
                      'parts': together(strings, [
                        for (final part in waiting.isEmpty ? better : waiting)
                          nameOf(strings, part),
                      ]),
                    }),
                  ].nonNulls.join('\n'),
                  beneath: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: NeedStanding(need),
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// One part, turned on or off for whomever is named, or what was decided about it taken back.
class _ChangePart extends StatelessWidget {
  const _ChangePart(this.part, {required this.auth});

  final Json part;
  final AuthController auth;

  String get _key => '${part['key']}';

  /// A tax register: what is on it is still read once it is off, so whoever reads it is told why.
  bool get _keeps => part['keeps_its_records'] == true;

  @override
  Widget build(BuildContext context) => ReadySheet(
    load: () => bothOf(LegalRepository(auth.api).entities(), LegalChoices(auth.api).view()),
    builder: (context, known) =>
        _form(Strings.of(context), entities: rowsOf(known.$1['data']), places: known.$2.places),
  );

  Widget _form(Strings strings, {required List<Json> entities, required List<Json> places}) {
    String said(String key) => strings('legal.switches.$key');
    final settings = CenterSettingsRepository(auth.api);

    return AskSheet(
      title: strings('legal.switches.changeOf', {'part': nameOf(strings, part) ?? _key}),
      body: [said('changeBody'), if (_keeps) said('waitsFor')].join(' '),
      action: strings('app.save'),
      held: const {'where': 'everywhere', 'estimates': 'keep'},
      asks: (answers) {
        final off = answers['on'] == 'off';
        final whom = decidedFor(answers);
        final known = answers['stays'] as _Known?;

        return [
          FormAsk.choice('on', said('whether'), [
            for (final one in const ['on', 'off', 'left']) (one, said('choose.$one'), null),
          ], required: true),
          FormAsk.choice('where', said('where'), [
            for (final one in const ['everywhere', 'place', 'company'])
              (one, said('for.$one'), null),
          ], required: true),
          if (answers['where'] == 'place')
            pickAsk(
              'jurisdiction_id',
              said('place'),
              choices: placeChoices(strings, places),
              required: true,
            ),
          if (answers['where'] == 'company')
            pickAsk(
              'legal_entity_id',
              said('company'),
              choices: byNumber(strings, entities),
              required: true,
            ),
          if (off)
            FormAsk.words(
              'reason',
              said('why'),
              hint: _keeps ? said('whyHint') : null,
              required: _keeps,
              lines: 3,
            ),
          if (off && _keeps && whom != null)
            FormAsk.own(
              'stays',
              said('stays.title'),
              (_, onKnown, _) => _StaysOwed(
                key: ValueKey('$whom'),
                ask: () => settings.staysOwed(_key, whom),
                onKnown: (answer) => onKnown((whom: '$whom', answer: answer)),
              ),
            ),
          if (off && known?.whom == '$whom' && mayStopEstimates(known?.answer))
            FormAsk.choice('estimates', said('stopEstimates'), [
              for (final one in const ['keep', 'stop']) (one, said('estimates.$one'), null),
            ], required: true),
        ];
      },
      send: (body) => settings.decide(_key, {
        for (final name in const ['jurisdiction_id', 'legal_entity_id', 'reason'])
          name: ?body[name],
        // Null takes back what was decided for them.
        'on': switch (body['on']) {
          'on' => true,
          'off' => false,
          _ => null,
        },
        if (body['estimates'] == 'stop') 'stops_estimates': true,
      }),
    );
  }
}

/// What stays owed, with whom it was asked for: about anybody else it says nothing.
typedef _Known = ({String whom, Json answer});

/// What stays owed under a register, read on the form before it is turned off. The form is told what
/// came, because it asks one thing more where an estimate could stop.
class _StaysOwed extends StatefulWidget {
  const _StaysOwed({super.key, required this.ask, required this.onKnown});

  final Future<Json> Function() ask;
  final ValueChanged<Json> onKnown;

  @override
  State<_StaysOwed> createState() => _StaysOwedState();
}

class _StaysOwedState extends State<_StaysOwed> {
  Future<Json> _load() async {
    final answer = mapOf((await widget.ask())['data']);
    if (mounted) widget.onKnown(answer);

    return answer;
  }

  @override
  Widget build(BuildContext context) =>
      AsyncSection<Json>(load: _load, builder: (context, answer) => WhatStaysOwed(answer));
}

/// What is on record as owed under a tax register: tax by tax, in the books of each company, with what
/// goes on being estimated.
///
/// Turning it off takes none of this away and says nothing about the law, and the answer says both.
/// Each company owes in its own currency to its own authorities, so companies are never added up.
class WhatStaysOwed extends StatelessWidget {
  const WhatStaysOwed(this.answer, {super.key});

  /// The answer of `/legal/modules/{part}/stays`.
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final open = theme.textTheme.bodySmall?.copyWith(color: PremierColors.of(context).warning);
    final entities = rowsOf(answer['entities']);
    final more = (answer['not_listed'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        Text(strings('legal.switches.stays.title'), style: theme.textTheme.titleMedium),
        for (final note in rowsOf(answer['notes']))
          if (inLanguage(strings, note['text'], note['text_ar']) case final words?)
            ProseText(words, style: theme.textTheme.bodySmall),
        if (entities.isNotEmpty)
          Tile(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in entities)
                  _entity(context, strings, one, alone: entities.length == 1, open: open),
              ],
            ),
          ),
        if (more > 0)
          ProseText(strings.plural('legal.switches.stays.notListed', more), style: open),
      ],
    );
  }

  Widget _entity(
    BuildContext context,
    Strings strings,
    Json one, {
    required bool alone,
    required TextStyle? open,
  }) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('legal.switches.stays.$key', args);
    final books = rowsOf(one['books']);
    final registered = mapOf(one['registrations']);

    return Folded(
      title: said('listed', {'name': named(nameOf(strings, one['entity']))}),
      open: alone,
      children: [
        if (books.isEmpty) ProseText(said('noBooks'), style: theme.textTheme.bodyMedium),
        for (final book in books) ..._book(context, strings, book),
        const SizedBox(height: 8),
        ProseText(
          said('registrations', {
            'active': formats.count(registered['active'] as num?),
            'inactive': formats.count(registered['inactive'] as num?),
            'returns': formats.count(one['returns'] as num?),
          }),
          style: theme.textTheme.bodySmall,
        ),
        if (one['is_whole'] != true) ProseText(said('notWhole'), style: open),
      ],
    );
  }

  List<Widget> _book(BuildContext context, Strings strings, Json book) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('legal.switches.stays.$key', args);
    final company = {'company': named(nameOf(strings, book['company']))};
    final owed = rowsOf(book['owed']);
    final inAll = Metric.from(book['owed_in_all']);

    String taxOf(Json row) => together(strings, [
      inLanguage(strings, row['label'], row['label_ar']),
      nameOf(strings, row['place']),
    ]);

    return [
      if (owed.isEmpty)
        ProseText(said('nothingOwed', company), style: theme.textTheme.bodyMedium)
      else ...[
        AmountLine(said('owedInAll', company), inAll, strong: true),
        for (final note in figureNotes([
          (said('owedInAll', company), inAll),
          for (final row in owed) (taxOf(row), Metric.from(row['outstanding'])),
        ], strings))
          ProseText(note.named(strings), style: theme.textTheme.bodySmall),
        for (final row in owed) ...[
          const SizedBox(height: Space.three),
          AmountLine(
            said('line', {
              'tax': taxOf(row),
              'days': formats.range(
                '${mapOf(row['period'])['from']}',
                '${mapOf(row['period'])['to']}',
              ),
            }),
            Metric.from(row['outstanding']),
          ),
          ProseText(
            together(strings, [
              inLanguage(strings, mapOf(row['kind'])['label'], mapOf(row['kind'])['label_ar']),
              row['owed_on'] == null
                  ? said('noDay')
                  : said('until', {'on': isolated(formats.date('${row['owed_on']}'))}),
            ]),
            style: theme.textTheme.bodySmall,
          ),
        ],
      ],
      for (final row in rowsOf(book['estimates'])) ...[
        const SizedBox(height: Space.three),
        ProseText(taxOf(row), style: theme.textTheme.bodyMedium),
        ProseText(
          '${said(row['may_stop'] == true ? 'estimatesStop' : 'estimatesGoOn')}: '
          '${saidOf(strings, row['because']) ?? ''}',
          style: theme.textTheme.bodySmall,
        ),
      ],
    ];
  }
}
