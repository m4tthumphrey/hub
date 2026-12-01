<template>
    <span v-if="change.status === 'new'" class="text-xs font-semibold whitespace-nowrap px-2 py-px rounded-full bg-brand-soft text-brand">New</span>
    <span v-else-if="change.status === 'none'" class="text-xs font-normal whitespace-nowrap text-muted">No update</span>
    <span v-else-if="!change.amount" class="text-xs font-normal whitespace-nowrap text-muted">0.0%</span>
    <span v-else class="text-xs font-semibold whitespace-nowrap" :class="good ? 'text-up' : 'text-down'">
        <template v-if="withAmount">{{ signedMoney(Math.round(change.amount)) }} · </template>{{ change.amount > 0 ? '▲' : '▼' }} {{ Math.abs(change.percent).toFixed(1) }}%
    </span>
</template>

<script setup>
import { computed } from 'vue'
import { signedMoney } from './format'

const props = defineProps({
    change: { type: Object, required: true },
    // A falling debt is good news; a falling account is not.
    debt: { type: Boolean, default: false },
    withAmount: { type: Boolean, default: false },
})

const good = computed(() => (props.change.amount > 0) !== props.debt)
</script>
