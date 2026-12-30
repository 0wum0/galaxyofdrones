import UIKit

/// The picture before the game is there, or while there is no internet.
final class StartView: UIView {
    private let picture = UIImageView(image: UIImage(named: "Start"))
    private let shade = CAGradientLayer()
    private let title = StartView.label(.title2, .white, isBold: true)
    private let message = StartView.label(.body, UIColor(red: 0.72, green: 0.78, blue: 0.86, alpha: 1))
    private let progress = UIActivityIndicatorView(style: .large)
    private let button = UIButton(configuration: .filled())

    init(onRetry: @escaping () -> Void) {
        super.init(frame: .zero)
        backgroundColor = App.background
        clipsToBounds = true

        picture.contentMode = .scaleAspectFill
        picture.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        addSubview(picture)

        let dark = UIColor(red: 0.04, green: 0.05, blue: 0.08, alpha: 1)

        shade.colors = [dark.withAlphaComponent(0).cgColor, dark.withAlphaComponent(0.95).cgColor]
        shade.locations = [0.5, 0.85]
        layer.addSublayer(shade)

        progress.color = UIColor(named: "Primary")
        button.configuration?.baseBackgroundColor = UIColor(named: "Primary")
        button.configuration?.title = App.text("retry")
        button.configuration?.buttonSize = .large
        button.addAction(UIAction { _ in onRetry() }, for: .touchUpInside)

        let stack = UIStackView(arrangedSubviews: [title, message, progress, button])

        stack.axis = .vertical
        stack.alignment = .center
        stack.spacing = 14
        stack.translatesAutoresizingMaskIntoConstraints = false
        addSubview(stack)
        NSLayoutConstraint.activate([
            stack.centerXAnchor.constraint(equalTo: centerXAnchor),
            stack.widthAnchor.constraint(lessThanOrEqualToConstant: 480),
            stack.leadingAnchor.constraint(greaterThanOrEqualTo: leadingAnchor, constant: 32),
            stack.bottomAnchor.constraint(equalTo: safeAreaLayoutGuide.bottomAnchor, constant: -40),
        ])

        showLoading()
    }

    @available(*, unavailable)
    required init?(coder: NSCoder) {
        fatalError()
    }

    override func layoutSubviews() {
        super.layoutSubviews()
        shade.frame = bounds
    }

    func showLoading() {
        show("Galaxy of Drones", App.text("loading"), isLoading: true)
    }

    func showOffline() {
        show(App.text("offline_title"), App.text("offline_text"), isLoading: false)
    }

    func showBroken() {
        show(App.text("broken_title"), App.text("broken_text"), isLoading: false)
    }

    private func show(_ name: String, _ text: String, isLoading: Bool) {
        title.text = name
        message.text = text
        button.isHidden = isLoading
        isLoading ? progress.startAnimating() : progress.stopAnimating()

        layer.removeAllAnimations()
        alpha = 1
        isHidden = false
        // The picture comes slowly nearer.
        picture.transform = .identity

        if !UIAccessibility.isReduceMotionEnabled {
            UIView.animate(withDuration: 14, delay: 0, options: .curveEaseOut) {
                self.picture.transform = CGAffineTransform(scaleX: 1.12, y: 1.12)
            }
        }
    }

    func disappear() {
        guard !isHidden else {
            return
        }

        UIView.animate(withDuration: 0.45) {
            self.alpha = 0
        } completion: { isDone in
            if isDone {
                self.isHidden = true
            }
        }
    }

    private static func label(_ style: UIFont.TextStyle, _ color: UIColor, isBold: Bool = false) -> UILabel {
        let label = UILabel()
        let font = UIFont.preferredFont(forTextStyle: style)

        label.font = isBold ? .boldSystemFont(ofSize: font.pointSize) : font
        label.textColor = color
        label.textAlignment = .center
        label.numberOfLines = 0

        return label
    }
}
