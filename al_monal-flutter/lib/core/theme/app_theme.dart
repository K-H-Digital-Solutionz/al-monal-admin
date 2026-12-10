import 'package:flutter/material.dart';

/// Al Monal brand colors (from design mockup)
class AppColors {
  static const Color black = Color(0xFF0B0F14);
  static const Color navy = Color(0xFF15332F);
  static const Color primary = Color(0xFF146557);
  static const Color line = Color(0xFFDDE7E3);
  static const Color gold = Color(0xFFC9A227);
  static const Color goldLight = Color(0xFFD4AF37);
  static const Color card = Color(0xFFFFFFFF);
  static const Color bg = Color(0xFFF4F7F6);
  static const Color textDark = Color(0xFF182C29);
  static const Color textMuted = Color(0xFF516560);
  static const Color green = Color(0xFF10B981);
  static const Color greenBg = Color(0xFFE4F3EC);
  static const Color grayBadge = Color(0xFFE8EEED);
}

class AppTheme {
  static ThemeData get light => ThemeData(
        useMaterial3: true,
        scaffoldBackgroundColor: AppColors.bg,
        primaryColor: AppColors.primary,
        hoverColor: AppColors.greenBg,
        focusColor: const Color(0xFFC9E5DA),
        textTheme: const TextTheme(
          titleLarge:
              TextStyle(color: AppColors.textDark, fontWeight: FontWeight.w700),
          titleMedium:
              TextStyle(color: AppColors.textDark, fontWeight: FontWeight.w700),
        ),
        snackBarTheme: const SnackBarThemeData(
          behavior: SnackBarBehavior.floating,
          backgroundColor: AppColors.navy,
          contentTextStyle: TextStyle(color: Colors.white),
        ),
        colorScheme: ColorScheme.fromSeed(
          seedColor: AppColors.primary,
          primary: AppColors.primary,
          secondary: AppColors.gold,
        ),
        appBarTheme: const AppBarTheme(
          backgroundColor: AppColors.navy,
          foregroundColor: Colors.white,
          elevation: 0,
          centerTitle: false,
        ),
        navigationBarTheme: const NavigationBarThemeData(
          height: 68,
          backgroundColor: AppColors.card,
          indicatorColor: AppColors.greenBg,
          elevation: 0,
        ),
        inputDecorationTheme: InputDecorationTheme(
          filled: true,
          fillColor: Colors.white,
          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(12),
            borderSide: const BorderSide(color: Color(0xFF829A94)),
          ),
          focusedBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(12),
            borderSide: const BorderSide(color: AppColors.primary, width: 2),
          ),
          contentPadding:
              const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
        ),
        outlinedButtonTheme: OutlinedButtonThemeData(
          style: OutlinedButton.styleFrom(
            minimumSize: const Size(48, 46),
            shape:
                RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          ),
        ),
        elevatedButtonTheme: ElevatedButtonThemeData(
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.primary,
            foregroundColor: Colors.white,
            minimumSize: const Size.fromHeight(52),
            shape:
                RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          ),
        ),
      );
}
