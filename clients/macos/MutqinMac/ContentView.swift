import SwiftUI

struct ContentView: View {
    @AppStorage("mutqin.baseURL") private var baseURLString = MutqinConfig.defaultBaseURL.absoluteString
    @EnvironmentObject private var sync: WidgetSyncCoordinator

    var body: some View {
        VStack(spacing: 0) {
            if let error = sync.lastError {
                HStack {
                    Text(error)
                        .font(.caption)
                        .foregroundStyle(.secondary)
                        .lineLimit(2)
                    Spacer()
                    Button("Retry") {
                        Task { await sync.refreshIfPossible() }
                    }
                    .controlSize(.small)
                }
                .padding(8)
                .background(.quaternary.opacity(0.4))
            }

            if let url = URL(string: baseURLString) {
                MutqinWebView(baseURL: url, sync: sync) {
                    Task { await sync.refreshIfPossible() }
                }
            } else {
                Text("Invalid server URL. Fix it in Mutqin → Settings.")
                    .padding()
            }
        }
        .frame(minWidth: 960, minHeight: 640)
        .onAppear {
            sync.schedulePeriodicRefresh()
        }
        .onDisappear {
            sync.cancel()
        }
    }
}