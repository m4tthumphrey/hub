import { reactive } from 'vue'
import { monthYear, shortDate } from './format'

// How far ahead to look. Marks are the checkpoints listed in the table, in the horizon's own unit;
// history is how many days of logged values lead into the chart (null for all of them).
export const HORIZONS = [
    { id: '30d', label: '30d', long: '30 days', unit: 'day', marks: [1, 7, 14, 21, 30], history: 14, round: 1 },
    { id: '12w', label: '12w', long: '12 weeks', unit: 'week', marks: [2, 4, 6, 8, 10, 12], history: 42, round: 1 },
    { id: '12m', label: '12m', long: '12 months', unit: 'month', marks: [2, 4, 6, 8, 10, 12], history: 183, round: 100 },
    { id: '5y', label: '5y', long: '5 years', unit: 'year', marks: [1, 2, 3, 4, 5], history: null, round: 1000 },
    { id: '10y', label: '10y', long: '10 years', unit: 'year', marks: [2, 4, 6, 8, 10], history: null, round: 1000 },
    { id: '25y', label: '25y', long: '25 years', unit: 'year', marks: [5, 10, 15, 20, 25], history: null, round: 1000 },
]

// What the Forecast tab is showing; kept here so it survives switching tabs.
export const choice = reactive({ section: 'projection', view: 'net', horizon: '10y', real: true, retirement: 'joint' })

const utc = date => { const [y, m, d] = date.split('-').map(Number); return Date.UTC(y, m - 1, d) }
const iso = ms => new Date(ms).toISOString().slice(0, 10)

export const dateMs = utc
export const daysBetween = (from, to) => Math.round((utc(to) - utc(from)) / 86400000)
export const addDays = (date, days) => iso(utc(date) + days * 86400000)

/** The same day of the month some months on, or that month's last day when it is shorter. */
export function addMonths(date, months) {
    const [y, m, d] = date.split('-').map(Number)
    const lastDay = new Date(Date.UTC(y, m - 1 + months + 1, 0)).getUTCDate()
    return iso(Date.UTC(y, m - 1 + months, Math.min(d, lastDay)))
}

/** The date a number of the horizon's units after today. */
export function markDate(today, horizon, count) {
    if (horizon.unit === 'day') return addDays(today, count)
    if (horizon.unit === 'week') return addDays(today, count * 7)
    return addMonths(today, horizon.unit === 'month' ? count : count * 12)
}

/**
 * The things that can be forecast: net worth, liquid wealth, each category with accounts
 * in the forecast, and what is owed.
 */
export function viewsFor(forecast) {
    const byLiquidity = forecast.categories.filter(category => category.forecast).sort((a, b) => Number(b.is_liquid) - Number(a.is_liquid))
    const views = [
        { id: 'net', label: 'Net worth' },
        { id: 'liquid', label: 'Liquid' },
        ...byLiquidity.map(category => ({ id: 'c' + category.id, label: category.name })),
    ]

    if (forecast.liabilities.some(owed => owed > 0)) views.push({ id: 'liabilities', label: 'Liabilities', debt: true })

    return views
}

/** The categories a view adds up. */
export function categoriesFor(forecast, view) {
    if (view === 'liabilities') return []
    if (view === 'net') return forecast.categories
    if (view === 'liquid') return forecast.categories.filter(category => category.is_liquid)
    return forecast.categories.filter(category => 'c' + category.id === view)
}

/**
 * A view's projected values at every forecast date, in future pounds: a cautious, expected and
 * optimistic line, the deposits made by then, and (for net worth) what is still owed.
 */
export function project(forecast, view) {
    const categories = categoriesFor(forecast, view)
    const owed = forecast.liabilities

    const line = scenario => forecast.dates.map((_, i) => {
        if (view === 'liabilities') return owed[i]
        const assets = categories.reduce((sum, category) => sum + category[scenario][i], 0)
        return view === 'net' ? assets - owed[i] : assets
    })

    return {
        low: line('low'),
        expected: line('expected'),
        high: line('high'),
        paidIn: forecast.dates.map((_, i) => categories.reduce((sum, category) => sum + category.paid_in[i], 0)),
        owed: view === 'net' ? owed : null,
    }
}

/** What divides a future value to put it in today's money. 1 when inflation is not being taken off. */
export function deflator(forecast, date, real) {
    return real ? (1 + forecast.inflation / 100) ** (daysBetween(forecast.today, date) / 365) : 1
}

/**
 * A view's logged values ({ date, value }, oldest first) from the dashboard's history.
 * Categories are rebuilt from their accounts: each account's latest value on or before every date one changed.
 */
export function historyFor(view, history, sources) {
    const totals = { net: history.net_worth_over_time, liquid: history.total_over_time, liabilities: history.liabilities_over_time }[view]
    if (totals) return totals.map(point => ({ date: String(point.date).slice(0, 10), value: Number(point.total) }))

    const ids = new Set(sources.filter(source => 'c' + source.category_id === view).map(source => source.id))
    const rows = history.by_source
        .filter(row => ids.has(row.id))
        .map(row => ({ id: row.id, date: String(row.date).slice(0, 10), value: Number(row.value) }))
        .sort((a, b) => a.date.localeCompare(b.date))

    const latest = {}
    const points = []
    for (const row of rows) {
        latest[row.id] = row.value
        const value = Object.values(latest).reduce((sum, v) => sum + v, 0)
        if (points.length && points[points.length - 1].date === row.date) points[points.length - 1].value = value
        else points.push({ date: row.date, value })
    }

    return points
}

/** £1.02m, £890k or £950: short enough for a chart axis. */
export function shortMoney(value) {
    const abs = Math.abs(value)
    const sign = value < 0 ? '−' : ''
    if (abs >= 1e6) return `${sign}£${(abs / 1e6).toFixed(2)}m`
    if (abs >= 1e4) return `${sign}£${Math.round(abs / 1e3)}k`
    if (abs >= 1e3) return `${sign}£${(abs / 1e3).toFixed(1)}k`
    return `${sign}£${Math.round(abs)}`
}

/**
 * Where on the forecast's dates a target is first met, as indexes: at the expected rate, and the
 * earliest and latest across the three scenarios. Null means not within the forecast
 * (for late, not at the slowest rate). A debt's target is met once it is down to the amount.
 */
export function reach(forecast, target, real) {
    const lines = project(forecast, target.view)
    const debt = target.view === 'liabilities'

    const hit = values => {
        const index = forecast.dates.findIndex((date, i) => {
            const value = values[i] / deflator(forecast, date, real)
            return debt ? value <= target.amount : value >= target.amount
        })
        return index === -1 ? null : index
    }

    const all = [hit(lines.low), hit(lines.expected), hit(lines.high)]
    const met = all.filter(index => index !== null)

    return {
        expected: all[1],
        early: met.length ? Math.min(...met) : null,
        late: all.includes(null) ? null : Math.max(...all),
        now: lines.expected[0],
    }
}

/** £1m, £1.25m, £250k or £950: a round figure without its trailing zeros. */
export function roundMoney(value) {
    if (value >= 1e6) return `£${+(value / 1e6).toFixed(2)}m`
    if (value >= 1e4) return `£${+(value / 1e3).toFixed(1)}k`
    return `£${new Intl.NumberFormat('en-GB').format(value)}`
}

/** A target's own name, or one made from what it measures. */
export function targetName(forecast, target) {
    if (target.name) return target.name
    if (target.view === 'liabilities') return target.amount ? `Debts down to ${roundMoney(target.amount)}` : 'Debts paid off'

    const label = { net: 'net worth', liquid: 'liquid' }[target.view]
        ?? forecast.categories.find(category => 'c' + category.id === target.view)?.name.toLowerCase()
        ?? ''

    return `${roundMoney(target.amount)} ${label}`.trim()
}

// The forecast is daily at first, so a near date can be given in full.
const DAILY = 84

/** When a forecast reaches one of its dates, by index: a day if soon, a month if not, or after it ends. */
export function whenLabel(forecast, index) {
    if (index === null) return `After ${forecast.dates.at(-1).slice(0, 4)}`
    return index <= DAILY ? shortDate(forecast.dates[index]) : monthYear(forecast.dates[index])
}

/** A line's value on any date: on a straight line between the forecast dates either side of it. */
export function valueOn(dates, values, date) {
    if (date <= dates[0]) return values[0]

    const after = dates.findIndex(d => d >= date)
    if (after === -1) return values.at(-1)
    if (dates[after] === date) return values[after]

    const share = daysBetween(dates[after - 1], date) / daysBetween(dates[after - 1], dates[after])
    return values[after - 1] + (values[after] - values[after - 1]) * share
}
