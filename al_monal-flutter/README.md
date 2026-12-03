# Al Monal Rider

Flutter client for the Laravel rider API. Run Flutter commands from this directory.

## Project structure

```text
lib/
  main.dart                     Flutter entry point
  app/                          App shell, theme wiring, session routing
  core/
    config/                     Build configuration and storage keys
    location/                   Device location and permission helpers
    theme/                      Shared colors and Material theme
  data/
    models/                     Models used by the API and screens
    remote/                     HTTP client for the Laravel API
  features/
    auth/                       Sign-in screen and session state
    orders/                     Job lists, order details, history, local cache
    profile/                    Rider header and profile sheet
test/                           Flutter tests
```

Keep feature UI and feature-specific state together. Put shared device helpers and theme in `core/`, and API requests and shared response models in `data/`. The app shell wires the screens to the existing Provider session state.

## Run locally

Start the Laravel API from the repository root before launching the rider app.

```bash
flutter pub get
flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api
flutter test
```

For an Android emulator, use `http://10.0.2.2:8000/api`. For a physical device on the same network, use the development machine's LAN IP. The default API URL is configured in `lib/core/config/app_constants.dart`.

Local demo login uses `ali.rider@delivery.com` and `password`.

## Rider workflow

Sign in, accept a job or open an assignment in **My Jobs**, record the payment, confirm delivery, and complete the order. Completed and cancelled jobs appear in **Done**. The foreground job lists refresh periodically.
