/// Public pages of others that name us. A fact, a possible issue and a question are told apart, each with the
/// strength of its signs, and nobody is accused, written to or asked to take anything down.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/listing.dart';
import '../strategy_page.dart';
import 'mentions_drawn.dart';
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
    hasSides: true,
    regions: (context, subject) => [
      _Mentions(
        PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject),
        start: _link.of(subject),
      ),
    ],
  );
}

/// What comes with the list is of the whole company, whatever the list is narrowed to.
class _Mentions extends StatelessWidget {
  const _Mentions(this.reader, {required this.start});

  final PresenceReader reader;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    String t(String key) => presenceSays(context, 'mentions.$key');

    return CenterList(
      title: '',
      search: presenceSays(context, 'words'),
      start: {...start, 'q': ?start['words']},
      ask: reader.repository.mentions,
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
      counted: (context, total) => presenceCounts(context, 'mentions.pagesOf', total),
      firstStep: (context) => reader.mayManage ? ActBar(first: _name(context)) : null,
      stays: ({required isMissing}) =>
          isMissing && reader.mayManage ? ActBar(firm: false, first: _name(context)) : null,
      notes: (_) => [t('subtitle'), t('monthsNote')],
      row: (_) => const SizedBox.shrink(),
      leadsOverNone: true,
      leads: (context, rows, about) {
        final recurring = rowsOf(about.meta['recurring']);
        // The server puts what waits before everything else, so that the first row says whether anything does.
        final waiting = rows.where(waitsForALook).firstOrNull;
        final isWhole = about.filters.isEmpty;

        return PartsBelow(spacing: Space.two, [
          _leading(
            context,
            (grip) => SpokenOfUs(
              about.meta,
              nothingWaits: waiting == null && isWhole,
              nothingRecurs: recurring.isEmpty,
              act: reader.mayManage ? ActBar(first: _name(context), firm: waiting == null) : null,
              grip: grip,
            ),
            waiting == null
                ? null
                : (grip) =>
                      LookFirst(waiting, reader: reader, called: about.meta['called'], grip: grip),
            recurring.isEmpty ? about.line() : RecurringConcerns(recurring),
          ),
          if (recurring.isNotEmpty) about.line(),
          if (rows.isNotEmpty)
            MentionsByStanding(rows, reader: reader, called: about.meta['called'], led: waiting),
        ]);
      },
    );
  }

  /// What recurs, or else what narrows the list, stands under what waits, in a wide window under whichever ends higher.
  Widget _leading(
    BuildContext context,
    Widget Function(Cuts? grip) lead,
    Widget Function(Cuts? grip)? waiting,
    Widget beneath,
  ) => Gripping.isFor(context)
      ? Gripping(above: lead, below: waiting, beneath: [beneath])
      : PartsBelow(spacing: Space.two, [lead(null), ?waiting?.call(null), beneath]);

  PageAct _name(BuildContext context) {
    String t(String key) => presenceSays(context, 'mentions.$key');
    // The beginning of an address keeps its slashes at its end, in Arabic too.
    final addressHint = t('addressHint').replaceFirst('https://', isolated('https://'));

    return actAsking(
      t('add'),
      title: t('addTitle'),
      body: t('addBody'),
      action: t('read'),
      done: t('added'),
      asks: (_) => [FormAsk.words('address', t('address'), hint: addressHint, required: true)],
      send: (said) async {
        await reader.repository.nameAPage('${said['address']}');

        return null;
      },
    );
  }
}
