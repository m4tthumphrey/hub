<template>
    <span v-if="growth" class="text-xs text-muted whitespace-nowrap">
        <span class="font-semibold" :class="growth.amount > 0 ? 'text-up' : growth.amount < 0 ? 'text-down' : ''">{{ growth.amount > 0 ? '▲' : growth.amount < 0 ? '▼' : '' }} {{ Math.abs(growth.percent).toFixed(1) }}%</span>
        excluding {{ money(Math.abs(growth.paidIn)) }} {{ growth.paidIn < 0 ? 'taken out' : 'paid in' }}
    </span>
</template>

<script setup>
import { computed } from 'vue'
import { growthOf } from './changes'
import { money } from './format'

// Shown under a change when regular deposits landed in the period: how the balance moved without them.
const props = defineProps({ change: { type: Object, required: true } })

const growth = computed(() => growthOf(props.change))
</script>
