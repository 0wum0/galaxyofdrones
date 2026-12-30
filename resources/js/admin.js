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

/**
 * The groups of the navigation: search in all of them.
 */
document.querySelectorAll('[data-nav-search]').forEach(input => {
    const groups = [...input.parentElement.querySelectorAll('details')];
    const isOpen = groups.map(group => group.open);

    input.addEventListener('input', () => {
        const query = input.value.trim().toLowerCase();

        groups.forEach((group, index) => {
            let count = 0;

            group.querySelectorAll('li').forEach(item => {
                item.hidden = !item.textContent.toLowerCase().includes(query);
                count += item.hidden ? 0 : 1;
            });

            group.hidden = !count;
            group.open = query ? count > 0 : isOpen[index];
        });
    });
});

const isCalm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * The numbers count up once. The page already has the right number.
 */
document.querySelectorAll('[data-count]').forEach(item => {
    const text = item.textContent.trim();
    const value = Number(text.replace(/\./g, ''));

    if (isCalm || !value) {
        return;
    }

    const start = performance.now();
    const step = now => {
        const part = Math.min(1, (now - start) / 900);

        item.textContent = part < 1
            ? Math.round(value * (1 - (1 - part) ** 3)).toLocaleString('de-DE')
            : text;

        if (part < 1) {
            requestAnimationFrame(step);
        }
    };

    requestAnimationFrame(step);
});

/**
 * Several charts in one panel. Without this script all of them are shown.
 */
document.querySelectorAll('[data-tabs]').forEach(panel => {
    const pages = [...panel.querySelectorAll('[data-tab]')];
    const bar = document.createElement('div');

    const show = active => {
        pages.forEach((page, index) => { page.hidden = index !== active; });
        [...bar.children].forEach((button, index) => {
            button.setAttribute('aria-pressed', index === active);
        });
    };

    bar.className = 'tabs';
    bar.append(...pages.map((page, index) => {
        const button = document.createElement('button');

        button.type = 'button';
        button.textContent = page.dataset.tab;
        button.addEventListener('click', () => show(index));

        return button;
    }));

    panel.insertBefore(bar, pages[0]);
    show(0);
});

/**
 * The nearest day of a line chart.
 */
document.querySelectorAll('[data-area]').forEach(chart => {
    const items = JSON.parse(chart.dataset.area);
    const plot = chart.querySelector('.area-plot');
    const [cursor, dot, tip] = ['.area-cursor', '.area-dot', '.tip'].map(name => chart.querySelector(name));

    const hide = () => [cursor, dot, tip].forEach(item => { item.hidden = true; });

    const move = e => {
        const box = plot.getBoundingClientRect();
        const part = Math.min(1, Math.max(0, (e.clientX - box.left) / box.width));
        const index = Math.round(part * (items.length - 1));
        const left = `${(index / Math.max(1, items.length - 1)) * 100}%`;
        const [label, value, top] = items[index];

        [cursor, dot, tip].forEach(item => {
            item.hidden = false;
            item.style.left = left;
        });

        dot.style.top = `${top}%`;
        tip.textContent = `${label} ${value}`;
        tip.classList.toggle('is-left', index > items.length / 2);
    };

    plot.addEventListener('pointermove', move);
    plot.addEventListener('pointerdown', move);
    plot.addEventListener('pointerleave', hide);
});

/**
 * The part of a ring under the mouse is shown in its center.
 */
document.querySelectorAll('[data-donut]').forEach(donut => {
    const center = donut.querySelector('.donut-center');

    if (!center) {
        return;
    }

    const [number, text] = center.children;
    const items = [...donut.querySelectorAll('.donut-legend li')];

    const show = index => {
        const item = items[index];

        number.textContent = item ? item.dataset.value : number.dataset.total;
        text.textContent = item ? item.querySelector('span').textContent : 'Spieler';
        donut.classList.toggle('is-active', Boolean(item));
        donut.querySelectorAll('[data-index]').forEach(element => {
            element.classList.toggle('is-shown', element.dataset.index === String(index));
        });
    };

    donut.querySelectorAll('[data-index]').forEach(element => {
        element.addEventListener('pointerenter', () => show(Number(element.dataset.index)));
        element.addEventListener('pointerleave', () => show(-1));
    });
});

/**
 * The list of the players who are online stays fresh.
 */
document.querySelectorAll('[data-online]').forEach(list => {
    const load = () => {
        if (document.hidden) {
            return;
        }

        fetch(list.dataset.online, { credentials: 'same-origin' }).then(response => {
            if (response.ok && !response.redirected) {
                response.text().then(html => { list.innerHTML = html; });
            }
        }).catch(() => {});
    };

    setInterval(load, 30000);
    document.addEventListener('visibilitychange', load);
});

/**
 * The pictures of the game are chosen in one dialog.
 */
const imageDialog = document.querySelector('[data-image-dialog]');

if (imageDialog) {
    const search = imageDialog.querySelector('input');
    const buttons = imageDialog.querySelectorAll('[data-image]');

    let picker;

    const filter = () => {
        const text = search.value.trim().toLowerCase();

        buttons.forEach(button => { button.hidden = !button.dataset.image.includes(text); });
    };

    document.addEventListener('click', e => {
        const button = e.target.closest('[data-image-picker]');

        if (button) {
            picker = button;
            search.value = button.classList.contains('is-wide') ? 'banner' : '';
            filter();
            imageDialog.showModal();
        }
    });

    search.addEventListener('input', filter);
    imageDialog.querySelector('[data-image-close]').addEventListener('click', () => imageDialog.close());

    buttons.forEach(button => {
        button.addEventListener('click', () => {
            picker.querySelector('input').value = button.dataset.image;
            picker.querySelector('img').src = button.querySelector('img').src;
            isDirty = true;
            imageDialog.close();
        });
    });
}

/**
 * The list of what is new can be sorted and gets longer.
 */
const entries = document.querySelector('[data-entries]');

if (entries) {
    const template = document.querySelector('[data-entry-template]');
    const add = document.querySelector('[data-entry-add]');

    let next = entries.children.length;

    const update = () => {
        add.disabled = entries.children.length >= Number(entries.dataset.max);
    };

    add.addEventListener('click', () => {
        entries.insertAdjacentHTML('beforeend', template.innerHTML.replace(/\[NEW\]/g, `[${next}]`));
        next += 1;
        isDirty = true;
        update();
        entries.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
        entries.lastElementChild.querySelector('input:not([type=hidden])').focus({ preventScroll: true });
    });

    entries.addEventListener('click', e => {
        const entry = e.target.closest('[data-entry]');
        const move = e.target.closest('[data-entry-move]');

        if (e.target.closest('[data-entry-remove]')) {
            entry.remove();
            isDirty = true;
            update();
        } else if (move) {
            const isUp = move.dataset.entryMove === '-1';
            const other = isUp ? entry.previousElementSibling : entry.nextElementSibling;

            if (other) {
                other[isUp ? 'before' : 'after'](entry);
                isDirty = true;
                move.focus();
                entry.scrollIntoView({ block: 'nearest' });
            }
        }
    });

    update();
}
