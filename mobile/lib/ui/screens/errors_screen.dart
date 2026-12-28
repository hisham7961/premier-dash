/// The fault explorer on the handset — V4-OPS.
///
/// The owner asked to see what is breaking. This reads THIS platform's own store rather than a
/// provider's API, so it answers when monitoring is off, was never configured, or the fault
/// predates it — and it shows a shape rather than a record, because the capturer removed
/// identifiers, figures, hostnames and names before the row was stored.
///
/// ## Why this screen is not read-only, when the Odoo one is
///
/// [OdooAccountsScreen] is read-only on a stated reason: a handset should not be the thing that
/// first sends a credential to a third party. That reason does not reach here. Triage changes a
/// state and a note on this platform's own row, contacts nothing outside, and is exactly the act
/// somebody performs while standing in a warehouse being told their screen is broken. Making them
/// wait until they are at a desk is how a live problem goes unacknowledged for a day.
///
/// Configuring a provider — a DSN, a token, what may leave the platform with a fault — stays on the
/// web for the Odoo screen's own reason. There is no integration screen here, and that is the
/// decision rather than the gap.
///
/// ## Two counts, and the second is the one that matters
///
/// "Open" is how much is broken. "Came back" is how much was declared fixed and has been seen
/// since — and a fault nobody is being told about is worse than one on a list. Both are computed by
/// the server over the whole store, not over the page: *is anything broken right now* is not a
/// question about the first fifty rows.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/platform_errors.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/work_health.dart';

class ErrorsScreen extends StatefulWidget {
  const ErrorsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<ErrorsScreen> createState() => _ErrorsScreenState();
}

class _ErrorsScreenState extends State<ErrorsScreen> {
  final GlobalKey<AsyncViewState<PlatformErrorList>> _view =
      GlobalKey<AsyncViewState<PlatformErrorList>>();

  PlatformErrorRepository get _repository => PlatformErrorRepository(widget.auth.api);

  /// Where the screen opens: the server's own name for "open or acknowledged". A list whose first
  /// screen is last year is a list nobody opens twice.
  String _state = 'open_ish';
  String _surface = '';

  /// How often the page was pulled down. The legal work is counted again with it, and not each time
  /// the faults are narrowed.
  int _pulled = 0;

  Future<PlatformErrorList> _load() => _repository.list(state: _state, surface: _surface);

  void _filter({String? state, String? surface}) {
    setState(() {
      if (state != null) _state = state;
      if (surface != null) _surface = surface;
    });
    _view.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('errors.title'))),
      body: AsyncView<PlatformErrorList>(
        key: _view,
        load: _load,
        builder: (context, list, state) => RefreshIndicator(
          onRefresh: () async {
            setState(() => _pulled += 1);
            await _view.currentState?.refresh();
          },
          child: ListView(
            padding: pageRoom(context),
            children: [
              _Counts(list: list),
              const SizedBox(height: 12),

              _Filters(
                state: _state,
                surface: _surface,
                states: list.states,
                surfaces: list.surfaces,
                onState: (value) => _filter(state: value),
                onSurface: (value) => _filter(surface: value),
              ),
              const SizedBox(height: 12),

              if (list.groups.isEmpty)
                StateBlock(
                  state: LoadState.empty,
                  title: strings('errors.empty'),
                  body: strings('errors.emptyBody'),
                )
              else
                ...list.groups.map(
                  (group) => Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: _FaultCard(
                      group: group,
                      states: list.states,
                      repository: _repository,
                      /*
                       * Hiding a control the server would refuse anyway. The decision is the
                       * server's: moving a fault to `ignored` is checked there, on every request,
                       * and this only keeps a button off a card that would answer 403.
                       */
                      canTriage: widget.auth.user?.can('admin.triage_errors') ?? false,
                      onChanged: () => _view.currentState?.refresh(),
                    ),
                  ),
                ),

              if (list.note != null) ...[
                const SizedBox(height: 6),
                ProseText(strings.isArabic ? (list.noteAr ?? list.note!) : list.note!),
              ],

              const SizedBox(height: 18),
              LegalWorkHealth(key: ValueKey(_pulled), auth: widget.auth),
            ],
          ),
        ),
      ),
    );
  }
}

/// How much is broken, and how much came back.
class _Counts extends StatelessWidget {
  const _Counts({required this.list});

  final PlatformErrorList list;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return SectionCard(
      title: strings('errors.now'),
      child: Wrap(
        spacing: 24,
        runSpacing: 12,
        children: [
          _Count(value: list.openTotal, label: strings('errors.openTotal')),
          _Count(
            value: list.regressedTotal,
            label: strings('errors.regressedTotal'),

            // Marked only when there is something to mark: a zero in red would read as a fault.
            tone: list.regressedTotal > 0 ? colors.negative : null,
          ),
        ],
      ),
    );
  }
}

class _Count extends StatelessWidget {
  const _Count({required this.value, required this.label, this.tone});

  final int value;
  final String label;
  final Color? tone;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          formats.count(value),
          style: TextStyle(
            fontSize: TypeStep.five,
            fontWeight: FontWeight.w500,
            color: tone ?? colors.text,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
        Text(
          label,
          style: TextStyle(fontSize: TypeStep.zero, color: colors.muted),
        ),
      ],
    );
  }
}

/// The two filters, as chips rather than as a sheet: there are two of them and both are short.
class _Filters extends StatelessWidget {
  const _Filters({
    required this.state,
    required this.surface,
    required this.states,
    required this.surfaces,
    required this.onState,
    required this.onSurface,
  });

  final String state;
  final String surface;
  final List<String> states;
  final List<String> surfaces;
  final void Function(String) onState;
  final void Function(String) onSurface;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SectionCard(
      title: strings('errors.show'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              for (final option in ['open_ish', ...states, 'any'])
                _Chip(
                  label: strings('errors.states.$option'),
                  selected: state == option,
                  onTap: () => onState(option),
                ),
            ],
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              _Chip(
                label: strings('app.all'),
                selected: surface.isEmpty,
                onTap: () => onSurface(''),
              ),
              for (final option in surfaces)
                _Chip(
                  label: strings('errors.surfaces.$option'),
                  selected: surface == option,
                  onTap: () => onSurface(option),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.pill),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
        decoration: BoxDecoration(
          color: selected ? colors.brand.withValues(alpha: 0.14) : Colors.transparent,
          borderRadius: BorderRadius.circular(Corner.pill),
          border: Border.all(color: selected ? colors.brand.withValues(alpha: 0.5) : colors.subtle),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: TypeStep.zero,
            fontWeight: selected ? FontWeight.w500 : FontWeight.w500,
            color: selected ? colors.brand : colors.text,
          ),
        ),
      ),
    );
  }
}

/// One fault, with its counts, its state and — where the reader may — its triage.
class _FaultCard extends StatefulWidget {
  const _FaultCard({
    required this.group,
    required this.states,
    required this.repository,
    required this.canTriage,
    required this.onChanged,
  });

  final PlatformErrorGroup group;
  final List<String> states;
  final PlatformErrorRepository repository;
  final bool canTriage;
  final VoidCallback onChanged;

  @override
  State<_FaultCard> createState() => _FaultCardState();
}

class _FaultCardState extends State<_FaultCard> {
  bool _busy = false;
  String? _problem;

  /// The state of a fault, as a word AND a colour — never a colour alone, because somebody
  /// colour-blind has to get the same answer. A fault that came back outranks the state it sits
  /// on: a group reading "resolved" while still breaking a screen is what this list exists to stop.
  (String, Color) _state(BuildContext context) {
    final colors = PremierColors.of(context);
    final strings = Strings.of(context);
    final group = widget.group;

    if (group.isRegressed) {
      return (strings('errors.states.regressed'), colors.negative);
    }

    return (
      strings('errors.states.${group.state}'),
      switch (group.state) {
        'open' => colors.negative,
        'acknowledged' => colors.warning,
        'resolved' => colors.positive,
        _ => colors.muted,
      },
    );
  }

  Future<void> _move(String next) async {
    final strings = Strings.of(context);

    /*
     * Asked for, not discovered. The server refuses `ignored` without a written reason — it is the
     * one move that silences something nobody has fixed — and learning that by refusal, on the one
     * destructive action on this card, is a worse way to meet the rule than being asked.
     */
    String? note;

    if (next == 'ignored') {
      note = await _askForAReason(context);
      if (note == null || note.trim().isEmpty) return;
    }

    setState(() {
      _busy = true;
      _problem = null;
    });

    try {
      await widget.repository.triage(widget.group.id, next, note: note?.trim());
      if (!mounted) return;
      widget.onChanged();
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(
        () => _problem = strings.or(
          'errors.problems.${error.code}',
          strings('errors.problems.request_failed'),
        ),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<String?> _askForAReason(BuildContext context) {
    final strings = Strings.of(context);
    final controller = TextEditingController();

    return showDialog<String>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(strings('errors.moves.ignored')),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            ProseText(strings('errors.noteHint')),
            const SizedBox(height: 10),
            TextField(
              controller: controller,
              autofocus: true,
              maxLength: 2000,
              maxLines: 3,
              decoration: InputDecoration(
                hintText: strings('errors.notePlaceholder'),
                border: const OutlineInputBorder(),
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: Text(strings('app.cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(controller.text),
            child: Text(strings('errors.moves.ignored')),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final group = widget.group;
    final (stateLabel, stateTone) = _state(context);

    return SectionCard(
      title: group.title,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 6,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StatusChip(stateLabel, tone: stateTone),
              StatusChip(strings('errors.surfaces.${group.surface}')),
            ],
          ),
          const SizedBox(height: 10),

          /*
             Both numbers, because forty occurrences by one person and forty by forty people are
             different problems with the same count — and the second needs somebody tonight.
          */
          FigureRow(
            start: Text(
              strings('errors.timesAndPeople', {
                'times': strings.plural('errors.times', group.occurrences),
                'people': strings.plural('errors.people', group.affectedUsers),
              }),
              style: TextStyle(
                fontSize: TypeStep.one,
                fontWeight: group.isWidespread ? FontWeight.w500 : FontWeight.w500,
                color: group.isWidespread ? colors.warning : colors.text,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
            end: Text(
              formats.dateTime(group.lastSeenAt),
              style: TextStyle(fontSize: TypeStep.zero, color: colors.muted),
            ),
          ),

          if (group.topFrame != null) ...[
            const SizedBox(height: 6),
            /*
             * An identifier reads left to right even inside an Arabic layout — but NOT in a named
             * monospace family. `pubspec.yaml` declares no fonts: the app takes the platform's own
             * face through `fontFamilyFallback`, and asking for `monospace` by name draws a row of
             * empty boxes on iOS. `kpi_labels_test` holds that, having caught three screens doing
             * it. A frame is marked by direction and a slashed zero instead.
             */
            Directionality(
              textDirection: TextDirection.ltr,
              child: Text(
                group.topFrame!,
                style: TextStyle(
                  fontSize: TypeStep.zero,
                  color: colors.muted,
                  fontFeatures: const [FontFeature.tabularFigures(), FontFeature.slashedZero()],
                ),
              ),
            ),
          ],

          if (group.stateNote != null) ...[
            const SizedBox(height: 8),
            ProseText('${strings('errors.stateNote')}: ${group.stateNote}'),
          ],

          if (_problem != null) ...[
            const SizedBox(height: 8),
            Text(
              _problem!,
              style: TextStyle(fontSize: TypeStep.zero, color: colors.negative),
            ),
          ],

          if (widget.canTriage) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final next in widget.states.where((s) => s != group.state))
                  OutlinedButton(
                    onPressed: _busy ? null : () => _move(next),
                    child: Text(strings('errors.moves.$next')),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
