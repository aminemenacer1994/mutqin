# Mutqin WidgetKit (iOS / macOS)

SwiftUI + WidgetKit extension that loads `GET /api/v1/widgets/snapshot` with a widget-scoped Sanctum token.

## Setup

1. Open your iOS host `.xcodeproj`, or mirror the macOS layout in [`clients/macos`](../macos) for a full WidgetKit + host reference.
2. Add an **App Group** (`group.com.mutqin.shared`) to the host app and `MutqinWidgets` target.
3. Copy `MutqinWidgets/` into the extension target.
4. On first launch after login, call `POST /api/v1/widgets/devices` from the host and store `plain_text_token` in Keychain; mirror a redacted snapshot JSON into the App Group container via `WidgetSnapshotStore.swift`.
5. Configure the widget timeline with `WidgetCenter.reloadTimelines` and respect `ttl_seconds` from the payload.

## Signing

- Apple Developer Program team for WidgetKit entitlement.
- App Group + Keychain Access Groups matching the host bundle id.

## Tests

- Run snapshot decoding unit tests in `MutqinWidgetsTests`.
- Validate deep links with the allow-listed routes in `config/widgets.php`.