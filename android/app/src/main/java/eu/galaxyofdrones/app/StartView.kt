package eu.galaxyofdrones.app

import android.content.Context
import android.content.res.ColorStateList
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.view.Gravity
import android.view.ViewGroup.LayoutParams.MATCH_PARENT
import android.view.ViewGroup.LayoutParams.WRAP_CONTENT
import android.widget.Button
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView

/**
 * The picture before the game is there, or while there is no internet.
 */
class StartView(context: Context, onRetry: () -> Unit) : FrameLayout(context) {
    private val title = text(22f, Color.WHITE)
    private val message = text(16f, 0xFFB8C7DB.toInt())
    private val progress = ProgressBar(context, null, android.R.attr.progressBarStyleHorizontal)
    private val button = Button(context)
    private val picture = ImageView(context)

    init {
        setBackgroundResource(R.color.background)
        // The page below must not get the touches.
        isClickable = true

        picture.setImageResource(R.drawable.start)
        picture.scaleType = ImageView.ScaleType.CENTER_CROP
        addView(picture, LayoutParams(MATCH_PARENT, MATCH_PARENT))

        val shade = LinearLayout(context).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setPadding(dp(32), dp(96), dp(32), dp(56))
            background = GradientDrawable(
                GradientDrawable.Orientation.BOTTOM_TOP, intArrayOf(0xF20B0E14.toInt(), 0x000B0E14),
            )
        }

        progress.isIndeterminate = true
        progress.indeterminateTintList = ColorStateList.valueOf(context.getColor(R.color.primary))

        button.setText(R.string.retry)
        button.setTextColor(Color.WHITE)
        button.isAllCaps = false
        button.textSize = 17f
        button.background = GradientDrawable().apply {
            cornerRadius = dp(8).toFloat()
            setColor(context.getColor(R.color.primary))
        }
        button.setPadding(dp(28), dp(12), dp(28), dp(12))
        button.setOnClickListener { onRetry() }

        shade.addView(title, line(0))
        shade.addView(message, line(8))
        shade.addView(progress, LinearLayout.LayoutParams(dp(220), WRAP_CONTENT).apply { topMargin = dp(12) })
        shade.addView(button, LinearLayout.LayoutParams(WRAP_CONTENT, WRAP_CONTENT).apply { topMargin = dp(16) })
        addView(shade, LayoutParams(MATCH_PARENT, WRAP_CONTENT, Gravity.BOTTOM))

        showLoading()
    }

    fun showLoading() {
        title.setText(R.string.app_name)
        message.setText(R.string.loading)
        progress.visibility = VISIBLE
        button.visibility = GONE
        appear()
    }

    fun showOffline() = showProblem(R.string.offline_title, R.string.offline_text)

    fun showBroken() = showProblem(R.string.broken_title, R.string.old_view)

    private fun showProblem(titleText: Int, messageText: Int) {
        title.setText(titleText)
        message.setText(messageText)
        progress.visibility = GONE
        button.visibility = VISIBLE
        appear()
    }

    private fun appear() {
        animate().cancel()
        alpha = 1f
        visibility = VISIBLE
        // The picture comes slowly nearer.
        picture.scaleX = 1f
        picture.scaleY = 1f
        picture.animate().scaleX(1.12f).scaleY(1.12f).setDuration(14_000).start()
    }

    fun disappear() {
        if (visibility == VISIBLE) {
            animate().alpha(0f).setDuration(450).withEndAction {
                visibility = GONE
                picture.animate().cancel()
            }.start()
        }
    }

    private fun text(size: Float, color: Int) = TextView(context).apply {
        textSize = size
        gravity = Gravity.CENTER
        setTextColor(color)
    }

    private fun line(margin: Int) = LinearLayout.LayoutParams(MATCH_PARENT, WRAP_CONTENT)
        .apply { topMargin = dp(margin) }

    private fun dp(value: Int) = (value * resources.displayMetrics.density).toInt()
}
