/// What a person does something from in the Legal & Compliance Center: the sheet that asks for what
/// an act needs, the button that does it once, and why the server would not.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';

Formats formatsOf(BuildContext context) => Formats(Localizations.localeOf(context).languageCode);

/// Opens a record as a page of its own, over the one it was opened from.
Future<T?> openPage<T>(BuildContext context, Widget page) =>
    Navigator.of(context).push<T>(MaterialPageRoute<T>(builder: (_) => page));

void sayDone(BuildContext context, String words) =>
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(words)));

/// Why the server would not do something, as sentences for the person who asked. Never empty.
List<String> refusalsOf(Strings strings, ApiException cause) {
  if (cause.isOffline) return [strings('state.offlineBody')];

  final said = {for (final words in cause.details) strings.isArabic ? words.ar : words.en};
  if (said.isNotEmpty) return said.toList();

  final fields = {for (final messages in cause.errors.values) ...messages};
  if (fields.isNotEmpty) return fields.toList();

  return [strings(cause.isForbidden ? 'state.forbiddenBody' : 'state.errorBody')];
}

/// One thing a person does on a page: whether it is under way, and why it was not done.
mixin Acts<W extends StatefulWidget> on State<W> {
  bool busy = false;
  List<String> refusals = const [];

  /// The last refusal whole, for what a page can offer because of it.
  ApiException? refused;

  /// Runs it once, however often the button is pressed. True when it was done.
  Future<bool> act(Future<void> Function() work) async {
    if (busy) return false;

    setState(() {
      busy = true;
      refusals = const [];
      refused = null;
    });

    try {
      await work();

      return true;
    } on ApiException catch (cause) {
      if (mounted) {
        setState(() {
          refusals = refusalsOf(Strings.of(context), cause);
          refused = cause;
        });
      }

      return false;
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }
}

class RefusalNote extends StatelessWidget {
  const RefusalNote(this.reasons, {super.key});

  final List<String> reasons;

  @override
  Widget build(BuildContext context) {
    if (reasons.isEmpty) return const SizedBox.shrink();

    final colors = PremierColors.of(context);

    return Semantics(
      liveRegion: true,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(14, 11, 14, 12),
        decoration: BoxDecoration(
          color: colors.negative.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: colors.negative.withValues(alpha: 0.32)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            for (final reason in reasons)
              ProseText(
                reason,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: colors.text),
              ),
          ],
        ),
      ),
    );
  }
}

/// A sheet a person acts from, and what it answered with. Null when it was put away.
Future<T?> showSheet<T>(BuildContext context, Widget sheet) => showModalBottomSheet<T>(
  context: context,
  showDragHandle: true,
  isScrollControlled: true,
  useSafeArea: true,
  builder: (_) => sheet,
);

/// What will happen, the questions it needs answered, and the button that does it. A refusal is
/// shown over the button and what was written stays.
class ActSheet extends StatelessWidget {
  const ActSheet({
    super.key,
    required this.title,
    required this.action,
    required this.onDone,
    required this.busy,
    required this.refusals,
    this.body,
    this.children = const [],
    this.danger = false,
    this.other,
    this.doing,
  });

  final String title;
  final String? body;
  final String action;

  /// Said while it is under way, where that takes longer than a moment.
  final String? doing;

  /// Null while there is not enough to go on.
  final VoidCallback? onDone;
  final bool busy;
  final List<String> refusals;
  final List<Widget> children;

  /// What it does is not undone by doing something else afterwards.
  final bool danger;

  /// A second way to answer, under the first.
  final Widget? other;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      child: ListView(
        shrinkWrap: true,
        padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
        children: [
          Text(title, style: theme.textTheme.titleLarge),
          if (body case final words?) ...[
            const SizedBox(height: 4),
            ProseText(words, style: theme.textTheme.bodyMedium),
          ],
          const SizedBox(height: 16),
          for (final child in children) ...[child, const SizedBox(height: 12)],
          if (refusals.isNotEmpty) ...[RefusalNote(refusals), const SizedBox(height: 12)],
          if (doing case final words? when busy) ...[
            const LinearProgressIndicator(),
            const SizedBox(height: 6),
            Text(words, style: theme.textTheme.bodySmall),
            const SizedBox(height: 12),
          ],
          FilledButton(
            style: danger
                ? FilledButton.styleFrom(
                    backgroundColor: theme.colorScheme.error,
                    foregroundColor: theme.colorScheme.onError,
                  )
                : null,
            onPressed: busy ? null : onDone,
            child: Text(action, textAlign: TextAlign.center),
          ),
          if (other case final second?) ...[const SizedBox(height: 8), second],
          const SizedBox(height: 4),
          TextButton(
            onPressed: busy ? null : () => Navigator.of(context).pop(),
            child: Text(strings('app.cancel')),
          ),
        ],
      ),
    );
  }
}

// ─── What a form asks for ───

/// A field that opens something to choose from, drawn like the ones that are typed in.
class PressField extends StatelessWidget {
  const PressField({
    super.key,
    required this.label,
    required this.value,
    required this.onTap,
    this.hint,
    this.error,
    this.icon = Icons.expand_more_rounded,
    this.onClear,
  });

  final String label;

  /// What was chosen, or null while nothing is.
  final String? value;
  final VoidCallback? onTap;
  final String? hint;
  final String? error;
  final IconData icon;

  /// Null where an answer cannot be taken back.
  final VoidCallback? onClear;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Semantics(
      button: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: InputDecorator(
          isEmpty: value == null,
          decoration: InputDecoration(
            labelText: label,
            helperText: switch (hint) {
              null => null,
              final words => strings.isArabic ? isolateFiguresInProse(words) : words,
            },
            helperMaxLines: 6,
            errorText: error,
            errorMaxLines: 4,
            suffixIcon: value == null || onClear == null
                ? Icon(icon, size: 20)
                : IconButton(
                    icon: const Icon(Icons.close_rounded, size: 18),
                    tooltip: strings('app.clear'),
                    onPressed: onClear,
                  ),
          ),
          child: switch (value) {
            null => null,
            final words => Text(words, style: Theme.of(context).textTheme.bodyLarge),
          },
        ),
      ),
    );
  }
}

/// `2026-07-15`, the day a calendar gave.
String isoDay(DateTime day) =>
    '${day.year.toString().padLeft(4, '0')}-'
    '${day.month.toString().padLeft(2, '0')}-'
    '${day.day.toString().padLeft(2, '0')}';

/// A day, chosen from a calendar. It can be left empty unless it is [required].
class DayField extends StatelessWidget {
  const DayField({
    super.key,
    required this.label,
    required this.value,
    required this.onChanged,
    this.hint,
    this.error,
    this.required = false,
    this.from,
    this.to,
  });

  final String label;

  /// `2026-07-15`, or null while no day is chosen.
  final String? value;
  final ValueChanged<String?> onChanged;
  final String? hint;
  final String? error;
  final bool required;

  /// The first and the last day that make sense for it. A paper can be older than anybody here and
  /// can run for a generation.
  final DateTime? from;
  final DateTime? to;

  Future<void> _choose(BuildContext context) async {
    final today = Formats.toBusiness(DateTime.now());
    final here = DateTime.utc(today.year, today.month, today.day);
    final first = from ?? DateTime.utc(1950);
    final last = to ?? DateTime.utc(here.year + 60, 12, 31);
    final chosen = DateTime.tryParse('${value ?? ''}T00:00:00Z');
    final opened = [chosen, here, first].firstWhere(
      (day) => day != null && !day.isBefore(first) && !day.isAfter(last),
      orElse: () => first,
    );

    final day = await showDatePicker(
      context: context,
      initialDate: opened,
      firstDate: first,
      lastDate: last,
    );

    if (day != null) onChanged(isoDay(day));
  }

  @override
  Widget build(BuildContext context) => PressField(
    label: label,
    value: value == null ? null : formatsOf(context).date(value),
    hint: hint,
    error: error,
    icon: Icons.calendar_today_rounded,
    onTap: () => _choose(context),
    onClear: required ? null : () => onChanged(null),
  );
}

/// Words, written in whichever direction they turn out to run.
class WordsField extends StatefulWidget {
  const WordsField({
    super.key,
    required this.label,
    required this.onChanged,
    this.value = '',
    this.hint,
    this.error,
    this.lines = 1,
    this.number = false,
  });

  final String label;

  /// What it opens with. What is written afterwards is the field's own.
  final String value;
  final ValueChanged<String> onChanged;
  final String? hint;
  final String? error;
  final int lines;
  final bool number;

  @override
  State<WordsField> createState() => _WordsFieldState();
}

class _WordsFieldState extends State<WordsField> {
  late final _words = TextEditingController(text: widget.value);

  @override
  void dispose() {
    _words.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ValueListenableBuilder(
    valueListenable: _words,
    builder: (context, written, _) => TextField(
      controller: _words,
      onChanged: widget.onChanged,
      minLines: widget.lines,
      maxLines: widget.lines == 1 ? 1 : widget.lines + 6,
      keyboardType: widget.number
          ? const TextInputType.numberWithOptions(decimal: true)
          : widget.lines == 1
          ? null
          : TextInputType.multiline,
      textDirection: written.text.trim().isEmpty ? null : directionOf(written.text),
      decoration: InputDecoration(
        labelText: widget.label,
        alignLabelWithHint: widget.lines > 1,
        helperText: widget.hint,
        helperMaxLines: 6,
        errorText: widget.error,
        errorMaxLines: 4,
      ),
    ),
  );
}

/// One of several things, from a list too long or too wordy for a menu.
class ChoiceField extends StatelessWidget {
  const ChoiceField({
    super.key,
    required this.label,
    required this.value,
    required this.choices,
    required this.onChanged,
    this.hint,
    this.error,
    this.required = false,
  });

  final String label;
  final String? value;

  /// Each with its name and, where a name does not tell it from the others, a line that does.
  final List<(String, String, String?)> choices;
  final ValueChanged<String?> onChanged;
  final String? hint;
  final String? error;
  final bool required;

  @override
  Widget build(BuildContext context) => PressField(
    label: label,
    value: [
      for (final (key, name, _) in choices)
        if (key == value) name,
    ].firstOrNull,
    hint: hint,
    error: error,
    onTap: choices.isEmpty
        ? null
        : () async {
            final chosen = await showChoiceSheet<String>(
              context,
              title: label,
              value: value,
              choices: choices,
            );
            if (chosen != null) onChanged(chosen);
          },
    onClear: required ? null : () => onChanged(null),
  );
}
