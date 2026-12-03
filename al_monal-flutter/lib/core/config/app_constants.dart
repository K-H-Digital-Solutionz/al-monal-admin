class AppConstants {
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://al-monal.khdigitalexperts.com/api',
  );

  static const String tokenKey = 'auth_token';
  static const String userKey = 'user_data';
}
