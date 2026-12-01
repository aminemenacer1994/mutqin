package com.mutqin.widget

import android.content.Context
import androidx.glance.GlanceId
import androidx.glance.GlanceModifier
import androidx.glance.appwidget.GlanceAppWidget
import androidx.glance.appwidget.provideContent
import androidx.glance.layout.Column
import androidx.glance.layout.padding
import androidx.glance.text.Text
import androidx.glance.unit.ColorProvider
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

/**
 * Reads the latest cached snapshot written by [WidgetSnapshotWorker].
 */
class MutqinGlanceWidget : GlanceAppWidget() {
    override suspend fun provideGlance(context: Context, id: GlanceId) {
        val snapshot = withContext(Dispatchers.IO) {
            WidgetSnapshotCache.load(context)
        }
        val stale = snapshot?.isStale == true
        val title = snapshot?.title ?: context.getString(R.string.widget_open_mutqin)
        val subtitle = snapshot?.subtitle.orEmpty()

        provideContent {
            Column(modifier = GlanceModifier.padding(12.dp)) {
                Text(text = "Mutqin")
                if (stale) {
                    Text(text = context.getString(R.string.widget_stale))
                }
                Text(text = title)
                if (subtitle.isNotEmpty()) {
                    Text(text = subtitle)
                }
            }
        }
    }
}