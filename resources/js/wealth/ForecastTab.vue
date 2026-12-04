<template>
    <AssumptionsPanel v-if="editing && forecast" :forecast="forecast" @close="editing = false" @saved="saved" />

    <div v-else class="flex flex-col gap-4">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-[22px] font-bold tracking-tight">Forecast</h1>
            <div v-if="choice.section !== 'retirement'" class="inline-grid grid-cols-2 gap-0.5 p-0.5 rounded-[10px] bg-[#eceef3]" role="group" aria-label="Show money as">
                <button
                    v-for="option in moneyOptions"
                    :key="option.label"
                    type="button"
                    class="h-10 px-3.5 rounded-lg text-xs font-semibold whitespace-nowrap"
                    :class="choice.real === option.real ? 'bg-ink text-white' : 'text-muted'"
                    :aria-pressed="choice.real === option.real"
                    @click="choice.real = option.real"
                >{{ option.label }}</button>
            </div>
        </div>

        <p v-if="failed" class="text-sm text-down py-20 text-center">Could not load the forecast. Try again in a moment.</p>
        <p v-else-if="!forecast" class="text-sm text-muted py-20 text-center">Loading…</p>
        <p v-else-if="!forecast.categories.some(category => category.forecast)" class="w-card p-5 text-sm text-muted">No accounts are in the forecast yet. Open one on the Accounts tab and tick "Include in the forecast".</p>

        <template v-else>
            <nav class="flex gap-2" aria-label="Forecast sections">
                <button
                    v-for="option in sections"
                    :key="option.id"
                    type="button"
                    class="w-chip"
                    :class="{ 'w-chip-on': choice.section === option.id }"
                    :aria-current="choice.section === option.id ? 'page' : undefined"
                    @click="choice.section = option.id"
                >{{ option.label }}</button>
            </nav>

            <OnTrackPanel v-if="choice.section === 'track'" :forecast="forecast" :real="choice.real" @changed="load" />
            <RetirementPanel v-else-if="choice.section === 'retirement'" :forecast="forecast" />

            <template v-else>
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:gap-5">

                <!-- Headline -->
                <section class="w-card px-4 py-[18px] md:p-5 flex flex-col gap-3.5 md:flex-1 md:basis-[360px] min-w-0">
                    <div class="flex flex-col gap-1">
                        <span class="text-xs font-semibold uppercase tracking-[0.08em] text-muted">{{ view.label }} in {{ horizon.long }}</span>
                        <span class="text-[38px] md:text-[40px] font-bold tracking-tight leading-[1.05]" :class="view.debt ? 'text-owe-ink' : 'text-brand'">{{ rounded(end.expected) }}</span>
                        <span class="text-[13px] text-muted">
                            by {{ shortDate(endDate) }}<template v-if="end.low !== end.high"> · likely between <strong class="text-ink">{{ rounded(end.low) }}</strong> and <strong class="text-ink">{{ rounded(end.high) }}</strong></template>
                        </span>
                    </div>

                    <div class="border-t border-line pt-3 flex items-baseline justify-between gap-2">
                        <span class="text-[13px] font-semibold text-muted">Today</span>
                        <span class="flex items-baseline gap-2">
                            <span class="text-lg font-bold">{{ money(now) }}</span>
                            <span v-if="roundTo(end.expected - now)" class="text-[13px] font-semibold whitespace-nowrap" :class="tone(end.expected - now)">
                                {{ end.expected > now ? '▲' : '▼' }} {{ rounded(Math.abs(end.expected - now)) }}
                            </span>
                        </span>
                    </div>

                    <div v-if="parts.length" class="flex flex-col gap-2 text-[13px]">
                        <span v-for="part in parts" :key="part.label" class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-[3px] shrink-0" :style="{ background: part.color }"></span>
                            <span class="flex-1 text-gray-700">{{ part.label }}</span>
                            <span class="font-semibold">{{ part.value }}</span>
                        </span>
                    </div>

                    <p class="text-xs text-muted leading-normal">{{ note }}</p>
                </section>

                <!-- Chart -->
                <section class="w-card p-4 md:p-5 flex flex-col gap-3 md:flex-[2] md:basis-[560px] min-w-0">
                    <div class="flex gap-2 overflow-x-auto -mx-4 px-4 md:mx-0 md:px-0" role="group" aria-label="What to forecast">
                        <button
                            v-for="option in views"
                            :key="option.id"
                            type="button"
                            class="w-chip"
                            :class="{ 'w-chip-on': view.id === option.id }"
                            :aria-pressed="view.id === option.id"
                            @click="choice.view = option.id"
                        >{{ option.label }}</button>
                    </div>
                    <div class="grid grid-cols-6 gap-1 p-1 rounded-xl bg-canvas" role="group" aria-label="How far ahead">
                        <button
                            v-for="option in HORIZONS"
                            :key="option.id"
                            type="button"
                            class="h-11 md:h-10 rounded-[9px] text-[13px] font-semibold"
                            :class="horizon.id === option.id ? 'bg-ink text-white' : 'text-muted'"
                            :aria-pressed="horizon.id === option.id"
                            :aria-label="option.long"
                            @click="choice.horizon = option.id"
                        >{{ option.label }}</button>
                    </div>

                    <ApexChart
                        :key="`${view.id}-${horizon.id}-${choice.real}-${loads}`"
                        type="rangeArea"
                        :height="chartHeight"
                        :options="chartOptions"
                        :series="series"
                    />

                    <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-muted">
                        <span class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-[3px] border-ink"></span>Logged so far</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-[3px] border-dashed" :style="{ borderColor: accent }"></span>Expected</span>
                        <span v-if="end.low !== end.high" class="inline-flex items-center gap-1.5"><span class="w-[18px] h-2.5 rounded-[3px] opacity-25" :style="{ background: accent }"></span>Cautious to optimistic</span>
                        <span v-if="targetLines.length" class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-2 border-dotted border-up"></span>Target</span>
                    </div>
                </section>
            </div>

            <div class="flex flex-col gap-4 md:flex-row md:items-start md:gap-5">
            <TargetsCard class="md:flex-1 md:basis-[360px] min-w-0" :forecast="forecast" :real="choice.real" :view="view.id" @changed="load" />

            <!-- Checkpoints along the way -->
            <section class="flex flex-col gap-2 md:flex-[2] md:basis-[560px] min-w-0">
                <h2 class="w-label">{{ view.label }} over the next {{ horizon.long }}</h2>
                <div class="w-card overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-muted text-right">
                                <th scope="col" class="text-left font-semibold px-4 py-3">When</th>
                                <th scope="col" class="font-semibold px-2 py-3">Expected</th>
                                <th scope="col" class="hidden md:table-cell font-semibold px-2 py-3">Range</th>
                                <th scope="col" class="font-semibold pl-2 pr-4 py-3 whitespace-nowrap">From today</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.date" class="border-t border-line text-right">
                                <th scope="row" class="text-left font-medium px-4 py-2.5">
                                    <span class="block">{{ row.label }}</span>
                                    <span class="block text-xs font-normal text-muted whitespace-nowrap">{{ shortDate(row.date) }}</span>
                                </th>
                                <td class="font-bold px-2 py-2.5">{{ rounded(row.expected) }}</td>
                                <td class="hidden md:table-cell text-muted px-2 py-2.5 whitespace-nowrap">{{ rounded(row.low) }} – {{ rounded(row.high) }}</td>
                                <td class="font-semibold pl-2 pr-4 py-2.5 whitespace-nowrap" :class="tone(row.expected - now)">{{ signedMoney(roundTo(row.expected - now)) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            </div>

            <!-- What the forecast assumes -->
            <section class="w-card px-4 py-3.5 md:px-5 flex flex-wrap items-center gap-x-4 gap-y-3">
                <div class="flex-1 basis-64 flex flex-col gap-1">
                    <span class="text-[13px] font-semibold text-muted">Growth assumed each year</span>
                    <span class="text-[15px] font-semibold leading-snug">{{ assumptions }}</span>
                    <span class="text-[13px] text-muted">Inflation {{ rate(forecast.inflation) }} · the range runs every category at its cautious and optimistic rate</span>
                </div>
                <button type="button" class="w-btn" @click="edit">Change rates</button>
            </section>
        </template>
        </template>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import ApexChart from 'vue3-apexcharts'
import axios from 'axios'
import { state } from './store'
import { chartBase, money, shortDate, signedMoney } from './format'
import AssumptionsPanel from './AssumptionsPanel.vue'
import TargetsCard from './TargetsCard.vue'
import OnTrackPanel from './OnTrackPanel.vue'
import RetirementPanel from './RetirementPanel.vue'
import { HORIZONS, addDays, categoriesFor, choice, dateMs, deflator, historyFor, markDate, project, roundMoney, shortMoney, viewsFor } from './forecast'

const forecast = ref(null)
const failed = ref(false)
// Counts each load, so the chart is redrawn from scratch when a target or rate changes.
const loads = ref(0)

async function load() {
    try {
        forecast.value = (await axios.get('/wealth/forecast')).data
        loads.value++
        failed.value = false
    } catch {
        failed.value = true
    }
}

// --- Changing the assumptions takes over the tab until saved or cancelled ---

const editing = ref(false)

function edit() {
    editing.value = true
    window.scrollTo(0, 0)
}

async function saved() {
    await load()
    editing.value = false
    window.scrollTo(0, 0)
}

// Reload whenever the dashboard's data does, so an edited balance moves the forecast too.
watch(() => state.version, load, { immediate: true })

const sections = [{ id: 'projection', label: 'Projection' }, { id: 'track', label: 'On track' }, { id: 'retirement', label: 'Retirement' }]
const moneyOptions = [{ label: "Today's money", real: true }, { label: 'Future pounds', real: false }]

const views = computed(() => viewsFor(forecast.value))
const view = computed(() => views.value.find(v => v.id === choice.view) ?? views.value[0])
const horizon = computed(() => HORIZONS.find(h => h.id === choice.horizon) ?? HORIZONS[4])
const accent = computed(() => (view.value.debt ? '#f26b21' : '#2447d8'))

// --- The projection for the chosen view, in the chosen kind of money ---

const projection = computed(() => project(forecast.value, view.value.id))
const endDate = computed(() => markDate(forecast.value.today, horizon.value, horizon.value.marks.at(-1)))

/** The projection on one date, with inflation taken off when asked for. */
function at(date) {
    const i = forecast.value.dates.indexOf(date)
    const divide = deflator(forecast.value, date, choice.real)
    const p = projection.value
    const [a, b] = [p.low[i] / divide, p.high[i] / divide]

    return {
        expected: p.expected[i] / divide,
        // Inflation can swap which end is which for a debt, so order them here.
        low: Math.min(a, b),
        high: Math.max(a, b),
        paidIn: p.paidIn[i],
        owed: p.owed ? p.owed[i] / divide : null,
    }
}

const now = computed(() => projection.value.expected[0])
const end = computed(() => at(endDate.value))

// Far-off figures are rounded so they do not look more certain than they are.
const roundTo = value => Math.round(value / horizon.value.round) * horizon.value.round
const rounded = value => money(roundTo(value))

// A falling debt is good news; a falling account is not.
const tone = change => (!roundTo(change) ? 'text-muted' : (change > 0) !== Boolean(view.value.debt) ? 'text-up' : 'text-down')

// --- Where the change comes from ---

const parts = computed(() => {
    const change = end.value.expected - now.value

    if (view.value.debt) {
        return change < 0 ? [{ label: `Repaid by ${shortDate(endDate.value)}`, value: rounded(-change), color: '#f26b21' }] : []
    }

    const repaid = end.value.owed === null ? 0 : projection.value.owed[0] - end.value.owed
    const list = []

    if (end.value.paidIn > 0) list.push({ label: 'Paid in by you', value: signedMoney(roundTo(end.value.paidIn)), color: '#a9bbf7' })
    list.push({ label: choice.real ? 'Growth after inflation' : 'Growth', value: signedMoney(roundTo(change - end.value.paidIn - repaid)), color: '#2447d8' })
    if (repaid > 0) list.push({ label: 'Debt reduced by', value: signedMoney(roundTo(repaid)), color: '#f26b21' })

    return list
})

const rate = value => `${+Number(value).toFixed(2)}%`

const note = computed(() => {
    const monthly = categoriesFor(forecast.value, view.value.id).reduce((sum, category) => sum + category.monthly, 0)
    const kind = choice.real
        ? `Shown in today's money, with ${rate(forecast.value.inflation)} a year taken off for inflation.`
        : 'Shown in future pounds, before inflation.'

    if (view.value.debt) return `${kind} Follows the repayment schedule on the Mortgage tab.`

    const deposits = monthly > 0 ? `Assumes ${money(monthly)} a month carries on being paid in` : 'Assumes nothing more is paid in'
    const held = categoriesFor(forecast.value, view.value.id).reduce((sum, category) => sum + category.held, 0)
    const flat = held > 0 ? ` ${money(held)} in accounts left out of the forecast is held at today's value.` : ''

    return `${kind} ${deposits}${view.value.id === 'net' ? ' and debts follow their repayment schedule' : ''}.${flat}`
})

const assumptions = computed(() => forecast.value.categories.filter(category => category.forecast).map(category => `${category.name} ${rate(category.rates.expected)}`).join(' · '))

// --- Table ---

const unitLabel = (count, unit) => `In ${count} ${unit}${count === 1 ? '' : 's'}`

const rows = computed(() => horizon.value.marks.map(count => {
    const date = markDate(forecast.value.today, horizon.value, count)
    return { date, label: unitLabel(count, horizon.value.unit), ...at(date) }
}))

// --- Chart ---

const chartHeight = window.matchMedia('(min-width: 768px)').matches ? 320 : 220

const series = computed(() => {
    const { today, dates } = forecast.value
    const ahead = dates.filter(date => date <= endDate.value).map(date => ({ x: dateMs(date), ...at(date) }))

    const from = horizon.value.history === null ? '' : addDays(today, -horizon.value.history)
    const logged = historyFor(view.value.id, state.history, state.sources)
        .filter(point => point.date >= from && point.date < today)
        .map(point => ({ x: dateMs(point.date), y: point.value }))

    // The logged line ends on today's value, where the forecast starts.
    logged.push({ x: dateMs(today), y: now.value })

    return [
        { name: 'Likely range', type: 'rangeArea', data: ahead.map(p => ({ x: p.x, y: [Math.round(p.low), Math.round(p.high)] })) },
        { name: 'Logged', type: 'line', data: logged },
        { name: 'Expected', type: 'line', data: ahead.map(p => ({ x: p.x, y: Math.round(p.expected) })) },
    ]
})

// Fit the axis to the values rather than starting at zero, so a month's movement is visible.
const axis = computed(() => {
    const [band, logged] = series.value
    const values = [...band.data.flatMap(point => point.y), ...logged.data.map(point => point.y)]
    const [lowest, highest] = [Math.min(...values), Math.max(...values)]
    const padding = (highest - lowest) * 0.08 || Math.max(1, Math.abs(highest) * 0.01)

    return { min: lowest >= 0 ? Math.max(0, lowest - padding) : lowest - padding, max: highest + padding }
})

// This view's targets that fall inside the chart are drawn across it.
const targetLines = computed(() => forecast.value.targets.filter(target =>
    target.view === view.value.id && target.amount > axis.value.min && target.amount < axis.value.max))

const chartOptions = computed(() => {
    const base = chartBase('rangeArea')
    const short = ['day', 'week'].includes(horizon.value.unit)

    return {
        ...base,
        colors: [accent.value, '#111827', accent.value],
        stroke: { curve: 'straight', width: [0, 2.5, 2.5], dashArray: [0, 0, 6] },
        fill: { type: 'solid', opacity: [0.14, 1, 1] },
        markers: { size: 0, hover: { sizeOffset: 4 } },
        legend: { show: false },
        yaxis: {
            ...axis.value,
            forceNiceScale: true,
            labels: { style: { colors: '#5b6472' }, formatter: val => shortMoney(val) },
        },
        annotations: {
            yaxis: targetLines.value.map(target => ({
                y: target.amount,
                borderColor: '#047857',
                strokeDashArray: 3,
                // The label sits at the end the forecast lines are furthest from.
                label: { text: `${roundMoney(target.amount)} target`, position: view.value.debt ? 'right' : 'left', textAnchor: view.value.debt ? 'end' : 'start', offsetX: view.value.debt ? 0 : 8, offsetY: -2, borderWidth: 0, style: { color: '#047857', background: 'transparent', fontSize: '11px', fontWeight: 600 } },
            })),
            xaxis: [{
                x: dateMs(forecast.value.today),
                borderColor: '#8f97a6',
                strokeDashArray: 4,
                label: { text: 'Today', orientation: 'horizontal', textAnchor: 'start', offsetX: 5, borderWidth: 0, style: { color: '#5b6472', background: 'transparent', fontSize: '11px', fontWeight: 600 } },
            }],
        },
        tooltip: {
            shared: true,
            intersect: false,
            x: { format: short ? 'dd MMM yyyy' : 'MMM yyyy' },
            y: { formatter: val => (val === null || val === undefined ? '' : money(Math.round(val))) },
        },
    }
})
</script>
