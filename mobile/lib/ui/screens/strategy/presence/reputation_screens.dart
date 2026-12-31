/// Public pages of others that name us. A fact, a possible issue and a question are told apart, each with the
/// strength of its signs, and nobody is accused, written to or asked to take anything down.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'presence_words.dart';

class ReputationScreen extends StatefulWidget {
  const ReputationScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<ReputationScreen> createState() => _ReputationScreenState();
}

class _ReputationScreenState extends State<ReputationScreen> {
  late final _link = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.reputation',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      _Mentions(
        PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject),
        start: _link.of(subject),
      ),
    ],
  );
}

class _Mentions extends StatefulWidget {
  const _Mentions(this.reader, {required this.start});

  final PresenceReader reader;
  final Map<String, String> start;

  @override
  State<_Mentions> createState() => _MentionsState();
}

class _MentionsState extends State<_Mentions> {
  /// What recurs and what was found in which month. It is of the whole company, whatever the list is narrowed
  /// to, and comes with the list.
  final _whole = ValueNotifier<Json>(const {});

  PresenceReader get _reader => widget.reader;

  @override
  void dispose() {
    _whole.dispose();
    super.dispose();
  }

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final answer = await _reader.repository.mentions(filters, page);
    if (mounted) _whole.value = mapOf(answer['meta']);

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    String t(String key) => presenceSays(context, 'mentions.$key');

    return PartsBelow([
      ListNote(t('subtitle')),
      if (_reader.mayManage)
        ActBar(
          first: actAsking(
            t('add'),
            title: t('addTitle'),
            body: t('addBody'),
            action: t('read'),
            done: t('added'),
            asks: (_) => [
              FormAsk.words('address', t('address'), hint: t('addressHint'), required: true),
            ],
            send: (said) async {
              await _reader.repository.nameAPage('${said['address']}');

              return null;
            },
          ),
        ),
      ValueListenableBuilder(
        valueListenable: _whole,
        builder: (context, meta, _) => _recurring(context, rowsOf(meta['recurring'])),
      ),
      CenterList(
        title: t('title'),
        search: presenceSays(context, 'words'),
        start: {...widget.start, 'q': ?widget.start['words']},
        ask: _ask,
        filters: [
          FormAsk.choice(
            'state',
            presenceSays(context, 'state'),
            wordsOf(context, 'mentions.', ['open', 'looked_at', 'set_aside']),
          ),
          FormAsk.choice('issue', t('issue'), [
            ('any', t('anyIssue'), null),
            ('none', t('noIssue'), null),
            ...wordsOf(context, 'mentions.issues.', issues),
          ]),
          FormAsk.choice(
            'kind',
            presenceSays(context, 'kind'),
            wordsOf(context, 'mentions.kinds.', mentionKinds),
          ),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? presenceSays(context, 'findings.noneSo') : t('none'),
        row: (one) => _row(context, one),
      ),
      ValueListenableBuilder(
        valueListenable: _whole,
        builder: (context, meta, _) => _months(context, rowsOf(meta['months'])),
      ),
    ]);
  }

  Widget _recurring(BuildContext context, List<Json> all) => all.isEmpty
      ? const SizedBox.shrink()
      : NoteBox(
          title: presenceSays(context, 'mentions.recurring'),
          lines: [
            for (final one in all)
              presenceSays(context, 'mentions.concernOn', {
                'label': codedOf(Strings.of(context), one),
                'pages': presenceCounts(context, 'mentions.pagesOf', one['pages']),
                'sites': presenceCounts(context, 'mentions.sitesOf', one['sites']),
              }),
          ],
        );

  Widget _months(BuildContext context, List<Json> months) {
    String t(String key) => presenceSays(context, 'mentions.$key');
    if (months.every((one) => (shareOf(one['pages']) ?? 0) == 0)) return const SizedBox.shrink();

    return Card(
      child: Folded(
        title: t('months'),
        children: [
          ListNote(t('monthsNote')),
          for (final one in months.reversed)
            RowTile(
              title: formatsOf(context).bucket('${one['month']}-01', 'month'),
              children: [
                Facts([
                  (t('found'), countOf(context, one['pages'])),
                  (t('toAsk'), countOf(context, one['to_ask'])),
                ]),
              ],
            ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final names = calledOf(strings, one['names'], one['called']);
    final issue = codedOf(strings, one['issue']);

    return RowTile(
      title: isolated('${one['title'] ?? one['host']}'),
      chips: [
        codedChip(context, one['nature'], signalOfNature),
        if (mapOf(one['state'])['value'] != 'open') codedChip(context, one['state'], signalOfState),
      ],
      lines: [
        [
          ?codedOf(strings, one['kind']),
          if (one['title'] != null) isolated('${one['host']}'),
        ].join('. '),
        if (issue != null) [issue, ?codedOf(strings, one['strength'])].join('. '),
        ratingOf(context, one['rating']),
        if (mapOrNull(one['price']) case final price?)
          if (figureOf(strings, price['amount'], price['currency']) case final amount?)
            presenceSays(context, 'mentions.price', {'price': amount}),
        if (namesOf(context, names) case final said?)
          presenceSays(context, 'called', {'names': said}),
        presenceSays(context, 'seenOnce', {'day': dayOf(context, one['last_seen_on'])}),
      ],
      onTap: _reader.tap(context, '/strategy/reputation?mention=${one['id']}'),
    );
  }
}
