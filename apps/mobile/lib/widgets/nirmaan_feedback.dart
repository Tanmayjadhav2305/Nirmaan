import 'package:flutter/material.dart';

import '../theme/nirmaan_theme.dart';

void showNirmaanSnack(
  BuildContext context,
  String message, {
  bool error = false,
}) {
  ScaffoldMessenger.of(context).hideCurrentSnackBar();
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      content: Text(
        message,
        style: TextStyle(color: error ? NirmaanColors.danger : NirmaanColors.text),
      ),
      backgroundColor: NirmaanColors.bgElevated,
    ),
  );
}
