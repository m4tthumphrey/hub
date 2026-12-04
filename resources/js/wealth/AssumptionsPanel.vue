<template>
    <form class="flex flex-col gap-4 max-w-2xl mx-auto w-full" @submit.prevent="save">

        <button type="button" class="self-start h-11 inline-flex items-center gap-1 text-sm font-semibold text-brand" @click="$emit('close')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M15 5l-7 7 7 7" /></svg>
            Forecast
        </button>

        <div class="flex flex-col gap-1.5 -mt-2">
            <h1 class="text-[22px] font-bold tracking-tight">Growth assumptions</h1>
            <p class="text-sm text-muted">Yearly rates behind every forecast. Suggestions come from your own logged values, with the money you paid in taken out.</p>
        </div>

        <section v-for="category in draft.categories" :key="category.id" class="w-card p-4 md:p-5 flex flex-col gap-3">
            <h2 class="text-base font-bold">{{ category.name }}</h2>

            <div class="grid grid-cols-3 gap-2">
                <label v-for="field in fields" :key="field.key" class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                    {{ field.label }}
                    <span class="flex items-center gap-1 h-12 px-2.5 rounded-xl bg-white focus-within:border-brand focus-within:ring-1 focus-within:ring-brand" :class="field.key === 'expected' ? 'border-2 border-brand' : 'border border-line-strong'">
                        <input
                            v-model="category[field.key]"
                            class="flex-1 min-w-0 bg-transparent outline-none text-base tabular-nums"
                            :class="field.key === 'expected' ? 'font-bold' : ''"
                            type="number" inputmode="decimal" step="0.1" min="-20" max="30" required
                        />
                        <span class="text-muted">%</span>
                    </span>
                </label>
            </div>

            <div v-if="category.suggestion" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl" :class="isShort(category.suggestion) ? 'bg-[#fff4ec]' : 'bg-brand-wash'">
                <span class="flex-1 text-[13px] leading-snug text-gray-700">
                    <strong class="text-ink">Your history: {{ rate(category.suggestion.rate) }} a year</strong><br>
                    {{ describe(category.suggestion) }}
                </span>
                <button
                    type="button"
                    class="w-btn text-[13px] whitespace-nowrap"
                    :disabled="Number(category.expected) === category.suggestion.rate"
                    @click="use(category)"
                >Use {{ rate(category.suggestion.rate) }}</button>
            </div>
            <p v-else class="px-3 py-2.5 rounded-xl bg-canvas text-[13px] leading-snug text-gray-700">Not enough history with deposits logged to suggest a rate yet.</p>
        </section>

        <section class="w-card p-4 md:p-5 flex items-center gap-3">
            <label for="inflation" class="flex-1 flex flex-col gap-0.5">
                <span class="text-base font-bold">Inflation</span>
                <span class="text-[13px] text-muted">Taken off for the "today's money" view</span>
            </label>
            <span class="flex items-center gap-1 w-24 h-12 px-2.5 rounded-xl border border-line-strong bg-white focus-within:border-brand focus-within:ring-1 focus-within:ring-brand">
                <input id="inflation" v-model="draft.inflation" class="flex-1 min-w-0 bg-transparent outline-none text-base font-bold tabular-nums" type="number" inputmode="decimal" step="0.1" min="0" max="20" required />
                <span class="text-muted">%</span>
            </span>
        </section>

        <p class="text-[13px] text-muted">Debts are not an assumption: they follow the rate, fix and overpayments saved on the Mortgage tab.</p>

        <p v-if="error" class="text-[13px] text-down" role="alert">{{ error }}</p>

        <div class="grid grid-cols-[104px_minmax(0,1fr)] gap-2.5">
            <button type="button" class="w-btn h-12 rounded-[14px] text-[15px]" @click="$emit('close')">Cancel</button>
            <button type="submit" class="w-btn-primary" :disabled="saving">{{ saving ? 'Saving…' : 'Save assumptions' }}</button>
        </div>
    </form>
</template>

<script setup>
import { reactive, ref } from 'vue'
import axios from 'axios'
import { errorMessage } from './store'

const props = defineProps({ forecast: { type: Object, required: true } })
const emit = defineEmits(['close', 'saved'])

const fields = [
    { key: 'low', label: 'Cautious' },
    { key: 'expected', label: 'Expected' },
    { key: 'high', label: 'Optimistic' },
]

// A working copy: nothing changes the forecast until it is saved.
const draft = reactive({
    inflation: props.forecast.inflation,
    // Only categories with accounts in the forecast have a rate worth setting.
    categories: props.forecast.categories.filter(category => category.forecast).map(category => ({
        id: category.id,
        name: category.name,
        suggestion: category.suggestion,
        ...category.rates,
    })),
})

const rate = value => `${+Number(value).toFixed(2)}%`

// A year or two of markets says little about the long run.
const SHORT_DAYS = 365 * 3
const isShort = suggestion => suggestion.days < SHORT_DAYS

function describe(suggestion) {
    const months = Math.round(suggestion.days / 30.44)
    const span = months < 24 ? `${months} months` : `${(suggestion.days / 365.25).toFixed(1)} years`
    const accounts = `${suggestion.accounts} account${suggestion.accounts === 1 ? '' : 's'}`
    const notes = []

    if (isShort(suggestion)) notes.push('Under 3 years, so treat it as a guide.')

    return [`${span} across ${accounts}.`, ...notes].join(' ')
}

/** Take the suggested rate as the expected one, widening the range if it falls outside. */
function use(category) {
    const suggested = category.suggestion.rate
    category.expected = suggested
    category.low = Math.min(Number(category.low), suggested)
    category.high = Math.max(Number(category.high), suggested)
}

const saving = ref(false)
const error = ref('')

async function save() {
    saving.value = true
    error.value = ''

    try {
        await axios.post('/wealth/forecast/assumptions', {
            inflation: draft.inflation,
            categories: draft.categories.map(({ id, low, expected, high }) => ({ id, low, expected, high })),
        })
        emit('saved')
    } catch (e) {
        error.value = errorMessage(e, 'Could not save. Try again.')
    } finally {
        saving.value = false
    }
}
</script>
