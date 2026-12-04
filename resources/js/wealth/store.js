import { reactive } from 'vue'
import axios from 'axios'

const PERIOD_KEY = 'wealth.period'

function savedPeriod() {
    try {
        const period = localStorage.getItem(PERIOD_KEY)
        return ['day', 'week', 'month'].includes(period) ? period : 'week'
    } catch {
        return 'week'
    }
}

// Everything the dashboard shows, loaded once and shared by the tabs.
export const state = reactive({
    loading: true,
    version: 0,
    // The period changes are shown over: 'day', 'week' or 'month'.
    period: savedPeriod(),
    sources: [],
    totals: [],
    summary: { property: 0, liabilities: 0, net_worth: 0 },
    history: { total_over_time: [], by_source: [], deposits: [], liabilities_over_time: [], net_worth_over_time: [] },
    liabilities: [],
})

export async function refresh() {
    // Liabilities first: loading them logs any balances that have fallen due, which the other two then include.
    const liabilities = await axios.get('/wealth/liabilities')
    const [data, history] = await Promise.all([axios.get('/wealth/data'), axios.get('/wealth/history')])

    state.liabilities = liabilities.data.liabilities
    state.sources = data.data.sources
    state.totals = data.data.totals
    state.summary = data.data.summary
    state.history = history.data
    state.version++
    state.loading = false
}

export function setPeriod(period) {
    state.period = period
    try {
        localStorage.setItem(PERIOD_KEY, period)
    } catch {
        // Private browsing: the choice just lasts for this visit.
    }
}

export async function updateSource(id, name, value) {
    await axios.post('/wealth/update', { id, name, value })
}

// A one-off deposit waits for the account's next balance update, unless it is given the past date it went in on.
// Clearing removes any still waiting.
export async function addDeposit(id, amount, date = null) {
    await axios.post('/wealth/deposits', { id, amount, date })
}

export async function clearDeposit(id) {
    await axios.delete(`/wealth/deposits/${id}`)
}

export function errorMessage(error, fallback) {
    if (error.response?.status === 422) {
        const errors = error.response.data.errors
        return errors ? Object.values(errors).flat().join(' ') : (error.response.data.message ?? fallback)
    }
    return fallback
}
