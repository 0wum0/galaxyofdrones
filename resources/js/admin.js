/**
 * The scripts of the admin panel. Every page works without a framework.
 */

const toggle = document.querySelector('[data-toggle-nav]');

if (toggle) {
    toggle.addEventListener('click', () => {
        const isOpen = document.body.classList.toggle('nav-open');

        toggle.setAttribute('aria-expanded', isOpen);
    });
}

document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', e => {
        const text = (e.submitter && e.submitter.dataset.confirm) || form.dataset.confirm;

        // eslint-disable-next-line no-alert
        if (text && !window.confirm(text)) {
            e.preventDefault();
            return;
        }

        // A second click must not send a gift or a message twice.
        if (form.method === 'post') {
            form.querySelectorAll('button').forEach(button => { button.disabled = true; });
        }
    });
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form button').forEach(button => { button.disabled = false; });
});

document.querySelectorAll('[data-check-all]').forEach(input => {
    input.addEventListener('change', () => {
        input.form.querySelectorAll('input[name="ids[]"]').forEach(item => { item.checked = input.checked; });
    });
});

let isDirty = false;

document.querySelectorAll('[data-form]').forEach(form => {
    form.addEventListener('input', () => { isDirty = true; });
    form.addEventListener('submit', () => { isDirty = false; });
});

window.addEventListener('beforeunload', e => {
    if (isDirty) {
        e.preventDefault();
        e.returnValue = '';
    }
});

/**
 * An input which searches in a long list, for example in the planets.
 */
document.querySelectorAll('[data-picker]').forEach(picker => {
    const hidden = picker.querySelector('input[type=hidden]');
    const input = picker.querySelector('input[type=text]');
    const list = picker.querySelector('ul');

    let selected = { id: hidden.value, label: input.value };
    let active = -1;
    let timeout;
    let request = 0;

    const close = () => {
        request += 1;
        clearTimeout(timeout);
        list.hidden = true;
        active = -1;
        input.setAttribute('aria-expanded', 'false');
    };

    const select = item => {
        selected = item;
        hidden.value = item.id;
        input.value = item.label;
        input.setCustomValidity('');
        close();
    };

    const highlight = index => {
        const options = [...list.querySelectorAll('[role=option]')];

        if (!options.length) {
            return;
        }

        active = (index + options.length) % options.length;

        options.forEach((option, i) => option.setAttribute('aria-selected', i === active));
        options[active].scrollIntoView({ block: 'nearest' });
    };

    const show = items => {
        list.replaceChildren(...items.map(item => {
            const option = document.createElement('li');

            option.setAttribute('role', 'option');
            option.textContent = `${item.label} (Nr. ${item.id})`;
            option.addEventListener('mousedown', e => {
                e.preventDefault();
                select(item);
            });

            return option;
        }));

        if (!items.length) {
            const empty = document.createElement('li');

            empty.className = 'empty';
            empty.textContent = 'Nichts gefunden';
            list.append(empty);
        }

        list.hidden = false;
        active = -1;
        input.setAttribute('aria-expanded', 'true');
    };

    const search = () => {
        request += 1;

        const current = request;
        const query = input.value === selected.label
            ? ''
            : input.value;

        fetch(`${picker.dataset.picker}?q=${encodeURIComponent(query)}`, {
            headers: { Accept: 'application/json' }
        }).then(response => response.json()).then(items => {
            if (current === request) {
                show(items);
            }
        }).catch(() => close());
    };

    input.addEventListener('focus', () => {
        input.select();
        search();
    });

    input.addEventListener('input', () => {
        hidden.value = '';
        selected = { id: '', label: '' };
        input.setCustomValidity(input.value ? 'Bitte wähle einen Eintrag aus der Liste.' : '');

        clearTimeout(timeout);
        timeout = setTimeout(search, 200);
    });

    input.addEventListener('blur', close);

    input.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            highlight(active + (e.key === 'ArrowDown' ? 1 : -1));
        } else if (e.key === 'Enter' && !list.hidden) {
            e.preventDefault();

            const option = list.querySelectorAll('[role=option]')[Math.max(0, active)];

            if (option) {
                option.dispatchEvent(new MouseEvent('mousedown', { cancelable: true }));
            }
        } else if (e.key === 'Escape') {
            close();
        }
    });
});
