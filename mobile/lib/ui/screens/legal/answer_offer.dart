/// What an answer offers to make: a file, the first draft of a contract, a draft in the strategic center, or work for the
/// AI employee that is spoken with. Nothing is made until the reader presses, and then it is their own request, checked like any other. A file is kept in their
/// export history, and a draft opens on its page.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../data/workforce/workforce_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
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
    r'^/workforce/offices/(\d+)/employees/(\d+)/work$',
  ].map((address) => RegExp(address).firstMatch('${widget.offer['path']}')).nonNulls.firstOrNull;

  /// Where a draft opens once it is made. Null for a file.
  String? get _opensAt => const {
    'plans': '/strategy/plans',
    'opportunities': '/strategy/pipeline',
    'decisions': '/strategy/decisions',
    'contract-texts': '/legal/documents/contracts',
  }[_address?[2]];

  /// The AI employee this is work for.
  int? get _employee =>
      '${widget.offer['path']}'.startsWith('/workforce/') ? int.tryParse(_address?[2] ?? '') : null;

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

  /// Gives it as work. The talk goes on, and the work opens from here.
  Future<void> _give(int office, int employee) async {
    final said = Strings.of(context)('assistant.offer.given');
    final done = await act(() async {
      final given = await WorkforceDesk.ofOffice(
        widget.auth.api,
        office,
      ).post('employees/$employee/work', {..._asked, 'offered_in': ?widget.turn});
      widget.filters.drafted[_key] = '${mapOf(given['data'])['to']}';
    });
    if (done && mounted) sayDone(context, said);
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
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final formats = formatsOf(context);
    final offer = widget.offer;
    final (from, to) = (_asked['from'], _asked['to']);
    final about = '${offer['about'] ?? ''}';
    final isWork = _employee != null;
    final holds = [for (final part in listOf(offer['holds'])) ?saidOf(strings, part)];
    final open = _drafted == null ? null : _open(context);

    // A line and no box: what is offered belongs to the answer it stands in, and several of them are read as a list.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Divider(height: 1),
        const SizedBox(height: Space.three),
        // One that this reader may not make is not said to be made for them: its name stands with the reason alone.
        if (_drafted == null) ...[
          if (offer['can_make'] != false)
            Text(
              strings(isWork ? 'assistant.offer.asWork' : 'assistant.offer.kicker'),
              style: quiet,
            ),
        ] else
          NewsMark(
            strings(isWork ? 'assistant.offer.given' : 'assistant.offer.drafted'),
            news: News.good,
            isQuiet: true,
          ),
        Text(
          isWork ? isolated('${_asked['question'] ?? ''}') : saidOf(strings, offer['label']) ?? '',
          style: context.type.titleMedium,
        ),
        if (about.isNotEmpty) Text(isolated(about), style: quiet),
        if (from is String && to is String)
          ProseText(
            strings('assistant.offer.period', {
              'from': named(formats.date(from)),
              'to': named(formats.date(to)),
            }),
            style: quiet,
          ),
        if (holds.isNotEmpty) ...[
          const SizedBox(height: Space.two),
          for (final part in holds)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.one),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  ExcludeSemantics(child: Text('•', style: quiet)),
                  Expanded(child: ProseText(part, style: context.type.bodyMedium)),
                ],
              ),
            ),
        ],
        const SizedBox(height: Space.two),
        if (offer['can_make'] != true)
          ProseText(saidOf(strings, offer['why_not']) ?? '', style: quiet)
        else if (_drafted != null)
          // Where the act stood its result is opened. A reader to whom that page is closed has read above that it is made.
          open == null
              ? const SizedBox.shrink()
              : Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    strings(isWork ? 'assistant.offer.openWork' : 'strategy.cso.phone.openDraft'),
                    after: Signs.goOn,
                    onPressed: open,
                  ),
                )
        else
          Wrap(
            spacing: Space.three,
            runSpacing: Space.two,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Act(
                strings(switch (_address?[2]) {
                  // It says that it is asked for, and not once more what can be asked for.
                  _ when busy => 'assistant.offer.underWay',
                  _ when isWork => 'assistant.offer.giveWork',
                  'advisor-packs' => 'assistant.offer.make',
                  'contract-texts' => 'legal.contractText.begin.draftDo',
                  _ => 'assistant.offer.draft',
                }),
                isUnderWay: busy,
                onPressed: () => switch (_employee) {
                  final employee? => _give(entity, employee),
                  _ when _opensAt == null => _make(entity),
                  _ => _draft(entity),
                },
              ),
              if (_made)
                Semantics(
                  liveRegion: true,
                  child: NewsMark(
                    strings('assistant.offer.made'),
                    news: News.good,
                    isQuiet: true,
                    size: TypeStep.one,
                  ),
                ),
            ],
          ),
        if (refusals.isNotEmpty) ...[const SizedBox(height: Space.two), RefusalNote(refusals)],
        const SizedBox(height: Space.two),
      ],
    );
  }
}
