const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const { lang, failed, copied, big, waiting } = document.body.dataset;
const forms = { create: $('#create'), check: $('#check') };
const result = $('#result');
const bar = $('.bar');
const last = {};
let mode = 'create';
let request = null;
let timer = null;

// Result

function element(tag, text, parent) {
    const node = document.createElement(tag);
    node.textContent = text;
    parent.append(node);
    return node;
}

// Until the new result comes, the old one must not be downloaded or copied.
function busy(on) {
    result.ariaBusy = bar.ariaBusy = String(on);
    $('#copy').disabled = $('#view').disabled = on;
    $('#download').disabled = on || !last.create?.xml;
}

function show(data) {
    result.dataset.state = bar.dataset.state = data.state;
    $('.status h2').textContent = $('span', bar).textContent = data.title;
    $('.total strong').textContent = $('strong', bar).textContent = data.total ?? '';
    $('.total').hidden = !data.total;
    $('.fine').hidden = data.state !== 'ok';

    $$('[aria-invalid]').forEach((input) => input.removeAttribute('aria-invalid'));
    $$('.field small').forEach((note) => { note.textContent = ''; });
    const list = $('#items ul');
    list.replaceChildren();
    for (const item of data.items ?? []) {
        const row = element('li', '', list);
        row.className = item.kind;
        const field = mode === 'create' && item.path ? $(`#create .field [data-path="${CSS.escape(item.path)}"]`) : null;
        const box = element(field ? 'button' : 'div', '', row);
        element('b', `${item.label}: `, box);
        box.append(item.text);
        if (item.rule) element('code', field || !item.path ? item.rule : `${item.rule} · ${item.path}`, box);
        if (!field) continue;
        box.type = 'button';
        box.addEventListener('click', () => {
            field.focus({ preventScroll: true });
            field.scrollIntoView({ block: 'center' });
        });
        if (item.kind === 'error') {
            field.setAttribute('aria-invalid', 'true');
            $('small', field.closest('.field')).textContent ||= item.text;
        }
    }
    const facts = $('#items dl');
    facts.replaceChildren();
    for (const [label, value] of data.rows ?? []) {
        const row = element('div', '', facts);
        element('dt', label, row);
        element('dd', value, row);
    }

    $('#xml pre').textContent = data.xml ?? '';
    $('#xml pre').hidden = !data.xml;
    $('#xml .empty').hidden = Boolean(data.xml);
    $('#php pre').textContent = data.php ?? '';
    busy(false);
    buttons();
}

function wait() {
    show({ state: 'wait', title: waiting });
}

async function send(body) {
    clearTimeout(timer);
    request?.abort();
    request = new AbortController();
    busy(true);
    const { signal } = request;
    const sent = mode;
    try {
        const response = await fetch(`api.php?lang=${lang}`, { method: 'POST', body, signal });
        last[sent] = await response.json();
    } catch (error) {
        if (error.name === 'AbortError') return;
        last[sent] = { state: 'bad', title: failed };
    }
    if (sent === mode) show(last[sent]);
}

// Tabs of the result

const tabs = $$('[role=tab]');
const panel = (tab) => $(`#${tab.getAttribute('aria-controls')}`);
const current = () => tabs.find((tab) => tab.getAttribute('aria-selected') === 'true');

function buttons() {
    $('#copy').hidden = !$('pre', panel(current()))?.textContent;
    $('#download').hidden = mode === 'check';
    $('#view').hidden = !last[mode]?.html;
}

function select(chosen) {
    for (const tab of tabs) {
        tab.setAttribute('aria-selected', String(tab === chosen));
        tab.tabIndex = tab === chosen ? 0 : -1;
        panel(tab).hidden = tab !== chosen;
    }
    buttons();
}

for (const tab of tabs) {
    tab.addEventListener('click', () => select(tab));
    tab.addEventListener('keydown', (event) => {
        const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
        if (!step) return;
        const visible = tabs.filter((item) => !item.hidden);
        const next = visible[(visible.indexOf(tab) + step + visible.length) % visible.length];
        select(next);
        next.focus();
    });
}

$('#copy').addEventListener('click', async ({ currentTarget: button }) => {
    await navigator.clipboard.writeText($('pre', panel(current())).textContent);
    const text = button.textContent;
    if (text === copied) return;
    button.textContent = copied;
    setTimeout(() => { button.textContent = text; }, 1500);
});

$('#download').addEventListener('click', () => {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([last.create.xml], { type: 'application/xml' }));
    link.download = `${forms.create.elements.number.value.replace(/[^\w-]+/g, '-') || 'invoice'}.xml`;
    link.click();
    URL.revokeObjectURL(link.href);
});

// Create or check

function open(next) {
    mode = next;
    request?.abort();
    clearTimeout(timer);
    $$('[data-mode]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.mode === mode)));
    for (const [name, form] of Object.entries(forms)) form.hidden = name !== mode;
    $('#tab-xml').hidden = mode === 'check';
    if (mode === 'check' && current().id === 'tab-xml') select(tabs[0]);
    if (mode === 'create') send(new FormData(forms.create));
    else if (last.check) show(last.check);
    else wait();
}
$$('[data-mode]').forEach((button) => button.addEventListener('click', () => open(button.dataset.mode)));

$('#view').addEventListener('click', () => {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([last[mode].html], { type: 'text/html;charset=utf-8' }));
    link.target = '_blank';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
});

// Invoice form

const lines = $('#lines');

function number() {
    const rows = $$('.line', lines);
    rows.forEach((row, index) => {
        $$('[name]', row).forEach((input) => {
            input.name = input.name.replace(/\[\d+\]/, `[${index}]`);
            input.dataset.path = input.dataset.path.replace(/\.\d+\./, `.${index}.`);
        });
        $('.remove', row).hidden = rows.length === 1;
    });
    $('#add').disabled = rows.length >= 50;
}

function changed() {
    busy(true);
    clearTimeout(timer);
    timer = setTimeout(() => send(new FormData(forms.create)), 400);
}
forms.create.addEventListener('input', changed);

$('#add').addEventListener('click', () => {
    const previous = lines.lastElementChild;
    const row = previous.cloneNode(true);
    $$('input', row).forEach((input) => { input.value = input.name.includes('quantity') ? '1' : ''; });
    $$('select', row).forEach((input, index) => { input.value = $$('select', previous)[index].value; });
    lines.append(row);
    number();
    $('input', row).focus();
    changed();
});

lines.addEventListener('click', (event) => {
    const button = event.target.closest('.remove');
    if (!button) return;
    button.closest('.line').remove();
    number();
    $('#add').focus();
    changed();
});

// XML check

const drop = $('.drop');

const filename = $('#filename');
const choose = filename.textContent;

function file(chosen) {
    if (!chosen) return;
    filename.textContent = chosen.name;
    if (chosen.size > 5_000_000) {
        clearTimeout(timer);
        request?.abort();
        last.check = { state: 'bad', title: big };
        show(last.check);
        return;
    }
    const body = new FormData();
    body.append('file', chosen);
    send(body);
}
$('input', drop).addEventListener('change', (event) => {
    file(event.target.files[0]);
    event.target.value = '';
});
for (const name of ['dragenter', 'dragover']) {
    drop.addEventListener(name, (event) => {
        event.preventDefault();
        drop.classList.add('over');
    });
}
for (const name of ['dragleave', 'drop']) drop.addEventListener(name, () => drop.classList.remove('over'));
drop.addEventListener('drop', (event) => {
    event.preventDefault();
    file(event.dataTransfer.files[0]);
});

forms.check.elements.xml.addEventListener('input', ({ target }) => {
    busy(true);
    filename.textContent = choose;
    clearTimeout(timer);
    timer = setTimeout(() => {
        if (target.value.trim() === '') {
            request?.abort();
            delete last.check;
            wait();
            return;
        }
        const body = new FormData();
        body.append('xml', target.value);
        send(body);
    }, 400);
});

$('#example').addEventListener('click', () => {
    const body = new FormData();
    body.append('example', '1');
    filename.textContent = choose;
    send(body);
});

// Page

Object.values(forms).forEach((form) => form.addEventListener('submit', (event) => event.preventDefault()));
$('#theme').addEventListener('click', () => {
    const root = document.documentElement;
    root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try {
        localStorage.setItem('theme', root.dataset.theme);
    } catch { /* The choice lasts until the page is closed. */ }
});
new IntersectionObserver(([entry]) => bar.classList.toggle('seen', entry.isIntersecting)).observe($('.status'));
open('create');
