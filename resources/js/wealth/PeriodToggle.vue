<template>
    <div class="inline-grid grid-cols-3 gap-0.5 p-0.5 rounded-[10px]" :class="onCanvas ? 'bg-[#eceef3]' : 'bg-canvas'" role="group" aria-label="Show changes over">
        <button
            v-for="(period, key) in PERIODS"
            :key="key"
            type="button"
            class="h-8 px-3.5 rounded-lg text-xs font-semibold"
            :class="state.period === key ? 'bg-ink text-white' : 'text-muted'"
            :aria-pressed="state.period === key"
            @click="setPeriod(key)"
        >{{ period.label }}</button>
    </div>
</template>

<script setup>
import { setPeriod, state } from './store'
import { PERIODS } from './changes'

// Set when the toggle sits straight on the page background instead of inside a card.
defineProps({ onCanvas: { type: Boolean, default: false } })
</script>
