import { computed } from 'vue'
import { state } from './store'

// Rolling periods: each compares today with the last value logged on or before the start day.
export const PERIODS = {
    day: { label: 'Day', days: 1, since: 'since yesterday' },
    week: { label: 'Week', days: 7, since: 'in the past 7 days' },
    month: { label: 'Month', days: 30, since: 'in the past 30 days' },
}

function daysAgo(days) {
    const date = new Date()
    date.setDate(date.getDate() - days)
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

/**
 * How one account or debt moved over a period, from its logged points ({ date, value }, oldest first).
 * 'none' means nothing was logged in the period: values are only saved when they change, so that
 * is not the same as a confirmed 0%. 'new' means its first value was logged inside the period.
 */
export function changeOver(points, current, days) {
    const start = daysAgo(days)
    let opening = null
    let updated = false

    for (const point of points) {
        if (point.date <= start) opening = point.value
        else updated = true
    }

    if (!updated) return { status: 'none', current, opening: current, amount: 0, percent: 0 }
    if (opening === null) return { status: 'new', current, opening: null, amount: 0, percent: 0 }

    const amount = current - opening
    return { status: 'changed', current, opening, amount, percent: opening ? amount / opening * 100 : 0 }
}

/** A total across several changes. New items are left out, so adding an account does not read as growth. */
export function combine(changes) {
    const counted = changes.filter(change => change.status !== 'new')
    const opening = counted.reduce((sum, change) => sum + change.opening, 0)
    const amount = counted.reduce((sum, change) => sum + change.amount, 0)

    let status = 'none'
    if (counted.some(change => change.status === 'changed')) status = 'changed'
    else if (changes.length && !counted.length) status = 'new'

    return {
        status,
        current: changes.reduce((sum, change) => sum + change.current, 0),
        opening,
        amount,
        percent: opening ? amount / opening * 100 : 0,
        added: changes.length - counted.length,
    }
}

/** Net worth: what is owned less what is owed. */
export function net(own, owe) {
    const opening = own.opening - owe.opening
    const amount = own.amount - owe.amount
    return {
        status: own.status === 'changed' || owe.status === 'changed' ? 'changed' : 'none',
        current: own.current - owe.current,
        opening,
        amount,
        percent: opening ? amount / Math.abs(opening) * 100 : 0,
        added: own.added + owe.added,
    }
}

/** Every source's change over the chosen period, keyed by source id. */
export const sourceChanges = computed(() => {
    const days = PERIODS[state.period].days
    const points = {}
    for (const entry of state.history.by_source) {
        (points[entry.id] ??= []).push({ date: String(entry.date).slice(0, 10), value: Number(entry.value) })
    }

    return Object.fromEntries(state.sources.map(source => [
        source.id,
        changeOver(points[source.id] ?? [], Number(source.current_amount), days),
    ]))
})

/** Every debt's change over the chosen period, keyed by liability id. Debts without details yet are skipped. */
export const liabilityChanges = computed(() => {
    const days = PERIODS[state.period].days

    return Object.fromEntries(state.liabilities.filter(liability => liability.balance_today !== null).map(liability => [
        liability.id,
        // The balance log arrives newest first.
        changeOver([...liability.values].reverse().map(v => ({ date: v.date, value: v.balance })), liability.balance_today, days),
    ]))
})
