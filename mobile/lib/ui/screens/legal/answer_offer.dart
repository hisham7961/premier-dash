/// What an answer offers to make: a file, or the first draft of a contract. Nothing is made until the
/// reader presses, and then it is their own request, checked like any other. A file is kept in their
/// export history, and a draft opens on its page.
library;

import 'package:material_ui/material_ui.dart';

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
  const AnswerOffer(this.offer, {super.key, required this.auth, required this.filters});

  /// An `offer` block of an answer.
  final Json offer;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<AnswerOffer> createState() => _AnswerOfferState();
}

class _AnswerOfferState extends State<AnswerOffer> with Acts {
  bool _made = false;

  /// The two things that are made this way, and whose they are. Any other address is not called.
  late final _address = RegExp(r'^/legal/entities/(\d+)/(advisor-packs|contract-texts)$')
      .firstMatch('${widget.offer['path']}');

  bool get _isDraft => _address?[2] == 'contract-texts';

  Json get _asked => mapOf(widget.offer['parameters']);

  Future<void> _begin(int entity) async {
    final desk = Desk(auth: widget.auth, filters: widget.filters, entity: {'id': entity});
    Json draft = const {};
    final done = await act(() async => draft = await desk.papers.beginContract(_asked));
    if (!done || !mounted) return;

    await legalLink(
      context,
      '/legal/documents/contracts/${draft['id']}?entity=$entity',
      auth: widget.auth,
      filters: widget.filters,
    )?.call();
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
          Text(strings('assistant.offer.kicker'), style: small),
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
          else
            Wrap(
              spacing: 12,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                OutlinedButton(
                  style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
                  onPressed: busy ? null : () => _isDraft ? _begin(entity) : _make(entity),
                  child: busy
                      ? const PressedMark()
                      : Text(
                          _isDraft
                              ? strings('legal.contractText.begin.draftDo')
                              : strings('assistant.offer.make'),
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
