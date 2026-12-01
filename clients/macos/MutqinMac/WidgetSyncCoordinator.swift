import Foundation
import WebKit
import WidgetKit

@MainActor
final class WidgetSyncCoordinator: ObservableObject {
    @Published private(set) var lastSyncAt: Date?
    @Published private(set) var lastError: String?
    @Published private(set) var isSyncing = false

    private let cookieStore: WKHTTPCookieStore
    private var refreshTask: Task<Void, Never>?

    init(cookieStore: WKHTTPCookieStore) {
        self.cookieStore = cookieStore
    }

    func schedulePeriodicRefresh() {
        refreshTask?.cancel()
        refreshTask = Task {
            while !Task.isCancelled {
                await refreshIfPossible()
                try? await Task.sleep(for: .seconds(900))
            }
        }
    }

    func refreshIfPossible() async {
        guard !isSyncing else { return }
        isSyncing = true
        defer { isSyncing = false }

        let api = WidgetAPIClient(baseURL: resolvedBaseURL)
        do {
            try await api.enrollDeviceIfNeeded(cookieStore: cookieStore)
            let snapshot = try await api.fetchSnapshot()
            try WidgetSnapshotStore.save(snapshot)
            lastSyncAt = .now
            lastError = nil
        } catch {
            lastError = error.localizedDescription
        }
    }

    func logout(cookieStore: WKHTTPCookieStore) async {
        let api = WidgetAPIClient(baseURL: resolvedBaseURL)
        await api.revokeDevice(cookieStore: cookieStore)
        lastSyncAt = nil
        lastError = nil
        WidgetCenter.shared.reloadAllTimelines()
    }

    func cancel() {
        refreshTask?.cancel()
    }

    private var resolvedBaseURL: URL {
        URL(string: UserDefaults.standard.string(forKey: "mutqin.baseURL") ?? "") ?? MutqinConfig.defaultBaseURL
    }
}