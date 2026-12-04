<template>
    <dialog
        ref="dialog"
        class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-[20px] border border-line bg-white text-ink p-0 backdrop:bg-ink/40"
        aria-labelledby="target-title"
        @close="$emit('close')"
    >
        <form class="p-5 flex flex-col gap-3.5" @submit.prevent="save">
            <h2 id="target-title" class="text-lg font-bold">{{ target.id ? 'Change target' : 'Add a target' }}</h2>

            <label class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                What to measure
                <select v-model="draft.view" class="w-input">
                    <option v-for="option in options" :key="option.id" :value="option.id">{{ option.label }}</option>
                </select>
            </label>

            <label class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                {{ debt ? 'Get it down to' : 'Amount to reach' }}
                <span class="w-field"><span>£</span><input ref="input" v-model="draft.amount" type="number" inputmode="numeric" step="1" min="0" required /></span>
                <span v-if="debt" class="font-normal text-muted">Use 0 for paid off.</span>
            </label>

            <label class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                Name (optional)
                <input v-model="draft.name" class="w-input placeholder:text-muted" type="text" maxlength="60" :placeholder="suggestedName" />
            </label>

            <p v-if="error" class="text-[13px] text-down" role="alert">{{ error }}</p>

            <div class="grid grid-cols-[104px_minmax(0,1fr)] gap-2.5">
                <button type="button" class="w-btn h-12 rounded-[14px] text-[15px]" @click="dialog.close()">Cancel</button>
                <button type="submit" class="w-btn-primary" :disabled="saving || !valid">{{ saving ? 'Saving…' : target.id ? 'Save target' : 'Add target' }}</button>
            </div>

            <button v-if="target.id" type="button" class="self-center h-11 px-3 text-sm font-semibold text-down" :disabled="saving" @click="remove">Delete this target</button>
        </form>
    </dialog>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { errorMessage } from './store'
import { targetName, viewsFor } from './forecast'

const props = defineProps({
    forecast: { type: Object, required: true },
    // The target to change, or an empty object to add one.
    target: { type: Object, required: true },
    view: { type: String, required: true },
})
const emit = defineEmits(['close', 'saved'])

const dialog = ref(null)
const input = ref(null)
const saving = ref(false)
const error = ref('')

const options = computed(() => {
    const views = viewsFor(props.forecast)

    // Paying debts off is a target even once nothing is owed today, and a saved target keeps its own view.
    if (!views.some(view => view.id === 'liabilities') && props.target.view === 'liabilities') views.push({ id: 'liabilities', label: 'Liabilities' })
    if (props.target.view && !views.some(view => view.id === props.target.view)) {
        const category = props.forecast.categories.find(c => 'c' + c.id === props.target.view)
        if (category) views.push({ id: props.target.view, label: category.name })
    }

    return views
})

const draft = reactive({
    view: props.target.view ?? props.view,
    amount: props.target.amount ?? '',
    name: props.target.name ?? '',
})

const debt = computed(() => draft.view === 'liabilities')
const amount = computed(() => Math.round(Number(draft.amount)))
const valid = computed(() => draft.amount !== '' && !Number.isNaN(amount.value) && (debt.value ? amount.value >= 0 : amount.value > 0))
const suggestedName = computed(() => (valid.value ? targetName(props.forecast, { view: draft.view, amount: amount.value }) : ''))

onMounted(() => {
    dialog.value.showModal()
    if (!props.target.id) input.value.focus()
})

async function send(request) {
    saving.value = true
    error.value = ''

    try {
        await request()
        emit('saved')
        dialog.value.close()
    } catch (e) {
        error.value = errorMessage(e, 'Could not save the target. Try again.')
    } finally {
        saving.value = false
    }
}

function save() {
    const body = { view: draft.view, amount: amount.value, name: draft.name }
    return send(() => (props.target.id ? axios.put(`/wealth/forecast/targets/${props.target.id}`, body) : axios.post('/wealth/forecast/targets', body)))
}

const remove = () => send(() => axios.delete(`/wealth/forecast/targets/${props.target.id}`))
</script>
