/// Every brief that was written, by kind and days, what this reader was sent of them, and one brief.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../parts/asked_acts.dart' show doneOrReadAgain;
import '../parts/asking.dart' show LinkStart;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'brief_body.dart';
import 'brief_points.dart';
import 'brief_work.dart';
import 'briefings_lead.dart';
import 'office_parts.dart';
import 'write_brief.dart';

class BriefingsScreen extends StatefulWidget {
  const BriefingsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrows it to: `{'kind': 'weekly', 'answered': 'no'}`.
  final Map<String, String> at;

  @override
  State<BriefingsScreen> createState() => _BriefingsScreenState();
}

class _BriefingsScreenState extends State<BriefingsScreen> {
  late final _start = LinkStart(widget.at);
  bool _isSent = false;

  /// No brief was ever written: what leads says so, and no empty list says it again under it.
  bool _hasNone = false;

  /// What a press on the drawing or on what waits narrows the list to, and how often one was pressed: the list is
  /// begun anew by it.
  Map<String, String>? _narrowed;
  int _turn = 0;

  void _narrow(Map<String, String> to) => setState(() {
    _isSent = false;
    _narrowed = to;
    _turn += 1;
  });

  @override
  Widget build(BuildContext context) => StrategyPage(
    hasSides: true,
    page: 'strategy.briefings',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = OfficeDesk(auth: widget.auth, filters: widget.filters, subject: subject);
      final start = _narrowed ?? _start.of(subject);

      return [
        Sides([
          AsyncSection<(Json, Json, Json)>(
            shape: const LeadShape(),
            load: () async {
              final answers = await (
                desk.repository.briefs(const {}, 1),
                desk.repository.sent(1),
                desk.repository.briefs(const {'answered': 'no'}, 1),
              ).wait;
              final hasNone = rowsOf(answers.$1['data']).isEmpty;
              if (mounted && hasNone != _hasNone) setState(() => _hasNone = hasNone);

              return answers;
            },
            builder: (context, answers) => _lead(context, desk, answers),
          ),
          if (_isSent)
            Aside(_sent(context, desk))
          else if (!_hasNone)
            Aside(_written(context, desk, start)),
        ]),
      ];
    },
  );

  Widget _lead(BuildContext context, OfficeDesk desk, (Json, Json, Json) answers) {
    final (written, sent, open) = answers;
    final count = howMany(mapOf(open['meta'])['total']);
    Widget lead([Cuts? grip]) => BriefingsLead(
      written: written,
      sent: sent,
      isSent: _isSent,
      onChoose: (isSent) => setState(() => _isSent = isSent),
      onKind: (kind) => _narrow({'kind': kind}),
      desk: desk,
      grip: grip,
    );
    Widget waits([Cuts? grip]) =>
        _NotTaken(count, grip: grip, onShow: () => _narrow(const {'answered': 'no'}));
    if (count == 0 || _isSent) return lead();

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: waits, share: 0.57)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(), waits()],
          );
  }

  Widget _written(BuildContext context, OfficeDesk desk, Map<String, String> start) {
    String t(String key) => say(context, 'briefings.$key');

    return CenterList(
      key: ValueKey('list $_turn'),
      title: '',
      start: start,
      ask: desk.repository.briefs,
      filters: [
        FormAsk.choice('kind', t('kind'), [
          for (final kind in const [...rhythms, 'event']) (kind, say(context, 'kinds.$kind'), null),
        ]),
        FormAsk.choice('answered', t('answered'), [('no', t('notAnswered'), null)]),
        FormAsk.day('from', t('from')),
        FormAsk.day('to', t('to')),
      ],
      notes: (_) => [t('subtitle'), Strings.of(context)('strategy.phone.brief.nobodyYet')],
      none: (_, {required isNarrowed}) =>
          nothingHere(Strings.of(context), isNarrowed: isNarrowed, otherwise: t('none')),
      row: (one) => _BriefRow(one, desk: desk),
    );
  }

  Widget _sent(BuildContext context, OfficeDesk desk) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      CenterList(
        key: const ValueKey('sent'),
        title: '',
        ask: (_, page) => desk.repository.sent(page),
        notes: (_) => [say(context, 'briefings.sentNote')],
        none: (_, {required isNarrowed}) => say(context, 'briefings.noneSent'),
        row: (one) => _sentRow(context, one, desk),
      ),
      if (desk.tap(context, '/strategy/briefing?show=settings&entity=${desk.subject.company['id']}')
          case final open?)
        RowPanel(
          children: [
            EntryRow(
              name: say(context, 'briefings.toSettings'),
              about: Strings.of(context)('strategy.phone.brief.toldAbout'),
              lead: const SignMark(Signs.bell),
              goesOn: true,
              onTap: open,
            ),
          ],
        ),
    ],
  );

  Widget _sentRow(BuildContext context, Json one, OfficeDesk desk) {
    final strings = Strings.of(context);
    final title = inLanguage(strings, one['title'], one['title_ar']);
    final body = inLanguage(strings, one['body'], one['body_ar']);
    final isRead = one['read_at'] != null;
    // What is critical is told by what happened, a brief by its name.
    final isGrave = one['type'] == 'strategy_brief_critical';
    final (name, more) = isGrave ? (body, title) : (title, body);
    final sent = beside(strings, [
      momentInRow(context, one['sent_at']),
      if (!isRead) say(context, 'briefings.unread'),
    ]);

    return _Row(
      FoldRow(
        name: asSaid(strings, name ?? more ?? ''),
        // The briefs of a week are called alike: the day each is about tells them apart.
        about: isGrave || name == null || more == null ? sent : '${asSaid(strings, more)}\n$sent',
        lead: isRead ? const PointLight(null) : PointLight(context.hues.azure),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (isGrave && name != null && more != null)
              ProseText(more, style: context.type.bodySmall),
            for (final way in rowsOf(one['deliveries']))
              Row(
                spacing: Space.two,
                children: [
                  PointLight(hueOfOutcome(way['outcome'], context.hues), size: Space.two),
                  Expanded(
                    child: Text(
                      say(context, 'ways.says', {
                        'way': say(context, 'ways.${way['channel']}'),
                        'outcome': say(context, 'ways.outcomes.${way['outcome']}'),
                      }),
                      style: context.type.bodySmall,
                    ),
                  ),
                ],
              ),
            if (isRead)
              ProseText(
                say(context, 'briefings.read', {'at': at(context, one['read_at'])}),
                style: context.type.bodySmall,
              ),
            if (one['acknowledged_at'] != null)
              ProseText(takenBy(context, one), style: context.type.bodySmall),
            if (desk.tap(context, one['link'] as String?) case final open?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(strings('kit.open'), onPressed: open),
              ),
          ],
        ),
      ),
    );
  }
}

/// How many are with nobody yet, and the press that leaves these alone in the list.
class _NotTaken extends StatelessWidget {
  const _NotTaken(this.count, {required this.grip, required this.onShow});

  final int count;
  final Cuts? grip;
  final VoidCallback onShow;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(
            grip,
            child: Text(say(context, 'briefings.notAnswered'), style: context.type.labelLarge),
          ),
          const SizedBox(height: Space.three),
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: Space.three,
            runSpacing: Space.two,
            children: [
              Text(countOf(context, count), style: FigureSize.lead.style(context)),
              Act(
                Strings.of(context)('strategy.phone.brief.onlyThese'),
                kind: ActKind.main,
                onPressed: onShow,
              ),
            ],
          ),
        ],
      ),
    ),
  );
}

/// A brief in the list: what it is about, its kind and days, and with whom it is where somebody took it on. A stroke of
/// the thumb takes it on; the button for it stands on the brief itself.
class _BriefRow extends StatelessWidget {
  const _BriefRow(this.one, {required this.desk});

  final Json one;
  final OfficeDesk desk;

  Future<bool> _take(BuildContext context) async {
    try {
      await doneOrReadAgain(context, () => desk.repository.takeOn(one['id']));
    } on ApiException catch (cause) {
      if (context.mounted) toast(context, cause.message, isRefused: true);

      return false;
    }
    if (context.mounted) {
      toast(context, say(context, 'acts.acknowledged'));
      SectionedPage.refresh(context).ignore();
    }

    // It stays in the list, with whose it is.
    return false;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final title = sentence(context, one['title']) ?? '';
    final about = sentence(context, one['about']);

    return Swipe(
      onward: isTaken(one)
          ? null
          : Answer(say(context, 'acts.acknowledge'), Signs.personCheck, () => _take(context)),
      child: _Row(
        EntryRow(
          name: asSaid(strings, about ?? title),
          about: beside(strings, [
            if (one['severity'] case final String severity) gravitySaid(strings, severity),
            // The days of an event are the one it was found on, which is when it was written.
            if (about != null)
              one['severity'] == null
                  ? say(context, 'kinds.${one['kind']}')
                  : amidLine(say(context, 'kinds.${one['kind']}')),
            if (howMany(one['edition']) > 1)
              say(context, 'brief.edition', {'n': countOf(context, one['edition'])}),
            momentInRow(context, one['made_at']),
            if (isTaken(one)) takenBy(context, mapOf(one['marks'])),
          ]),
          lead: PointLight(
            one['severity'] == null ? null : hueOfGravity(one['severity'], context.hues),
          ),
          goesOn: true,
          onTap: desk.tap(context, one['link'] as String?),
        ),
      ),
    );
  }
}

/// A row on the sheet of the list, clear of its edges.
class _Row extends StatelessWidget {
  const _Row(this.child);

  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: Space.four),
    child: child,
  );
}

class BriefScreen extends StatelessWidget {
  const BriefScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.brief',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = OfficeDesk(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => desk.repository.brief(id),
          shape: const LeadShape(),
          builder: (context, brief) => BriefWhole(brief, desk: desk),
        ),
      ];
    },
  );
}
