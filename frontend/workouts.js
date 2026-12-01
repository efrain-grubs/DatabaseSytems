const form = document.querySelector('#workouts form');
const fields = form.querySelector('fieldset');
const results = document.querySelector('#workouts tbody');
const message = document.querySelector('#workout-message');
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

function trainerName(item) {
    return [item.FirstName, item.LastName].join(' ').trim();
}

async function loadPlans() {
    const data = await request();
    token = data.token;
    form.elements.TrainerId.replaceChildren(new Option('No trainer', ''),
        ...data.trainers.map(trainer => new Option(trainerName(trainer), trainer.TrainerId)));
    results.replaceChildren();
    for (const plan of data.plans) {
        const row = results.insertRow();
        for (const value of [plan.WorkoutPlanId, plan.PlanName, plan.Description, plan.Goal,
            trainerName(plan), plan.CreatedDate]) {
            row.insertCell().textContent = value ?? '';
        }
        row.insertCell().append(actionButton('Delete', () => deletePlan(plan.WorkoutPlanId)));
    }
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

function deletePlan(id) {
    if (!confirm('Delete workout plan #' + id + '?')) {
        return;
    }
    const body = new FormData();
    body.set('Action', 'Delete');
    body.set('WorkoutPlanId', id);
    whileLoading(async () => {
        const data = await request({method: 'POST', headers: {'X-Workout-Token': token}, body});
        message.textContent = data.message;
        await loadPlans();
    });
}

form.addEventListener('submit', event => {
    event.preventDefault();
    const body = new FormData(form);
    whileLoading(async () => {
        const data = await request({method: 'POST', headers: {'X-Workout-Token': token}, body});
        message.textContent = data.message;
        form.reset();
        await loadPlans();
    });
});

whileLoading(loadPlans);
