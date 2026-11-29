'use strict';

const prototype = document.body.hasAttribute('data-prototype');
const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const money = (cents) => currency.format(cents / 100);

function selectedItems(form) {
    return Array.from(form.querySelectorAll('[data-price]:checked'), (input) => ({
        id: input.value,
        name: input.dataset.name,
        price: Number(input.dataset.price),
        minutes: Number(input.dataset.minutes),
    }));
}

function totalsFor(items) {
    return items.reduce((totals, item) => ({
        price: totals.price + item.price,
        minutes: totals.minutes + item.minutes,
    }), {price: 0, minutes: 0});
}

function shortDate(date) {
    return date.split('-').reverse().join('/');
}

function reserveActionSpace(form) {
    const bar = form.querySelector('[data-action-bar]');
    const mobile = matchMedia('(max-width: 760px)');
    const measure = () => {
        const height = getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0;
        document.documentElement.style.setProperty('--action-inset', height + 'px');
    };
    new ResizeObserver(measure).observe(bar);
    mobile.addEventListener('change', measure);
    return measure;
}

function setupCatalog(form) {
    const total = form.querySelector('[data-catalog-total]');
    const duration = form.querySelector('[data-catalog-duration]');
    const button = form.querySelector('button');
    const headerLink = document.querySelector('[data-catalog-link]');
    const bookingHref = headerLink.getAttribute('href');
    const measureBar = reserveActionSpace(form);

    function update() {
        const items = selectedItems(form);
        const totals = totalsFor(items);
        total.textContent = money(totals.price);
        duration.textContent = items.length ? totals.minutes + ' min de atendimento' : 'Escolha os serviços para calcular o tempo.';
        button.disabled = items.length === 0;
        const services = new URLSearchParams();
        items.forEach((item) => services.append('services[]', item.id));
        headerLink.href = items.length ? bookingHref + (bookingHref.includes('?') ? '&' : '?') + services : bookingHref;
        form.classList.toggle('has-selection', items.length > 0);
        measureBar();
    }

    form.addEventListener('change', update);
    if (prototype) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            location.href = 'booking.html?' + params;
        });
    }
    window.addEventListener('pageshow', update);
    update();
}

async function fetchTimes(date, {items = [], id = '', signal, next = false}) {
    if (prototype) {
        const day = new Date(date + 'T12:00:00').getDay();
        return day === 0 || day === 1 ? [] : ['09:00', '09:30', '10:30', '11:00', '14:00', '16:30'];
    }
    const params = new URLSearchParams({page: 'times', date});
    if (next) params.set('next', '1');
    if (id) {
        params.set('id', id);
    } else {
        items.forEach((item) => params.append('services[]', item.id));
    }
    const response = await fetch((id ? '/recepcao/' : '/') + '?' + params, {
        signal,
        headers: {Accept: 'application/json'},
    });
    const data = await response.json();
    if (!response.ok) {
        return {error: data.error};
    }
    return next ? data : data.times;
}

function setupBooking(form) {
    const stages = [...form.querySelectorAll('[data-stage]')];
    const stepNames = stages.map((stage) => stage.dataset.stage);
    const back = form.querySelector('[data-back]');
    const next = form.querySelector('[data-next]');
    const confirm = form.querySelector('[data-confirm]');
    const stepError = form.querySelector('[data-step-error]');
    const hours = form.querySelector('[data-time-options]');
    const status = form.querySelector('[data-times-status]');
    const retry = form.querySelector('[data-retry]');
    const findNext = form.querySelector('[data-find-next]');
    const nextResult = form.querySelector('[data-next-result]');
    const days = [...form.querySelectorAll('[data-day]')];
    const dayButtons = [...form.querySelectorAll('[data-day-nav]')];
    const dateRange = form.querySelector('[data-date-range]');
    const timeDate = form.querySelector('[data-time-date]');
    const date = () => form.querySelector('[name=date]:checked')?.value || '';
    const time = () => form.querySelector('[name=time]:checked')?.value || '';
    const name = form.elements.name;
    const phone = form.elements.phone;
    const reviewStep = stepNames.indexOf('review');
    const scheduleStep = stepNames.indexOf('schedule');
    const contactStep = stepNames.indexOf('contact');
    const serviceStep = stepNames.indexOf('services');
    const measureBar = reserveActionSpace(form);
    let step = 0;
    let dayPage = 0;
    let request;
    let availabilityKey = '';
    let sending = false;
    let editing;
    const serviceKey = () => selectedItems(form).map((item) => item.id).join(',');

    function updateSummary() {
        const items = selectedItems(form);
        const totals = totalsFor(items);
        const rows = items.map((item) => {
            const row = document.createElement('tr');
            row.insertCell().textContent = item.name;
            row.insertCell().textContent = money(item.price);
            return row;
        });
        if (!rows.length) {
            const row = document.createElement('tr');
            const cell = row.insertCell();
            cell.colSpan = 2;
            cell.textContent = 'Nenhum serviço selecionado.';
            rows.push(row);
        }
        form.querySelector('[data-items]').replaceChildren(...rows);
        form.querySelector('[data-duration]').textContent = totals.minutes + ' min';
        form.querySelector('[data-total]').textContent = money(totals.price);
        form.querySelector('[data-mobile-total]').textContent = money(totals.price);
        form.querySelector('[data-mobile-duration]').textContent = totals.minutes + ' min';
        form.classList.toggle('has-selection', items.length > 0);
        measureBar();
        const scheduled = date() && time() ? shortDate(date()) + ' · ' + time() : '';
        const appointment = form.querySelector('[data-summary-time]');
        appointment.hidden = !scheduled || stepNames[step] === 'review';
        appointment.textContent = scheduled;
        if (stepNames[step] === 'review') {
            const details = {
                services: items.map((item) => item.name).join(', '),
                total: totals.minutes + ' min · ' + money(totals.price),
                schedule: scheduled,
                name: name.value.trim(),
                phone: phone.value.trim(),
            };
            Object.entries(details).forEach(([key, value]) => {
                form.querySelector('[data-review=' + key + ']').textContent = value;
            });
        }
    }

    function show(target, focus = true) {
        step = target;
        form.dataset.currentStep = stepNames[step];
        stages.forEach((stage, index) => { stage.hidden = index !== step; });
        form.querySelectorAll('[data-progress]').forEach((item, index) => {
            if (index === step) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
            item.classList.toggle('done', index < step);
        });
        back.hidden = step === serviceStep && !editing;
        back.textContent = editing ? 'Cancelar edição' : 'Voltar';
        next.textContent = editing ? 'Salvar e revisar' : 'Continuar';
        next.hidden = step === reviewStep;
        confirm.hidden = !next.hidden;
        stepError.textContent = '';
        updateSummary();
        if (focus) stages[step].querySelector('h2').focus();
    }

    function renderDays() {
        const perPage = 5;
        const visible = days.slice(dayPage * perPage, (dayPage + 1) * perPage);
        days.forEach((day) => { day.hidden = !visible.includes(day); });
        const selected = form.querySelector('[name=date]:checked');
        if (selected?.closest('[data-day]').hidden) {
            selected.checked = false;
            updateTimes();
        }
        dayButtons[0].disabled = dayPage === 0;
        dayButtons[1].disabled = (dayPage + 1) * perPage >= days.length;
        dateRange.textContent = visible[0]?.querySelector('strong').textContent + ' a ' +
            visible.at(-1)?.querySelector('strong').textContent;
    }

    function resetTimes() {
        request?.abort();
        availabilityKey = '';
        hours.replaceChildren();
        retry.hidden = true;
        findNext.hidden = true;
        findNext.disabled = false;
        nextResult.textContent = '';
        updateSummary();
    }

    async function updateTimes(preselected = '') {
        const items = selectedItems(form);
        const selectedDate = date();
        timeDate.textContent = selectedDate ? ' · ' + shortDate(selectedDate) : '';
        if (!items.length || !selectedDate) {
            resetTimes();
            status.textContent = 'Selecione uma data para conferir as vagas.';
            return;
        }
        const key = selectedDate + '|' + items.map((item) => item.id).join(',');
        if (key === availabilityKey) return;
        resetTimes();
        availabilityKey = key;
        const current = new AbortController();
        request = current;
        status.textContent = 'Consultando horários…';
        try {
            const available = prototype && selectedDate === days[0]?.querySelector('input').value ? [] :
                await fetchTimes(selectedDate, {items, signal: current.signal});
            if (current.signal.aborted) return;
            if (!Array.isArray(available)) {
                status.textContent = available.error || 'Não foi possível consultar a disponibilidade.';
                availabilityKey = '';
                retry.hidden = false;
                return;
            }
            const options = available.map((value) => {
                const label = document.createElement('label');
                label.className = 'slot';
                const input = document.createElement('input');
                input.type = 'radio';
                input.name = 'time';
                input.value = value;
                input.checked = value === preselected;
                const text = document.createElement('span');
                text.textContent = value;
                label.append(input, text);
                return label;
            });
            hours.replaceChildren(...options);
            status.textContent = available.length ? available.length + ' horários disponíveis.' :
                'Nenhum horário disponível. Escolha outra data.';
            findNext.hidden = available.length > 0;
            updateSummary();
        } catch (error) {
            if (current.signal.aborted) return;
            availabilityKey = '';
            status.textContent = 'Falha na consulta de horários. Tente novamente.';
            retry.hidden = false;
        }
    }

    async function findNextTime() {
        const selectedDate = date();
        const items = selectedItems(form);
        if (!selectedDate || !items.length) return;
        const current = new AbortController();
        request = current;
        findNext.disabled = true;
        nextResult.textContent = 'Buscando o próximo horário…';
        try {
            const demoDay = prototype ? days.find((day) => day.querySelector('input').value > selectedDate) : null;
            const upcoming = prototype
                ? {next: demoDay ? {date: demoDay.querySelector('input').value, time: '09:00'} : null, until: form.dataset.lastDate}
                : await fetchTimes(selectedDate, {items, signal: current.signal, next: true});
            if (current.signal.aborted) return;
            if (upcoming.error) {
                nextResult.textContent = upcoming.error;
                return;
            }
            if (!upcoming.next) {
                nextResult.textContent = 'Sem vagas para esses serviços até ' + shortDate(upcoming.until) + '.';
                return;
            }
            const index = days.findIndex((day) => day.querySelector('input').value === upcoming.next.date);
            if (index < 0) return;
            const suggestedDay = days[index].querySelector('input');
            suggestedDay.checked = true;
            dayPage = Math.floor(index / 5);
            renderDays();
            await updateTimes(upcoming.next.time);
            if (date() === upcoming.next.date && time() === upcoming.next.time) {
                nextResult.textContent = 'Próxima vaga selecionada. Confira o horário antes de continuar.';
                hours.querySelector(':checked')?.focus();
            } else if (date() === upcoming.next.date) {
                suggestedDay.focus();
            }
        } catch (error) {
            if (!current.signal.aborted) nextResult.textContent = 'Não foi possível buscar a próxima vaga. Tente novamente.';
        } finally {
            if (!current.signal.aborted) findNext.disabled = false;
        }
    }

    function contactError(input, message) {
        const field = form.querySelector('#' + input.name + '-error');
        field.hidden = !message;
        field.textContent = message;
        if (message) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
    }

    function validContact() {
        const clean = name.value.trim();
        const rawPhone = phone.value.trim();
        const digits = rawPhone.replace(/\D/g, '');
        const nameValid = /^[\p{L}\p{M}][\p{L}\p{M} .'\u2019-]{1,79}$/u.test(clean);
        const phoneValid = /^[0-9 ()-]{10,18}$/.test(rawPhone) && [10, 11].includes(digits.length);
        contactError(name, nameValid ? '' : 'Informe seu nome com 2 a 80 caracteres.');
        contactError(phone, phoneValid ? '' : 'Informe um telefone com DDD e 10 ou 11 dígitos.');
        if (!nameValid || !phoneValid) {
            (nameValid ? phone : name).focus();
            return false;
        }
        return true;
    }

    function missing(index) {
        if (index === 0 && !selectedItems(form).length) return 'Selecione pelo menos um serviço.';
        if (index === 1 && (!date() || !time())) return 'Escolha uma data e um horário disponível.';
        return '';
    }

    function advance() {
        const message = missing(step);
        if (message) {
            stepError.textContent = message;
            stepError.scrollIntoView({block: 'nearest'});
            return;
        }
        if (step === contactStep && !validContact()) return;
        if (editing) {
            if (step === serviceStep && serviceKey() !== editing.services) {
                show(scheduleStep);
                resetTimes();
                updateTimes();
                stepError.textContent = 'Confira um horário para a nova combinação de serviços.';
                return;
            }
            editing = null;
            show(reviewStep);
            return;
        }
        show(step + 1);
        if (step === 1) updateTimes();
    }

    dayButtons.forEach((button) => button.addEventListener('click', () => {
        dayPage += Number(button.dataset.dayNav);
        renderDays();
        if (button.disabled) days[dayPage * 5]?.querySelector('input').focus();
    }));
    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-price]') && !editing) resetTimes();
        if (event.target.name === 'date') updateTimes();
        stepError.textContent = '';
        updateSummary();
    });
    [name, phone].forEach((input) => input.addEventListener('input', () => contactError(input, '')));
    retry.addEventListener('click', () => updateTimes());
    findNext.addEventListener('click', findNextTime);
    form.querySelectorAll('[data-edit-step]').forEach((button) => button.addEventListener('click', () => {
        editing = {services: serviceKey(), date: date(), time: time(), name: name.value, phone: phone.value, dayPage};
        show(stepNames.indexOf(button.dataset.editStep));
    }));
    next.addEventListener('click', advance);
    back.addEventListener('click', async () => {
        if (editing) {
            const previous = editing;
            editing = null;
            name.value = previous.name;
            phone.value = previous.phone;
            [name, phone].forEach((input) => contactError(input, ''));
            form.querySelectorAll('[data-price]').forEach((input) => { input.checked = previous.services.split(',').includes(input.value); });
            const restoreTimes = date() !== previous.date || time() !== previous.time;
            if (restoreTimes) {
                dayPage = previous.dayPage;
                days.forEach((day) => {
                    const input = day.querySelector('input');
                    input.checked = input.value === previous.date;
                });
                renderDays();
                show(scheduleStep);
                back.disabled = next.disabled = true;
                resetTimes();
                await updateTimes(previous.time);
                back.disabled = next.disabled = false;
                if (date() !== previous.date || time() !== previous.time) return;
            }
            show(reviewStep);
            return;
        }
        show(step - 1);
        if (step === 1) updateTimes();
    });

    form.addEventListener('submit', (event) => {
        if (sending || step !== reviewStep) {
            event.preventDefault();
            if (!sending) advance();
            return;
        }
        for (const index of [0, 1]) {
            const message = missing(index);
            if (message) {
                event.preventDefault();
                show(index);
                stepError.textContent = message;
                if (index === 1) updateTimes();
                return;
            }
        }
        if (prototype) {
            event.preventDefault();
            const params = new URLSearchParams({date: date(), time: time()});
            selectedItems(form).forEach((item) => params.append('service', item.id));
            location.href = 'confirmation.html?' + params;
            return;
        }
        sending = true;
        confirm.disabled = true;
    });

    let startStep = stepNames.indexOf(form.dataset.step);
    if (prototype) {
        const requested = new URLSearchParams(location.search).getAll('services[]');
        if (requested.length) {
            form.querySelectorAll('[data-price]').forEach((box) => { box.checked = requested.includes(box.value); });
            if (selectedItems(form).length) startStep = 1;
        }
    }
    const dateIndex = days.findIndex((day) => day.querySelector('input').checked);
    dayPage = Math.max(0, Math.floor(dateIndex / 5));
    renderDays();
    form.hidden = false;
    show(Math.max(0, startStep), false);
    if (date()) updateTimes(form.dataset.selected);
    const serverError = document.querySelector('[data-server-error]');
    if (serverError) serverError.focus();
    else form.querySelector('[aria-invalid="true"]')?.focus();
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        sending = false;
        confirm.disabled = false;
        const previous = time();
        resetTimes();
        if (date()) updateTimes(previous);
    });
}

function setupReschedule(form) {
    const date = form.elements.date;
    const time = form.elements.time;
    const submit = form.querySelector('[type=submit]');
    const status = form.querySelector('[data-times-status]');
    let request;
    let selected = form.dataset.selected;

    function updateSubmit() {
        submit.disabled = time.disabled || !time.value;
    }

    async function refresh() {
        request?.abort();
        const current = new AbortController();
        request = current;
        time.disabled = true;
        time.replaceChildren(new Option('Escolha um horário', ''));
        updateSubmit();
        if (!date.value || !date.validity.valid) {
            status.textContent = 'Selecione uma data válida.';
            return;
        }
        status.textContent = 'Consultando horários…';
        try {
            const times = await fetchTimes(date.value, {id: form.dataset.bookingId, signal: current.signal});
            if (current.signal.aborted) return;
            if (!Array.isArray(times)) {
                status.textContent = times.error || 'Não foi possível consultar os horários.';
                return;
            }
            time.append(...times.map((value) => new Option(value, value)));
            time.disabled = times.length === 0;
            if (times.includes(selected)) time.value = selected;
            selected = '';
            updateSubmit();
            status.textContent = times.length ? 'Horários disponíveis para a data selecionada.' :
                'Nenhum horário disponível. Escolha outra data.';
        } catch (error) {
            if (!current.signal.aborted) status.textContent = 'Falha na consulta. Altere a data para tentar novamente.';
        }
    }

    date.addEventListener('change', refresh);
    time.addEventListener('change', updateSubmit);
    form.addEventListener('submit', (event) => {
        if (time.disabled || !time.value) {
            event.preventDefault();
            return;
        }
        submit.disabled = true;
        if (prototype) {
            event.preventDefault();
            const params = new URLSearchParams(location.search);
            params.set('date', date.value);
            params.set('time', time.value);
            params.set('result', 'rescheduled');
            location.href = 'agenda.html?' + params;
        }
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) refresh();
    });
    refresh();
}

function setupPrototype() {
    document.querySelector('[data-login]')?.addEventListener('submit', (event) => {
        event.preventDefault();
        location.href = 'agenda.html';
    });
    document.querySelector('[data-logout]')?.addEventListener('submit', (event) => {
        event.preventDefault();
        location.href = 'login.html';
    });
    document.querySelector('[data-cancel]')?.addEventListener('submit', (event) => {
        event.preventDefault();
        const params = new URLSearchParams(location.search);
        params.set('cancelled', '1');
        params.set('result', 'cancelled');
        location.href = 'agenda.html?' + params;
    });

    const params = new URLSearchParams(location.search);
    const date = params.get('date') || '';
    const time = params.get('time') || '';
    const formatted = /^\d{4}-\d{2}-\d{2}$/.test(date) && /^\d{2}:\d{2}$/.test(time) ? shortDate(date) + ' · ' + time : '';
    const row = document.querySelector('[data-agenda-row]');
    if (row) {
        if (formatted) {
            row.querySelector('[data-row-date]').textContent = formatted;
            row.dataset.date = date;
        }
        if (params.has('cancelled')) {
            row.querySelector('[data-row-status]').textContent = 'Cancelado';
            row.querySelector('[data-row-action]')?.remove();
            row.dataset.status = 'cancelled';
        }
        setupPrototypeAgenda(params);
    }

    const confirmation = document.querySelector('[data-confirmation]');
    if (confirmation && formatted) {
        const templates = document.querySelector('[data-confirmation-catalog]').content.querySelectorAll('[data-service-id]');
        const catalog = Object.fromEntries([...templates].map((option) =>
            [option.dataset.serviceId, {name: option.dataset.name, price: Number(option.dataset.price), minutes: Number(option.dataset.minutes)}]));
        const items = [...new Set(params.getAll('service'))].filter((id) => Object.hasOwn(catalog, id)).map((id) => catalog[id]);
        if (items.length) {
            const totals = totalsFor(items);
            confirmation.querySelector('[data-confirm-services]').textContent = items.map((item) => item.name).join(', ');
            confirmation.querySelector('[data-confirm-date]').textContent = formatted;
            confirmation.querySelector('[data-confirm-duration]').textContent = totals.minutes + ' min';
            confirmation.querySelector('[data-confirm-price]').textContent = money(totals.price);
        }
    }
}

function setupPrototypeAgenda(params) {
    const view = params.get('view') === 'history' ? 'history' : 'upcoming';
    const form = document.querySelector('[data-agenda-filter]');
    form.elements.view.value = view;
    form.elements.filter_date.value = params.get('filter_date') || '';
    const filter = form.elements.filter_date.value;
    const context = new URLSearchParams(params);
    context.delete('result');
    context.set('view', view);
    const url = (page, values) => page + '.html?' + new URLSearchParams({...Object.fromEntries(context), ...values});
    for (const link of document.querySelectorAll('[data-agenda-view]')) {
        const target = link.dataset.agendaView;
        link.href = url('agenda', {view: target});
        if (view === target) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    }
    const clear = form.querySelector('[data-clear-filter]');
    clear.hidden = !filter;
    clear.href = url('agenda', {filter_date: ''});
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        location.href = url('agenda', {filter_date: form.elements.filter_date.value});
    });
    const rows = [...document.querySelectorAll('[data-agenda-row]')];
    const table = document.querySelector('[data-agenda-table]');
    for (const row of rows) {
        row.hidden = (row.dataset.status === 'cancelled') !== (view === 'history') ||
            (filter !== '' && row.dataset.date !== filter);
        const edit = row.querySelector('[data-row-action]');
        if (edit) edit.href = url('edit');
    }
    if (view === 'history') {
        rows.sort((a, b) => b.dataset.date.localeCompare(a.dataset.date));
        table.querySelector('tbody').append(...rows);
    }
    const empty = document.querySelector('[data-agenda-empty]');
    empty.hidden = rows.some((row) => !row.hidden);
    table.hidden = !empty.hidden;
    empty.textContent = view === 'history' ?
        'Nenhum registro no histórico para este filtro.' : 'Nenhum atendimento futuro para este filtro.';
    const notice = document.querySelector('[data-agenda-notice]');
    const result = params.get('result');
    if (result === 'cancelled' || result === 'rescheduled') {
        notice.textContent = result === 'cancelled' ? 'Agendamento cancelado e horário liberado.' : 'Agendamento remarcado.';
        notice.hidden = false;
    }
}

document.querySelectorAll('[data-catalog]').forEach(setupCatalog);
document.querySelectorAll('[data-booking]').forEach(setupBooking);
document.querySelectorAll('[data-schedule=reschedule]').forEach(setupReschedule);
const print = document.querySelector('[data-print]');
if (print) {
    print.hidden = false;
    print.addEventListener('click', () => window.print());
}
if (prototype) setupPrototype();

