<template>
    <!-- No plan yet -->
    <section v-if="!forecast.plans.length" class="w-card p-5 flex flex-col gap-3 max-w-2xl">
        <h2 class="text-base font-bold">Save a plan to measure against</h2>
        <p class="text-sm text-gray-700 leading-relaxed">
            A plan is today's forecast, kept as it is. As balances are logged, this page shows whether your liquid wealth is
            ahead of or behind what the plan expected by then.
        </p>
        <p v-if="error" class="text-[13px] text-down" role="alert">{{ error }}</p>
        <button type="button" class="w-btn-primary self-start" :disabled="busy" @click="savePlan">{{ busy ? 'Saving…' : "Save today's forecast as the plan" }}</button>
    </section>

    <p v-else-if="!plan" class="text-sm text-muted py-20 text-center">{{ failed ? 'Could not load the plan. Try again in a moment.' : 'Loading…' }}</p>

    <div v-else class="flex flex-col gap-4">
        <div class="flex flex-col gap-4 md:flex-row md:items-start md:gap-5">

            <!-- Verdict -->
            <section class="w-card px-4 py-[18px] md:p-5 flex flex-col gap-3.5 md:flex-1 md:basis-[360px] min-w-0">
                <div class="flex flex-col gap-1">
                    <span class="text-xs font-semibold uppercase tracking-[0.08em] text-muted">Liquid wealth against your plan</span>
                    <span class="text-[38px] md:text-[40px] font-bold tracking-tight leading-[1.05]" :class="toneOf(liquid.difference)">{{ verdict }}</span>
                    <span class="text-[13px] text-muted leading-normal">
                        <template v-if="days === 0">The plan was saved today. Come back once new balances are logged.</template>
                        <template v-else>
                            The plan said <strong class="text-ink">{{ money(liquid.planned) }}</strong> by today. You have
                            <strong class="text-ink">{{ money(liquid.actual) }}</strong>, {{ rangeNote }}.
                        </template>
                    </span>
                </div>

                <div class="border-t border-line pt-3 flex items-baseline justify-between gap-2">
                    <span class="text-[13px] font-semibold text-muted">Net worth, for reference</span>
                    <span class="text-[15px] font-bold whitespace-nowrap" :class="toneOf(net.difference)">{{ signedMoney(net.difference) }}</span>
                </div>

                <label v-if="forecast.plans.length > 1" class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                    Measured against the plan saved on
                    <select v-model="planId" class="w-input">
                        <option v-for="option in forecast.plans" :key="option.id" :value="option.id">{{ shortDate(option.saved_on) }}</option>
                    </select>
                </label>
            </section>

            <!-- Actual against the plan -->
            <section class="w-card p-4 md:p-5 flex flex-col gap-3 md:flex-[2] md:basis-[560px] min-w-0">
                <ApexChart :key="draws" type="rangeArea" :height="chartHeight" :options="chartOptions" :series="series" />
                <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-muted">
                    <span class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-[3px] border-ink"></span>Actual</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-[18px] border-t-[3px] border-dashed border-brand"></span>Plan</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-[18px] h-2.5 rounded-[3px] opacity-25 bg-brand"></span>Plan's likely range</span>
                </div>
            </section>
        </div>

        <div class="flex flex-col gap-4 md:flex-row md:items-start md:gap-5">
            <section class="flex flex-col gap-2 md:flex-1 min-w-0">
                <h2 class="w-label">Where the difference is</h2>
                <ul class="w-card divide-y divide-line">
                    <li v-for="row in rows" :key="row.id" class="min-h-[60px] px-4 py-2.5 flex items-center gap-3">
                        <span class="flex-1 flex flex-col gap-0.5">
                            <span class="text-[15px] font-medium">{{ row.name }}</span>
                            <span class="text-xs text-muted">Plan {{ money(row.planned) }} · now {{ money(row.actual) }}</span>
                        </span>
                        <span class="text-[15px] font-bold whitespace-nowrap" :class="toneOf(row.difference)">{{ signedMoney(row.difference) }}</span>
                    </li>
                </ul>
            </section>

            <section v-if="targets.length" class="flex flex-col gap-2 md:flex-1 min-w-0">
                <h2 class="w-label">Targets since the plan</h2>
                <ul class="w-card divide-y divide-line">
                    <li v-for="row in targets" :key="row.id" class="min-h-[60px] px-4 py-2.5 flex items-center gap-3">
                        <span class="flex-1 flex flex-col gap-0.5">
                            <span class="text-[15px] font-medium">{{ row.name }}</span>
                            <span class="text-xs text-muted">{{ row.moved ? `Was ${row.planned} in the plan` : 'Same as in the plan' }}</span>
                        </span>
                        <span class="text-[15px] font-bold whitespace-nowrap" :class="row.tone">{{ row.now }}</span>
                    </li>
                </ul>
                <span class="text-xs text-muted">Judged in {{ real ? "today's money" : 'future pounds' }}</span>
            </section>
        </div>

        <section class="w-card p-4 md:p-5 flex flex-col gap-2.5">
            <p class="text-sm text-gray-700 leading-normal">
                Plan saved on <strong class="text-ink">{{ shortDate(plan.today) }}</strong><template v-if="days > 0">, {{ ago }} ago</template>.
                It assumed {{ planRates }} a year and {{ money(planMonthly) }} a month paid in.
            </p>
            <p v-if="error" class="text-[13px] text-down" role="alert">{{ error }}</p>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                <button type="button" class="w-btn" :disabled="busy || plan.today === forecast.today" @click="savePlan">Save today's forecast as the new plan</button>
                <button type="button" class="h-11 text-sm font-semibold text-down" :disabled="busy" @click="deletePlan">Delete this plan</button>
            </div>
            <span class="text-xs text-muted">Earlier plans are kept, so you can look back at them.</span>
        </section>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import ApexChart from 'vue3-apexcharts'
import axios from 'axios'
import { errorMessage, state } from './store'
import { chartBase, money, shortDate, signedMoney } from './format'
import { addDays, dateMs, daysBetween, historyFor, project, reach, shortMoney, targetName, valueOn, whenLabel } from './forecast'

const props = defineProps({
    forecast: { type: Object, required: true },
    real: { type: Boolean, required: true },
})
const emit = defineEmits(['changed'])

// --- The plan being measured against: the newest unless another is picked ---

const planId = ref(null)
const plan = ref(null)
const failed = ref(false)

watch(() => props.forecast.plans, plans => {
    if (!plans.some(option => option.id === planId.value)) planId.value = plans[0]?.id ?? null
}, { immediate: true })

watch(planId, async id => {
    plan.value = null
    failed.value = false
    if (id === null) return

    try {
        const { data } = await axios.get(`/wealth/forecast/plans/${id}`)
        if (planId.value === id) plan.value = data
    } catch {
        failed.value = true
    }
}, { immediate: true })

// The chart is redrawn from scratch whenever its figures change; updating it in place loses the axis labels.
const draws = ref(0)
watch([() => props.forecast, plan], () => draws.value++)

const busy = ref(false)
const error = ref('')

async function change(request, fallback) {
    busy.value = true
    error.value = ''

    try {
        const { data } = await request()
        if (data.id) {
            // A plan saved again on the same day keeps its id, so fetch it afresh.
            planId.value = null
            planId.value = data.id
        }
        emit('changed')
    } catch (e) {
        error.value = errorMessage(e, fallback)
    } finally {
        busy.value = false
    }
}

const savePlan = () => change(() => axios.post('/wealth/forecast/plans'), 'Could not save the plan. Try again.')

function deletePlan() {
    if (!window.confirm(`Delete the plan saved on ${shortDate(plan.value.today)}?`)) return
    return change(() => axios.delete(`/wealth/forecast/plans/${planId.value}`), 'Could not delete the plan. Try again.')
}

// --- Today against what the plan expected by today. Both are in the pounds of the day, so nothing is deflated. ---

const days = computed(() => daysBetween(plan.value.today, props.forecast.today))

const ago = computed(() => {
    const months = Math.round(days.value / 30.44)
    if (days.value < 60) return `${days.value} day${days.value === 1 ? '' : 's'}`
    return months < 24 ? `${months} months` : `${(days.value / 365.25).toFixed(1)} years`
})

function compare(view) {
    const lines = project(plan.value, view)
    const on = values => valueOn(plan.value.dates, values, props.forecast.today)
    const actual = project(props.forecast, view).expected[0]
    const planned = Math.round(on(lines.expected))

    return { actual, planned, difference: actual - planned, low: on(lines.low), high: on(lines.high), lines }
}

const liquid = computed(() => compare('liquid'))
const net = computed(() => compare('net'))

const toneOf = difference => (difference > 0 ? 'text-up' : difference < 0 ? 'text-down' : 'text-ink')

const verdict = computed(() => {
    const { difference } = liquid.value
    return difference ? `${money(Math.abs(difference))} ${difference > 0 ? 'ahead' : 'behind'}` : 'On plan'
})

const rangeNote = computed(() => {
    const { actual, low, high } = liquid.value
    return actual > high ? "above the plan's likely range" : actual < low ? "below the plan's likely range" : "inside the plan's likely range"
})

// Each liquid category, whether it was in the plan, is there now, or both.
const rows = computed(() => {
    const planned = plan.value.categories.filter(category => category.is_liquid)
    const current = props.forecast.categories.filter(category => category.is_liquid)
    const names = new Map([...planned, ...current].map(category => [category.id, category.name]))

    return [...names].map(([id, name]) => {
        const before = planned.find(category => category.id === id)
        const was = before ? Math.round(valueOn(plan.value.dates, before.expected, props.forecast.today)) : 0
        const actual = current.find(category => category.id === id)?.expected[0] ?? 0

        return { id, name, planned: was, actual, difference: actual - was }
    })
})

// When each target is reached now, against when the plan had it.
const targets = computed(() => props.forecast.targets.map(target => {
    const before = reach(plan.value, target, props.real).expected
    const after = reach(props.forecast, target, props.real).expected
    const date = (forecast, index) => (index === null ? null : forecast.dates[index])
    const [was, now] = [date(plan.value, before), date(props.forecast, after)]
    const sooner = was !== now && (was === null || (now !== null && now < was))

    return {
        id: target.id,
        name: targetName(props.forecast, target),
        planned: whenLabel(plan.value, before),
        now: after === 0 ? 'Reached' : whenLabel(props.forecast, after),
        moved: whenLabel(plan.value, before) !== whenLabel(props.forecast, after) && after !== 0,
        tone: was === now ? 'text-ink' : sooner ? 'text-up' : 'text-down',
    }
}))

const rate = value => `${+Number(value).toFixed(2)}%`
const planLiquid = computed(() => plan.value.categories.filter(category => category.is_liquid && category.forecast))
const planRates = computed(() => planLiquid.value.map(category => `${category.name} ${rate(category.rates.expected)}`).join(', ') || 'no growth')
const planMonthly = computed(() => planLiquid.value.reduce((sum, category) => sum + category.monthly, 0))

// --- Chart: the plan from the day it was saved to a little past today, with what was logged on top ---

const chartHeight = window.matchMedia('(min-width: 768px)').matches ? 300 : 200

const series = computed(() => {
    const { today } = props.forecast
    const { lines } = liquid.value
    const end = addDays(today, Math.max(30, Math.round(days.value / 4)))
    const ahead = plan.value.dates.map((date, i) => ({ date, i })).filter(point => point.date <= end)

    const logged = historyFor('liquid', state.history, state.sources)
        .filter(point => point.date > plan.value.today && point.date < today)
        .map(point => ({ x: dateMs(point.date), y: point.value }))

    const actual = [{ x: dateMs(plan.value.today), y: lines.expected[0] }, ...logged]
    if (days.value > 0) actual.push({ x: dateMs(today), y: liquid.value.actual })

    return [
        { name: "Plan's likely range", type: 'rangeArea', data: ahead.map(({ date, i }) => ({ x: dateMs(date), y: [lines.low[i], lines.high[i]] })) },
        { name: 'Actual', type: 'line', data: actual },
        { name: 'Plan', type: 'line', data: ahead.map(({ date, i }) => ({ x: dateMs(date), y: lines.expected[i] })) },
    ]
})

const chartOptions = computed(() => {
    const base = chartBase('rangeArea')
    const [band, actual] = series.value
    const values = [...band.data.flatMap(point => point.y), ...actual.data.map(point => point.y)]
    const [lowest, highest] = [Math.min(...values), Math.max(...values)]
    const padding = (highest - lowest) * 0.1 || Math.max(1, Math.abs(highest) * 0.01)

    return {
        ...base,
        colors: ['#2447d8', '#111827', '#2447d8'],
        stroke: { curve: 'straight', width: [0, 2.5, 2.5], dashArray: [0, 0, 6] },
        fill: { type: 'solid', opacity: [0.14, 1, 1] },
        markers: { size: 0, hover: { sizeOffset: 4 } },
        legend: { show: false },
        yaxis: {
            min: Math.max(0, lowest - padding),
            max: highest + padding,
            forceNiceScale: true,
            labels: { style: { colors: '#5b6472' }, formatter: val => shortMoney(val) },
        },
        annotations: {
            xaxis: days.value > 0 ? [{
                x: dateMs(props.forecast.today),
                borderColor: '#8f97a6',
                strokeDashArray: 4,
                label: { text: 'Today', orientation: 'horizontal', textAnchor: 'end', offsetX: -5, borderWidth: 0, style: { color: '#5b6472', background: 'transparent', fontSize: '11px', fontWeight: 600 } },
            }] : [],
        },
        tooltip: {
            shared: true,
            intersect: false,
            x: { format: 'dd MMM yyyy' },
            y: { formatter: val => (val === null || val === undefined ? '' : money(Math.round(val))) },
        },
    }
})
</script>
