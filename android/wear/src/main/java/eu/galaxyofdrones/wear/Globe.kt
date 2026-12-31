package eu.galaxyofdrones.wear

import android.graphics.BitmapFactory
import android.graphics.BitmapShader
import android.graphics.RuntimeShader
import android.graphics.Shader
import android.os.Build
import androidx.annotation.RequiresApi
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.MutableFloatState
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.withFrameMillis
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.ShaderBrush
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle

/** Seconds for everything that moves, it stands still in the background. */
@Composable
fun rememberSeconds(): MutableFloatState {
    val seconds = remember { mutableFloatStateOf(0f) }
    val owner = LocalLifecycleOwner.current

    LaunchedEffect(owner) {
        owner.repeatOnLifecycle(Lifecycle.State.RESUMED) {
            val offset = seconds.floatValue
            var start = -1L
            var last = 0L

            while (true) {
                withFrameMillis { time ->
                    if (start < 0) {
                        start = time
                    }

                    // Thirty pictures in a second are enough and save the battery.
                    if (time - last >= 30) {
                        last = time
                        seconds.floatValue = offset + (time - start) / 1000f
                    }
                }
            }
        }
    }

    return seconds
}

private const val GLOBE = """
uniform shader surface;
uniform float2 center;
uniform float2 extent;
uniform float radius;
uniform float turn;
layout(color) uniform half4 glow;

half4 main(float2 point) {
    float2 p = (point - center) / radius;
    float d = dot(p, p);

    if (d > 1.0) {
        float light = exp(-(sqrt(d) - 1.0) * 11.0) * (0.55 - 0.35 * (p.x + p.y) / sqrt(d));
        return glow * half(clamp(light, 0.0, 1.0));
    }

    float z = sqrt(1.0 - d);
    // The axis is a little tilted.
    float3 n = float3(p.x * 0.94 - p.y * 0.34, p.x * 0.34 + p.y * 0.94, z);
    float2 map = float2(atan(n.x, n.z) / 6.2831853 + turn, acos(clamp(-n.y, -1.0, 1.0)) / 3.1415927);
    half3 color = surface.eval(map * extent).rgb;
    float day = clamp(dot(float3(p, z), float3(-0.52, -0.45, 0.72)) * 1.25 + 0.12, 0.0, 1.0);
    float rim = pow(1.0 - z, 3.0);

    color = color * half(0.07 + 1.15 * day) + glow.rgb * half(rim * (0.25 + 0.9 * day));
    // A soft edge.
    return half4(color, 1.0) * half(clamp((1.0 - sqrt(d)) * radius + 0.5, 0.0, 1.0)) ;
}
"""

private val GLOWS = intArrayOf(
    0xFF9FD36B.toInt(), 0xFF6FB6FF.toInt(), 0xFFFFC27A.toInt(), 0xFFC4CCD8.toInt(), 0xFFFF6A3C.toInt(), 0xFF4FE0F0.toInt(), 0xFFD08CFF.toInt(),
)

/** A planet which turns in the light of its sun. */
@Composable
fun Globe(image: Int, seconds: () -> Float, modifier: Modifier = Modifier) {
    if (Build.VERSION.SDK_INT >= 33) {
        TurningGlobe(image, seconds, modifier)
    } else {
        Image(painterResource(Picture.planet(image)), null, modifier)
    }
}

@RequiresApi(33)
@Composable
private fun TurningGlobe(image: Int, seconds: () -> Float, modifier: Modifier) {
    val resources = LocalResources.current
    val shader = remember(image) {
        val surface = BitmapFactory.decodeResource(resources, Picture.globe(image), BitmapFactory.Options().apply { inScaled = false })

        RuntimeShader(GLOBE).apply {
            setInputShader("surface", BitmapShader(surface, Shader.TileMode.REPEAT, Shader.TileMode.CLAMP).apply {
                filterMode = BitmapShader.FILTER_MODE_LINEAR
            })
            setFloatUniform("extent", surface.width.toFloat(), surface.height.toFloat())
            setColorUniform("glow", GLOWS.getOrElse(image - 1) { GLOWS[1] })
        }
    }

    Canvas(modifier.fillMaxSize()) {
        val radius = size.minDimension / 2 * 0.84f

        shader.setFloatUniform("center", size.width / 2, size.height / 2)
        shader.setFloatUniform("radius", radius)
        shader.setFloatUniform("turn", seconds() / 48f)
        drawRect(ShaderBrush(shader))
    }
}
