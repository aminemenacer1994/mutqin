import Foundation
import WidgetKit

/// Secure shared snapshot for WidgetKit (App Group). Host app writes; extension reads.
enum WidgetSnapshotStore {
    static let appGroupId = "group.com.mutqin.shared"
    static let fileName = "widget-snapshot-v1.json"

    static var containerURL: URL? {
        FileManager.default.containerURL(forSecurityApplicationGroupIdentifier: appGroupId)
    }

    static func save(_ data: Data) throws {
        guard let url = containerURL?.appendingPathComponent(fileName) else {
            throw NSError(domain: "MutqinWidgets", code: 1)
        }
        try data.write(to: url, options: [.atomic, .completeFileProtectionUnlessOpen])
        WidgetCenter.shared.reloadAllTimelines()
    }

    static func load() -> Data? {
        guard let url = containerURL?.appendingPathComponent(fileName) else { return nil }
        return try? Data(contentsOf: url)
    }
}