/// One recovery of an account: where it stands, what this reader may do about it now, how the person
/// was checked, and every step of it.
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
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';
import 'legal/adviser_pieces.dart' show byAndAt, showLinkOnce;
import 'legal/compliance_pieces.dart' show StateChip;
import 'legal/paper_pieces.dart';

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
        : Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 14, children: beside),
  );
}

/// What is asked of whoever reads this where nothing here reached the person whose account it is.
Widget? _askedToCall(Strings strings, Json row) {
  final ask = said(strings, mapOf(row['person_told'])['ask']);

  return ask.isEmpty
      ? null
      : NoteBox(tone: Urgency.warning, title: strings('recovery.one.tellThem'), lines: [ask]);
}

/// The number that goes with a link where the person chooses a new password. It is told to them and not
/// sent, so nothing here copies it.
class _ToldByVoice extends StatelessWidget {
  const _ToldByVoice(this.number, {required this.note});

  final String number;
  final String note;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: colors.muted.withValues(alpha: 0.48)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 6,
        children: [
          Text(Strings.of(context)('recovery.link.number'), style: text.titleMedium),
          Text(
            number,
            textDirection: TextDirection.ltr,
            style: text.headlineMedium?.copyWith(
              fontWeight: FontWeight.w600,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
          ProseText(note, style: text.bodyMedium),
        ],
      ),
    );
  }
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
      next: (context, row, _) => _next(context, row),
      regions: (context, row, _) => [
        RecordHead(
          title: strings('recovery.one.title', {'name': named(mapOf(row['account'])['name'])}),
        ),
        _now(context, row),
        _check(strings, row),
        _about(context, row),
        _steps(context, row),
      ],
    );
  }

  // ─── Where it stands ───

  Widget _now(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final others = _others(context, row);
    final made = _made(row);

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateChip(said(strings, row['state']), recoverySignal(row['state'])),
            ),
            for (final line in _whatNow(context, row))
              if (line.isNotEmpty) ProseText(line, style: text.bodyLarge),
            ?_askedToCall(strings, row),
            if (others.isNotEmpty) ActRow(others),
            if (mapOf(row['may'])['make_link'] == true && made > 0)
              ProseText(
                strings('recovery.one.made', {
                  'n': '$made',
                  'most': '${mapOf(row['link'])['at_most']}',
                }),
                style: text.bodySmall,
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
  RecordAct? _next(BuildContext context, Json row) {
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

    return Panel(
      title: strings('recovery.one.checked'),
      rows: [
        _Said(strings('recovery.one.method'), said(strings, identity['method'])),
        _Said(strings('recovery.one.channel'), said(strings, identity['channel'])),
        _Said(strings('recovery.one.what'), isolated('${identity['checked'] ?? ''}')),
        _Said(strings('recovery.one.reason'), isolated('${row['reason'] ?? ''}')),
      ],
    );
  }

  Widget _about(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final because = eachSaid(strings, row['second_person_because']);
    String at(Object? moment) => isolated(formats.dateTime('$moment'));
    final told = mapOf(row['person_told']);

    return Panel(
      title: strings('recovery.one.about'),
      rows: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Fact(
                strings('recovery.one.signsInAs'),
                isolated('${mapOf(row['account'])['signs_in_as'] ?? '—'}'),
              ),
              Fact(strings('recovery.openedBy'), isolated('${row['opened_by'] ?? '—'}')),
              Fact(strings('recovery.openedAt'), at(row['opened_at'])),
              if (row['is_open'] == true)
                Fact(
                  strings(
                    mapOf(row['state'])['code'] == 'waiting'
                        ? 'recovery.one.agreeBy'
                        : 'recovery.one.standsUntil',
                  ),
                  at(row['stands_until']),
                ),
              if (row['ended_at'] case final ended?) Fact(strings('recovery.ended'), at(ended)),
              if (row['ended_by'] case final who?)
                Fact(strings('recovery.one.endedBy'), isolated('$who')),
            ],
          ),
        ),
        _Said(strings('recovery.one.password'), said(strings, row['password_mode'])),
        if (told.isNotEmpty)
          _Said(
            strings('recovery.one.told'),
            together(strings, [said(strings, told), if (told['at'] != null) at(told['at'])]),
          ),
        if (because.isNotEmpty) _Said(strings('recovery.one.because'), because.join(' ')),
      ],
    );
  }

  Widget _steps(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    return Panel(
      title: strings('recovery.one.steps'),
      rows: [
        for (final one in rowsOf(row['steps']))
          PanelRow(
            children: [
              ProseText(said(strings, one['step']), style: text.bodyLarge),
              for (final why in eachSaid(strings, one['because']))
                ProseText(why, style: text.bodyMedium),
              ProseText(byAndAt(context, one['by'], one['at']), style: text.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// A question, and an answer that is a sentence beneath it.
class _Said extends StatelessWidget {
  const _Said(this.label, this.words);

  final String label;
  final String words;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;

    return PanelRow(
      children: [
        Text(label, style: text.bodySmall),
        ProseText(words, style: text.bodyLarge),
      ],
    );
  }
}
