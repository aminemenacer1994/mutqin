import SwiftUI
import WebKit

struct SettingsView: View {
    @AppStorage("mutqin.baseURL") private var baseURLString = MutqinConfig.defaultBaseURL.absoluteString

    var body: some View {
        Form {
            Section("Server") {
                TextField("Base URL", text: $baseURLString)
                    .textFieldStyle(.roundedBorder)
                Text("Production: https://mutqin.ai — use a local URL only when developing against a dev server.")
                    .font(.caption)
                    .foregroundStyle(.secondary)
            }
            Section("Widgets") {
                Text("After signing in, Mutqin enrolls this Mac for Notification Centre widgets and refreshes snapshots on a schedule. Use Window → Refresh widgets to force an update.")
                    .font(.caption)
                    .foregroundStyle(.secondary)
            }
        }
        .formStyle(.grouped)
        .frame(width: 460)
        .padding()
    }
}