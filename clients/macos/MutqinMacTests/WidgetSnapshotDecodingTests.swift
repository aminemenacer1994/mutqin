import XCTest
@testable import MutqinMac

final class WidgetSnapshotDecodingTests: XCTestCase {
    func testContinueLearningPayload() throws {
        let json: [String: Any] = [
            "widgets": [
                "continue_learning": [
                    "surah_name": "Al-Fatiha",
                    "ayah_number": 3,
                    "deep_link": "https://mutqin.ai/memorisation?surah=1",
                ],
            ],
        ]
        let data = try JSONSerialization.data(withJSONObject: json)

        let entry = MutqinWidgetPayloadReader.entry(for: "continue_learning", snapshot: data, fallbackStale: false)
        XCTAssertEqual(entry.title, "Al-Fatiha")
        XCTAssertEqual(entry.subtitle, "Ayah 3")
        XCTAssertEqual(entry.deepLink?.absoluteString, "https://mutqin.ai/memorisation?surah=1")
    }

    func testSmartRevisionPayload() throws {
        let json: [String: Any] = [
            "widgets": [
                "smart_revision": [
                    "outstanding_count": 2,
                    "due_today_count": 1,
                    "primary_reminder": ["surah_name": "Al-Mulk"],
                    "deep_link": "https://mutqin.ai/dashboard?tab=revision",
                ],
            ],
        ]
        let data = try JSONSerialization.data(withJSONObject: json)

        let entry = MutqinWidgetPayloadReader.entry(for: "smart_revision", snapshot: data, fallbackStale: false)
        XCTAssertEqual(entry.title, "Al-Mulk")
        XCTAssertEqual(entry.subtitle, "2 due")
    }
}