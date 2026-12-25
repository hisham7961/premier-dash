/// What an answer offers to make: a file, the first draft of a contract, or a draft in the strategic center. Nothing is made until the
/// reader presses, and then it is their own request, checked like any other. A file is kept in their
/// export history, and a draft opens on its page.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart' show engagementsOf;
import 'legal_links.dart';
import 'paper_pieces.dart';

class AnswerOffer extends StatefulWidget {
  const AnswerOffer(this.offer, {super.key, required this.auth, required this.filters, this.turn});

  /// An `offer` block of an answer.
  final Json offer;
  final AuthController auth;
  final FiltersController filters;

  /// The answer it stands in. The same offer in another answer is another one.
  final int? turn;

  @override
  State<AnswerOffer> createState() => _AnswerOfferState();
}

class _AnswerOfferState extends State<AnswerOffer> with Acts, AutomaticKeepAliveClientMixin {
  bool _made = false;

  /// What came of it, and what is on its way, stays while the conversation is scrolled.
  @override
  bool get wantKeepAlive => busy || _made || _drafted != null || refusals.isNotEmpty;

  /// Where the draft this offer made stands. It is not made a second time: the answer itself says where it is,
  /// also on another device.
  String? get _drafted => widget.filters.drafted[_key] ?? widget.offer['made'] as String?;

  late final _key = '${widget.turn} ${widget.offer['path']} ${jsonEncode(_asked)}';

  /// The things that are made this way, and whose they are. Any other address is not called.
  late final _address = const [
    r'^/legal/entities/(\d+)/(advisor-packs|contract-texts)$',
    r'^/strategy/companies/(\d+)/(plans|opportunities|decisions)$',
  ].map((address) => RegExp(address).firstMatch('${widget.offer['path']}')).nonNulls.firstOrNull;

  /// Where a draft opens once it is made. Null for a file.
  String? get _opensAt => const {
    'plans': '/strategy/plans',
    'opportunities': '/strategy/pipeline',
    'decisions': '/strategy/decisions',
    'contract-texts': '/legal/documents/contracts',
  }[_address?[2]];

  Json get _asked => mapOf(widget.offer['parameters']);

  Future<void> Function()? _open(BuildContext context) =>
      legalLink(context, _drafted, auth: widget.auth, filters: widget.filters);

  Future<void> _draft(int entity) async {
    final said = Strings.of(context)('strategy.cso.phone.drafted');
    final done = await act(() async {
      // The answer it was offered in goes with it: the server makes one draft of one offer.
      final asked = {..._asked, 'offered_in': ?widget.turn};
      final Json draft;
      if (_address![2] == 'contract-texts') {
        final desk = Desk(auth: widget.auth, filters: widget.filters, entity: {'id': entity});
        draft = await desk.papers.beginContract(asked);
      } else {
        final desk = StrategyDesk.ofCompany(widget.auth.api, entity);
        draft = mapOf((await desk.post(_address[2]!, asked))['data']);
      }
      widget.filters.drafted[_key] = '$_opensAt/${draft['id']}?entity=$entity';
    });
    if (!done || !mounted) return;

    sayDone(context, said);
    await _open(context)?.call();
  }

  Future<void> _make(int entity) async {
    final desk = Desk(auth: widget.auth, filters: widget.filters, entity: {'id': entity});
    final failed = Strings.of(context)('assistant.offer.failed');
    String? token;

    final done = await act(() async {
      final made = await engagementsOf(desk).makePack(_asked);
      token = Uri.parse('${made['download_url'] ?? ''}').pathSegments.lastOrNull;
      if (token == null || !mounted) return;

      await shareFile(context, desk, '/exports/download/$token', 'advisor-pack.${made['format']}');
    });
    if (!mounted) return;
    setState(() {
      _made = done && token != null;
      if (done && token == null) refusals = [failed];
    });
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final entity = int.tryParse(_address?[1] ?? '');
    if (entity == null) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final formats = formatsOf(context);
    final offer = widget.offer;
    final (from, to) = (_asked['from'], _asked['to']);
    final about = '${offer['about'] ?? ''}';

    return Container(
      margin: const EdgeInsets.symmetric(vertical: 6),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: theme.colorScheme.surfaceContainerHighest,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: PremierColors.of(context).subtle.withValues(alpha: 0.4)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            strings(_drafted == null ? 'assistant.offer.kicker' : 'assistant.offer.drafted'),
            style: small,
          ),
          Text(saidOf(strings, offer['label']) ?? '', style: theme.textTheme.titleMedium),
          if (about.isNotEmpty) Text(isolated(about), style: small),
          if (from is String && to is String)
            ProseText(
              strings('assistant.offer.period', {
                'from': named(formats.date(from)),
                'to': named(formats.date(to)),
              }),
              style: small,
            ),
          const SizedBox(height: 8),
          for (final part in listOf(offer['holds']))
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 4, bottom: 3),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('•  ', style: theme.textTheme.bodyMedium),
                  Expanded(
                    child: ProseText(
                      saidOf(strings, part) ?? '',
                      style: theme.textTheme.bodyMedium,
                    ),
                  ),
                ],
              ),
            ),
          const SizedBox(height: 8),
          if (offer['can_make'] != true)
            ProseText(saidOf(strings, offer['why_not']) ?? '', style: theme.textTheme.bodyMedium)
          else if (_drafted != null)
            _open(context) == null
                ? ProseText(strings('strategy.cso.phone.drafted'))
                : LinkText(strings('strategy.cso.phone.openDraft'), onTap: _open(context))
          else
            Wrap(
              spacing: 12,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                OutlinedButton(
                  style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
                  onPressed: busy ? null : () => _opensAt == null ? _make(entity) : _draft(entity),
                  child: busy
                      ? const PressedMark()
                      : Text(
                          strings(switch (_address?[2]) {
                            'advisor-packs' => 'assistant.offer.make',
                            'contract-texts' => 'legal.contractText.begin.draftDo',
                            _ => 'assistant.offer.draft',
                          }),
                        ),
                ),
                if (_made)
                  Semantics(
                    liveRegion: true,
                    child: Text(strings('assistant.offer.made'), style: theme.textTheme.bodyMedium),
                  ),
              ],
            ),
          if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
        ],
      ),
    );
  }
}
