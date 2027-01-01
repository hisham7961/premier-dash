/// What a person does something from in the Legal & Compliance Center: the sheet that asks for what
/// an act needs, the button that does it once, and why the server would not.
library;

import 'dart:math' as math;

import 'package:flutter/services.dart' show FilteringTextInputFormatter;
import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/file_source.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/office_time.dart';
import '../../widgets/primitives.dart';

export '../../kit/passage.dart' show openPage;

Formats formatsOf(BuildContext context) =>
    Formats(Localizations.localeOf(context).languageCode, clock: OfficeTime.of(context));

/// What tells one linked record from another: its number, or the day it falls on.
String? besides(BuildContext context, Object? detail) => switch (detail) {
  final String day when RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(day) => formatsOf(
    context,
  ).date(day),
  _ => detail as String?,
};

void sayDone(BuildContext context, String words) =>
    // What an act before this one said is over: its words would hold these back for as long as they stand.
    ScaffoldMessenger.of(context)
      ..clearSnackBars()
      ..showSnackBar(SnackBar(content: Text(words)));

Color? toneColor(BuildContext context, Urgency? tone) {
  final colors = PremierColors.of(context);

  return switch (tone) {
    Urgency.danger => colors.negative,
    Urgency.warning => colors.warning,
    Urgency.info => colors.info,
    null => null,
  };
}

/// Why the server would not do something, as sentences for the person who asked. Never empty.
///
/// It answers in one of five shapes: a sentence for each problem in both languages, the reason of
/// the policy that stopped it, the name of each problem, which `legal.problem` has the words for, a
/// line for each field it would not take, already in the reader's language, or one message in both.
List<String> refusalsOf(Strings strings, ApiException cause) {
  if (cause.isOffline) return [strings('legal.frame.refusedOffline')];

  final said = {
    for (final words in cause.details) strings.isArabic ? words.ar : words.en,
    for (final words in rowsOf(cause.payload['refusals']))
      ?inLanguage(strings, words['en'], words['ar']),
    for (final words in rowsOf(cause.payload['reasons']))
      ?inLanguage(strings, words['text'], words['text_ar']),
  };
  if (said.isNotEmpty) return said.toList();

  if (cause.payload['guardrail'] case {
    'reason_en': final Object? en,
    'reason_ar': final Object? ar,
  }) {
    return [?inLanguage(strings, en, ar)];
  }

  final known = {
    for (final problem in cause.problems)
      strings.or(
        'legal.problem.$problem',
        strings.or('legal.problem.${problem.split(':').first}', ''),
      ),
  }..remove('');
  if (known.isNotEmpty) return known.toList();

  // Ahead of the message, which repeats the first of these and only counts the others.
  final fields = {for (final messages in cause.errors.values) ...messages};
  if (fields.isNotEmpty) return fields.toList();

  if (cause.payload['message_ar'] != null) {
    return [?inLanguage(strings, cause.payload['message'], cause.payload['message_ar'])];
  }

  return [
    strings(cause.isForbidden ? 'legal.frame.refusedForbidden' : 'legal.frame.refusedUnknown'),
  ];
}

/// Which of the reasons of a refusal belong to one box of a form, by the name of the box: a line for each field
/// the server would not take, and what a problem is about where the form says so in [boxes].
Map<String, String> refusedAt(Strings strings, ApiException cause, Map<String, String> boxes) {
  final at = <String, Set<String>>{};
  for (final MapEntry(:key, :value) in cause.errors.entries) {
    // `knows.0.en` is about the box of all of them.
    final box = [
      boxes[key],
      ...key.split('.').map((part) => boxes[part]).nonNulls,
      key.split('.').first,
    ].nonNulls.first;
    (at[box] ??= {}).addAll(value);
  }
  for (final said in rowsOf(cause.payload['details'])) {
    final code = '${said['code']}';
    final box = boxes[code] ?? boxes[code.split(':').first];
    final words = inLanguage(strings, said['en'], said['ar']);
    if (box != null && words != null) (at[box] ??= {}).add(words);
  }

  return {for (final MapEntry(:key, :value) in at.entries) key: value.join(' ')};
}

/// One thing a person does on a page: whether it is under way, and why it was not done.
mixin Acts<W extends StatefulWidget> on State<W> {
  bool busy = false;
  List<String> refusals = const [];

  /// The last refusal whole, for what a page can offer because of it.
  ApiException? refused;

  /// In what words it is said, for a page that has better ones for a refusal of its own.
  List<String> explain(ApiException cause) => refusalsOf(Strings.of(context), cause);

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
    } catch (thrown) {
      final cause = refusalIn(thrown);
      if (cause == null) rethrow;
      if (mounted) {
        setState(() {
          refusals = explain(cause);
          refused = cause;
        });
      }

      return false;
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }
}

/// A page something is written on. While what was [changed] is not saved, leaving it asks first.
class AsksBeforeLeaving extends StatelessWidget {
  const AsksBeforeLeaving({super.key, required this.changed, required this.child});

  final bool changed;
  final Widget child;

  Future<void> _ask(BuildContext context) async {
    final leaves = await askToLeave(context);

    // Not by the way back, which would ask again.
    if (leaves && context.mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) => PopScope<Object>(
    canPop: !changed,
    onPopInvokedWithResult: (left, _) {
      if (!left) _ask(context);
    },
    child: child,
  );
}

/// Words that change how the rest of a page is read, or say why something was not done.
class NoteBox extends StatelessWidget {
  const NoteBox({super.key, this.tone, this.title, this.lines = const [], this.action});

  final Urgency? tone;
  final String? title;
  final List<String> lines;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final news = switch (tone) {
      Urgency.danger => News.critical,
      Urgency.warning => News.watch,
      _ => News.calm,
    };

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(16, 13, 16, 14),
      decoration: BoxDecoration(
        color: Ground.raised(context),
        borderRadius: BorderRadius.circular(Ground.isUnder(context) ? Corner.inner : 22),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          if (news.sign case final sign?)
            Padding(
              padding: const EdgeInsets.only(top: 1),
              child: Icon(sign, size: 18, color: news.of(shades)),
            ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                if (title case final words?) ProseText(words, style: context.type.titleSmall),
                for (final line in lines)
                  ProseText(line, style: context.type.bodyMedium?.copyWith(color: shades.text)),
                ?action,
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class RefusalNote extends StatelessWidget {
  const RefusalNote(this.reasons, {super.key});

  final List<String> reasons;

  @override
  Widget build(BuildContext context) => reasons.isEmpty
      ? const SizedBox.shrink()
      : Semantics(
          liveRegion: true,
          child: NoteBox(tone: Urgency.danger, lines: reasons),
        );
}

/// Something that takes longer than a moment, while it does: what is being done in words, and under them a bar in the
/// hue of what runs. How far it is nobody knows, so the bar names no share; where the reader wants less movement the
/// words stand alone.
class UnderWay extends StatelessWidget {
  const UnderWay(this.doing, {super.key});

  final String doing;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(doing, style: context.type.labelLarge),
        if (!MediaQuery.disableAnimationsOf(context))
          ExcludeSemantics(child: LinearProgressIndicator(color: context.hues.aqua.hue)),
      ],
    ),
  );
}

/// A sheet a person acts from, and what it answered with. Null when it was put away.
Future<T?> showSheet<T>(BuildContext context, Widget sheet) => openBareSheet<T>(
  context: context,
  showDragHandle: true,
  isScrollControlled: true,
  useSafeArea: true,
  builder: (_) => Ground(isSheet: true, child: sheet),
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
    this.about,
    this.body,
    this.children = const [],
    this.danger = false,
    this.other,
    this.doing,
    this.follows,
  });

  final String title;

  /// What it is done to, by name: the row it was opened from lies under the sheet.
  final String? about;
  final String? body;
  final String action;

  /// Said while it is under way, where that takes longer than a moment.
  final String? doing;

  /// What the press does, said beside it.
  final String? follows;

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

    final high = MediaQuery.sizeOf(context).height * 0.88 - MediaQuery.viewInsetsOf(context).bottom;

    return AboveKeys(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: high),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Flexible(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, Space.four),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(title, style: theme.textTheme.titleLarge),
                    if (about case final what?) ...[
                      const SizedBox(height: Space.one),
                      ProseText(
                        what,
                        style: theme.textTheme.titleSmall?.copyWith(color: context.shades.text2),
                      ),
                    ],
                    if (body case final words?) ...[
                      const SizedBox(height: Space.one),
                      ProseText(words, style: theme.textTheme.bodyMedium),
                    ],
                    if (children.isNotEmpty) const SizedBox(height: Space.four),
                    for (final (at, child) in children.indexed) ...[
                      if (at > 0) const SizedBox(height: Space.three),
                      child,
                    ],
                  ],
                ),
              ),
            ),
            // What it does stands under the thumb however long the questions are, and what was refused over it.
            ConstrainedBox(
              constraints: BoxConstraints(maxHeight: high * 0.55),
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(20, Space.two, 20, Space.four),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    if (refusals.isNotEmpty) RefusalNote(refusals),
                    if (doing case final words? when busy) UnderWay(words),
                    if (follows case final words? when !busy || doing == null)
                      ProseText(
                        words,
                        style: theme.textTheme.bodyMedium?.copyWith(color: context.shades.text2),
                      ),
                    Row(
                      spacing: Space.two,
                      children: [
                        Act(
                          strings('app.cancel'),
                          kind: ActKind.plain,
                          onPressed: busy ? null : () => Navigator.of(context).pop(),
                        ),
                        Expanded(
                          child: FilledButton(
                            style: danger
                                ? FilledButton.styleFrom(
                                    backgroundColor: theme.colorScheme.error,
                                    foregroundColor: theme.colorScheme.onError,
                                  )
                                : null,
                            onPressed: busy ? null : onDone,
                            child: Text(action, textAlign: TextAlign.center),
                          ),
                        ),
                      ],
                    ),
                    ?other,
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// ─── What a form asks for ───

/// Where the name of a field goes when the field is empty.
enum _NameGoes { inside, onEdge, above }

/// In the field a name longer than it would be cut. On its edge there is a third more room. One that is longer still, and
/// any for somebody whose text is large, is written over the field, on as many lines as it takes.
_NameGoes _nameGoes(BuildContext context, String label, double room) {
  if (_NamesOver.of(context) != null) return _NameGoes.above;

  final scaler = MediaQuery.textScalerOf(context);
  final line = TextPainter(
    text: TextSpan(text: label, style: Theme.of(context).textTheme.bodyLarge),
    textDirection: Directionality.of(context),
    textScaler: scaler,
  )..layout();
  final width = line.width;
  line.dispose();

  // The room the field keeps free at its two ends, and the sign at one of them.
  if (width <= room - 84) return _NameGoes.inside;

  return scaler.scale(16) < 18 && width * 0.75 <= room - 48 ? _NameGoes.onEdge : _NameGoes.above;
}

/// Everything in it has its name over its field, in a room as high as the longest of the names takes.
class _NamesOver extends InheritedWidget {
  const _NamesOver({required this.high, required super.child});

  final double high;

  static double? of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_NamesOver>()?.high;

  @override
  bool updateShouldNotify(_NamesOver old) => high != old.high;
}

/// How high a name stands over a field [wide].
double _nameHigh(BuildContext context, String label, double wide) {
  final line = TextPainter(
    text: TextSpan(text: label, style: Theme.of(context).textTheme.labelLarge),
    textDirection: Directionality.of(context),
    textScaler: MediaQuery.textScalerOf(context),
  )..layout(maxWidth: wide);
  final high = line.height;
  line.dispose();

  return high;
}

/// Fields of one question on one line, each `(name, share of the line, field)`. Where one of them has no room for its
/// name, all of them stand under theirs: their boxes keep one line.
class FieldsBeside extends StatelessWidget {
  const FieldsBeside(this.fields, {super.key});

  final List<(String, int, Widget)> fields;

  static const _between = Space.two;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final shares = fields.fold(0, (sum, one) => sum + one.$2);
      final free = room.maxWidth - _between * (fields.length - 1);
      final line = Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: _between,
        children: [for (final (_, share, field) in fields) Expanded(flex: share, child: field)],
      );

      return fields.any(
            (one) => _nameGoes(context, one.$1, free * one.$2 / shares) == _NameGoes.above,
          )
          ? _NamesOver(
              high: fields
                  .map((one) => _nameHigh(context, one.$1, free * one.$2 / shares))
                  .reduce(math.max),
              child: line,
            )
          : line;
    },
  );
}

/// A field under its name. The field itself still says it to somebody who listens, and pressing the
/// name does what pressing the field does.
Widget _under(BuildContext context, String label, Widget field, {VoidCallback? onTap}) => Column(
  crossAxisAlignment: CrossAxisAlignment.stretch,
  spacing: 4,
  children: [
    ExcludeSemantics(
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: ConstrainedBox(
          constraints: BoxConstraints(minHeight: _NamesOver.of(context) ?? 0),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.end,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            mainAxisSize: MainAxisSize.min,
            children: [Text(label, style: Theme.of(context).textTheme.labelLarge)],
          ),
        ),
      ),
    ),
    field,
  ],
);

/// A field that opens something to choose from, drawn like the ones that are typed in.
class PressField extends StatelessWidget {
  const PressField({
    super.key,
    required this.label,
    required this.value,
    required this.onTap,
    this.hint,
    this.error,
    this.icon = Signs.down,
    this.onClear,
    this.isNamedOver = false,
  });

  final String label;

  /// Its name stands over it, as beside a `NamedField`, and the empty field asks for a choice.
  final bool isNamedOver;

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
    return LayoutBuilder(
      builder: (context, room) =>
          _drawn(context, isNamedOver ? _NameGoes.above : _nameGoes(context, label, room.maxWidth)),
    );
  }

  Widget _drawn(BuildContext context, _NameGoes name) {
    final strings = Strings.of(context);
    final isOver = name == _NameGoes.above;
    final field = Semantics(
      button: true,
      label: isOver ? label : null,
      child: InkWell(
        borderRadius: BorderRadius.circular(Corner.inner),
        onTap: onTap,
        child: InputDecorator(
          isEmpty: value == null,
          decoration: InputDecoration(
            labelText: isOver ? null : label,
            floatingLabelBehavior: name == _NameGoes.onEdge ? FloatingLabelBehavior.always : null,
            hintText: isNamedOver && onTap != null ? strings('legal.frame.choose') : null,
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
                    icon: const Icon(Signs.close, size: 18),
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

    if (isNamedOver) return NamedField(label, saysItsName: true, child: field);

    return isOver ? _under(context, label, field, onTap: onTap) : field;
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

    final day = await pickDay(
      context,
      title: label,
      opensOn: opened ?? first,
      first: first,
      last: last,
    );

    if (day != null) onChanged(isoDay(day));
  }

  @override
  Widget build(BuildContext context) => PressField(
    label: label,
    value: value == null ? null : formatsOf(context).date(value),
    hint: hint,
    error: error,
    icon: Signs.calendar,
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
    this.isSecret = false,
    this.offers = const [],
  });

  final String label;

  final String value;
  final ValueChanged<String> onChanged;
  final String? hint;
  final String? error;
  final int lines;
  final bool number;

  /// A key: nobody beside the reader sees it, and no keyboard learns it. One of several lines cannot be covered.
  final bool isSecret;

  /// What it is usually answered with, one tap each: what is written, and the name it goes by.
  /// Anything else can still be typed.
  final List<(String, String)> offers;

  @override
  State<WordsField> createState() => _WordsFieldState();
}

class _WordsFieldState extends State<WordsField> {
  late final _words = TextEditingController(text: widget.value);
  final _focus = FocusNode();

  @override
  void didUpdateWidget(WordsField old) {
    super.didUpdateWidget(old);
    // Put there by another answer on the form, or tidied by the form as it was typed. The next letter
    // goes after it either way.
    if (widget.value != old.value && widget.value != _words.text) {
      _words.value = TextEditingValue(
        text: widget.value,
        selection: TextSelection.collapsed(offset: widget.value.length),
      );
    }
  }

  @override
  void dispose() {
    _words.dispose();
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.offers.isEmpty
      ? _field()
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            _field(),
            Wrap(
              spacing: 8,
              children: [
                for (final (words, name) in widget.offers)
                  ActionChip(label: Text(isolated(name)), onPressed: () => widget.onChanged(words)),
              ],
            ),
          ],
        );

  Widget _field() => LayoutBuilder(
    builder: (context, room) => switch (_nameGoes(context, widget.label, room.maxWidth)) {
      _NameGoes.inside => _typed(widget.label),
      _NameGoes.onEdge => _typed(widget.label, onEdge: true),
      _NameGoes.above => _under(
        context,
        widget.label,
        MergeSemantics(
          child: Semantics(label: widget.label, child: _typed(null)),
        ),
        onTap: _focus.requestFocus,
      ),
    },
  );

  Widget _typed(String? label, {bool onEdge = false}) => ValueListenableBuilder(
    valueListenable: _words,
    builder: (context, written, _) => TextField(
      controller: _words,
      focusNode: _focus,
      onChanged: widget.onChanged,
      minLines: widget.lines,
      // One line of words grows with a long name, so that the whole of it is read; it takes no second line of its own.
      maxLines: widget.lines > 1
          ? widget.lines + 6
          : widget.number || widget.isSecret
          ? 1
          : 3,
      inputFormatters: widget.lines > 1 ? null : [FilteringTextInputFormatter.singleLineFormatter],
      obscureText: widget.isSecret && widget.lines == 1,
      autocorrect: !widget.isSecret,
      enableSuggestions: !widget.isSecret,
      enableIMEPersonalizedLearning: !widget.isSecret,
      keyboardType: widget.number
          ? const TextInputType.numberWithOptions(decimal: true)
          : widget.lines > 1
          ? TextInputType.multiline
          : widget.isSecret
          ? TextInputType.visiblePassword
          : TextInputType.text,
      textDirection: widget.isSecret
          ? TextDirection.ltr
          : written.text.trim().isEmpty
          ? null
          : directionOf(written.text),
      decoration: InputDecoration(
        labelText: label,
        floatingLabelBehavior: onEdge ? FloatingLabelBehavior.always : null,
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

/// A file, from this phone's own or photographed now.
class FileField extends StatelessWidget {
  const FileField({
    super.key,
    required this.label,
    required this.value,
    required this.kinds,
    required this.onChanged,
    this.hint,
    this.error,
  });

  final String label;
  final ChosenFile? value;

  /// The extensions the server takes, as it lists them.
  final List<String> kinds;
  final ValueChanged<ChosenFile> onChanged;
  final String? hint;
  final String? error;

  Future<void> _take(Future<ChosenFile?> Function() way) async {
    final chosen = await way();
    if (chosen != null) onChanged(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final pictures = kinds.contains('jpg') && FileSource.instance.hasCamera;
    final side = OutlinedButton.styleFrom(
      minimumSize: const Size(0, 44),
      padding: const EdgeInsets.symmetric(horizontal: 13),
    );

    return InputDecorator(
      decoration: InputDecoration(
        labelText: label,
        floatingLabelBehavior: FloatingLabelBehavior.always,
        contentPadding: const EdgeInsets.fromLTRB(14, 16, 14, 14),
        helperText: switch (hint) {
          null => null,
          final words => strings.isArabic ? isolateFiguresInProse(words) : words,
        },
        helperMaxLines: 6,
        errorText: error,
        errorMaxLines: 4,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          if (value case final chosen?)
            FigureRow(
              start: Text(isolated(chosen.name), style: theme.textTheme.bodyLarge),
              end: Text(
                formatsOf(context).fileSize(chosen.bytes),
                textDirection: TextDirection.ltr,
                style: theme.textTheme.bodyMedium,
              ),
            ),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (pictures)
                OutlinedButton.icon(
                  style: side,
                  onPressed: () => _take(() => FileSource.instance.photograph()),
                  icon: const Icon(Signs.camera, size: 18),
                  label: Text(strings('legal.document.upload.camera')),
                ),
              OutlinedButton.icon(
                style: side,
                onPressed: () => _take(() => FileSource.instance.choose(kinds)),
                icon: const Icon(Signs.folder, size: 18),
                label: Text(strings('legal.document.upload.files')),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

enum _Asks { words, day, choice, yes, file, own }

/// One thing a [FormSheet] asks for.
class FormAsk {
  const FormAsk.words(
    this.name,
    this.label, {
    this.hint,
    this.required = false,
    this.lines = 1,
    this.number = false,
    this.offers = const [],
    this.emptyMeans,
  }) : _kind = _Asks.words,
       choices = const [],
       kinds = const [],
       from = null,
       to = null,
       draw = null,
       isBlank = null,
       says = null;

  const FormAsk.day(this.name, this.label, {this.hint, this.required = false, this.from, this.to})
    : _kind = _Asks.day,
      choices = const [],
      offers = const [],
      kinds = const [],
      lines = 1,
      number = false,
      draw = null,
      isBlank = null,
      says = null,
      emptyMeans = null;

  const FormAsk.choice(
    this.name,
    this.label,
    this.choices, {
    this.hint,
    this.required = false,
    this.emptyMeans,
  }) : _kind = _Asks.choice,
       kinds = const [],
       offers = const [],
       lines = 1,
       number = false,
       from = null,
       to = null,
       draw = null,
       isBlank = null,
       says = null;

  /// On or off. Where it is [required], the form is sent only once it is on.
  const FormAsk.yes(this.name, this.label, {this.hint, this.required = false})
    : _kind = _Asks.yes,
      choices = const [],
      offers = const [],
      kinds = const [],
      lines = 1,
      number = false,
      from = null,
      to = null,
      draw = null,
      isBlank = null,
      says = null,
      emptyMeans = null;

  /// Answered with a [ChosenFile].
  const FormAsk.file(this.name, this.label, this.kinds, {this.hint, this.required = false})
    : _kind = _Asks.file,
      choices = const [],
      offers = const [],
      lines = 1,
      number = false,
      from = null,
      to = null,
      draw = null,
      isBlank = null,
      says = null,
      emptyMeans = null;

  /// Asked in a way of its own, by the field [draw] gives. Where it can be half answered, [isBlank] says
  /// of which answers there is nothing to send yet; what was given so far stays in the field.
  const FormAsk.own(
    this.name,
    this.label,
    this.draw, {
    this.required = false,
    this.isBlank,
    this.says,
  }) : _kind = _Asks.own,
       hint = null,
       choices = const [],
       offers = const [],
       kinds = const [],
       lines = 1,
       number = false,
       from = null,
       to = null,
       emptyMeans = null;

  final _Asks _kind;

  /// How its answer is said on the line it is folded under, where that is neither words nor a choice.
  final List<String> Function(Object? answer)? says;

  /// What follows where it is left empty. On the line it is folded under this stands in place of its name, and once for all
  /// that say the same.
  final String? emptyMeans;

  /// Whether it is answered with yes or no alone.
  bool get isSwitch => _kind == _Asks.yes;
  final String name;
  final String label;
  final String? hint;
  final bool required;
  final List<(String, String, String?)> choices;
  final List<String> kinds;
  final int lines;
  final bool number;

  /// What words are usually answered with: what is written, and the name it goes by.
  final List<(String, String)> offers;
  final DateTime? from;
  final DateTime? to;
  final Widget Function(Object? value, ValueChanged<Object?> onChanged, String? error)? draw;
  final bool Function(Object? answer)? isBlank;

  /// Answered with one of [choices], which can be none for now.
  bool get isChoice => _kind == _Asks.choice;

  bool _offers(Object answer) => choices.any((one) => one.$1 == '$answer');

  bool _isMissing(Object? answer) => switch (_kind) {
    _Asks.yes => answer != true,
    _ => isBlank?.call(answer) ?? '${answer ?? ''}'.trim().isEmpty,
  };

  /// This question, as a field that holds [value].
  Widget field(Object? value, ValueChanged<Object?> onChanged, {String? error}) => switch (_kind) {
    _Asks.words => WordsField(
      key: ValueKey(name),
      label: label,
      value: '${value ?? ''}',
      hint: hint,
      error: error,
      lines: lines,
      number: number,
      offers: offers,
      onChanged: onChanged,
    ),
    _Asks.day => DayField(
      label: label,
      value: value as String?,
      hint: hint,
      error: error,
      required: required,
      from: from,
      to: to,
      onChanged: onChanged,
    ),
    _Asks.choice => ChoiceField(
      label: label,
      value: value == null ? null : '$value',
      choices: choices,
      hint: hint,
      error: error,
      required: required,
      onChanged: onChanged,
    ),
    _Asks.yes => Builder(
      builder: (context) => SwitchListTile(
        title: Text(label),
        subtitle: switch (error ?? hint) {
          null => null,
          final words => Text(
            words,
            style: error == null ? null : TextStyle(color: PremierColors.of(context).negative),
          ),
        },
        contentPadding: EdgeInsets.zero,
        value: value == true,
        onChanged: onChanged,
      ),
    ),
    _Asks.file => FileField(
      label: label,
      value: value as ChosenFile?,
      kinds: kinds,
      hint: hint,
      error: error,
      onChanged: onChanged,
    ),
    _Asks.own => draw!(value, onChanged, error),
  };
}

/// Questions of a [FormSheet] that stand behind one line, under a name of their own.
typedef AskFold = ({String name, Set<String> asks});

/// One act that has to be told something first: its questions, sending them, and why it was refused.
///
/// It answers with whatever [send] did, so the page behind it shows the record as it then stands.
class FormSheet extends StatefulWidget {
  const FormSheet({
    super.key,
    required this.title,
    required this.action,
    required this.send,
    this.asks = _nothing,
    this.about,
    this.body,
    this.held = const {},
    this.head = const [],
    this.danger = false,
    this.settle,
    this.wrong,
    this.offer,
    this.doing,
    this.boxes,
    this.mayWait = const {},
    this.usual = const {},
    this.waitsUnder,
    this.folds = const [],
    this.follows,
    this.shows,
  });

  static List<FormAsk> _nothing(Json answers) => const [];

  final String title;

  /// What it is done to, by name.
  final String? about;
  final String? body;
  final String action;

  /// The questions, given what was answered so far: one can depend on another.
  final List<FormAsk> Function(Json answers) asks;

  /// What is already known, by name.
  final Json held;

  /// Shown above the questions: the words a decision is about.
  final List<Widget> head;
  final Future<Object?> Function(Json answers) send;
  final bool danger;
  final String? doing;

  /// Which box each problem the server can name is about. Where it is given, a refusal stands at its box as
  /// well, until that is answered anew.
  final Map<String, String>? boxes;

  /// The questions, by name, that decide nothing at once: they stand behind one line that names them, but for those that
  /// were answered when the sheet was opened.
  final Set<String> mayWait;

  /// Those that wait there as well though they have an answer from the start: what they are set to is said on the line.
  final Set<String> usual;

  /// The name of the line they stand under, where they are not for later but seldom needed.
  final String? waitsUnder;

  /// Several such lines, for a form that asks a dozen things: each stands where the first of its questions would, and
  /// says what they are set to now. One that has to be answered and is not stands outside of them, and a line
  /// opens by itself where something in it is wrong.
  final List<AskFold> folds;

  /// What the press does, said beside it.
  final String? follows;

  /// What was answered so far as a drawing over the questions, which fills as they are answered.
  final Widget Function(BuildContext context, Json answers)? shows;

  /// Changes the other answers that follow from the one just given.
  final void Function(String name, Json answers)? settle;

  /// Why an answer cannot be sent as it is, said beside its question before it travels.
  final String? Function(String name, Json answers)? wrong;

  /// What can be done because of a refusal. [again] sends the same answers with something added.
  final Widget? Function(BuildContext context, ApiException cause, void Function(Json more) again)?
  offer;

  @override
  State<FormSheet> createState() => _FormSheetState();
}

class _FormSheetState extends State<FormSheet> with Acts {
  late final Json _answers = {...widget.held};
  bool _tried = false;
  Map<String, String> _refusedAt = const {};

  /// Every question that has stood on the sheet, and those the form itself answered since.
  final _asked = <String>{};
  final _settled = <String>{};

  /// Something was answered here that putting the sheet away would lose.
  bool _changed = false;

  /// What stands in the box: an answer that its list no longer offers is none. What is on record and
  /// was never on the list stays as it is.
  Object? _standing(FormAsk ask) {
    final answer = _answers[ask.name];
    if (!ask.isChoice || answer == null || ask._offers(answer)) return answer;
    if (answer != widget.held[ask.name]) return null;
    final opened = widget
        .asks({..._answers, ...widget.held})
        .where((one) => one.isChoice && one.name == ask.name);

    return opened.any((one) => one._offers(answer)) ? null : answer;
  }

  /// The answers as they travel: what stands in each box, and a figure in the form the server reads. The
  /// answer to a question that is not asked any more is none, though it is there again when the question is.
  /// One that the form gave because there was nothing to choose stays.
  Json get _sent => {
    for (final MapEntry(:key, :value) in _answers.entries)
      if (!_asked.contains(key) || _settled.contains(key)) key: value,
    for (final ask in widget.asks(_answers))
      if (_answers.containsKey(ask.name))
        ask.name: switch (_standing(ask)) {
          final String typed when ask.number => figureTyped(typed),
          final answer => (ask.isBlank?.call(answer) ?? false) ? null : answer,
        },
  };

  String? _error(FormAsk ask) {
    final isMissing = ask.required && ask._isMissing(_standing(ask));
    if (isMissing) return Strings.of(context)('legal.frame.needed');

    return widget.wrong?.call(ask.name, _sent);
  }

  @override
  List<String> explain(ApiException cause) {
    if (widget.boxes case final boxes?) {
      _refusedAt = refusedAt(Strings.of(context), cause, boxes);
    }

    return super.explain(cause);
  }

  Future<void> _send([Json more = const {}]) async {
    setState(() {
      _tried = true;
      _refusedAt = const {};
    });
    if (widget.asks(_answers).any((ask) => _error(ask) != null)) return;

    Object? answer;
    final done = await act(() async => answer = await widget.send({..._sent, ...more}));
    if (done && mounted) Navigator.of(context).pop(answer ?? true);
  }

  /// What a question that waits is set to, in a few words. Null where nothing is.
  String? _setTo(FormAsk ask) => switch (_answers[ask.name]) {
    final given? when ask.says != null => formatsOf(context).list(ask.says!(given)),
    final set when ask.isChoice => ask.choices.where((one) => one.$1 == '$set').firstOrNull?.$2,
    final String typed when typed.trim().isEmpty => null,
    final String day when ask._kind == _Asks.day => formatsOf(context).date(day),
    final String typed => switch (typed.replaceAll('\n', ' ').trim()) {
      final said when said.length > 60 => '${said.substring(0, 58).trimRight()}…',
      final said => said,
    },
    (String _, final String name, String? _) => name,
    {'amount': final amount?, 'currency': final currency} => '$amount ${currency ?? ''}'.trim(),
    final List<dynamic> all when all.isNotEmpty => formatsOf(
      context,
    ).list([for (final one in all) one is (String, String, String?) ? one.$2 : '$one']),
    _ => null,
  };

  /// What stands in the fold: what is set already a line each with what it is set to, and the names of the others. Where
  /// more is set than is read at a glance, the names alone: what each says is read once it is open.
  String _waiting(List<FormAsk> waits) {
    final isMuch = waits.where((ask) => _setTo(ask) != null).length > _readAtAGlance;
    final rest = [
      for (final ask in waits)
        if (isMuch || _setTo(ask) == null && ask.emptyMeans == null) ask.label,
    ];

    return [
      if (!isMuch)
        for (final ask in waits)
          if (_setTo(ask) case final said?)
            '${ask.label}${RegExp(r'[?؟]$').hasMatch(ask.label) ? '' : ':'} ${isolated(said)}',
      if (rest.isNotEmpty) formatsOf(context).list(amidLines(rest)),
      if (!isMuch) ...{
        for (final ask in waits)
          if (_setTo(ask) == null) ?ask.emptyMeans,
      },
    ].join('\n');
  }

  static const _readAtAGlance = 5;

  String? _wrongAt(FormAsk ask) => _tried ? _error(ask) ?? _refusedAt[ask.name] : null;

  Widget _field(FormAsk ask) =>
      ask.field(_answers[ask.name], (answer) => _answer(ask.name, answer), error: _wrongAt(ask));

  Widget _fold(String name, List<FormAsk> waits) {
    final isWrong = waits.any((ask) => _wrongAt(ask) != null);

    return FoldRow(
      // What is wrong in it is seen where it stands.
      key: ValueKey((name, isWrong)),
      isOpen: isWrong,
      name: name,
      about: _waiting(waits),
      isAboutKept: false,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [for (final ask in waits) _field(ask)],
      ),
    );
  }

  void _answer(String name, Object? answer) => setState(() {
    _changed = _changed || _answers[name] != answer;
    _answers[name] = answer;
    _refusedAt = {..._refusedAt}..remove(name);
    final before = {..._answers};
    widget.settle?.call(name, _answers);
    _settled
      ..remove(name)
      ..addAll(_answers.keys.where((other) => _answers[other] != before[other]));
  });

  @override
  Widget build(BuildContext context) {
    final asks = widget.asks(_answers);
    _asked.addAll(asks.map((ask) => ask.name));
    final folded = {
      for (final (at, fold) in widget.folds.indexed)
        for (final ask in asks)
          if (fold.asks.contains(ask.name) &&
              !(ask.required && '${widget.held[ask.name] ?? ''}'.trim().isEmpty))
            ask: at,
    };
    final waits = [
      for (final ask in asks)
        if (!folded.containsKey(ask))
          if (widget.usual.contains(ask.name) ||
              widget.mayWait.contains(ask.name) && '${widget.held[ask.name] ?? ''}'.trim().isEmpty)
            ask,
    ];

    return AsksBeforeLeaving(
      changed: _changed && !busy,
      child: ActSheet(
        title: widget.title,
        about: widget.about,
        body: widget.body,
        action: widget.action,
        danger: widget.danger,
        doing: widget.doing,
        follows: widget.follows,
        busy: busy,
        refusals: refusals,
        onDone: _send,
        other: switch (refused) {
          final cause? => widget.offer?.call(context, cause, _send),
          null => null,
        },
        children: [
          ...widget.head,
          ?widget.shows?.call(context, _answers),
          for (final ask in asks)
            if (folded[ask] case final at?) ...[
              if (folded.keys.firstWhere((one) => folded[one] == at) == ask)
                _fold(widget.folds[at].name, [
                  for (final one in asks)
                    if (folded[one] == at) one,
                ]),
            ] else if (!waits.contains(ask))
              _field(ask),
          if (waits.isNotEmpty)
            _fold(widget.waitsUnder ?? Strings.of(context)('legal.frame.mayWait'), waits),
        ],
      ),
    );
  }
}
