/// Every brief that was written, by kind and days, what this reader was sent of them, and one brief.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart' show LinkStart;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/words.dart' show ListNote, PartsBelow;
import '../strategy_page.dart';
import 'brief_body.dart';
import 'brief_work.dart';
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
  String _tab = 'list';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.briefings',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = OfficeDesk(auth: widget.auth, filters: widget.filters, subject: subject);
      final start = _start.of(subject);

      return [
        ListNote(say(context, 'briefings.subtitle')),
        CenterTabs(
          tabs: [
            for (final one in const ['list', 'sent']) (one, say(context, 'briefings.$one')),
          ],
          value: _tab,
          onChanged: (tab) => setState(() => _tab = tab),
        ),
        if (_tab == 'sent') ..._sent(context, desk) else ..._written(context, desk, start),
      ];
    },
  );

  List<Widget> _written(BuildContext context, OfficeDesk desk, Map<String, String> start) {
    String t(String key) => say(context, 'briefings.$key');

    return [
      WriteBrief(desk: desk),
      CenterList(
        key: const ValueKey('list'),
        title: t('list'),
        start: start,
        ask: desk.repository.briefs,
        filters: [
          FormAsk.choice('kind', t('kind'), [
            for (final kind in const [...rhythms, 'event'])
              (kind, say(context, 'kinds.$kind'), null),
          ]),
          FormAsk.day('from', t('from')),
          FormAsk.day('to', t('to')),
          FormAsk.choice('answered', t('answered'), [('no', t('notAnswered'), null)]),
        ],
        none: (_, {required isNarrowed}) =>
            nothingHere(Strings.of(context), isNarrowed: isNarrowed, otherwise: t('none')),
        row: (one) => _briefRow(context, one, desk),
      ),
    ];
  }

  Widget _briefRow(BuildContext context, Json one, OfficeDesk desk) {
    final marks = mapOf(one['marks']);

    return RowTile(
      title: sentence(context, one['title']) ?? '',
      chips: [if (one['severity'] case final String severity) SeverityChip(severity)],
      lines: [
        ?sentence(context, one['about']),
        if (howMany(one['edition']) > 1)
          say(context, 'brief.edition', {'n': countOf(context, one['edition'])}),
        say(context, 'brief.written', {'at': at(context, one['made_at'])}),
        takenBy(context, marks),
      ],
      onTap: desk.tap(context, one['link'] as String?),
    );
  }

  List<Widget> _sent(BuildContext context, OfficeDesk desk) => [
    ListNote(say(context, 'briefings.sentNote')),
    CenterList(
      key: const ValueKey('sent'),
      title: say(context, 'briefings.sent'),
      ask: (_, page) => desk.repository.sent(page),
      none: (_, {required isNarrowed}) => say(context, 'briefings.noneSent'),
      row: (one) => _sentRow(context, one, desk),
    ),
    if (desk.tap(context, '/strategy/briefing?show=settings&entity=${desk.subject.company['id']}')
        case final open?)
      LinkLine(say(context, 'briefings.toSettings'), open),
  ];

  static const _signals = {
    'accepted': Signal.positive,
    // One that waits for the morning is no fault.
    'quiet_hours': Signal.info,
    'failed': Signal.danger,
    'dead_address': Signal.warning,
  };

  Widget _sentRow(BuildContext context, Json one, OfficeDesk desk) {
    final strings = Strings.of(context);

    return RowTile(
      title: inLanguage(strings, one['title'], one['title_ar']) ?? '',
      lines: [
        inLanguage(strings, one['body'], one['body_ar']),
        moment(context, one['sent_at']),
        one['read_at'] == null
            ? say(context, 'briefings.unread')
            : say(context, 'briefings.read', {'at': at(context, one['read_at'])}),
        if (one['acknowledged_at'] != null) takenBy(context, one),
      ],
      onTap: desk.tap(context, one['link'] as String?),
      children: [
        if (rowsOf(one['deliveries']) case final ways when ways.isNotEmpty)
          Wrap(
            spacing: 8,
            runSpacing: 5,
            children: [
              for (final way in ways)
                StateChip(
                  say(context, 'ways.says', {
                    'way': say(context, 'ways.${way['channel']}'),
                    'outcome': say(context, 'ways.outcomes.${way['outcome']}'),
                  }),
                  _signals[way['outcome']] ?? Signal.none,
                ),
            ],
          ),
      ],
    );
  }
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
    regions: (context, subject) {
      final desk = OfficeDesk(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => desk.repository.brief(id),
          builder: (context, brief) =>
              PartsBelow([BriefHead(brief, desk: desk), BriefBody(brief, desk: desk)]),
        ),
      ];
    },
  );
}
