import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/state/strategy_view.dart';

import 'strategy_screen.dart';

void main() {
  late FiltersController filters;
  late StrategyView view;

  void remember([List<Map<String, dynamic>> companies = const [{}, {}, {}]]) =>
      view.remember(strategyCompanies(companies: companies)['data'] as Map<String, dynamic>);

  setUp(() {
    filters = FiltersController();
    view = filters.strategy;
  });

  test('the company is the one of the whole app', () {
    remember();
    view.chooseCompany(2);
    expect(filters.legal.entity, 2);
    expect(view.companyFor(const {})?['id'], 2);
  });

  test('without a choice it is the open one near the books on the screen', () {
    remember(const [
      {
        'books': [10],
        'is_on': false,
      },
      {
        'books': [11],
      },
      {
        'books': [12],
      },
    ]);
    expect(view.companyFor(const {12})?['id'], 3);
    expect(view.companyFor(const {10})?['id'], 2, reason: 'the near one is off, another is open');
    expect(view.companyFor(const {})?['id'], 2);
  });

  test('a brand goes with the company it belongs to, and a country stays', () {
    remember();
    view
      ..chooseCompany(1)
      ..narrow({
        StrategyFilter.brand: (value: '9', named: null),
        StrategyFilter.country: (value: 'OM', named: null),
      })
      ..chooseCompany(2);
    expect(view.chosen(StrategyFilter.brand), isNull);
    expect(view.chosen(StrategyFilter.country)?.value, 'OM');
  });

  test('a page asks by nothing it does not take', () {
    remember();
    view.narrow({StrategyFilter.country: (value: 'OM', named: null)});
    expect(view.query(const {}), isEmpty);
    expect(view.query(const {StrategyFilter.country}), {'country': 'OM'});
    expect(view.query(const {StrategyFilter.basis}), {'tax_basis': 'excluding_tax'});
    expect(view.inAddress(const {StrategyFilter.basis}), {'basis': 'excluding_tax'});
  });

  test('a company that is no longer open leaves the group', () {
    remember();
    view.chooseGroup([1, 2, 3]);
    remember(const [
      {},
      {'closed': 'part_of_the_books'},
      {'is_on': false},
    ]);
    expect(view.group, [1]);
  });

  test('a link to a company off the list is refused until somebody chooses', () {
    view.readAddress(Uri.parse('/strategy/brands?entity=77'));
    remember();
    expect(view.wasRefused, isTrue);
    expect(view.companyFor(const {}), isNull);

    view.chooseCompany(1);
    expect(view.wasRefused, isFalse);
    expect(view.companyFor(const {})?['id'], 1);
  });

  test('the next reader begins with nothing of the one before', () async {
    remember();
    view
      ..chooseGroup([1, 2])
      ..narrow({StrategyFilter.country: (value: 'OM', named: null)});
    await view.reading(3, () async => filters.reset());
    expect(view.group, isEmpty);
    expect(view.depth, 0);
    expect(view.directory, isNull);
    expect(view.chosen(StrategyFilter.country), isNull);
    expect(filters.legal.entity, isNull);
  });
}
