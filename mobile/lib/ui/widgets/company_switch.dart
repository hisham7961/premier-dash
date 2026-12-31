/// Whose figures the app shows now, at the head of its places and at the foot of the rail: the next company by a
/// stroke, and all of them by a press.
///
/// It chooses what the filter sheet chooses, through the same controller, so the choice is kept the same
/// way and every page follows it.
library;

import 'dart:async';

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../screens/filter_sheet.dart';
import 'company_chip.dart';

/// Says to what stands on a page that the companies are at hand already, so that no second
/// control for them stands in its head.
class CompaniesAtHand extends InheritedWidget {
  const CompaniesAtHand({super.key, required super.child});

  static bool of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<CompaniesAtHand>() != null;

  @override
  bool updateShouldNotify(CompaniesAtHand old) => false;
}

/// Names short enough to stand under a thumb and still tell the companies apart: the words a company has
/// in common with another at the front of its name are left out.
List<String> toldApart(List<String> names) {
  final words = [for (final name in names) name.trim().split(RegExp(r'\s+'))];

  return [
    for (final (index, own) in words.indexed)
      own
          .skip(() {
            var shared = 0;
            for (final (other, theirs) in words.indexed) {
              if (other == index) continue;
              var at = 0;
              while (at < own.length && at < theirs.length && own[at] == theirs[at]) {
                at++;
              }
              if (at > shared && at < own.length) shared = at;
            }

            return shared;
          }())
          .join(' '),
  ];
}

class CompanySwitch extends StatefulWidget {
  const CompanySwitch({super.key, required this.filters, this.isWide = false, this.title});

  final FiltersController filters;
  final bool isWide;

  /// The name of the page, over whose figures it shows.
  final Widget? title;

  @override
  State<CompanySwitch> createState() => _CompanySwitchState();
}

class _CompanySwitchState extends State<CompanySwitch> {
  /// Where the thumb is while it goes on. Every page asks again for a company, so only the one it
  /// stops at is chosen.
  int? _at;
  Timer? _stopped;

  FiltersController get _filters => widget.filters;

  /// Each company alone, and all of them where they may be read together.
  List<Set<int>> get _choices => [
    for (final company in _filters.available) {company.id},
    if (_filters.canCombine) {for (final company in _filters.available) company.id},
  ];

  @override
  void dispose() {
    _stopped?.cancel();
    super.dispose();
  }

  int get _now => _at ?? _choices.indexWhere((one) => setEquals(one, _filters.companyIds));

  void _step(int way) {
    final choices = _choices;
    final next = (_now < 0 ? (way > 0 ? 0 : choices.length - 1) : _now + way) % choices.length;
    setState(() => _at = next);
    _stopped?.cancel();
    _stopped = Timer(const Duration(milliseconds: 450), () {
      setState(() => _at = null);
      _filters.setCompanies(choices[next]);
    });
  }

  /// A choice by its number, or what is chosen now where that is neither one nor all of them.
  ({String short, String whole}) _called(Strings strings, int index) {
    final companies = _filters.available;
    if (index >= 0 && index < companies.length) {
      return (
        short: toldApart([for (final one in companies) one.displayName])[index],
        whole: companies[index].displayName,
      );
    }
    final scope = companyScope(companies, _filters.companyIds);
    final words = index == companies.length || scope.kind == CompanyScopeKind.all
        ? strings('filters.allCompanies')
        : scope.kind == CompanyScopeKind.none
        ? strings('filters.companies')
        : strings.plural('filters.nCompanies', scope.count);

    return (short: words, whole: words);
  }

  /// The colour of the one company a choice is, and none where it is several.
  Color? _colourOf(int index) => index >= 0 && index < _filters.available.length
      ? companyAccent(_filters.available[index])
      : null;

  /// Whose figures these are now leads, with its mark. The others stand under it, and one press goes over to them: the
  /// page stays where it is.
  Future<void> _choose() async {
    final strings = Strings.of(context);
    final now = _now;
    final companies = _filters.available;
    final short = toldApart([for (final one in companies) one.displayName]);

    /// What stands under a name: its account, the companies that are read together, or what adding them up means.
    String? under(int index) {
      if (index >= 0 && index < companies.length) {
        return _filters.spansAccounts ? companies[index].connectionName : null;
      }
      if (index == companies.length) return strings('filters.addedUp');

      return [
        for (final (at, one) in companies.indexed)
          if (_filters.companyIds.contains(one.id)) '\u2068${short[at]}\u2069',
      ].join(' · ');
    }

    void choose(BuildContext sheet, Set<int> choice) {
      Navigator.of(sheet).pop();
      Feel.choose();
      _filters.setCompanies(choice);
    }

    await openSheet<void>(
      context,
      title: strings('filters.companies'),
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Tile(
            rank: Rank.lead,
            padding: EdgeInsets.zero,
            child: Builder(
              builder: (context) => ListTile(
                contentPadding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
                horizontalTitleGap: Space.four,
                leading: WhoseMark(
                  now >= 0 && now < short.length ? short[now] : '',
                  colour: _colourOf(now),
                  size: 56,
                ),
                title: NameText(
                  _called(strings, now).whole,
                  style: context.type.titleLarge?.copyWith(height: 1.25),
                ),
                subtitle: switch (under(now)) {
                  final words? => Padding(
                    padding: const EdgeInsets.only(top: Space.one),
                    child: Text(
                      words,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ),
                  null => null,
                },
                trailing: Icon(Signs.check, size: 22, color: context.shades.text),
                selected: true,
                selectedTileColor: context.shades.tile.withValues(alpha: 0),
                onTap: () => Navigator.of(sheet).pop(),
              ),
            ),
          ),
          const SizedBox(height: Space.two),
          for (final (index, choice) in _choices.indexed)
            if (index != now)
              ListTile(
                minTileHeight: 60,
                contentPadding: const EdgeInsets.symmetric(horizontal: Space.three),
                horizontalTitleGap: Space.three,
                leading: WhoseMark(
                  index < short.length ? short[index] : '',
                  colour: _colourOf(index),
                  size: 40,
                ),
                title: NameText(_called(strings, index).whole),
                subtitle: switch (under(index)) {
                  final words? => Text(
                    words,
                    style: sheet.type.bodySmall?.copyWith(color: sheet.shades.text2),
                  ),
                  null => null,
                },
                onTap: () => choose(sheet, choice),
              ),
          if (_filters.canCombine && companies.length > 2)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Act(
                strings('kit.several'),
                sign: Signs.tune,
                onPressed: () {
                  Navigator.of(sheet).pop();
                  showFilterSheet(context, _filters, section: FilterSection.companies);
                },
              ),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: _filters,
    builder: (context, _) {
      if (!companyScopeControlVisible(_filters.available)) {
        return widget.title ?? const SizedBox.shrink();
      }
      final strings = Strings.of(context);
      final all = _choices.length;
      final now = _called(strings, _now);

      return WhoseKey(
        name: now.short,
        colour: _colourOf(_now),
        says: strings('scope.companiesShown'),
        hint: strings('kit.switchCompany'),
        spoken: now.whole,
        next: _called(strings, (_now + 1) % all).whole,
        before: _called(strings, (_now < 0 ? all - 1 : _now - 1) % all).whole,
        onTap: _choose,
        onStep: _step,
        isWide: widget.isWide,
        title: widget.title,
        about: widget.isWide ? null : strings('range.${_filters.preset}'),
      );
    },
  );
}
