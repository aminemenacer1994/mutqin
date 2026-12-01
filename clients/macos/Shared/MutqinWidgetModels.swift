import Foundation
import WidgetKit

struct MutqinWidgetEntry: TimelineEntry {
    let date: Date
    let title: String
    let subtitle: String
    let isStale: Bool
    let deepLink: URL?
}

enum MutqinWidgetPayloadReader {
    static func entry(for widgetKey: String, fallbackStale: Bool) -> MutqinWidgetEntry {
        guard let data = WidgetSnapshotStore.load() else {
            return placeholderEntry(fallbackStale: fallbackStale)
        }
        return entry(for: widgetKey, snapshot: data, fallbackStale: fallbackStale)
    }

    static func entry(for widgetKey: String, snapshot data: Data, fallbackStale: Bool) -> MutqinWidgetEntry {
        guard let json = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              let widgets = json["widgets"] as? [String: Any],
              let block = widgets[widgetKey] as? [String: Any]
        else {
            return MutqinWidgetEntry(
                date: .now,
                title: "Open Mutqin",
                subtitle: "Sign in to refresh",
                isStale: fallbackStale,
                deepLink: nil
            )
        }

        let hints = json["client_hints"] as? [String: Any]
        let staleAfter = (hints?["stale_after"] as? String).flatMap { ISO8601DateFormatter().date(from: $0) }
        let isStale = staleAfter.map { Date() > $0 } ?? false

        let title: String
        let subtitle: String
        switch widgetKey {
        case "continue_learning", "last_memorisation_session":
            title = (block["surah_name"] as? String) ?? "Memorise"
            if let ayah = block["ayah_number"] as? Int {
                subtitle = "Ayah \(ayah)"
            } else {
                subtitle = ""
            }
        case "smart_revision":
            let outstanding = block["outstanding_count"] as? Int ?? 0
            let dueToday = block["due_today_count"] as? Int ?? 0
            if block["is_empty"] as? Bool == true {
                title = "Caught up"
                subtitle = "No revision due"
            } else if let primary = block["primary_reminder"] as? [String: Any],
                      let surah = primary["surah_name"] as? String
            {
                title = surah
                subtitle = outstanding > 0 ? "\(outstanding) due" : (dueToday > 0 ? "\(dueToday) today" : "Revision")
            } else {
                title = "Revision"
                subtitle = dueToday > 0 ? "\(dueToday) today" : ""
            }
        default:
            title = "Mutqin"
            subtitle = ""
        }

        let link = (block["deep_link"] as? String).flatMap(URL.init(string:))

        return MutqinWidgetEntry(date: .now, title: title, subtitle: subtitle, isStale: isStale, deepLink: link)
    }

    private static func placeholderEntry(fallbackStale: Bool) -> MutqinWidgetEntry {
        MutqinWidgetEntry(
            date: .now,
            title: "Open Mutqin",
            subtitle: "Sign in to refresh",
            isStale: fallbackStale,
            deepLink: nil
        )
    }
}