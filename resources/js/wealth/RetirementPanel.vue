<template>
    <p v-if="failed" class="text-sm text-down py-20 text-center">Could not load the retirement figures. Try again in a moment.</p>
    <p v-else-if="!data" class="text-sm text-muted py-20 text-center">Loading…</p>

    <div v-else class="flex flex-col gap-4">
        <div class="flex gap-2 overflow-x-auto" role="group" aria-label="Whose retirement">
            <button
                v-for="option in views"
                :key="option.id"
                type="button"
                class="w-chip"
                :class="{ 'w-chip-on': view === option.id }"
                :aria-pressed="view === option.id"
                @click="choice.retirement = option.id"
            >{{ option.label }}</button>
        </div>

        <div class="flex flex-col gap-4 md:flex-row md:items-start md:gap-5">

            <!-- When and how much -->
            <section class="w-card px-4 py-[18px] md:p-5 flex flex-col gap-4 md:flex-1 md:basis-[360px] min-w-0">
                <div class="grid grid-cols-2 gap-3">
                    <div class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                        <span :id="'stop-label'">{{ person ? 'Stop work at age' : 'Both stop work in' }}</span>
                        <div class="flex items-center h-14 rounded-[14px] border border-line-strong bg-white" role="group" aria-labelledby="stop-label">
                            <button type="button" class="w-11 h-full text-xl font-bold text-muted disabled:opacity-30" :disabled="when <= whenMin" :aria-label="person ? 'A year younger' : 'A year earlier'" @click="step(-1)">−</button>
                            <span class="flex-1 text-center text-[22px] font-bold tabular-nums" aria-live="polite">{{ when }}</span>
                            <button type="button" class="w-11 h-full text-xl font-bold text-muted disabled:opacity-30" :disabled="when >= whenMax" :aria-label="person ? 'A year older' : 'A year later'" @click="step(1)">+</button>
                        </div>
                        <span class="font-normal text-muted">{{ whenNote }}</span>
                    </div>
                    <label class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                        Income wanted a year
                        <span class="w-field"><span>£</span><input v-model="incomeDraft" type="number" inputmode="numeric" step="500" min="0" /></span>
                        <span class="font-normal text-muted">In today's money</span>
                    </label>
                </div>

                <p v-if="person && !person.dob" class="px-3 py-2.5 rounded-xl bg-[#fff4ec] text-[13px] leading-snug text-gray-700">
                    Add {{ person.name }}'s date of birth below to see this.
                </p>

                <template v-else>
                    <div class="border-t border-line pt-3.5 flex flex-col gap-1">
                        <span class="text-xs font-semibold uppercase tracking-[0.08em] text-muted">{{ person ? `${person.name}'s pots` : 'Your pots' }} would support</span>
                        <span class="text-[38px] md:text-[40px] font-bold tracking-tight leading-[1.05] text-brand">{{ thousands(result.income) }} <span class="text-lg font-semibold text-muted">a year</span></span>
                        <span class="text-[13px] text-muted leading-normal">
                            About {{ money(Math.round(result.income / 12 / 10) * 10) }} a month · likely between
                            <strong class="text-ink">{{ thousands(result.incomeLow) }}</strong> and <strong class="text-ink">{{ thousands(result.incomeHigh) }}</strong>
                            · drawing {{ rate(draft.rate) }} a year
                        </span>
                        <span class="text-[15px] font-bold" :class="result.gap >= 0 ? 'text-up' : 'text-down'">
                            {{ thousands(Math.abs(result.gap)) }} a year {{ result.gap >= 0 ? 'spare' : 'short' }}
                        </span>
                    </div>

                    <div class="border-t border-line pt-3 flex flex-col gap-2 text-[13px]">
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="font-semibold text-muted">Pots in {{ stop.slice(0, 4) }}</span>
                            <span class="text-lg font-bold">{{ thousands(result.pot) }}</span>
                        </span>
                        <span class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-[3px] shrink-0 bg-brand"></span>
                            <span class="flex-1 text-gray-700">Pensions</span>
                            <span class="font-semibold">{{ thousands(result.pensions) }}</span>
                        </span>
                        <span class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-[3px] shrink-0 bg-[#a9bbf7]"></span>
                            <span class="flex-1 text-gray-700">Savings and investments</span>
                            <span class="font-semibold">{{ thousands(result.pot - result.pensions) }}</span>
                        </span>
                    </div>
                </template>
            </section>

            <!-- Income by stopping date -->
            <section v-if="ready" class="w-card p-4 md:p-5 flex flex-col gap-3 md:flex-[2] md:basis-[560px] min-w-0">
                <h2 class="text-[13px] font-semibold text-muted">Yearly income by when {{ person ? `${person.name} stops` : 'you both stop' }}</h2>
                <ApexChart :key="chartKey" type="rangeArea" :height="chartHeight" :options="chartOptions" :series="series" />
                <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-muted">
                    <span class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-[3px] border-brand"></span>Expected</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-[18px] h-2.5 rounded-[3px] opacity-25 bg-brand"></span>Cautious to optimistic</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-2 border-dotted border-up"></span>Income wanted</span>
                </div>
            </section>
        </div>

        <div v-if="ready" class="flex flex-col gap-4 md:flex-row md:items-start md:gap-5">
            <section class="flex flex-col gap-2 md:flex-1 md:basis-[360px] min-w-0">
                <h2 class="w-label">Worth knowing</h2>
                <ul class="w-card divide-y divide-line">
                    <li v-for="note in notes" :key="note" class="px-4 py-3 text-sm leading-normal text-gray-700">{{ note }}</li>
                </ul>
            </section>

            <section class="flex flex-col gap-2 md:flex-[2] md:basis-[560px] min-w-0">
                <h2 class="w-label">If {{ person ? `${person.name} stopped` : 'you both stopped' }} sooner or later</h2>
                <div class="w-card overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-muted text-right">
                                <th scope="col" class="text-left font-semibold px-4 py-3">When</th>
                                <th scope="col" class="hidden md:table-cell font-semibold px-2 py-3">Pots</th>
                                <th scope="col" class="font-semibold px-2 py-3 whitespace-nowrap">Income a year</th>
                                <th scope="col" class="font-semibold pl-2 pr-4 py-3 whitespace-nowrap">Against wanted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.date" class="border-t border-line text-right" :class="{ 'bg-brand-wash': row.chosen }">
                                <th scope="row" class="text-left font-medium px-4 py-2.5">
                                    <span class="block">{{ row.label }}</span>
                                    <span class="block text-xs font-normal text-muted whitespace-nowrap">{{ row.sub }}</span>
                                </th>
                                <td class="hidden md:table-cell text-muted px-2 py-2.5">{{ thousands(row.pot) }}</td>
                                <td class="font-bold px-2 py-2.5">{{ thousands(row.income) }}</td>
                                <td class="font-semibold pl-2 pr-4 py-2.5 whitespace-nowrap" :class="row.gap >= 0 ? 'text-up' : 'text-down'">{{ signedMoney(roundTo(row.gap)) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Settings -->
        <section class="w-card p-4 md:p-5 flex flex-col gap-3.5">
            <h2 class="text-base font-bold">Settings</h2>
            <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                <label v-for="one in draft.people" :key="one.name" class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                    {{ one.name }}'s date of birth
                    <input v-model="one.dob" class="w-input" type="date" :max="data.today" />
                </label>
                <label class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                    Drawn from the pots each year
                    <span class="flex items-center gap-1 h-12 px-3 rounded-xl border border-line-strong bg-white focus-within:border-brand focus-within:ring-1 focus-within:ring-brand">
                        <input v-model="draft.rate" class="flex-1 min-w-0 bg-transparent outline-none text-base tabular-nums" type="number" inputmode="decimal" step="0.1" min="0.5" max="15" />
                        <span class="text-muted">%</span>
                    </span>
                </label>
            </div>
            <p v-if="error" class="text-[13px] text-down" role="alert">{{ error }}</p>
            <p class="text-xs text-muted leading-normal">
                Changes are saved as you make them. Everything here is in today's money, with {{ rate(data.inflation) }} a year taken off for inflation.
                Only liquid accounts count; accounts held jointly are split equally. It assumes you keep paying in until you stop,
                no state pension, and that the pots are not run down: {{ rate(draft.rate) }} of them is drawn each year.
            </p>
        </section>
    </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import ApexChart from 'vue3-apexcharts'
import axios from 'axios'
import { errorMessage, state } from './store'
import { chartBase, money, monthYear, signedMoney } from './format'
import { addMonths, choice, dateMs, daysBetween, deflator, shortMoney, valueOn } from './forecast'

// The main forecast, for when the mortgage is paid off.
const props = defineProps({ forecast: { type: Object, required: true } })

const data = ref(null)
const failed = ref(false)

// A working copy of the settings: figures follow it at once, and it is saved shortly after it changes.
const draft = reactive({ year: null, income: null, rate: null, people: [] })
let loaded = false

async function load() {
    try {
        const fresh = (await axios.get('/wealth/forecast/retirement')).data

        if (!loaded) {
            Object.assign(draft, {
                year: fresh.year,
                income: fresh.income,
                rate: fresh.rate,
                people: fresh.people.map(({ name, dob, age, income }) => ({ name, dob: dob ?? '', age, income })),
            })
            loaded = true
        }

        data.value = fresh
        failed.value = false
    } catch {
        failed.value = true
    }
}

// Balances and growth rates move the pots; the settings do not, so they are only read once.
watch([() => state.version, () => props.forecast], load, { immediate: true })

const error = ref('')
let timer = null

watch(draft, () => {
    if (!loaded) return
    clearTimeout(timer)
    timer = setTimeout(save, 700)
}, { deep: true })

const number = value => (value === '' || value === null || Number.isNaN(Number(value)) ? null : Number(value))

async function save() {
    try {
        await axios.post('/wealth/forecast/retirement', {
            year: number(draft.year),
            income: number(draft.income),
            rate: number(draft.rate),
            people: draft.people.map(one => ({ name: one.name, dob: one.dob || null, age: number(one.age), income: number(one.income) })),
        })
        error.value = ''
    } catch (e) {
        error.value = errorMessage(e, 'Could not save that change.')
    }
}

// --- Whose retirement: everyone together, or one person ---

const views = computed(() => [{ id: 'joint', label: 'Together' }, ...draft.people.map(one => ({ id: one.name, label: one.name }))])
const view = computed(() => (views.value.some(option => option.id === choice.retirement) ? choice.retirement : 'joint'))
const person = computed(() => draft.people.find(one => one.name === view.value) ?? null)
const members = computed(() => data.value.people.filter(one => !person.value || one.name === person.value.name))

const today = computed(() => data.value.today)
const lastDate = computed(() => data.value.dates.at(-1))
const thisYear = computed(() => Number(today.value.slice(0, 4)))
const ageOn = (dob, date) => Math.floor(daysBetween(dob, date) / 365.25)
const clamp = date => (date < today.value ? today.value : date > lastDate.value ? lastDate.value : date)

// The stopping point is an age for one person and a year for everyone together.
const when = computed(() => (person.value ? Number(person.value.age) : Number(draft.year)))
const whenMin = computed(() => (person.value ? (person.value.dob ? Math.max(30, ageOn(person.value.dob, today.value)) : 30) : thisYear.value))
const whenMax = computed(() => (person.value ? 90 : thisYear.value + data.value.dates.length - 1))

function step(by) {
    if (person.value) person.value.age = when.value + by
    else draft.year = when.value + by
}

/** The date work stops for a given age (one person) or year (together). */
const stopFor = value => clamp(person.value ? addMonths(person.value.dob, value * 12) : addMonths(today.value, (value - thisYear.value) * 12))

const ready = computed(() => !person.value || Boolean(person.value.dob))
const stop = computed(() => (ready.value ? stopFor(when.value) : today.value))

const whenNote = computed(() => {
    if (person.value) return person.value.dob ? monthYear(stop.value) : ''
    const ages = draft.people.filter(one => one.dob).map(one => `${one.name} ${ageOn(one.dob, stop.value)}`)
    return ages.join(', ')
})

// The income wanted belongs to whichever view is on show.
const incomeDraft = computed({
    get: () => (person.value ? person.value.income : draft.income),
    set: value => { if (person.value) person.value.income = value; else draft.income = value },
})
const wanted = computed(() => number(incomeDraft.value) ?? 0)
const share = computed(() => (number(draft.rate) ?? data.value.rate) / 100)

// --- The pots on a date, in today's money, and the income they support ---

function on(date) {
    const real = deflator(data.value, date, true)
    const total = line => members.value.reduce((sum, one) => sum + valueOn(data.value.dates, one[line], date), 0) / real
    const pot = total('expected')

    return {
        date,
        pot,
        pensions: total('pensions'),
        income: pot * share.value,
        incomeLow: total('low') * share.value,
        incomeHigh: total('high') * share.value,
        gap: pot * share.value - wanted.value,
    }
}

const result = computed(() => on(stop.value))

// Far-off figures are rounded so they do not look more certain than they are.
const roundTo = value => Math.round(value / 100) * 100
const thousands = value => money(roundTo(value))
const rate = value => `${+Number(value).toFixed(2)}%`

// --- Stopping a few years either side ---

const rows = computed(() => [-4, -2, 0, 2, 4]
    .map(offset => when.value + offset)
    .filter(value => value >= whenMin.value && value <= whenMax.value)
    .map(value => {
        const date = stopFor(value)
        const ages = draft.people.filter(one => one.dob).map(one => `${one.name} ${ageOn(one.dob, date)}`).join(', ')

        return {
            ...on(date),
            chosen: value === when.value,
            label: person.value ? `At ${value}` : `In ${value}`,
            sub: person.value ? monthYear(date) : ages,
        }
    }))

// --- Worth knowing ---

const notes = computed(() => {
    const list = []
    const amount = money(wanted.value)

    // Checked year by year from today.
    const first = data.value.dates.find(date => on(date).income >= wanted.value)
    if (!first) {
        list.push(`The pots do not cover ${amount} a year within ${data.value.dates.length - 1} years.`)
    } else if (first === today.value) {
        list.push(`The pots already cover ${amount} a year.`)
    } else {
        const age = person.value ? `, when ${person.value.name} is ${ageOn(person.value.dob, first)}` : ''
        list.push(`${first.slice(0, 4)} is the first year the pots cover ${amount} a year${age}.`)
    }

    for (const one of draft.people.filter(one => one.dob && (!person.value || one.name === person.value.name))) {
        const access = addMonths(one.dob, data.value.access_age * 12)
        const source = data.value.people.find(match => match.name === one.name)
        const held = valueOn(data.value.dates, source.pensions, stop.value) / deflator(data.value, stop.value, true)

        if (held < 1) continue

        list.push(stop.value < access
            ? `${one.name}'s pensions (${thousands(held)}) cannot be drawn until ${one.name} is ${data.value.access_age}, in ${monthYear(access)}. Until then the income has to come from savings and investments.`
            : `${one.name}'s pensions unlock at ${data.value.access_age}, in ${monthYear(access)}, before work stops.`)
    }

    const owed = props.forecast.liabilities
    if (owed[0] > 0) {
        const paid = props.forecast.dates[owed.findIndex(value => value <= 0)]
        const years = paid ? Math.round(Math.abs(daysBetween(paid, stop.value)) / 365.25) : null
        const span = years ? `about ${years} year${years === 1 ? '' : 's'}` : 'less than a year'

        if (!paid) list.push('The mortgage is not paid off within the forecast.')
        else if (paid <= stop.value) list.push(`The mortgage is paid off in ${monthYear(paid)}, ${span} before work stops.`)
        else list.push(`The mortgage still has ${span} to run when work stops; it is paid off in ${monthYear(paid)}.`)
    }

    return list
})

// --- Chart: the income supported by each stopping date ---

const chartHeight = window.matchMedia('(min-width: 768px)').matches ? 300 : 210

const points = computed(() => {
    // A little past the chosen date, and at least fifteen years out.
    const until = addMonths(stop.value, 60) > addMonths(today.value, 180) ? addMonths(stop.value, 60) : addMonths(today.value, 180)
    return data.value.dates.filter(date => date <= until).map(on)
})

const series = computed(() => [
    { name: 'Likely range', type: 'rangeArea', data: points.value.map(p => ({ x: dateMs(p.date), y: [Math.round(p.incomeLow), Math.round(p.incomeHigh)] })) },
    { name: 'Expected', type: 'line', data: points.value.map(p => ({ x: dateMs(p.date), y: Math.round(p.income) })) },
])

const chartKey = computed(() => [view.value, stop.value, wanted.value, share.value, data.value.inflation, state.version, members.value.map(one => one.expected[0])].join('-'))

const chartOptions = computed(() => {
    const base = chartBase('rangeArea')
    const highest = Math.max(wanted.value, ...points.value.map(p => p.incomeHigh))
    const label = { borderWidth: 0, style: { color: '#047857', background: 'transparent', fontSize: '11px', fontWeight: 600 } }

    return {
        ...base,
        colors: ['#2447d8', '#2447d8'],
        stroke: { curve: 'straight', width: [0, 2.5] },
        fill: { type: 'solid', opacity: [0.14, 1] },
        markers: { size: 0, hover: { sizeOffset: 4 } },
        legend: { show: false },
        yaxis: {
            min: 0,
            max: highest * 1.08,
            forceNiceScale: true,
            labels: { style: { colors: '#5b6472' }, formatter: val => shortMoney(val) },
        },
        annotations: {
            yaxis: [{ y: wanted.value, borderColor: '#047857', strokeDashArray: 3, label: { ...label, text: `${money(wanted.value)} wanted`, position: 'left', textAnchor: 'start', offsetX: 8, offsetY: -2 } }],
            xaxis: [{
                x: dateMs(stop.value),
                borderColor: '#8f97a6',
                strokeDashArray: 4,
                label: { text: person.value ? `Age ${when.value}` : String(when.value), orientation: 'horizontal', textAnchor: 'end', offsetX: -5, borderWidth: 0, style: { color: '#5b6472', background: 'transparent', fontSize: '11px', fontWeight: 600 } },
            }],
        },
        tooltip: {
            shared: true,
            intersect: false,
            x: { format: 'yyyy' },
            y: { formatter: val => (val === null || val === undefined ? '' : money(Math.round(val))) },
        },
    }
})
</script>
