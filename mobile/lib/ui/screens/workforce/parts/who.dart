/// Who somebody of an office is: face, name, title, and in words whether it is an AI employee or a colleague.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';

/// Somebody the server names, in either of the two ways it does: `{id: 'd12', being: 'ai', …, to}` of an
/// event or a piece of work, and `{kind: 'employee', id: 12, …}` of the registry. An assistant and a
/// colleague of the same name are never taken for one another, so whoever says neither is nobody.
class Somebody {
  const Somebody._(this._row, {required this.isAi, required this.to});

  static Somebody? from(Object? said) {
    final row = mapOrNull(said);
    if (row == null) return null;
    final isAi = switch (row) {
      {'being': final Object being} => being == 'ai',
      {'kind': 'person'} || {'kind': 'human'} => false,
      {'kind': _} => true,
      _ => null,
    };
    if (isAi == null) return null;

    return Somebody._(
      row,
      isAi: isAi,
      to:
          row['to'] as String? ??
          (row['id'] is int ? '/workforce/${isAi ? 'employees' : 'people'}/${row['id']}' : null),
    );
  }

  final Json _row;

  /// An employee that is no person.
  final bool isAi;

  /// The address of their own page.
  final String? to;

  String? get cast => mapOf(_row['look'])['cast'] as String?;

  /// In words, whether it is an AI employee or a colleague.
  String being(Strings strings) => strings('workforce.parts.being.${isAi ? 'ai' : 'human'}');

  String name(Strings strings) => inLanguage(strings, _row['name'], _row['name_ar']) ?? '';
  String? title(Strings strings) => inLanguage(strings, _row['title'], _row['title_ar']);
  String? department(Strings strings) => switch (_row['department']) {
    final Map<dynamic, dynamic> one => inLanguage(strings, one['name'], one['name_ar']),
    final department => inLanguage(strings, department, _row['department_ar']),
  };

  /// What stands under the name: what they are, and what they do and where. One thing after another.
  String about(Strings strings, {bool withDepartment = true}) => together(strings, [
    being(strings),
    if (title(strings) case final words?) isolated(words),
    if (withDepartment)
      if (department(strings) case final words?) isolated(words),
  ]);

  /// The name with what they are, for a line that has no room for a face.
  String told(Strings strings) => together(strings, [isolated(name(strings)), being(strings)]);
}

/// A name with the word that it is an AI employee, so that nobody takes it for a colleague.
String calledWho(Strings strings, Object? who) {
  final one = mapOrNull(who);
  if (one == null) return strings('workforce.parts.nobody');
  final name = isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');

  return one['being'] == 'ai' ? '$name (${strings('workforce.parts.being.ai')})' : name;
}

/// Whoever a record names in one line, or that nobody is.
String nameOrNobody(Strings strings, Object? said) =>
    Somebody.from(said)?.told(strings) ?? strings('workforce.parts.nobody');

/// One letter of the first word and one of the last. In Arabic they are kept from joining into a word of
/// their own.
String initialsOf(String name) {
  final words = [
    for (final word in name.replaceAll(RegExp('[\u2066-\u2069]'), '').trim().split(RegExp(r'\s+')))
      if (word
              .replaceFirst(RegExp(r'^[^\p{L}\p{N}]+', unicode: true), '')
              .replaceFirst(RegExp(r'^ال(?=\p{L}{2})', unicode: true), '')
          case final kept when kept.isNotEmpty)
        kept,
  ];
  final letters = [
    if (words.isNotEmpty) words.first.characters.first,
    if (words.length > 1) words.last.characters.first,
  ];

  return letters
      .join(letters.any(RegExp('[\u0600-\u06ff]').hasMatch) ? '\u200c' : '')
      .toUpperCase();
}

/// The face of somebody, or their initials. An employee that is no person has a square face with a mark at
/// its corner, a colleague a round one: told by the shape, and never by the colour alone. It says nothing
/// aloud, because the name always stands beside it.
class WhoFace extends StatelessWidget {
  const WhoFace(this.who, {super.key, this.size = 40, this.isMarked = true, this.hue});

  final Somebody who;
  final double size;

  /// Bears the mark of an AI employee. Where all that stand together are of one kind, that is said once and not on
  /// every face.
  final bool isMarked;

  /// The colour behind the letters of a person where they are what the piece is about; otherwise the quiet ground.
  final HueStep? hue;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final shape = who.isAi ? BorderRadius.circular(size * 0.26) : BorderRadius.circular(size);
    final initials = Center(
      child: Text(
        initialsOf(who.name(Strings.of(context))),
        textScaler: TextScaler.noScaling,
        style: TextStyle(
          color: hue?.on ?? colors.text,
          fontSize: size * 0.34,
          fontWeight: FontWeight.w500,
        ),
      ),
    );

    return ExcludeSemantics(
      child: SizedBox.square(
        dimension: size,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            Container(
              width: size,
              height: size,
              clipBehavior: Clip.antiAlias,
              decoration: BoxDecoration(color: hue?.hue ?? context.shades.up, borderRadius: shape),
              child: who.cast == null || !who.isAi
                  ? initials
                  : Image.asset(
                      'assets/office/faces/${who.cast}.webp',
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => initials,
                    ),
            ),
            if (who.isAi && isMarked)
              PositionedDirectional(
                end: -4,
                bottom: -4,
                child: Container(
                  padding: const EdgeInsets.all(2),
                  decoration: BoxDecoration(
                    color: context.shades.text,
                    borderRadius: BorderRadius.circular(Corner.mark),
                  ),
                  child: Icon(Signs.sparkle, size: size * 0.26, color: context.shades.tile),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Somebody in a line of their own, always with the words AI employee or colleague. Pressing it opens
/// their page where [onTap] is given.
class WhoLine extends StatelessWidget {
  const WhoLine(this.who, {super.key, this.size = 40, this.onTap, this.beneath});

  /// As [Somebody.from] reads one, or null where nobody is named.
  final Object? who;
  final double size;
  final VoidCallback? onTap;

  /// What else is said about them here, under the name.
  final Widget? beneath;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final who = Somebody.from(this.who);
    if (who == null) {
      return ProseText(
        strings('workforce.parts.nobody'),
        style: theme.bodyMedium?.copyWith(color: colors.muted),
      );
    }

    final line = ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 44),
      child: Row(
        children: [
          WhoFace(who, size: size),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                ProseText(
                  isolated(who.name(strings)),
                  style: theme.titleMedium?.copyWith(
                    fontSize: TypeStep.two,
                    color: onTap == null ? null : colors.brand,
                  ),
                ),
                ProseText(who.about(strings), style: theme.bodySmall),
                ?beneath,
              ],
            ),
          ),
        ],
      ),
    );

    return onTap == null
        ? MergeSemantics(child: line)
        : Semantics(
            link: true,
            child: InkWell(
              onTap: onTap,
              borderRadius: BorderRadius.circular(Corner.inner),
              child: line,
            ),
          );
  }
}
