import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:nirmaan_mobile/api/api_client.dart';
import 'package:nirmaan_mobile/auth/auth_state.dart';
import 'package:nirmaan_mobile/screens/new_booking_screen.dart';
import 'package:nirmaan_mobile/screens/sales_booking_detail_screen.dart';
import 'package:nirmaan_mobile/screens/sales_bookings_screen.dart';
import 'package:nirmaan_mobile/screens/sales_enquiries_screen.dart';
import 'package:nirmaan_mobile/theme/nirmaan_theme.dart';
import 'package:shared_preferences/shared_preferences.dart';

AuthState _salesAuth() {
  return AuthState()
    ..token = 'test'
    ..loading = false
    ..activeProjectId = 1
    ..user = AuthUser(
      id: 3,
      name: 'Sales',
      email: 'sales@nirmaan.local',
      roleCode: 'ps',
      roleName: 'Sales',
      projects: [
        {'id': 1, 'name': 'Son Signature'},
      ],
    );
}

Future<void> _pump(WidgetTester tester, Widget home) async {
  SharedPreferences.setMockInitialValues({});
  NirmaanColors.use(nirmaanLight);
  tester.view.physicalSize = const Size(1170, 2532);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(MaterialApp(theme: buildNirmaanTheme(), home: home));
  await tester.pump();
  await tester.pump();
}

Map<String, dynamic> _lead(int id) {
  final n = id.toString().padLeft(2, '0');
  return {
    'id': id,
    'name': 'Lead $n',
    'mobile': '90000000$n',
    'looking_for': ['2 BHK'],
    'interest': 'Warm',
    'status': 'new',
    'follow_up_badge': '',
  };
}

Map<String, dynamic> _booking(int id) {
  final n = id.toString().padLeft(2, '0');
  return {
    'id': id,
    'customer_name': 'Buyer $n',
    'customer_mobile': '91000000$n',
    'agreement_value': 4500000,
    'received_pct': 10,
    'stage': 'booked',
    'approval_status': 'approved',
    'flat': {'label': 'B-11$n'},
  };
}

void main() {
  testWidgets('Leads list pages through a long result set', (tester) async {
    ApiClient.httpClient = MockClient((req) async {
      if (!req.url.path.endsWith('/enquiries')) return http.Response('{}', 404);
      final page = int.parse(req.url.queryParameters['page'] ?? '1');
      final start = page == 1 ? 1 : 26;
      final end = page == 1 ? 25 : 30;
      return http.Response(
        jsonEncode({
          'data': [for (var i = start; i <= end; i++) _lead(i)],
          'counts': {'all': 30, 'new': 30},
          'meta': {'current_page': page, 'last_page': 2, 'per_page': 25, 'total': 30},
        }),
        200,
      );
    });

    await _pump(tester, Scaffold(body: SalesEnquiriesScreen(auth: _salesAuth())));

    expect(find.text('Lead 01'), findsOneWidget);
    expect(find.text('Showing 25 of 30'), findsOneWidget);
    expect(find.text('Lead 26'), findsNothing);

    await tester.scrollUntilVisible(find.text('Lead 25'), 400, scrollable: find.byType(Scrollable).last);
    await tester.pump();
    await tester.pump();

    expect(find.text('Lead 26'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Showing 30 of 30'), -400, scrollable: find.byType(Scrollable).last);
    expect(find.text('Showing 30 of 30'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Bookings list pages through a long result set', (tester) async {
    ApiClient.httpClient = MockClient((req) async {
      if (!req.url.path.endsWith('/bookings')) return http.Response('{}', 404);
      final page = int.parse(req.url.queryParameters['page'] ?? '1');
      final start = page == 1 ? 1 : 26;
      final end = page == 1 ? 25 : 28;
      return http.Response(
        jsonEncode({
          'data': [for (var i = start; i <= end; i++) _booking(i)],
          'stage_counts': {'booked': 28},
          'meta': {'current_page': page, 'last_page': 2, 'per_page': 25, 'total': 28},
        }),
        200,
      );
    });

    await _pump(tester, Scaffold(body: SalesBookingsScreen(auth: _salesAuth())));

    expect(find.text('Buyer 01'), findsOneWidget);
    expect(find.text('Showing 25 of 28'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('Buyer 25'), 400, scrollable: find.byType(Scrollable).last);
    await tester.pump();
    await tester.pump();

    expect(find.text('Buyer 26'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, 2400));
    await tester.pump();
    expect(find.text('Showing 28 of 28'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('New booking shows flats by floor with available, reserved and booked states', (tester) async {
    ApiClient.httpClient = MockClient((req) async {
      if (!req.url.path.endsWith('/flats')) return http.Response('{}', 404);
      return http.Response(
        jsonEncode({
          'wings': ['A', 'B'],
          'configurations': ['2 BHK', '3 BHK'],
          'data': [
            for (var floor = 1; floor <= 8; floor++)
              for (final number in ['01', '02', '03'])
                {
                  'id': floor * 10 + int.parse(number),
                  'wing': 'B',
                  'number': '$floor$number',
                  'floor': floor,
                  'configuration': number == '03' ? '3 BHK' : '2 BHK',
                  'carpet_area': '742.00',
                  'status': floor == 8 && number == '01'
                      ? 'booked'
                      : floor == 8 && number == '02'
                      ? 'reserved'
                      : 'available',
                },
            {
              'id': 1,
              'wing': 'A',
              'number': '101',
              'floor': 1,
              'configuration': '2 BHK',
              'carpet_area': '742.00',
              'status': 'available',
            },
          ],
        }),
        200,
      );
    });

    await _pump(tester, NewBookingScreen(auth: _salesAuth()));

    expect(find.text('23 available · 1 reserved · 1 booked'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('B-801'), 300, scrollable: find.byType(Scrollable).first);
    expect(find.text('Floor 8'), findsOneWidget);
    expect(find.text('BOOKED'), findsOneWidget);
    expect(find.text('RESERVED'), findsOneWidget);

    await tester.ensureVisible(find.text('B-801'));
    await tester.pump();
    await tester.tap(find.text('B-801'));
    await tester.pump();
    expect(find.text('B-801 is already booked.'), findsOneWidget);

    await tester.ensureVisible(find.text('B-802'));
    await tester.pump();
    await tester.tap(find.text('B-802'));
    await tester.pump();
    expect(find.text('B-802 is reserved until accounts decide.'), findsOneWidget);

    await tester.ensureVisible(find.text('B-803'));
    await tester.pump();
    await tester.tap(find.text('B-803'));
    await tester.pump();
    expect(find.textContaining('Selected B-803'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('Available (23)'), -300, scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('Available (23)'));
    await tester.pump();
    expect(find.text('BOOKED'), findsNothing);
    expect(find.text('RESERVED'), findsNothing);
    expect(find.text('B-803'), findsWidgets);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Booking detail keeps follow-up actions compact and history readable', (tester) async {
    ApiClient.httpClient = MockClient((req) async {
      final path = req.url.path;
      if (path.endsWith('/payment-modes')) {
        return http.Response(jsonEncode({'data': [{'id': 1, 'name': 'UPI'}]}), 200);
      }
      if (path.endsWith('/bookings/4')) {
        return http.Response(
          jsonEncode({
            'data': {
              'id': 4,
              'customer_name': 'Tanmay Jadhav',
              'customer_mobile': '8585858585',
              'agreement_value': 4500000,
              'received_approved': 0,
              'received_pct': 0,
              'booking_date': '2026-12-10',
              'stage': 'booked',
              'approval_status': 'approved',
              'next_stage': 'agreement_pending',
              'next_follow_up_at': '2026-12-14',
              'next_follow_up_task': 'Share draft agreement',
              'flat': {'label': 'B-1103'},
              'payments': [],
              'notes': [
                {'id': 3, 'user': 'Accounts', 'body': 'Booking approved.', 'created_at': '2026-12-10T11:31:00+05:30'},
                {'id': 2, 'user': 'Sales', 'body': 'Booking created - awaiting approval.', 'created_at': '2026-12-10T11:29:00+05:30'},
                {
                  'id': 1,
                  'user': 'Sales',
                  'body': 'Follow-up scheduled for 14 Dec 2026 - Share draft agreement.',
                  'created_at': '2026-12-10T11:29:00+05:30',
                },
                {'id': 4, 'user': 'Sales', 'body': 'Customer asked for the draft today.', 'created_at': '2026-12-10T12:10:00+05:30'},
              ],
            },
          }),
          200,
        );
      }
      return http.Response('{}', 404);
    });

    await _pump(tester, SalesBookingDetailScreen(auth: _salesAuth(), bookingId: 4));
    await tester.pump();
    expect(find.text('B-1103'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('Mark done'), 300, scrollable: find.byType(Scrollable).first);
    expect(find.text('Change date'), findsOneWidget);
    final done = tester.getSize(find.widgetWithText(OutlinedButton, 'Mark done'));
    expect(done.width, lessThan(220));

    await tester.scrollUntilVisible(find.text('Save note'), 300, scrollable: find.byType(Scrollable).first);
    final save = tester.widget<OutlinedButton>(find.widgetWithText(OutlinedButton, 'Save note'));
    expect(save.onPressed, isNull);

    await tester.scrollUntilVisible(find.text('Booking approved.'), 240, scrollable: find.byType(Scrollable).first);
    expect(find.text('Customer asked for the draft today.'), findsOneWidget);
    expect(find.text('HISTORY'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
