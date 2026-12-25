import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/state/workforce_view.dart';

import 'workforce_screen.dart';

void main() {
  late FiltersController filters;
  late WorkforceView view;

  void remember([
    List<Map<String, dynamic>> offices = const [
      {},
      {'id': 22, 'name': 'Second Retail'},
      groupOffice,
    ],
  ]) => view.remember(mapOf(workforceOffices(offices: offices)['data']));

  setUp(() {
    filters = FiltersController();
    view = filters.workforce;
  });

  test('without a choice it is the office of the company in view, or the first that is open', () {
    filters.legal.chooseEntity(2);
    remember();
    expect(view.office?['id'], 22);

    filters.legal.chooseEntity(1);
    remember(const [
      {'state': 'off', 'why': 'off'},
      {'id': 22, 'name': 'Second Retail'},
    ]);
    expect(view.office?['id'], isNotNull);
  });

  test('choosing the office of a company chooses the company for the whole app', () {
    remember();
    view.choose('22');
    expect(filters.legal.entity, 2);
    expect(view.office?['id'], 22);
  });

  test('a group is one office of its own, with its companies as a filter', () {
    remember();
    view
      ..choose('30')
      ..narrow({WorkforceFilter.entity: (value: '2', named: null)});
    expect(WorkforceView.isGroup(view.office), isTrue);
    expect(view.query({WorkforceFilter.entity}), {'entity': '2'});
  });

  test('a department goes with the office it belongs to', () {
    remember();
    view
      ..choose('21')
      ..narrow({WorkforceFilter.department: (value: '4', named: null)})
      ..choose('22');
    expect(view.chosen(WorkforceFilter.department), isNull);
  });

  test('a page asks by nothing it does not take', () {
    remember();
    view.narrow({WorkforceFilter.department: (value: '4', named: null)});
    expect(view.query(const {}), isEmpty);
    expect(view.query({WorkforceFilter.department}), {'department': '4'});
  });

  test('an office somebody named and does not hold is refused, and not replaced', () {
    view.readAddress(Uri.parse('/workforce/work?office=77'));
    remember();
    expect(view.wasRefused, isTrue);

    view.forgetNamed();
    expect(view.wasRefused, isFalse);
    expect(view.office, isNotNull);
  });

  test('a link to the company leads to its office', () {
    view.readAddress(Uri.parse('/workforce/work?entity=2'));
    remember();
    expect(view.office?['id'], 22);
    expect(view.wasRefused, isFalse);
  });

  test('nothing of it is left for whoever signs in next', () {
    remember();
    view
      ..choose('22')
      ..readAs(OfficeWay.management)
      ..reset();
    expect(view.offices, isEmpty);
    expect(view.kept, isNull);
    expect(view.way, OfficeWay.office);
  });
}
