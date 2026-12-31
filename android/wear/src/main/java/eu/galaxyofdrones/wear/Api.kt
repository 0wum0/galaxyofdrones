package eu.galaxyofdrones.wear

import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.util.Locale

/** @property status the answer of the server, 0 without a connection */
class ApiError(val status: Int, message: String? = null) : Exception(message)

/** Talks to the game. It blocks, so never call it on the main thread. */
class Api(private val token: () -> String?, private val base: String = BuildConfig.GAME_URL) {
    fun get(path: String) = call("GET", path)

    fun call(method: String, path: String, body: JSONObject? = null): JSONObject {
        val connection = try {
            URL("$base/api/wear/$path").openConnection() as HttpURLConnection
        } catch (e: IOException) {
            throw ApiError(0)
        }

        try {
            connection.connectTimeout = 10_000
            connection.readTimeout = 20_000
            connection.requestMethod = method
            // A key must never follow to another address.
            connection.instanceFollowRedirects = false
            connection.setRequestProperty("Accept", "application/json")
            connection.setRequestProperty("Accept-Language", Locale.getDefault().toLanguageTag())
            connection.setRequestProperty("User-Agent", "GalaxyOfDronesWear/${BuildConfig.VERSION_NAME}")
            token()?.let { connection.setRequestProperty("Authorization", "Bearer $it") }

            if (method != "GET") {
                val bytes = (body ?: JSONObject()).toString().toByteArray()

                connection.doOutput = true
                connection.setRequestProperty("Content-Type", "application/json")
                connection.setFixedLengthStreamingMode(bytes.size)
                connection.outputStream.use { it.write(bytes) }
            }

            val status = connection.responseCode
            val text = (if (status < 400) connection.inputStream else connection.errorStream)
                ?.bufferedReader()?.use { it.readText() }.orEmpty()
            val json = runCatching { JSONObject(text) }.getOrNull()

            if (status !in 200..299) {
                throw ApiError(status, json?.optJSONObject("errors")?.let { errors ->
                    errors.keys().asSequence().firstOrNull()?.let { errors.optJSONArray(it)?.optString(0) }
                })
            }

            return json ?: JSONObject()
        } catch (e: IOException) {
            throw ApiError(0)
        } finally {
            connection.disconnect()
        }
    }
}
