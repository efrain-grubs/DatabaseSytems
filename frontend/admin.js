const forms = document.querySelectorAll('#admin form');
const fields = document.querySelectorAll('#admin fieldset');
const message = document.querySelector('#admin-message');
const results = document.querySelector('#equipment-results');
const reportTables = {
    revenue: document.querySelector('#report-revenue'),
    trainers: document.querySelector('#report-trainers'),
    equipmentStatus: document.querySelector('#report-equipment'),
};
const statuses = ['Available', 'In Use', 'Under Maintenance'];
let token;

function clearTables() {
    results.replaceChildren();
    Object.values(reportTables).forEach(table => table.replaceChildren());
}

async function request(options) {
    const response = await fetch(forms[0].action, options);
    const data = await response.json();
    if (response.status === 401 || response.status === 403) {
        token = undefined;
        clearTables();
    }
    if (!response.ok) {
        throw new Error(data.message);
    }
    return data;
}

function fillTable(tbody, rows, columns) {
    tbody.replaceChildren();
    for (const item of rows) {
        const row = tbody.insertRow();
        for (const column of columns) {
            row.insertCell().textContent = (typeof column === 'function' ? column(item) : item[column]) ?? '';
        }
    }
}

function sendAction(fieldsToSend) {
    const body = new FormData();
    for (const [name, value] of Object.entries(fieldsToSend)) {
        body.set(name, value);
    }
    whileLoading(async () => {
        const data = await request({method: 'POST', headers: {'X-Admin-Token': token}, body});
        message.textContent = data.message;
        await loadAdmin();
    });
}

async function loadAdmin() {
    const data = await request();
    token = data.token;

    results.replaceChildren();
    for (const item of data.equipment) {
        const row = results.insertRow();
        for (const value of [item.EquipmentId, item.EquipmentName, item.EquipmentType]) {
            row.insertCell().textContent = value ?? '';
        }
        const status = document.createElement('select');
        status.setAttribute('aria-label', 'Status for equipment #' + item.EquipmentId);
        status.append(...statuses.map(name => new Option(name, name, false, name === item.Status)));
        status.addEventListener('change', () =>
            sendAction({Action: 'UpdateEquipmentStatus', EquipmentId: item.EquipmentId, Status: status.value}));
        row.insertCell().append(status);
        row.insertCell().append(actionButton('Delete', () => {
            if (confirm('Delete equipment #' + item.EquipmentId + ' (' + item.EquipmentName + ')?')) {
                sendAction({Action: 'DeleteEquipment', EquipmentId: item.EquipmentId});
            }
        }));
    }

    const money = value => '$' + Number(value).toFixed(2);
    fillTable(reportTables.revenue, data.reports.revenue,
        ['PlanName', 'Memberships', 'Payments', item => money(item.Revenue)]);
    fillTable(reportTables.trainers, data.reports.trainers,
        [item => [item.FirstName, item.LastName].join(' ').trim(), 'Specialization', 'Appointments', 'Scheduled']);
    fillTable(reportTables.equipmentStatus, data.reports.equipmentStatus, ['Status', 'Total']);
}

async function whileLoading(task) {
    fields.forEach(fieldset => { fieldset.disabled = true; });
    try {
        await task();
    } catch (error) {
        message.textContent = error.message;
    } finally {
        fields.forEach(fieldset => { fieldset.disabled = !token; });
    }
}

for (const form of forms) {
    form.addEventListener('submit', event => {
        event.preventDefault();
        const body = new FormData(form);
        whileLoading(async () => {
            const data = await request({method: 'POST', headers: {'X-Admin-Token': token}, body});
            message.textContent = data.message;
            form.reset();
            await loadAdmin();
        });
    });
}

whileLoading(loadAdmin);
