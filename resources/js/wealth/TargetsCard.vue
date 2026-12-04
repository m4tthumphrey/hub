<template>
    <section class="flex flex-col gap-2">
        <h2 class="w-label">Targets</h2>

        <ul class="w-card divide-y divide-line">
            <li v-for="row in rows" :key="row.target.id">
                <button type="button" class="w-full text-left px-4 py-3.5 flex flex-col gap-1.5 hover:bg-canvas first:rounded-t-[20px]" :aria-label="`${row.name}: ${row.when}. Edit`" @click="editing = row.target">
                    <span class="flex items-baseline justify-between gap-2">
                        <span class="text-[15px] font-medium">{{ row.name }}</span>
                        <span class="text-[15px] font-bold whitespace-nowrap" :class="row.missed ? 'text-muted' : 'text-up'">{{ row.when }}</span>
                    </span>
                    <span v-if="row.percent !== null" class="h-2 rounded-full bg-[#eceef3] flex" role="img" :aria-label="`${row.percent}% of the way there`">
                        <span class="rounded-full bg-brand" :style="{ width: row.percent + '%' }"></span>
                    </span>
                    <span class="text-xs text-muted">{{ row.note }}</span>
                </button>
            </li>
            <li v-if="!rows.length" class="px-4 py-3.5 text-[13px] text-muted leading-snug">
                Set an amount to aim for and the forecast will say when you are likely to reach it.
            </li>
            <li class="px-4 py-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <button type="button" class="w-btn" @click="editing = {}">Add a target</button>
                <span v-if="rows.length" class="text-xs text-muted">Judged in {{ real ? "today's money" : 'future pounds' }}</span>
            </li>
        </ul>

        <TargetDialog v-if="editing" :forecast="forecast" :target="editing" :view="view" @close="editing = null" @saved="$emit('changed')" />
    </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { money, monthYear, shortDate } from './format'
import { reach, targetName } from './forecast'
import TargetDialog from './TargetDialog.vue'

const props = defineProps({
    forecast: { type: Object, required: true },
    real: { type: Boolean, required: true },
    // The view on show, offered first when adding a target.
    view: { type: String, required: true },
})
defineEmits(['changed'])

// The target being added ({}) or changed, while its dialog is open.
const editing = ref(null)

// The forecast is daily at first, so a near date can be given in full.
const DAILY = 84
const horizonYear = computed(() => props.forecast.dates.at(-1).slice(0, 4))
const when = index => (index === null ? `After ${horizonYear.value}` : index <= DAILY ? shortDate(props.forecast.dates[index]) : monthYear(props.forecast.dates[index]))

const rows = computed(() => props.forecast.targets.map(target => {
    const hit = reach(props.forecast, target, props.real)
    const debt = target.view === 'liabilities'
    const reached = hit.expected === 0
    const notes = []

    if (reached) {
        notes.push('Already there')
    } else {
        notes.push(debt ? `${money(hit.now - target.amount)} to go` : `${Math.floor(hit.now / target.amount * 100)}% there today`)

        if (hit.early !== hit.late || hit.early !== hit.expected) {
            if (hit.early !== null) notes.push(`as early as ${when(hit.early)}`)
            notes.push(hit.late === null ? `not by ${horizonYear.value} at the cautious rate` : `as late as ${when(hit.late)}`)
        }
    }

    return {
        target,
        name: targetName(props.forecast, target),
        when: reached ? 'Reached' : when(hit.expected),
        missed: hit.expected === null,
        percent: debt ? null : Math.max(0, Math.min(100, Math.floor(hit.now / target.amount * 100))),
        note: notes.join(' · '),
    }
}))
</script>
