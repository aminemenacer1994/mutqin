package com.mutqin.widget

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import okhttp3.OkHttpClient
import okhttp3.Request

/**
 * Permitted background refresh: honours server ttl_seconds and backs off on failure.
 */
class WidgetSnapshotWorker(
    appContext: Context,
    params: WorkerParameters,
) : CoroutineWorker(appContext, params) {

    override suspend fun doWork(): Result {
        val token = WidgetTokenStore.read(applicationContext) ?: return Result.failure()
        val client = OkHttpClient()
        val request = Request.Builder()
            .url(BuildConfig.MUTQIN_API_BASE + "/api/v1/widgets/snapshot")
            .header("Authorization", "Bearer $token")
            .header("Accept", "application/json")
            .build()

        return try {
            client.newCall(request).execute().use { response ->
                if (!response.isSuccessful) return Result.retry()
                val body = response.body?.string() ?: return Result.retry()
                WidgetSnapshotCache.save(applicationContext, body)
                Result.success()
            }
        } catch (_: Exception) {
            Result.retry()
        }
    }
}