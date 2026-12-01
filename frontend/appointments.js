const form = document.querySelector('#appointments form');
const fields = form.querySelector('fieldset');
const trainer = form.elements.TrainerId;
const results = document.querySelector('#appointments tbody');
const message = document.querySelector('#appointment-message');
let token;

async function request(options) {
    const response = await fetch(form.action, options);
    const data = await response.json();
    if (response.status === 401) {
        token = undefined;
    }
    if (!response.ok) {
        throw new Error(data.message);
    }
    return data;
}

async function loadAppointments() {
    const data = await request();
    token = data.token;
    trainer.replaceChildren(...data.trainers.map(item =>
        new Option([item.FirstName, item.LastName].join(' ').trim(), item.TrainerId)
    ));
    results.replaceChildren();
    for (const item of data.appointments) {
        const row = results.insertRow();
        for (const value of [item.AppointmentId, [item.FirstName, item.LastName].join(' ').trim(),
            item.AppointmentDate, item.StartTime, item.EndTime, item.Status]) {
            row.insertCell().textContent = value ?? '';
        }
        row.insertCell().append(actionButton('Delete', () => deleteAppointment(item.AppointmentId)));
    }
    if (!data.trainers.length) {
        message.textContent = 'No trainers are available.';
    }
}

async function whileLoading(task) {
    fields.disabled = true;
    try {
        await task();
    } catch (error) {
        message.textContent = error.message;
    } finally {
        fields.disabled = !token || !trainer.options.length;
    }
}

function deleteAppointment(id) {
    if (!confirm('Delete appointment #' + id + '?')) {
        return;
    }
    const body = new FormData();
    body.set('Action', 'Delete');
    body.set('AppointmentId', id);
    whileLoading(async () => {
        const data = await request({method: 'POST', headers: {'X-Appointment-Token': token}, body});
        message.textContent = data.message;
        await loadAppointments();
    });
}

form.addEventListener('submit', event => {
    event.preventDefault();
    const body = new FormData(form);
    whileLoading(async () => {
        const data = await request({method: 'POST', headers: {'X-Appointment-Token': token}, body});
        message.textContent = data.message;
        form.reset();
        await loadAppointments();
    });
});

whileLoading(loadAppointments);
