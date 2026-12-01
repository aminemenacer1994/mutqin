# Mutqin Mac (WidgetKit)

Native macOS shell for Mutqin: SwiftUI window with `WKWebView`, plus a **WidgetKit** extension for Notification Centre (continue learning and smart revision).

Uses the same v1 widget API as iOS and Android (`POST /api/v1/widgets/devices`, `GET /api/v1/widgets/snapshot`). See [widgets-native-integration.md](../../docs/widgets-native-integration.md).

## Requirements

- macOS 14+
- Xcode 15+
- [XcodeGen](https://github.com/yonaskolb/XcodeGen) (`brew install xcodegen`)
- Apple Developer Program (App Group + distribution)

## Generate and open

```bash
cd clients/macos
xcodegen generate
open Mutqin.xcodeproj
```

Select the **MutqinMac** scheme, set your Team, and run.

## Capabilities

1. **App Group** `group.com.mutqin.shared` on **MutqinMac** and **MutqinWidgets** (entitlements are in `Config/`).
2. **Hardened Runtime** / App Sandbox with **Outgoing Connections (Client)** for the host target.

## Behaviour

1. The app loads Mutqin in a sandboxed web view (default `https://mutqin.ai`; override in **Mutqin → Settings** for local dev).
2. After you sign in and reach a learning route, the host enrolls this Mac (`platform: macos`), stores the widget bearer token in Keychain, and pulls a snapshot into the App Group container.
3. Widget timelines honour `ttl_seconds` with a 30-minute fallback refresh; use **Mutqin → Refresh widgets** (⇧⌘R) to force a sync.
4. On logout routes, re-enrollment runs on the next authenticated session.

## Widgets

| Widget | API key | Sizes (macOS) |
|--------|---------|----------------|
| Continue learning | `continue_learning` | Small, Medium, Large |
| Smart revision | `smart_revision` | Small, Medium, Large |

Add them from **Notification Centre → Edit Widgets**.

## Tests

```bash
xcodebuild -scheme MutqinMac -destination 'platform=macOS' test
```

## Relation to `clients/ios`

`clients/ios/MutqinWidgets` remains the iOS reference sources. macOS uses the same App Group id and snapshot filename; when you change widget parsing, update `clients/macos/Shared` and mirror critical fixes in `clients/ios` if needed.