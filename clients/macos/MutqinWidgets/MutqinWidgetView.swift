import SwiftUI
import WidgetKit

struct MutqinWidgetView: View {
    let entry: MutqinWidgetEntry

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            Text("Mutqin")
                .font(.caption)
                .foregroundStyle(.secondary)
            if entry.isStale {
                Text("May be out of date")
                    .font(.caption2)
                    .foregroundStyle(.orange)
            }
            Text(entry.title)
                .font(.headline)
                .lineLimit(2)
            if !entry.subtitle.isEmpty {
                Text(entry.subtitle)
                    .font(.caption)
                    .foregroundStyle(.secondary)
            }
            Spacer(minLength: 0)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .topLeading)
        .widgetURL(entry.deepLink)
        .accessibilityElement(children: .combine)
    }
}