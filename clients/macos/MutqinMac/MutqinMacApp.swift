import SwiftUI
import WebKit

@main
struct MutqinMacApp: App {
    @StateObject private var sync = WidgetSyncCoordinator(
        cookieStore: WKWebsiteDataStore.default().httpCookieStore
    )

    var body: some Scene {
        WindowGroup {
            ContentView()
                .environmentObject(sync)
        }
        .commands {
            CommandGroup(after: .appInfo) {
                Button("Refresh widgets") {
                    Task { await sync.refreshIfPossible() }
                }
                .keyboardShortcut("r", modifiers: [.command, .shift])
            }
        }
        Settings {
            SettingsView()
        }
    }
}