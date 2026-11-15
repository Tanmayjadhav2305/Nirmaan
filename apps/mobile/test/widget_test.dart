import 'package:flutter_test/flutter_test.dart';
import 'package:nirmaan_mobile/main.dart';

void main() {
  testWidgets('App boots', (tester) async {
    await tester.pumpWidget(const NirmaanApp());
    await tester.pump();
    expect(find.byType(NirmaanApp), findsOneWidget);
  });
}
