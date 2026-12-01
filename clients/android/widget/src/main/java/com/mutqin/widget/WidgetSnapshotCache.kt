package com.mutqin.widget

import android.content.Context
import org.json.JSONObject
import java.time.Instant

data class WidgetSnapshotUi(
    val title: String,
    val subtitle: String,
    val isStale: Boolean,
)

object WidgetSnapshotCache {
    private const val PREFS = "mutqin_widget_snapshot"
    private const val KEY_JSON = "payload"

    fun save(context: Context, json: String) {
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit()
            .putString(KEY_JSON, json)
            .apply()
    }

    fun load(context: Context): WidgetSnapshotUi? {
        val raw = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getString(KEY_JSON, null) ?: return null
        val root = JSONObject(raw)
        val block = root.optJSONObject("widgets")?.optJSONObject("continue_learning")
        val hints = root.optJSONObject("client_hints")
        val staleAfter = hints?.optString("stale_after")?.let(Instant::parse)
        val isStale = staleAfter?.isBefore(Instant.now()) == true
        val title = block?.optString("surah_name").takeUnless { it.isNullOrBlank() } ?: "Mutqin"
        val ayah = block?.optInt("ayah_number")?.takeIf { it > 0 }
        val subtitle = ayah?.let { "Ayah $it" }.orEmpty()
        return WidgetSnapshotUi(title = title, subtitle = subtitle, isStale = isStale)
    }
}