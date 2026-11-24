const form = document.querySelector('#payments form');
const fields = form.querySelector('fieldset');
const membership = form.elements.MembershipId;
const results = document.querySelector('#payments tbody');
const message = document.querySelector('#payment-message');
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

async function loadPayments() {
    const data = await request();
    token = data.token;
    membership.replaceChildren(...data.memberships.map(item =>
        new Option(item.PlanName + ' (#' + item.MembershipId + ')', item.MembershipId)
    ));
    results.replaceChildren();
    for (const item of data.transactions) {
        const row = results.insertRow();
        for (const value of [item.TransactionId, item.MembershipId, item.Amount,
            item.TransactionDate, item.PaymentMethod, item.PaymentStatus]) {
            row.insertCell().textContent = value ?? '';
        }
    }
    if (!data.memberships.length) {
        message.textContent = 'Subscribe to a membership before recording a test payment.';
    }
}

async function whileLoading(task) {
    fields.disabled = true;
    try {
        await task();
    } catch (error) {
        message.textContent = error.message;
    } finally {
        fields.disabled = !token || !membership.options.length;
    }
}

form.addEventListener('submit', event => {
    event.preventDefault();
    const body = new FormData(form);
    whileLoading(async () => {
        const data = await request({method: 'POST', headers: {'X-Payment-Token': token}, body});
        message.textContent = data.message;
        form.reset();
        await loadPayments();
    });
});

whileLoading(loadPayments);
