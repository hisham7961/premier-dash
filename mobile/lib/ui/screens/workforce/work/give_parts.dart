/// What giving work is asked by: the sentence on the piece that leads, whose it is by their faces, and the day it is
/// wanted by.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show directionOf, isolated;
import '../parts/who.dart';
import 'work_words.dart';

/// The one sentence work is given in, as large as it matters and without a box around it.
class SentenceField extends StatelessWidget {
  const SentenceField({
    super.key,
    required this.label,
    required this.hint,
    required this.words,
    required this.focus,
    required this.onChanged,
    this.wrong,
    this.lines = 3,
  });

  /// How many lines of it there is room for before it is written.
  final int lines;
  final String label;
  final String hint;
  final TextEditingController words;
  final FocusNode focus;
  final ValueChanged<String> onChanged;
  final String? wrong;

  @override
  Widget build(BuildContext context) {
    final style = context.type.titleLarge;

    return ValueListenableBuilder(
      valueListenable: words,
      builder: (context, written, _) => MergeSemantics(
        child: Semantics(
          label: label,
          child: TextField(
            controller: words,
            focusNode: focus,
            onChanged: onChanged,
            minLines: lines,
            maxLines: lines + 6,
            keyboardType: TextInputType.multiline,
            textCapitalization: TextCapitalization.sentences,
            style: style,
            textDirection: written.text.trim().isEmpty ? null : directionOf(written.text),
            decoration: InputDecoration(
              filled: false,
              isCollapsed: true,
              contentPadding: EdgeInsets.zero,
              border: InputBorder.none,
              enabledBorder: InputBorder.none,
              focusedBorder: InputBorder.none,
              errorBorder: InputBorder.none,
              focusedErrorBorder: InputBorder.none,
              hintText: hint,
              hintMaxLines: 3,
              hintStyle: style?.copyWith(color: context.shades.text3),
              errorText: wrong,
              errorMaxLines: 3,
            ),
          ),
        ),
      ),
    );
  }
}

/// Whose it is. Until that is settled, the faces of everybody who can have work now, one press each; then the one it
/// is, or that nobody has it yet.
class WhomPiece extends StatelessWidget {
  const WhomPiece(
    this.people, {
    super.key,
    required this.chosen,
    required this.refused,
    required this.isSettled,
    required this.onSettle,
    required this.onChoose,
    this.grip,
  });

  final List<Json> people;
  final Json? chosen;

  /// Whom the page was opened with, where they cannot have work now.
  final Json? refused;
  final bool isSettled;
  final ValueChanged<String?> onSettle;
  final VoidCallback onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => workSay(strings, 'give.$key');
    final head = Headline(t(isSettled ? 'who' : 'whoLegend'));

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (grip case final cut?) BesideGrip(cut, child: head) else head,
          if (isSettled)
            _Settled(chosen, onChoose: onChoose)
          else ...[
            if (refused case final one?)
              Text(
                '${isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '')}: ${_whyNot(strings, one)}',
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                FacesToChoose([
                  for (final one in people)
                    if (one['held'] == null) one,
                ], onChoose: onSettle),
                Wrap(
                  spacing: Space.four,
                  children: [
                    WordLink(workPhone(strings, 'give.everybody'), onPressed: onChoose),
                    WordLink(t('later'), onPressed: () => onSettle(null)),
                  ],
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

String _whyNot(Strings strings, Json one) {
  final held = mapOf(one['held']);

  return inLanguage(strings, held['text'], held['text_ar']) ?? '';
}

class _Settled extends StatelessWidget {
  const _Settled(this.chosen, {required this.onChoose});

  final Json? chosen;
  final VoidCallback onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(chosen);

    return Row(
      spacing: Space.three,
      children: [
        if (who == null) const SignMark(Signs.personAdd) else WhoFace(who, size: 56),
        Expanded(
          child: who == null
              ? Text(strings('workforce.parts.nobody'), style: context.type.titleMedium)
              : MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      NameText(who.name(strings), style: context.type.titleMedium),
                      Text(
                        who.about(strings),
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                    ],
                  ),
                ),
        ),
        RoundAct(
          Signs.people,
          says: workSay(strings, who == null ? 'give.who' : 'give.change'),
          onPressed: onChoose,
        ),
      ],
    );
  }
}

/// Somebody out of those of the office, in one line that is drawn sideways: a face and a name each, pressed once.
class FacesToChoose extends StatelessWidget {
  const FacesToChoose(this.people, {super.key, required this.onChoose});

  final List<Json> people;
  final ValueChanged<String?> onChoose;

  static const double _face = 56;
  static const double _wide = 72;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // A name has room for as many letters when they are larger.
    final wide = MediaQuery.textScalerOf(context).scale(_wide);
    void choose(Json one) {
      Feel.choose();
      onChoose('${one['id']}');
    }

    return MoreAside(
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (final one in people)
              if (Somebody.from(one) case final who?)
                Semantics(
                  button: true,
                  label:
                      '${who.name(strings)}${strings.isArabic ? '، ' : ', '}${who.about(strings)}',
                  excludeSemantics: true,
                  onTap: () => choose(one),
                  child: InkWell(
                    onTap: () => choose(one),
                    borderRadius: BorderRadius.circular(Corner.inner),
                    child: SizedBox(
                      width: wide,
                      child: Column(
                        spacing: Space.one,
                        children: [
                          WhoFace(who, size: _face, isMarked: false),
                          Text(
                            who.name(strings),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: context.type.bodySmall,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
          ],
        ),
      ),
    );
  }
}

/// Everybody of the office by kind, found by name or title. Who cannot have work now stands last, with the reason.
/// Answers with who it is, with nothing in it where that is left for later, and null where it was put away.
Future<String?> chooseWhom(BuildContext context, List<Json> people, {String? chosen}) =>
    openSheet<String>(
      context,
      title: workSay(Strings.of(context), 'give.whoLegend'),
      half: 0.8,
      builder: (sheet) => _Everybody(people, chosen: chosen),
    );

class _Everybody extends StatefulWidget {
  const _Everybody(this.people, {required this.chosen});

  final List<Json> people;
  final String? chosen;

  @override
  State<_Everybody> createState() => _EverybodyState();
}

class _EverybodyState extends State<_Everybody> {
  String _sought = '';

  bool _isFound(Json one) {
    final sought = _sought.trim().toLowerCase();

    return sought.isEmpty ||
        [
          one['name'],
          one['name_ar'],
          one['title'],
          one['title_ar'],
        ].any((words) => '${words ?? ''}'.toLowerCase().contains(sought));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final found = [
      for (final one in widget.people)
        if (_isFound(one)) one,
    ];
    void choose(String who) => Navigator.of(context).pop(who);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (widget.people.length > 8)
          FindField(
            says: workPhone(strings, 'give.find'),
            onChanged: (words) => setState(() => _sought = words),
          ),
        if (_sought.trim().isEmpty)
          ChoiceRow(
            workSay(strings, 'give.later'),
            about: workSay(strings, 'give.nobodyYet'),
            lead: const SignMark(Signs.personAdd),
            isChosen: widget.chosen == '',
            onTap: () => choose(''),
          ),
        if (found.isEmpty) Blank(title: strings('legal.compliance.noMatch'), room: Room.row),
        for (final being in const ['ai', 'human'])
          if (found.where((one) => one['being'] == being).toList() case final group
              when group.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Headline(strings('workforce.parts.choose.$being')),
                for (final isHeld in const [false, true])
                  for (final one in group)
                    if ((one['held'] != null) == isHeld)
                      if (Somebody.from(one) case final who?)
                        ChoiceRow(
                          who.name(strings),
                          about: isHeld
                              ? [?_doing(strings, who), _whyNot(strings, one)].join('\n')
                              : _doing(strings, who),
                          lead: WhoFace(who, size: 38, isMarked: false),
                          isChosen: one['id'] == widget.chosen,
                          onTap: isHeld ? null : () => choose('${one['id']}'),
                        ),
              ],
            ),
      ],
    );
  }

  /// What they are and where. What kind of colleague they are stands over the group.
  static String? _doing(Strings strings, Somebody who) {
    final said = [?who.title(strings), ?who.department(strings)];

    return said.isEmpty ? null : said.map(isolated).join(strings.isArabic ? '، ' : ', ');
  }
}

/// The day it is wanted by: the seven that come next, one press each, and any other in the calendar.
class DuePick extends StatelessWidget {
  const DuePick({
    super.key,
    required this.label,
    required this.today,
    required this.day,
    required this.onChanged,
  });

  final String label;

  /// The day on the wall of the office.
  final DateTime today;
  final String? day;
  final ValueChanged<String?> onChanged;

  Future<void> _other(BuildContext context) async {
    final first = DateTime(today.year, today.month, today.day);
    final picked = await pickDay(
      context,
      opensOn: DateTime.tryParse(day ?? '') ?? first,
      first: first,
      last: DateTime(today.year + 5, 12, 31),
      title: label,
    );
    if (picked != null) onChanged(Formats.apiDate(picked));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final words = day == null ? workPhone(strings, 'give.noDay') : isolated(formats.date(day));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                '$label: $words',
                style: context.type.labelLarge?.copyWith(color: context.shades.text2),
              ),
            ),
            if (day != null)
              RoundAct(
                Signs.close,
                says: workPhone(strings, 'give.clearDay'),
                onPressed: () => onChanged(null),
              ),
            RoundAct(
              Signs.calendar,
              says: workPhone(strings, 'give.otherDay'),
              onPressed: () => _other(context),
            ),
          ],
        ),
        // Seven beside each other have no room for letters half as large again: the day in words stands above them.
        MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.1,
          child: IntrinsicHeight(
            child: Row(
              // Time runs from left to right in both languages.
              textDirection: TextDirection.ltr,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                for (var ahead = 0; ahead < 7; ahead++)
                  Expanded(child: _day(context, strings, formats, ahead)),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _day(BuildContext context, Strings strings, Formats formats, int ahead) {
    final at = DateTime(today.year, today.month, today.day + ahead);
    final said = Formats.apiDate(at);
    final isChosen = said == day;
    final shades = context.shades;

    return Semantics(
      button: true,
      selected: isChosen,
      label: '${strings('weekday.short.${at.weekday % 7}')} ${formats.date(said)}',
      excludeSemantics: true,
      onTap: () => onChanged(isChosen ? null : said),
      child: Material(
        color: isChosen ? shades.bone : Ground.raised(context),
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () {
            Feel.choose();
            onChanged(isChosen ? null : said);
          },
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two, horizontal: 2),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    strings('weekday.short.${at.weekday % 7}'),
                    style: context.type.labelSmall?.copyWith(
                      color: isChosen ? shades.onBone : shades.text2,
                    ),
                  ),
                ),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    '${at.day}',
                    style: context.type.titleSmall?.copyWith(
                      color: isChosen ? shades.onBone : shades.text,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
