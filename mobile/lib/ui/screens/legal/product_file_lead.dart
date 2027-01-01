/// The answer of a market file and what stands behind it: whether it supports selling the product there, what the market
/// asks, and what is missing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show CalmLine, SmallWords;
import 'law_pieces.dart' show IfAny;

import 'paper_pieces.dart';
import 'product_file_acts.dart';
import 'product_pieces.dart';
import 'product_trade.dart';

/// Something a market asks that nobody has to decide: it is not there, or it ran out.
bool isMissing(Json ask) => isOpen(ask) && ask['state'] != 'for_a_person';

/// What a person has to decide about it.
bool isForAPerson(Json ask) => ask['state'] == 'for_a_person';

String _title(Strings strings, Json ask) =>
    inLanguage(strings, ask['title'], ask['title_ar']) ?? '';

String _state(Strings strings, Object? code) => strings('legal.products.file.states.$code');

/// What was found, and why it is still open.
String _found(Strings strings, Json ask) => [
  ?inLanguage(strings, ask['finding_text'], ask['finding_text_ar']),
  ...whyOpen(strings, ask),
].join(' ');

/// Somebody is asked to see to it. What it is and what was found are proposed.
RecordAct _assign(Strings strings, ProductFileActs acts, Json ask, {bool quiet = true}) =>
    RecordAct.asking(
      strings('legal.products.file.assign'),
      () => acts.assign({
        'title': asTyped([_title(strings, ask), ?asksAbout(strings, ask)].join(': ')),
        'detail': asTyped(_found(strings, ask)),
      }),
      quiet: quiet,
      primary: !quiet,
    );

/// Whether the file supports selling it here, what stands against that, and what the market asks as one mark a thing.
class FileAnswer extends StatelessWidget {
  const FileAnswer(this.file, {super.key, this.grip});

  final Json file;
  final Cuts? grip;

  static Asked _asked(Json ask) => switch (ask['state']) {
    'met' || 'does_not_apply' => Asked.held,
    'for_a_person' => Asked.unchecked,
    'not_met' || 'lapsed' => Asked.short,
    _ => Asked.missing,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final status = mapOf(file['status']);
    final asks = mapOf(file['requirements']);
    final rows = asksInOrder(asks['rows']);
    final open = (asks['outstanding'] as num?)?.toInt() ?? 0;
    final selling = file['supports_selling'];
    final sold = soldHere(strings, file);
    String said(String key) => strings('legal.products.file.$key');
    // The answer over the marks has counted them already where the file waits for nothing else.
    final counted = selling == 'not_yet'
        ? null
        : open == 0
        ? said('asksDone')
        : strings.plural('legal.products.file.asksNote', open);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(
              header: true,
              child: NameText(
                strings('legal.products.file.title', {
                  'product': named(mapOf(file['product'])['name']),
                  'market': nameOf(strings, file['market']) ?? '',
                }),
                style: context.type.titleLarge,
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(said('may'), style: context.type.titleSmall),
                Text(
                  strings('legal.products.file.answer.$selling'),
                  style: FigureSize.lead.words(context),
                ),
                for (final limit in rowsOf(file['restrictions']))
                  if (limit['in_force'] == true)
                    _Against(
                      strings('legal.products.file.limitKind.${limit['kind']}'),
                      named(inLanguage(strings, limit['summary'], limit['summary_ar'])),
                      isGrave: limit['kind'] == 'prohibited',
                    ),
                if (sold case final here?) _Against(here.title, here.why, isGrave: true),
              ],
            ),
            BesideAnswers([
              (
                words: said('standing'),
                figure: strings('legal.products.state.${status['status']}'),
                news: newsOfSignal(standingSignal(status['status'])),
              ),
              if (status['expires_on'] case final String on)
                (words: said('until'), figure: formatsOf(context).date(on), news: News.calm),
            ]),
            SmallWords([
              selling == 'not_yet'
                  ? strings.plural('legal.products.file.selling.not_yet', open)
                  : strings('legal.products.file.selling.$selling'),
              if (selling == 'yes' || selling == 'no')
                inLanguage(strings, status['reason'], status['reason_ar']),
            ]),
            if (asks['researched'] == true) ...[
              Headline(said('asks'), style: context.type.titleSmall, about: counted),
              if (rows.isNotEmpty) ...[
                AskedMarks([for (final row in rows) _asked(row)], isLead: true),
                _key(context, rows),
              ],
            ] else
              SmallWords([said('asksUnknown')]),
            AboveGrip(
              grip,
              child: SmallWords([
                strings('legal.products.file.as', {
                  'role': strings('legal.products.role.${file['role']}'),
                  'entity': named(file['legal_entity']),
                }),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// Each state once, in the order its marks stand, with how many there are of it.
  Widget _key(BuildContext context, List<Json> rows) {
    final strings = Strings.of(context);
    final counts = <Object?, int>{};
    for (final row in rows) {
      counts.update(row['state'], (many) => many + 1, ifAbsent: () => 1);
    }

    return Wrap(
      spacing: Space.four,
      runSpacing: Space.one,
      children: [
        for (final MapEntry(key: state, value: many) in counts.entries)
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.two,
            children: [
              AskedMarks([
                _asked({'state': state}),
              ]),
              Flexible(
                child: Text(
                  '${_state(strings, state)} ${isolated(formatsOf(context).count(many))}',
                  style: context.type.bodySmall,
                ),
              ),
            ],
          ),
      ],
    );
  }
}

/// What stands against the answer whatever the registration says, on a ground of its own.
class _Against extends StatelessWidget {
  const _Against(this.name, this.says, {required this.isGrave});

  final String name;
  final String says;
  final bool isGrave;

  @override
  Widget build(BuildContext context) {
    final ink = isGrave ? context.hues.coral : context.hues.amber;

    return Skinned(
      skin: Skin(
        hues: context.hues,
        stuff: Stuff.block,
        hue: ink,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.all(Radius.circular(Corner.inner)),
        ),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
        child: Text.rich(
          TextSpan(
            children: [
              TextSpan(
                text: '$name\n',
                style: context.type.titleSmall?.copyWith(color: ink.on),
              ),
              TextSpan(
                text: says,
                style: context.type.bodyMedium?.copyWith(color: ink.on),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// What is missing for the answer to change, the first of it large, each with somebody to see to it.
class FileLacks extends StatelessWidget {
  const FileLacks(this.rows, {super.key, required this.acts, this.grip});

  final List<Json> rows;
  final ProductFileActs acts;
  final Cuts? grip;

  /// More of them than these open on their own.
  static const _few = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // Lime is for who can take the step now. Somebody who only reads sees what falls short.
    return Tile(
      rank: acts.mayAssign ? Rank.signal : Rank.usual,
      block: acts.mayAssign ? null : (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) {
          final others = rows.skip(1).toList();
          Widget one(Json ask) => _Lack(ask, acts: acts);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(strings('legal.products.file.lacking'))),
              _Lack(rows.first, acts: acts, isFirst: true),
              for (final ask in others.take(_few - 1)) one(ask),
              if (others.length > _few - 1)
                CalmLine(
                  strings('legal.products.file.lacking'),
                  [for (final ask in others.skip(_few - 1)) _title(strings, ask)],
                  [for (final ask in others.skip(_few - 1)) one(ask)],
                ),
            ],
          );
        },
      ),
    );
  }
}

class _Lack extends StatelessWidget {
  const _Lack(this.ask, {required this.acts, this.isFirst = false});

  final Json ask;
  final ProductFileActs acts;
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ProseText(
          _title(strings, ask),
          style: isFirst ? context.type.headlineSmall : context.type.titleMedium,
        ),
        ProseText(
          together(strings, [_state(strings, ask['state']), ?asksAbout(strings, ask)]),
          style: context.type.titleSmall,
        ),
        if (_found(strings, ask).ifAny case final words?)
          ProseText(words, style: context.type.bodySmall),
        if (acts.mayAssign)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: ActRow([_assign(strings, acts, ask, quiet: !isFirst)]),
          ),
      ],
    );
  }
}

/// What only a person can decide, on the hue of people where nothing else waits before it.
class FileForAPerson extends StatelessWidget {
  const FileForAPerson(this.rows, {super.key, required this.acts, this.grip});

  final List<Json> rows;
  final ProductFileActs acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.orchid,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(_state(strings, 'for_a_person'))),
            for (final ask in rows)
              FoldRow(
                name: _title(strings, ask),
                about: asksAbout(strings, ask),
                isOpen: rows.length == 1,
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    SmallWords([_found(strings, ask)]),
                    if (acts.mayAssign) ActRow([_assign(strings, acts, ask)]),
                  ],
                ),
              ),
          ],
        );
      },
    ),
  );
}

/// What is there already, one line of names, and what the rules of the market leave open.
class FileMeets extends StatelessWidget {
  const FileMeets(this.file, {super.key});

  final Json file;

  static bool hasAny(Json file) {
    final asks = mapOf(file['requirements']);

    return rowsOf(asks['rows']).any((ask) => !isOpen(ask)) ||
        rowsOf(asks['ambiguous']).isNotEmpty ||
        schemesWithoutAClass(file).isNotEmpty;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asks = mapOf(file['requirements']);
    final met = rowsOf(asks['rows']).where((ask) => !isOpen(ask)).toList();
    final open = [
      for (final scheme in schemesWithoutAClass(file))
        strings('legal.products.file.classAsked', {'scheme': named(scheme)}),
      for (final rule in rowsOf(asks['ambiguous']))
        strings('legal.products.file.contested', {'rules': named(rule['rule_key'])}),
    ];

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final words in open) NewsMark(words, news: News.watch),
          if (met.isNotEmpty)
            CalmLine(
              _state(strings, 'met'),
              [for (final ask in met) _title(strings, ask)],
              [
                for (final ask in met)
                  EntryRow(
                    name: _title(strings, ask),
                    // Met is said once by the line they lie under.
                    state: ask['state'] == 'met' ? null : NewsMark(_state(strings, ask['state'])),
                    about: [
                      ?asksAbout(strings, ask),
                      _found(strings, ask),
                    ].where((words) => words.isNotEmpty).join('\n').ifAny,
                  ),
              ],
            ),
        ],
      ),
    );
  }
}
