const form = document.querySelector('#membership form');
const fields = form.querySelector('fieldset');
const {Action, PlanId, AutoRenew} = form.elements;
const message = document.querySelector('#membership-message');
const results = document.querySelector('#membership tbody');
let token;

function updateControls() {
    PlanId.disabled = !['Subscribe', 'Upgrade'].includes(Action.value);
    AutoRenew.disabled = Action.value === 'Cancel';
    AutoRenew.checked = Action.value !== 'Subscribe' && AutoRenew.dataset.current === '1';
}

async function loadMemberships() {
    const response = await fetch(form.action);
    const data = await response.json();
    if (!response.ok) {
        if (response.status === 401) {
            token = undefined;
        }
        throw new Error(data.message);
    }

    token = data.token;
    const plan = PlanId.value;
    PlanId.replaceChildren(...data.plans.map(({PlanId, PlanName, MonthlyPrice, DurationMonths}) =>
        new Option(PlanName + ' ($' + MonthlyPrice + '/month, ' + DurationMonths + ' month term)', PlanId)
    ));
    if (data.plans.some(item => String(item.PlanId) === plan)) {
        PlanId.value = plan;
    }
    const current = data.memberships.find(item => item.Status === 'Active')
        ?? data.memberships.find(item => item.Status === 'Expired');
    AutoRenew.dataset.current = current?.AutoRenew ?? '0';
    results.replaceChildren();
    for (const item of data.memberships) {
        const row = results.insertRow();
        for (const value of [item.MembershipId, item.PlanName, item.Status,
            item.StartDate, item.EndDate, Number(item.AutoRenew) ? 'Yes' : 'No']) {
            row.insertCell().textContent = value ?? '';
        }
    }
    updateControls();
}

async function whileLoading(task) {
    fields.disabled = true;
    try {
        await task();
    } catch (error) {
        message.textContent = error.message;
    } finally {
        fields.disabled = !token;
    }
}

Action.addEventListener('change', updateControls);
form.addEventListener('submit', event => {
    event.preventDefault();
    const body = new FormData(form);
    whileLoading(async () => {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {'X-Membership-Token': token},
            body
        });
        const data = await response.json();
        message.textContent = data.message;
        if (response.status === 401) {
            token = undefined;
        }
        if (response.ok) {
            await loadMemberships();
        }
    });
});

whileLoading(loadMemberships);
