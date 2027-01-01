/// One recovery of an account: where it stands, what this reader may do about it now, how the person
/// was checked, and every step of it.
///
/// The person leads with the hours of the recovery. What it waits for grips into them, on lime where this reader can
/// take it, and whoever is asked to agree reads how the person was checked in the same piece, over the answer.
///
/// What somebody agrees to is what is on this page. The digest of it goes back with the answer, and
/// the server refuses where it has changed since.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/recoveries_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/recovery.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';
import 'legal/adviser_pieces.dart' show showLinkOnce;
import 'legal/paper_pieces.dart';
import 'recovery_pieces.dart';

/// Shows the link that is in the answer of whoever made it, and in no other. Nothing where there is
/// none, because somebody else has to agree first.
Future<void> showRecoveryLink(BuildContext context, Json made) async {
  final link = mapOf(made['meta'])['link'];
  if (link == null) return;

  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final row = mapOf(made['data']);
  final meta = mapOf(made['meta']);
  final until = isolated(formats.dateTime('${mapOf(row['link'])['expires_at']}'));
  final beside = [
    if (meta['spoken_number'] case final number?)
      _ToldByVoice(
        '$number',
        note: inLanguage(strings, meta['spoken_note'], meta['spoken_note_ar']) ?? '',
      ),
    ?_askedToCall(strings, row),
  ];

  return showLinkOnce(
    context,
    title: strings('recovery.link.title', {'name': named(mapOf(row['account'])['name'])}),
    link: '$link',
    lines: [
      _isYetToCome(row['usable_from'])
          ? strings('recovery.link.later', {
              'from': isolated(formats.dateTime('${row['usable_from']}')),
              'until': until,
            })
          : strings('recovery.link.now', {'until': until}),
      ?inLanguage(strings, meta['note'], meta['note_ar']),
    ],
    beside: beside.isEmpty
        ? null
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: beside,
          ),
  );
}

/// What is asked of whoever reads this where nothing here reached the person whose account it is.
Widget? _askedToCall(Strings strings, Json row) {
  final ask = said(strings, mapOf(row['person_told'])['ask']);

  return ask.isEmpty
      ? null
      : Tile(
          block: (hues) => hues.amber,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Headline(strings('recovery.one.tellThem')),
                ProseText(ask, style: context.type.bodyMedium),
              ],
            ),
          ),
        );
}

/// The number that goes with a link where the person chooses a new password. It is told to them and not
/// sent, so nothing here copies it.
class _ToldByVoice extends StatelessWidget {
  const _ToldByVoice(this.number, {required this.note});

  final String number;
  final String note;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          Text(Strings.of(context)('recovery.link.number'), style: context.type.titleSmall),
          Text(number, textDirection: TextDirection.ltr, style: FigureSize.lead.style(context)),
          ProseText(note, style: context.type.bodyMedium),
        ],
      ),
    ),
  );
}

bool _isYetToCome(Object? moment) => DateTime.tryParse('$moment')?.isAfter(DateTime.now()) ?? false;

class RecoveryScreen extends StatelessWidget {
  const RecoveryScreen({super.key, required this.auth, required this.id});

  final AuthController auth;
  final int id;

  RecoveriesRepository get _api => RecoveriesRepository(auth.api);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('recovery.title'),
      load: () => _api.one(id),
      // Its words come with it.
      words: () async => const {},
      open: (id) => RecoveryScreen(auth: auth, id: id),
      notFound: (title: strings('recovery.one.notHere'), body: strings('recovery.one.notHereBody')),
      hasSides: true,
      regions: (context, row, _) {
        // Whoever can answer reads what the answer rests on over it, and not again beneath.
        final isAsked = mapOf(row['may'])['agree'] == true;
        final ask = _askedToCall(strings, row);
        final check = isAsked ? null : _check(strings, row);
        // With nothing to be done about it here, what it waits for belongs to where it stands.
        final hasActs = _main(context, row) != null || _others(context, row).isNotEmpty;
        Widget who(Cuts? grip) => _who(context, row, grip, says: !hasActs);

        if (MediaQuery.sizeOf(context).width >= Sides.window) {
          return [
            Sides([
              who(null),
              if (hasActs) Aside(_next(context, row, null, isAsked: isAsked)),
              ?check,
              if (ask != null) Aside(ask),
              _about(context, row),
              Aside(_steps(context, row)),
            ]),
          ];
        }

        return [
          if (!hasActs)
            who(null)
          else if (Gripping.isFor(context))
            Gripping(
              above: (grip) => who(grip),
              below: (grip) => _next(context, row, grip, isAsked: isAsked),
            )
          else ...[
            who(null),
            _next(context, row, null, isAsked: isAsked),
          ],
          ?ask,
          ?check,
          _about(context, row),
          _steps(context, row),
        ];
      },
    );
  }

  // ─── Where it stands ───

  Widget _who(BuildContext context, Json row, Cuts? grip, {required bool says}) {
    final strings = Strings.of(context);
    final account = mapOf(row['account']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            NewsMark(said(strings, row['state']), news: recoveryNews(row['state'])),
            NameText('${account['name'] ?? ''}', style: context.type.headlineSmall),
            NameText('${account['signs_in_as'] ?? '—'}', style: context.type.bodySmall),
            const SizedBox(height: Space.two),
            if (says)
              for (final line in _whatNow(context, row))
                if (line.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: ProseText(line, style: context.type.titleMedium),
                  ),
            RecoveryHours(row),
            AboveGrip(
              grip,
              child: Text(
                '${strings('recovery.openedBy')}: ${named(row['opened_by'] ?? '—')}',
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// What it waits for now, and what this reader can do about it.
  Widget _next(BuildContext context, Json row, Cuts? grip, {required bool isAsked}) {
    final strings = Strings.of(context);
    final made = _made(row);
    final main = _main(context, row);
    final acts = [?main, ..._others(context, row)];
    final lines = [
      for (final line in _whatNow(context, row))
        if (line.isNotEmpty) line,
    ];
    // Where the server gives no reason the state itself stands there: what can still be done stays under it.
    final first = lines.firstOrNull ?? said(strings, row['state']);
    final rest = lines.skip(1);
    final identity = mapOf(row['identity']);

    return Tile(
      rank: main == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: ProseText(first, style: context.type.titleMedium)),
            if (isAsked)
              Pairs([
                (
                  strings('recovery.one.checked'),
                  together(strings, [
                    said(strings, identity['method']),
                    amidLine(said(strings, identity['channel'])),
                  ]),
                ),
                (strings('recovery.one.what'), isolated('${identity['checked'] ?? ''}')),
                (strings('recovery.one.reason'), isolated('${row['reason'] ?? ''}')),
              ]),
            for (final line in rest) ProseText(line, style: context.type.bodyMedium),
            if (acts.isNotEmpty) ActRow(acts),
            if (mapOf(row['may'])['make_link'] == true && made > 0)
              ProseText(
                strings('recovery.one.made', {
                  'n': '$made',
                  'most': '${mapOf(row['link'])['at_most']}',
                }),
                style: context.type.bodySmall,
              ),
          ],
        ),
      ),
    );
  }

  List<String> _whatNow(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final may = mapOf(row['may']);
    final name = named(mapOf(row['account'])['name']);
    final until = isolated(formats.dateTime('${mapOf(row['link'])['expires_at'] ?? ''}'));
    String say(String key, [Json more = const {}]) =>
        strings('recovery.one.next.$key', {'name': name, ...more});

    // The link somebody has opens nothing any more, so nothing is said of when it works.
    if (row['no_longer_good_because'] case final gone?) return [said(strings, gone)];

    return switch (mapOf(row['state'])['code']) {
      'waiting' => [
        say('waiting'),
        if (may['agree'] == true) say('answer'),
        if (row['no_agreement_because'] != null) said(strings, row['no_agreement_because']),
      ],
      'ready' when may['make_link'] != true => [said(strings, row['no_link_because'])],
      'ready' => [say(_made(row) > 0 ? 'again' : 'make')],
      'issued' when _isYetToCome(row['usable_from']) => [
        say('later', {'from': isolated(formats.dateTime('${row['usable_from']}')), 'until': until}),
      ],
      'issued' => [
        say('now', {'until': until}),
      ],
      'begun' => [say('begun')],
      'finished' => [say('finished')],
      'contested' => [say('contested'), say('asBefore')],
      _ => [say('asBefore')],
    };
  }

  static int _made(Json row) => (mapOf(row['link'])['made'] as num?)?.toInt() ?? 0;

  // ─── What this reader does about it ───

  /// The one thing it waits for from this reader. A link that is out there is waited for.
  RecordAct? _main(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final may = mapOf(row['may']);

    if (may['agree'] == true) {
      return RecordAct(strings('recovery.one.agree'), () async {
        final answered = await auth.strongly(() => _api.agree(id, row['digest']));
        if (context.mounted) {
          sayDone(context, strings('recovery.one.agreed', {'name': named(row['opened_by'])}));
        }

        return answered;
      }, primary: true);
    }

    return may['make_link'] == true && mapOf(row['state'])['code'] != 'issued'
        ? _makeLink(context, row, primary: true)
        : null;
  }

  RecordAct _makeLink(BuildContext context, Json row, {bool primary = false}) => RecordAct(
    Strings.of(context)(_made(row) > 0 ? 'recovery.one.makeAnother' : 'recovery.one.make'),
    () async {
      final made = await auth.strongly(() => _api.makeLink(id));
      if (context.mounted) await showRecoveryLink(context, made);

      // The page goes on without the link, which was in the answer beside it.
      return mapOf(made['data']);
    },
    primary: primary,
  );

  List<RecordAct> _others(BuildContext context, Json row) {
    final may = mapOf(row['may']);

    return [
      if (may['make_link'] == true && mapOf(row['state'])['code'] == 'issued')
        _makeLink(context, row),
      if (may['answer'] == true)
        _ending(context, row, 'decline', 'declined', () => _api.decline(id, row['digest'])),
      if (may['withdraw'] == true)
        _ending(context, row, 'withdraw', 'withdrawn', () => _api.withdraw(id)),
    ];
  }

  /// The two that end it, each asked about once more.
  RecordAct _ending(
    BuildContext context,
    Json row,
    String act,
    String done,
    Future<Json> Function() send,
  ) {
    final strings = Strings.of(context);

    return RecordAct.asking(
      strings('recovery.one.$act'),
      () => FormSheet(
        title: strings('recovery.one.${act}Title'),
        body: strings('recovery.one.ends', {'name': named(mapOf(row['account'])['name'])}),
        action: strings('recovery.one.$act'),
        danger: true,
        send: (_) async {
          final ended = await send();
          if (context.mounted) sayDone(context, strings('recovery.one.$done'));

          return ended;
        },
      ),
      quiet: act == 'withdraw',
    );
  }

  // ─── What is on it ───

  Widget _check(Strings strings, Json row) {
    final identity = mapOf(row['identity']);

    return Tile(
      title: strings('recovery.one.checked'),
      child: Pairs([
        (strings('recovery.one.method'), said(strings, identity['method'])),
        (strings('recovery.one.channel'), said(strings, identity['channel'])),
        (strings('recovery.one.what'), isolated('${identity['checked'] ?? ''}')),
        (strings('recovery.one.reason'), isolated('${row['reason'] ?? ''}')),
      ]),
    );
  }

  Widget _about(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final because = eachSaid(strings, row['second_person_because']);
    final told = mapOf(row['person_told']);

    return Tile(
      title: strings('recovery.one.about'),
      child: Pairs([
        (strings('recovery.one.password'), said(strings, row['password_mode'])),
        if (told.isNotEmpty)
          (
            strings('recovery.one.told'),
            together(strings, [
              said(strings, told),
              if (told['at'] case final at?) isolated(formatsOf(context).momentInList('$at')),
            ]),
          ),
        if (because.isNotEmpty) (strings('recovery.one.because'), because.join(' ')),
        if (row['ended_by'] case final who?) (strings('recovery.one.endedBy'), isolated('$who')),
      ]),
    );
  }

  Widget _steps(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Tile(
      title: strings('recovery.one.steps'),
      child: TimeLine([
        for (final one in rowsOf(row['steps']))
          Happening(
            formats.momentInList('${one['at']}'),
            said(strings, one['step']),
            about: [
              ...eachSaid(strings, one['because']),
              if (one['by'] case final who?) isolated('$who'),
            ].join('\n'),
          ),
      ]),
    );
  }
}
