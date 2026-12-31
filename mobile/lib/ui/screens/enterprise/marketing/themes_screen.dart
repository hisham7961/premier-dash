/// What the creatives are about, in a word of the company; no platform tells it or sees it. What do our ads talk about, and
/// which has nobody said anything of? The words lead as dots, then the text most creatives without a word share, for one
/// answer to say the most.
///
/// A platform counts each picture and each film of a text as a creative of its own: here a text is one row with its forms
/// under its name, and the word is given to all of them on one sheet, where any of them can be left out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_page.dart';
import 'creatives.dart';

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.marketing.themes.$key', args);

/// The hues of an order: a word keeps its own as long as the words of the company stand as they do.
final _order = <HueStep Function(Spectrum hues)>[
  (hues) => hues.violet,
  (hues) => hues.teal,
  (hues) => hues.azure,
  (hues) => hues.coral,
  (hues) => hues.orchid,
  (hues) => hues.amber,
  (hues) => hues.sky,
];

HueStep Function(Spectrum hues) _hueOf(String word, List<String> known) =>
    switch (known.indexOf(word)) {
      final at when at >= 0 && at < _order.length => _order[at],
      _ => (hues) => hues.mute,
    };

class ThemesScreen extends StatelessWidget {
  const ThemesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.creative_themes',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final desk = AdvertisingRepository(subject.desk);
      final mayWrite = auth.user?.can('enterprise.improve') ?? false;

      return [
        Sides.led([
          AsyncSection<(Json, Json)>(
            key: ValueKey('leads${subject.desk}'),
            rows: 4,
            panel: true,
            called: _say(strings, 'about'),
            load: () => (desk.themes(const {}, 1), desk.themes(const {'without': '1'}, 1)).wait,
            builder: (context, told) => _About(told.$1, told.$2, desk: mayWrite ? desk : null),
          ),
          CenterList(
            key: ValueKey('all${subject.desk}'),
            title: strings('enterprise.marketing.pages.themes'),
            search: _say(strings, 'search'),
            filters: [
              FormAsk.choice('without', _say(strings, 'theme'), [
                ('1', _say(strings, 'without'), null),
              ]),
            ],
            // The words of the company come beside the rows, and give each of them its hue.
            ask: (narrowed, page) async {
              final answer = await desk.themes({
                for (final MapEntry(:key, :value) in narrowed.entries)
                  key == 'q' ? 'search' : key: value,
              }, page);

              return {
                ...answer,
                'meta': {...mapOf(answer['meta']), 'themes': answer['themes']},
              };
            },
            counted: (_, total) => '${_say(strings, 'noun')}: $total',
            none: (_, {required isNarrowed}) => _say(strings, isNarrowed ? 'noneFits' : 'nothing'),
            firstStep: (_) => ProseText(_say(strings, 'subtitle')),
            leads: (context, rows, about) {
              final known = _known(about.meta);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  about.line(above: 0),
                  if (rows.isNotEmpty)
                    RowPanel(
                      children: [
                        for (final text in textsOf(rows))
                          _TextRow(
                            text,
                            known: known,
                            isOnlyBare: about.filters['without'] == '1',
                            give: mayWrite ? _give(strings, desk, text, known) : null,
                          ),
                      ],
                    ),
                ],
              );
            },
            row: (_) => const SizedBox.shrink(),
          ),
        ]),
      ];
    },
  );
}

/// The words of the company, in the order the server names them.
List<String> _known(Json told) => [for (final one in told['themes'] as List? ?? const []) '$one'];

/// Gives the word to all of a text, or to those that are left ticked. The server is told account by account.
PageAct _give(Strings strings, AdvertisingRepository desk, CreativeText text, List<String> known) {
  final first = text.toBeSaid;
  final words = {for (final one in first) one['theme']};

  return askAct(
    _say(strings, text.without > 0 ? 'say' : 'changeIt'),
    title: _say(strings, 'say'),
    record: isolated(text.name),
    body: _say(strings, 'means'),
    action: strings('app.save'),
    about: text.key,
    held: {
      'theme': words.length == 1 ? words.single : null,
      'creatives': [for (final one in first) idOfCreative(one)],
    },
    asks: () async =>
        (_) => [
          FormAsk.words(
            'theme',
            _say(strings, 'theme'),
            hint: _say(strings, 'hint'),
            offers: [for (final one in known) (one, one)],
          ),
          if (text.creatives.length > 1)
            FormAsk.own(
              'creatives',
              _say(strings, 'forWhich'),
              (value, onChanged, error) => _Which(
                text.creatives,
                chosen: _ticked(value),
                onChanged: onChanged,
                error: error,
              ),
              required: true,
              isBlank: (value) => _ticked(value).isEmpty,
            ),
        ],
    send: (answers) async {
      final ticked = _ticked(answers['creatives']);
      final those = [
        for (final one in text.creatives)
          if (text.creatives.length == 1 || ticked.contains(idOfCreative(one))) one,
      ];
      for (final its in byAccount(those)) {
        await desk.say(its, '${answers['theme'] ?? ''}'.trim());
      }
    },
    done: _say(strings, 'kept'),
  );
}

List<String> _ticked(Object? value) => [for (final one in value as List? ?? const []) '$one'];

/// Which creatives of a text the word is for, each by its form and its account.
class _Which extends StatelessWidget {
  const _Which(this.all, {required this.chosen, required this.onChanged, this.error});

  final List<Json> all;
  final List<String> chosen;
  final ValueChanged<Object?> onChanged;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final those = [
      for (final one in all)
        if (chosen.contains(idOfCreative(one))) one,
    ];
    String form(Json one) => _say(strings, 'formats.${one['format'] ?? 'unknown'}');
    bool isAlone(Json one) =>
        all.where((its) => form(its) == form(one) && its['source'] == one['source']).length == 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Folded it says which they are; whoever wants fewer opens it.
        FoldRow(
          name: _say(strings, 'forWhich'),
          about: those.isEmpty ? null : formsOf(strings, those).join('\n'),
          isOpen: error != null,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              for (final one in all)
                ChoiceRow(
                  form(one),
                  about: [
                    isolated('${one['account']}'),
                    if (!isAlone(one)) isolated('${one['key']}'),
                  ].join(strings.isArabic ? '، ' : ', '),
                  isOfSeveral: true,
                  isChosen: chosen.contains(idOfCreative(one)),
                  onTap: () => onChanged([
                    for (final other in all)
                      if ((idOfCreative(other) == idOfCreative(one)) !=
                          chosen.contains(idOfCreative(other)))
                        idOfCreative(other),
                  ]),
                ),
            ],
          ),
        ),
        if (error case final said?)
          Text(
            said,
            style: context.type.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error),
          ),
      ],
    );
  }
}

/// How many have a word and which, over the text that wants one first. Where no creative is told, the list says so.
class _About extends StatelessWidget {
  const _About(this.whole, this.bare, {required this.desk});

  final Json whole;
  final Json bare;

  /// Null for who may only read.
  final AdvertisingRepository? desk;

  static int _total(Json told) =>
      int.tryParse('${mapOf(told['meta'])['total']}') ?? rowsOf(told['data']).length;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (rows, total) = (rowsOf(whole['data']), _total(whole));
    final known = _known(whole);
    final next = nextOf(textsOf(rowsOf(bare['data'])));
    if (rows.isEmpty || total == 0) return const SizedBox.shrink();

    Widget lead(Cuts? grip) => _lead(context, rows, total, known, grip);
    Widget waiting(Cuts? grip) => Tile(
      rank: desk == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_say(strings, 'withoutOne'))),
            ProseText(isolated(next!.name), style: FigureSize.head.words(context)),
            Text(formsOf(strings, next.creatives).join('\n')),
            if (desk case final desk?) ActBar(first: _give(strings, desk, next, known)),
          ],
        ),
      ),
    );

    if (next == null) return lead(null);

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: waiting)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), waiting(null)],
          );
  }

  Widget _lead(BuildContext context, List<Json> rows, int total, List<String> known, Cuts? grip) {
    final strings = Strings.of(context);
    final words = wordsOf(rows);
    final left = rows.where((one) => one['theme'] == null).length;

    return Tile(
      title: _say(strings, 'about'),
      about: total > rows.length ? _say(strings, 'newest', {'n': rows.length}) : null,
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: Space.two,
              children: [
                Text('${total - _total(bare)}', style: FigureSize.lead.style(context)),
                Text(_say(strings, 'ofAll', {'n': total})),
              ],
            ),
            CountDots(
              [
                for (final one in words) (one.name, one.count, _hueOf(one.name, known)),
                if (left > 0) (_say(strings, 'withoutOne'), left, (hues) => hues.mute),
              ],
              unsure: {if (left > 0) words.length},
              says: [
                for (final one in words) '${one.name} ${one.count}',
                if (left > 0) '${_say(strings, 'withoutOne')} $left',
              ].join(strings.isArabic ? '، ' : ', '),
            ),
            AboveGrip(
              grip,
              child: Wrap(
                spacing: Space.four,
                runSpacing: Space.two,
                children: [
                  for (final one in words) _WordOf(one.name, known: known, count: one.count),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A word in its hue, with how many carry it.
class _WordOf extends StatelessWidget {
  const _WordOf(this.word, {required this.known, this.count});

  final String word;
  final List<String> known;
  final int? count;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      HueMark(_hueOf(word, known)),
      Flexible(child: Text(isolated(word))),
      if (count != null) Text('$count', style: FigureSize.small.style(context)),
    ],
  );
}

/// A text with where it ran and in which forms, and what it is about. Pressed, it asks for the word.
class _TextRow extends StatelessWidget {
  const _TextRow(this.text, {required this.known, required this.isOnlyBare, required this.give});

  final CreativeText text;
  final List<String> known;
  final bool isOnlyBare;
  final PageAct? give;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final words = wordsOf(text.creatives);

    return EntryRow(
      name: isolated(text.name),
      about: [
        ...formsOf(strings, text.creatives),
        if (text.without > 0 && !isOnlyBare)
          '${_say(strings, 'notSaid')}${words.isEmpty ? '' : ' ${text.without}'}',
      ].join('\n'),
      beneath: words.isEmpty
          ? null
          : Wrap(
              spacing: Space.four,
              children: [
                for (final one in words)
                  _WordOf(one.name, known: known, count: words.length > 1 ? one.count : null),
              ],
            ),
      goesOn: give != null,
      onTap: give == null ? null : () => give!.form!(context),
    );
  }
}
