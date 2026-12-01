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

function daysBetween(from, to) {
    const utc = date => { const [y, m, d] = date.split('-').map(Number); return Date.UTC(y, m - 1, d) }
    return Math.round((utc(to) - utc(from)) / 86400000)
}

/**
 * How one account or debt moved over a period, from its logged points ({ date, value }, oldest first).
 * 'none' means nothing was logged in the period: values are only saved when they change, so that
 * is not the same as a confirmed 0%. 'new' means its first value was logged inside the period.
 *
 * Deposits ({ date, amount }) made between the opening value and the latest one are totalled as paidIn.
 * weighted is the same money scaled by how much of that stretch it was in the account for, which is
 * what growthOf() adds to the opening balance (the Modified Dietz method).
 */
export function changeOver(points, current, days, deposits = []) {
    const start = daysAgo(days)
    let opening = null
    let openingDate = null
    let latestDate = null

    for (const point of points) {
        if (point.date <= start) [opening, openingDate] = [point.value, point.date]
        else latestDate = point.date
    }

    const quiet = { current, amount: 0, percent: 0, paidIn: 0, weighted: 0 }
    if (latestDate === null) return { ...quiet, status: 'none', opening: current }
    if (opening === null) return { ...quiet, status: 'new', opening: null }

    const span = daysBetween(openingDate, latestDate)
    let paidIn = 0
    let weighted = 0
    for (const deposit of deposits) {
        if (deposit.date > openingDate && deposit.date <= latestDate) {
            paidIn += deposit.amount
            weighted += deposit.amount * daysBetween(deposit.date, latestDate) / span
        }
    }

    const amount = current - opening
    return { status: 'changed', current, opening, amount, percent: opening ? amount / opening * 100 : 0, paidIn, weighted }
}

/** Growth with money paid in taken out, or null when nothing was paid in. */
export function growthOf(change) {
    if (change.status !== 'changed' || !change.paidIn) return null

    const amount = change.amount - change.paidIn
    const base = change.opening + change.weighted
    return { amount, percent: base > 0 ? amount / base * 100 : 0, paidIn: change.paidIn }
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
        paidIn: counted.reduce((sum, change) => sum + change.paidIn, 0),
        weighted: counted.reduce((sum, change) => sum + change.weighted, 0),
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
        paidIn: own.paidIn,
        weighted: own.weighted,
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

    const deposits = {}
    for (const entry of state.history.deposits ?? []) {
        (deposits[entry.id] ??= []).push({ date: String(entry.date).slice(0, 10), amount: Number(entry.amount) })
    }

    return Object.fromEntries(state.sources.map(source => [
        source.id,
        changeOver(points[source.id] ?? [], Number(source.current_amount), days, deposits[source.id]),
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
