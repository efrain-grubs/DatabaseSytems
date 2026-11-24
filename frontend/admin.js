const forms = document.querySelectorAll('#admin form');
const fields = document.querySelectorAll('#admin fieldset');
const message = document.querySelector('#admin-message');
const results = document.querySelector('#admin tbody');
let token;

async function request(options) {
    const response = await fetch(forms[0].action, options);
    const data = await response.json();
    if (response.status === 401 || response.status === 403) {
        token = undefined;
        results.replaceChildren();
    }
    if (!response.ok) {
        throw new Error(data.message);
    }
    return data;
}

async function loadEquipment() {
    const data = await request();
    token = data.token;
    results.replaceChildren();
    for (const item of data.equipment) {
        const row = results.insertRow();
        for (const value of [item.EquipmentId, item.EquipmentName, item.EquipmentType, item.Status]) {
            row.insertCell().textContent = value ?? '';
        }
    }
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
            if (body.get('Action') === 'AddEquipment') {
                await loadEquipment();
            }
        });
    });
}

whileLoading(loadEquipment);
