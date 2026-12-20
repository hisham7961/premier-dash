/// The company label: which colour it is drawn in, and when it is drawn at all.
///
/// Note 6, in the owner's words: "a label, for instance on an invoice or a customer, with the
/// company's name — so that when I am showing all the companies I know which company each
/// record is under. I already picked a colour for the company, so make the label that colour."
///
/// He did pick one. `companies.accent_color` has been a stored, validated field since the first
/// migration, `CompanySummaryResource` serves it, and `models/records.dart` parses it into
/// `Company.color`. Nothing on this handset read that field — it had zero usages — so a reader
/// looking at a list that spans two companies had the company's identity nowhere on the row.
/// This file is the only thing in the app that draws it, and every surface that wants a label
/// uses [CompanyChip] rather than its own container, so one derivation governs them all.
///
/// Three decisions live here rather than in the screens, because each has to be the same answer
/// everywhere:
///
///  1. **Which colour a chip is drawn in.** The owner may pick any `#rrggbb`, including one that
///     is unreadable as text on the card it lands on, and there are two themes to land on.
///     Painting the name in the raw accent would have shipped a pale yellow on white. The
///     derivation below moves the chosen colour as little as it can until it passes 4.5:1, so a
///     well-chosen colour is used exactly as picked.
///  2. **Whether a chip is drawn at all.** A chip on every row of a list that covers one company
///     is the same word fifty times — noise that costs a line. [companyChipsVisible] is one
///     function so that a dozen widget trees cannot each hold a slightly different version of
///     it, and so that the owner's answer to note 6's open question (a) changes one line.
///  3. **What the figures currently cover**, for the control that says so — [companyScope].
///
/// ## Agreement with the web client
///
/// `backend/resources/js/composables/companyChips.js` is the twin of this file and the two were
/// built to the same decisions: the owner's accent where it is valid, a deterministic fallback
/// seeded on the company *id* so a rename never moves a colour, an ink walked from the accent
/// towards black or white until it clears 4.5:1 against the surface that candidate itself
/// produces, and a fill mixed from the derived ink rather than from the raw accent. Three things
/// are deliberately different, because Flutter and CSS are different, and each is noted at the
/// place it happens: the surfaces (this app's cards are not the web's), the single ink (Flutter
/// knows the brightness at build time, so there is no need to carry one ink per theme), and the
/// translucent fill (see [chipTint]).
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart' show FiltersController;
import 'primitives.dart' show isolated;

/// An owner-chosen accent, in exactly the shape `CompanyAdminController` validates before
/// storing it. Anything else in the column — an empty string, a three-digit hex, a colour name
/// typed by hand — is treated as no colour at all rather than guessed at.
final RegExp _hex = RegExp(r'^#[0-9a-fA-F]{6}$');

/// The surfaces a chip can be drawn on, per theme, as `theme/app_theme.dart` declares them.
///
/// The light theme has the scaffold (`#F8FAFC`) and the card (`#FFFFFF`); the dark one has the
/// scaffold (`#0B1220`), the card (`#111A2B`), the raised card and bottom sheet (`#16213A`) and
/// a field's fill (`#0E1627`). The ink below is checked against every one of them rather than
/// against "the" surface, because the same chip appears in a list row, in a detail card, in the
/// app bar and inside the filter sheet, and a ratio that holds on one of those is not a ratio
/// that holds on the others.
///
/// These are copies, and `test/company_chip_test.dart` asserts they are still what the theme
/// says. They cannot be read from the theme here: the derivation runs for a company, not for a
/// `BuildContext`, and the test that measures it builds no widgets.
///
/// Deliberately NOT the web's list. `CHIP_SURFACES` in `companyChips.js` names `#f1f5f9` and
/// `#111a2e`, which are that client's tokens; this app's are a shade apart. Copying the web's
/// numbers would have measured the contrast of a pair that never renders on a phone.
const Map<Brightness, List<Color>> chipSurfaces = {
  Brightness.light: [Color(0xFFFFFFFF), Color(0xFFF8FAFC)],
  Brightness.dark: [Color(0xFF111A2B), Color(0xFF16213A), Color(0xFF0E1627), Color(0xFF0B1220)],
};

/// How much of the chip's background is the company's colour.
///
/// The fill is the derived ink at this alpha, composited over whatever is actually behind the
/// chip — which is the same thing the web's `color-mix(in srgb, <ink> 14%, var(--surface))`
/// computes, and is the one place Flutter has the easier job: the web has to name a surface
/// token in the stylesheet and be right about it, while a translucent fill is correct over the
/// card, the sheet and the app bar alike. It is also what `StatusChip` beside it already does.
///
/// The share is applied to the *derived ink* and never to the raw accent. Mixing from the raw
/// accent is what the web tried first, and a dark navy accent then rendered as a plain grey pill
/// on the dark theme's navy card — a company the owner had chosen a colour for, with no colour
/// on screen.
const double chipTint = 0.14;

/// The border, quieter than the fill and louder than nothing.
///
/// `StatusChip` uses the same share for the same shape, and the two stand next to each other on
/// every record row, so a different edge weight would read as two unrelated kinds of label.
const double _chipEdge = 0.3;

/// WCAG 2.2 for body text, which is the bar `docs/DESIGN_SYSTEM.md` holds this product to in
/// both themes.
const double _targetRatio = 4.5;

/// Fallback accents for a company the owner has not coloured yet.
///
/// Note 6 asks for these in as many words: a fixed fallback colour for a company that has had
/// none chosen, "so it is not left without a mark". They are mid-dark and spread around the
/// wheel so that adjacent entries do not read as one another, and each still goes through the
/// derivation below — none is trusted to be readable merely because it was chosen here.
///
/// The same eight values, in the same order, as `FALLBACK_ACCENTS` in `companyChips.js`: a
/// company shown on the web and on the phone must not be two different colours.
///
/// A fallback is never written to the database. A company the owner later picks a colour for
/// simply stops using one, and nothing has to be migrated.
const List<Color> fallbackAccents = [
  Color(0xFF1D4ED8), // blue
  Color(0xFFB45309), // amber
  Color(0xFF047857), // green
  Color(0xFF9D174D), // rose
  Color(0xFF4338CA), // indigo
  Color(0xFF0E7490), // cyan
  Color(0xFF7C2D12), // brown
  Color(0xFF6D28D9), // violet
];

/// FNV-1a over the seed, so the same company is always the same colour.
///
/// Deterministic and stateless on purpose: a colour that depended on the order companies
/// arrived in, or on a counter, would move between one screen and the next, and the whole point
/// of the mark is that the reader learns it. The same constants as the web's `hash`, so the two
/// clients land on the same entry of [fallbackAccents] for the same company.
int companyColorSeedHash(String seed) {
  var value = 0x811c9dc5;
  for (final unit in seed.codeUnits) {
    value ^= unit;
    // Masked to 32 bits after the multiply, which is what `Math.imul(…) >>> 0` does on the web.
    // Dart's int is 64-bit and would otherwise carry bits JavaScript has already dropped, and
    // the two clients would pick different colours for the same company.
    value = (value * 0x01000193) & 0xffffffff;
  }
  return value;
}

/// The colour a company's chip is built from: the owner's choice, or a stable stand-in.
///
/// The id is preferred as the seed over the name, so renaming a company — which the owner may do
/// for display without touching Odoo, and `CompanySummaryResource` serves that override as
/// `name` — does not change the colour of a company they have already learned to recognise. The
/// name is the seed only for a caller that holds a name and no id.
Color companyAccent(Company? company) {
  final chosen = company?.color?.trim();
  if (chosen != null && _hex.hasMatch(chosen)) {
    return Color(0xFF000000 | int.parse(chosen.substring(1), radix: 16));
  }

  /*
   * The id, as a string, exactly as the web hashes it. `Company.id` is non-nullable here where
   * the web's is optional, so the name is a seed only for a row whose id came back as zero —
   * which `Company.from` cannot produce from a real payload, since the resource always sends an
   * id, but a zero would otherwise put every such company on the same colour.
   */
  final seed = company == null
      ? ''
      : company.id != 0
      ? '${company.id}'
      : company.displayName;

  return fallbackAccents[companyColorSeedHash(seed) % fallbackAccents.length];
}

/// Two colours mixed in sRGB, which is the space the fill is composited in.
Color _mix(Color from, Color to, double share) => Color.from(
  alpha: 1,
  red: from.r + (to.r - from.r) * share,
  green: from.g + (to.g - from.g) * share,
  blue: from.b + (to.b - from.b) * share,
);

/// The WCAG contrast of two opaque colours.
///
/// `computeLuminance` is the framework's own implementation of WCAG relative luminance, which
/// is the one thing this file does not have to write out — the web twin does, because CSS
/// offers nothing like it. `test/company_chip_test.dart` writes the formula out longhand all
/// the same, so a wrong derivation here cannot agree with itself on both sides of the test.
double contrastRatio(Color a, Color b) {
  final first = a.computeLuminance();
  final second = b.computeLuminance();
  final hi = first > second ? first : second;
  final lo = first > second ? second : first;

  return (hi + 0.05) / (lo + 0.05);
}

/// How many steps the search below may take, and therefore how fine it is.
///
/// Twenty steps of five per cent: fine enough that a colour is never darkened further than it
/// has to be, coarse enough that the whole search is twenty luminance calculations per company
/// — done once per chip build, not per frame.
const int _steps = 20;

/// The ink for one accent in one theme: the owner's colour, moved only as far as it must be.
///
/// The fill is itself the ink at [chipTint], so each candidate is measured against the
/// background *that candidate* would produce — not against a fixed one. That is not circular:
/// the predicate is evaluated per candidate, and the candidates are a fixed sequence from the
/// accent towards black (light theme) or white (dark theme).
///
/// The search always terminates with something readable, which is why there is no "give up"
/// branch: black on the lightest tint it can produce measures about 14:1 and white on the
/// darkest about 9:1, so the last candidate passes whatever the accent was. Returning the accent
/// unchanged when nothing passed — the obvious-looking fallback — would have been the one branch
/// that ships an unreadable chip.
///
/// Moving towards black multiplies the channels, which preserves the hue exactly. Moving towards
/// white desaturates as it lightens; a dark accent has to lose some saturation to be legible on
/// a dark card, and what matters for recognition is that the hue is still recognisable, not that
/// the saturation is untouched.
Color companyChipInk(Color accent, Brightness brightness) {
  final towards = brightness == Brightness.dark ? const Color(0xFFFFFFFF) : const Color(0xFF000000);
  final surfaces = chipSurfaces[brightness]!;

  for (var step = 0; step <= _steps; step += 1) {
    final candidate = _mix(accent, towards, step / _steps);
    final readable = surfaces.every(
      (surface) => contrastRatio(candidate, _mix(surface, candidate, chipTint)) >= _targetRatio,
    );

    if (readable) return candidate;
  }

  return towards;
}

/// Whether a company label earns its place on the screen in front of this reader.
///
/// True only when what is on the screen can span more than one company, which is the whole of
/// the owner's reason for wanting it. A reader granted one company, or one who has narrowed the
/// filter sheet to a single company, would get the same chip on every row: no information, and a
/// line of a list tile that a phone does not have to spare.
///
/// The empty selection is this app's "every company I may see" — not "none" — exactly as
/// `FiltersController.query` sends it, so it is read as the grant.
///
/// [granted] is `FiltersController.available`, which the shell fills from the session payload's
/// own `companies`: the reader's GRANT, not the scope they are currently resolved to.
bool companyChipsVisible(List<Company> granted, Set<int> selected) {
  // One company is one company however it is selected, and nothing can disambiguate it.
  if (granted.length < 2) return false;

  return (selected.isEmpty ? granted.length : selected.length) > 1;
}

/// Whether the control that *changes* the scope earns its place.
///
/// A weaker test than [companyChipsVisible] on purpose, and the same one the web's `ScopePill`
/// applies: a reader narrowed to a single company must still be able to widen again, so the
/// control stays while the chips go. Only a reader with nothing to choose between loses it —
/// a control with one option is not a control.
bool companyScopeControlVisible(List<Company> granted) => granted.length > 1;

/// What the figures on the screen currently cover.
enum CompanyScopeKind {
  /// Every company this reader may see.
  all,

  /// Exactly one, named by [CompanyScope.id].
  one,

  /// More than one but not all, counted by [CompanyScope.count].
  several,
}

/// The scope, read off the grant and the selection, for the control that states it.
///
/// Deliberately not `FiltersController.activeAccountName`, which answers a differently-shaped
/// question about the Odoo *account* rather than about the companies. The two sit side by side
/// in the app bar and say different things.
class CompanyScope {
  const CompanyScope({required this.kind, required this.id, required this.count});

  final CompanyScopeKind kind;

  /// The single company, where [kind] is [CompanyScopeKind.one]. Null otherwise.
  final int? id;

  /// How many companies the figures cover.
  final int count;
}

/// [granted] and [selected] read as a statement about scope.
///
/// An empty selection means every company the reader may see — the store's own spelling of
/// "all", and what an empty company filter sends. Every company ticked by hand is still every
/// company, guarded on the grant being known: a reader whose grant has not arrived yet has none,
/// and a selection is not "all" of nothing.
CompanyScope companyScope(List<Company> granted, Set<int> selected) {
  if (selected.isEmpty) {
    return CompanyScope(kind: CompanyScopeKind.all, id: null, count: granted.length);
  }

  if (granted.isNotEmpty && selected.length == granted.length) {
    return CompanyScope(kind: CompanyScopeKind.all, id: null, count: selected.length);
  }

  if (selected.length == 1) {
    return CompanyScope(kind: CompanyScopeKind.one, id: selected.first, count: 1);
  }

  return CompanyScope(kind: CompanyScopeKind.several, id: null, count: selected.length);
}

/// The companies a record detail payload names, as `RecordSourceResource` sends them.
///
/// A list because an identity — a customer, a supplier — commonly belongs to several of the
/// owner's companies, and empty for a product Odoo shares across a whole account. Rows without
/// the id the resource always sends are dropped rather than thrown on: a build method must
/// survive a payload it did not expect.
///
/// This reads the same block `recordSourceRows` in `record_detail_screens.dart` reads, and
/// deliberately does not replace it. That one states the company in words, in the facts block,
/// which is the record's own statement of where it is filed; this one is the glance.
List<Company> companiesFromSource(Map<String, dynamic> data) {
  final source = (data['source'] as Map?)?.cast<String, dynamic>();
  if (source == null) return const [];

  return ((source['companies'] as List?) ?? const [])
      .whereType<Map>()
      .where((row) => row['id'] is int)
      .map((row) => Company.from(row.cast<String, dynamic>()))
      .where((company) => company.displayName.isNotEmpty)
      .toList();
}

/// One of the owner's companies, named, in the colour he chose for it.
///
/// ## The name is never dropped
///
/// Colour is reinforcement here and never the signal. The company's name is in the chip in every
/// state, including the one where the derivation has had to move the owner's colour a long way
/// to make it legible — a reader who cannot distinguish two of the owner's accents reads two
/// different names, and a screenshot in greyscale is still correct. That is also why there is no
/// two-letter-abbreviation mode: the owner asked about one in note 6's open questions and it has
/// not been answered, and an abbreviation with the colour as the only other channel would be
/// exactly the chip that stops working without colour.
class CompanyChip extends StatelessWidget {
  const CompanyChip({
    super.key,
    this.company,
    this.companyId,
    this.companies = const [],
    this.dense = false,
    this.labelled = true,
  });

  /// The company itself, where the caller holds it — a detail payload's `source.companies` is
  /// already a full `CompanySummaryResource` with the name and the accent on it.
  final Company? company;

  /// A bare company id, which is what a list row carries, resolved against [companies].
  final int? companyId;

  /// The reader's grant, for resolving [companyId]. `FiltersController.available` at every call
  /// site: the one list on the handset that holds a company's name and its colour together.
  final List<Company> companies;

  /// Tighter, for a list row where the chip sits beside a figure and a status.
  final bool dense;

  /// Whether the chip names itself to a screen reader.
  ///
  /// True by default, so a chip standing on its own in a detail card is announced as
  /// "Company: …" rather than as a bare name. False where something beside it already says the
  /// word — the scope control in the app bar announces its own.
  final bool labelled;

  /// The company this chip is about, or null when it cannot be named.
  ///
  /// A row can carry a company id this reader's grant does not hold: a list narrowed after the
  /// page was fetched, or a payload from a company that has since been revoked. There is nothing
  /// honest to draw for that — a coloured chip with no name, or one reading "Company 7", asserts
  /// a fact the client does not have — so the chip renders nothing at all and the row reads as
  /// it did before this widget existed.
  Company? get _resolved {
    if (company != null) return company;
    if (companyId == null) return null;

    for (final candidate in companies) {
      if (candidate.id == companyId) return candidate;
    }
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final resolved = _resolved;
    final name = resolved?.displayName.trim();
    if (name == null || name.isEmpty) return const SizedBox.shrink();

    final ink = companyChipInk(companyAccent(resolved), Theme.of(context).brightness);

    final chip = Container(
      padding: dense
          ? const EdgeInsets.symmetric(horizontal: 7, vertical: 2)
          : const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        // The ink at [chipTint], composited over whatever is behind: the card, the sheet or the
        // app bar. The derivation measured the ink against all of them.
        color: ink.withValues(alpha: chipTint),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: ink.withValues(alpha: _chipEdge)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          // The colour said twice, for the glance that does not read the name. Decorative:
          // everything it conveys is in the name beside it, which is why it is excluded from
          // the semantics tree rather than given a label of its own.
          ExcludeSemantics(
            child: Container(
              width: 6,
              height: 6,
              decoration: BoxDecoration(color: ink, shape: BoxShape.circle),
            ),
          ),
          const SizedBox(width: 5),
          Flexible(
            child: Text(
              // A company's name is its own: whichever script it is written in, it keeps its
              // direction inside a screen laid out in the other one, without dragging the line's
              // alignment with it. The `isolated` precedent is the filter sheet's account
              // heading, and the reason an Arabic name in an English list was reading with its
              // punctuation at the wrong end.
              isolated(name),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: ink,
                fontSize: dense ? 11.5 : 12.5,
                fontWeight: FontWeight.w700,
                height: 1.25,
              ),
            ),
          ),
        ],
      ),
    );

    // A list row is the one place the name may be cut: a record number, a status chip and a
    // figure are already competing for the line. The chip is never the only place a record
    // names its company — the detail card spells it out in words — so a cut name costs a glance
    // and not a fact.
    final bounded = ConstrainedBox(
      constraints: BoxConstraints(maxWidth: dense ? 116 : 180),
      child: chip,
    );

    if (!labelled) return bounded;

    return Semantics(
      container: true,
      label: '${Strings.of(context)('details.company')}: $name',
      child: ExcludeSemantics(child: bounded),
    );
  }
}

/// The company label for a record row, with its trailing gap — or nothing at all.
///
/// Returned as a list so that a hidden chip leaves no gap behind it: spread into a `Row`'s
/// children with `...`, it is either both or neither. Every list calls this rather than asking
/// [companyChipsVisible] in its own tree, so the owner's eventual answer to note 6's open
/// question (a) — whether the label stays when only one company is shown — moves one line.
///
/// [companyId] is the bare id every record endpoint sends on its rows. A row whose company the
/// reader's grant cannot name draws nothing, for the reason [CompanyChip] gives.
///
/// Laid out beside the counterparty's name rather than beside the record number, because the
/// question the owner asked is about that pairing — "so that when I am showing all the
/// companies I know which company this customer is under" — and because the record number
/// already shares its line with the document's status.
List<Widget> companyRowChip(FiltersController filters, int? companyId) {
  if (!companyChipsVisible(filters.available, filters.companyIds)) return const [];

  return [
    CompanyChip(
      companyId: companyId,
      companies: filters.available,
      dense: true,
      // The chip is read out as part of the row; the word "company" before every name in a
      // list of fifty is what makes a screen reader unusable on one.
      labelled: false,
    ),
    const SizedBox(width: 6),
  ];
}

/// The company labels for a record's own screen, read off its `source` block.
///
/// A list, because an identity — a customer, a supplier — belongs to as many of the owner's
/// companies as deal with it, and §21 and §25 both ask for them all by name. Empty where the
/// payload names none, which includes a product Odoo shares across a whole account.
///
/// Gated on the same rule as the rows, so a reader looking at one company's world does not get
/// the same name repeated on every screen. [filters] is nullable because one of these screens is
/// also reached from global search, which holds no filter controller; without one there is no
/// grant to judge the rule against and no chip is drawn.
///
/// The chips do NOT replace the facts block's company row. That row is the record's statement of
/// where it is filed, in words, with the Odoo account beside it; this is the glance.
List<Widget> companyHeaderChips(FiltersController? filters, Map<String, dynamic> data) {
  if (filters == null) return const [];
  if (!companyChipsVisible(filters.available, filters.companyIds)) return const [];

  return [for (final company in companiesFromSource(data)) CompanyChip(company: company)];
}
