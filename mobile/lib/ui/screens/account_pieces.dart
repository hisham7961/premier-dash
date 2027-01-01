/// What the pages about one connected Odoo account share: who may open them, which of several accounts
/// a page speaks of, and how that account is doing.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show SessionUser;
import '../kit/kit.dart';
import '../widgets/choice_menu.dart';
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';

/// Both keys of each page, in the order the routes nest them.
bool mayManageAccounts(SessionUser? user) => user != null && user.opens('admin.odoo');

bool mayWatchAccounts(SessionUser? user) => user != null && user.opens('admin.sync');

/// What the server wrote in both languages, as `{en, ar}`.
String saidBoth(Strings strings, Object? words) =>
    inLanguage(strings, mapOf(words)['en'], mapOf(words)['ar']) ?? '';

/// Which of several accounts the page is about.
class AccountChoice extends StatelessWidget {
  const AccountChoice({
    super.key,
    required this.accounts,
    required this.chosen,
    required this.onChosen,
  });

  /// As the server offers them to this reader: `{id, name, is_active}`.
  final List<Json> accounts;
  final int chosen;
  final ValueChanged<int> onChosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final names = {
      for (final account in accounts)
        idOf(account['id']): account['is_active'] == true
            ? named(account['name'])
            : strings('odoo.switchedOff', {'name': named(account['name'])}),
    };

    return NamedPick(
      label: strings('odoo.which'),
      value: names[chosen] ?? '',
      onTap: () async {
        final id = await showChoiceSheet<int>(
          context,
          title: strings('odoo.which'),
          value: chosen,
          choices: [for (final MapEntry(:key, :value) in names.entries) (key, value, null)],
        );
        if (id != null && id != chosen) onChosen(id);
      },
    );
  }
}

/// The state of an account in its word, where what [leads] the piece is something else; null where that says it.
String? stateBeside(Strings strings, OdooAccountHealth health, String? leads) {
  final state = health.state ?? 'unknown';
  final word = strings.or('odoo.states.$state', state);
  final isSaid = leads == null || leads == word || (state == 'unknown' && health.checkedAt == null);

  return isSaid ? null : word;
}

/// How an account is doing, in one word.
class AccountHealthChip extends StatelessWidget {
  const AccountHealthChip(this.state, {super.key});

  /// The server's own word, or null where nobody has looked yet.
  final String? state;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return NewsMark(
      // A state this build has no word for reads as the state, not as a key.
      strings.or('odoo.states.${state ?? 'unknown'}', state ?? ''),
      news: switch (state) {
        'healthy' => News.good,
        'degraded' => News.watch,
        'failing' => News.critical,
        _ => News.calm,
      },
      isQuiet: state == 'healthy',
    );
  }
}

/// What an account last met with, what to do about it, and until when it is left alone after failures.
///
/// Every reading writes this, so it is about the account as it is now and not as it was when somebody
/// last tested it.
class AccountHealthNote extends StatelessWidget {
  const AccountHealthNote(
    this.health, {
    super.key,
    this.evidence = false,
    this.isTitleSaid = false,
    this.leads,
  });

  /// What the piece leads with. Where it is not the state itself, the state is said here: a hue alone does not say
  /// whether an account is degraded or failing.
  final String? leads;

  /// True where the piece leads with it already.
  final bool isTitleSaid;

  final OdooAccountHealth health;

  /// What was answered is evidence for whoever administers the account, and for nobody else.
  final bool evidence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = context.type;
    final formats = formatsOf(context);
    final muted = text.bodySmall;
    final what = saidBoth(strings, health.title);
    final at = health.checkedAt;
    final asked = [
      ?stateBeside(strings, health, leads),
      // Said already where the piece leads with the state, and the state is that nobody has looked.
      if (at != null)
        strings('odoo.lastAsked', {'when': isolated(formats.dateTime(at))})
      else if (!isTitleSaid || what.isNotEmpty || (health.state ?? 'unknown') != 'unknown')
        strings('odoo.healthUnchecked'),
      if (health.consecutiveFailures > 0) strings.plural('odoo.inARow', health.consecutiveFailures),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (what.isNotEmpty && !isTitleSaid) ProseText(what, style: text.titleSmall),
        if (saidBoth(strings, health.fix) case final words when words.isNotEmpty)
          ProseText(words, style: text.bodySmall),
        if (health.isPaused)
          ProseText(switch (health.retryAt) {
            null => strings('odoo.pausedTrying'),
            final then => strings('odoo.pausedUntil', {'when': isolated(formats.dateTime(then))}),
          }, style: text.bodySmall),
        if (asked.isNotEmpty) ProseText(formats.facts(asked), style: muted),
        // Through the server's redaction, which is what makes it printable at all.
        if (health.lastError case final words? when evidence && words.isNotEmpty)
          Text('${strings('odoo.diagnosis.said')}: ${isolated(words)}', style: muted),
      ],
    );
  }
}

/// How an account talks to its Odoo, which version that is, and what each protocol said when the server was asked.
///
/// What it speaks, what its server says and what somebody entered are said apart, because the state worth seeing is the
/// three of them disagreeing. Choosing is done on the web: it decides how this installation talks to somebody else's
/// books, and costs the password again.
class ProtocolRow extends StatelessWidget {
  const ProtocolRow(this.account, {super.key});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    String say(String key) => strings('odoo.protocol.$key');
    String nameOf(Object? protocol) => strings.or('odoo.protocol.name.$protocol', '$protocol');

    String inWords(String problem) {
      final [key, first, second, ...] = [...problem.split(':'), '', ''];
      final sentence = 'odoo.protocol.problem.$key';

      return strings.or(sentence, '').isEmpty
          ? problem
          : strings(sentence, {
              'protocol': nameOf(first),
              'series': second,
              'typed': first,
              'said': second,
            });
    }

    final speaks = nameOf(account.protocol ?? 'json2');
    final problems = {for (final problem in account.protocolProblems) inWords(problem)};
    final says = saidBoth(strings, account.serverSays);

    return FoldRow(
      lead: const SignMark(Signs.talk),
      name: say('title'),
      about: [speaks, ?account.series].map(isolated).join(strings.isArabic ? '، ' : ', '),
      isAboutKept: false,
      state: problems.isEmpty ? null : NewsMark(say('warning'), news: News.watch),
      within: (context) {
        final muted = context.type.bodySmall;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(say('hint'), style: muted),
            for (final words in problems) Text(words, style: context.type.bodyMedium),
            for (final (label, value) in [
              ('speaking', speaks),
              ('mode', say('choice.${account.protocolMode == 'manual' ? 'manual' : 'automatic'}')),
              (
                'detectedProtocol',
                switch (account.detectedProtocol) {
                  final answered? => nameOf(answered),
                  null => say(account.protocolAskedAt == null ? 'neverProbed' : 'noneAnswered'),
                },
              ),
              ('detectedSeries', account.series ?? say('versionNotSaid')),
              ('configuredSeries', account.configuredSeries ?? say('noneEntered')),
              if (account.editionSaid case final edition?)
                ('editionSaid', strings.or('odoo.protocol.editionName.$edition', edition)),
              if (account.authLogin case final login? when login.isNotEmpty) ('login', login),
            ])
              _SaidApart(say(label), value),
            if (says.isNotEmpty) Text(says, style: muted),
            if (account.protocolAskedAt case final at? when account.protocolAnswers.isNotEmpty) ...[
              Text(
                strings('odoo.protocol.answered', {
                  'when': isolated(formatsOf(context).dateTime(at)),
                }),
                style: context.type.titleSmall,
              ),
              for (final answer in account.protocolAnswers)
                EntryRow(
                  name: nameOf(answer['protocol']),
                  about: [
                    for (final words in [answer['says'], answer['fix']])
                      if (saidBoth(strings, words) case final said when said.isNotEmpty) said,
                  ].join('\n'),
                  state: NewsMark(
                    strings.or('odoo.protocol.state.${answer['state']}', '${answer['state']}'),
                    news: switch (answer['state']) {
                      'answers' => News.good,
                      'refuses' => News.critical,
                      'not_asked' => News.watch,
                      _ => News.calm,
                    },
                  ),
                ),
            ],
            Text(say('changeOnTheWeb'), style: muted),
          ],
        );
      },
    );
  }
}

/// A name over its value, which runs left to right at the edge of the reader: a protocol is Latin and a version a
/// number, and in an Arabic line the hyphen of `JSON-2` and the dot of `19.0` would change their end.
class _SaidApart extends StatelessWidget {
  const _SaidApart(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: context.type.bodySmall),
      Directionality(
        textDirection: TextDirection.ltr,
        child: Text(value, style: context.type.titleSmall),
      ),
    ],
  );
}

/// What the Odoo of an account does not record, and what is read there under another name.
///
/// The server decides it: by what the account's own Odoo described of itself, and until then by the release as it is
/// published. It is said before the account goes live, so that nobody learns from a figure that is missing what their
/// release never had.
class ReleaseRow extends StatelessWidget {
  const ReleaseRow(this.release, {super.key});

  /// `meta.release` of the account's models.
  final Json release;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final unknown = listOf(release['unknown']).whereType<Map>().toList();
    final otherwise = listOf(release['otherwise']).whereType<Map>().toList();

    Widget row(Map one, {List<String> names = const []}) => EntryRow(
      name: saidBoth(strings, one['what']),
      about: [
        if (names.isNotEmpty) names.map(isolated).join(strings.isArabic ? '، ' : ', '),
        if (saidBoth(strings, one['says']) case final words when words.isNotEmpty) words,
      ].join('\n'),
    );

    return FoldRow(
      lead: const SignMark(Signs.book),
      name: strings('odoo.release.title'),
      about: saidBoth(strings, release['says']),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (unknown.isNotEmpty) ...[
            Text(strings('odoo.release.unknown'), style: context.type.titleSmall),
            for (final one in unknown) row(one),
          ],
          if (otherwise.isNotEmpty)
            FoldRow(
              name: strings.plural('odoo.release.otherwise', otherwise.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in otherwise)
                    row(one, names: [for (final name in listOf(one['names'])) '$name']),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// How far the stream to an account comes: whole into it, held just before it where the account is switched off, torn
/// where it fails, and as dots where nobody has looked yet.
enum AccountStream { whole, held, torn, unknown }

/// One connected account at the end of its stream. The streams of those under it run past it, so that all of them come
/// out of one house at any size of the letters.
class AccountOutlet extends StatelessWidget {
  const AccountOutlet({
    super.key,
    required this.streams,
    required this.of,
    required this.isChosen,
    required this.onTap,
    required this.child,
  });

  /// Its own first, then those of the accounts under it.
  final List<AccountStream> streams;

  /// How many accounts there are: every stream keeps its lane all the way down.
  final int of;
  final bool isChosen;
  final VoidCallback onTap;
  final Widget child;

  static const double _wide = 58;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: isChosen,
    inMutuallyExclusiveGroup: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Stack(
        children: [
          PositionedDirectional(
            start: 0,
            top: 0,
            bottom: 0,
            width: _wide,
            child: ExcludeSemantics(
              child: CustomPaint(
                painter: _StreamsOut(
                  streams,
                  of: of,
                  hues: context.hues,
                  still: context.shades.text3,
                  isRight: Directionality.of(context) == TextDirection.rtl,
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsetsDirectional.only(start: _wide, top: Space.two),
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: isChosen ? Ground.raised(context) : null,
                borderRadius: BorderRadius.circular(Corner.inner),
              ),
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 64),
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: Space.three,
                    vertical: Space.three,
                  ),
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    heightFactor: 1,
                    child: child,
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    ),
  );
}

class _StreamsOut extends CustomPainter {
  const _StreamsOut(
    this.streams, {
    required this.of,
    required this.hues,
    required this.still,
    required this.isRight,
  });

  final List<AccountStream> streams;
  final int of;
  final Spectrum hues;
  final Color still;
  final bool isRight;

  static const double _bead = 5;
  static const int _strands = 3;
  static const double _apart = 2.6;
  static const double _under = 19;

  Color _hueOf(AccountStream stream) => switch (stream) {
    AccountStream.whole => hues.teal.hue,
    AccountStream.torn => hues.coral.hue,
    AccountStream.held => still,
    AccountStream.unknown => hues.aqua.hue,
  };

  @override
  void paint(Canvas canvas, Size size) {
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    // All of them leave under the middle of the house; the one that turns in first runs nearest to the words.
    final lane = (_under * 1.6 / of).clamp(3.0, 9.6);
    final middle = (size.height + Space.two) / 2;
    final to = size.width - _bead - Space.two;

    for (final (at, stream) in streams.indexed) {
      final pen = Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.8
        ..strokeCap = StrokeCap.round
        ..color = _hueOf(stream);
      for (var strand = 0; strand < _strands; strand++) {
        final x = _under + 9 - (of - streams.length + at) * lane - strand * _apart;
        final way = Path()..moveTo(x, 0);
        if (at == 0) {
          way.cubicTo(x, middle * 0.72, x + (to - x) * 0.3, middle, to, middle);
          _own(canvas, way, pen, stream);
        } else {
          way.lineTo(x, size.height + 0.6);
          stream == AccountStream.unknown ? _dots(canvas, way, pen) : canvas.drawPath(way, pen);
        }
      }
      if (at == 0) {
        canvas.drawCircle(Offset(to, middle), _bead, Paint()..color = _hueOf(stream));
        if (stream == AccountStream.held) {
          canvas.drawLine(
            Offset(to - 13, middle - 8),
            Offset(to - 13, middle + 8),
            pen..strokeWidth = 3,
          );
        }
      }
    }
  }

  void _own(Canvas canvas, Path way, Paint pen, AccountStream stream) {
    switch (stream) {
      case AccountStream.whole:
        canvas.drawPath(way, pen);
      case AccountStream.unknown:
        _dots(canvas, way, pen);
      case AccountStream.held || AccountStream.torn:
        final reach = stream == AccountStream.held ? 0.78 : 0.56;
        for (final part in way.computeMetrics()) {
          canvas.drawPath(part.extractPath(0, part.length * reach), pen);
        }
    }
  }

  void _dots(Canvas canvas, Path way, Paint pen) {
    for (final part in way.computeMetrics()) {
      for (var at = 0.0; at < part.length; at += 6) {
        canvas.drawPath(part.extractPath(at, at + 0.2), pen);
      }
    }
  }

  @override
  bool shouldRepaint(_StreamsOut old) =>
      '$streams' != '${old.streams}' ||
      of != old.of ||
      hues != old.hues ||
      still != old.still ||
      isRight != old.isRight;
}
