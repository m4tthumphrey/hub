<template>
    <dialog
        ref="dialog"
        class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-[20px] border border-line bg-white text-ink p-0 backdrop:bg-ink/40"
        aria-labelledby="deposit-title"
        @close="$emit('close')"
    >
        <form class="p-5 flex flex-col gap-3.5" @submit.prevent="save">
            <div class="flex flex-col gap-1">
                <h2 id="deposit-title" class="text-lg font-bold">Add a deposit</h2>
                <p class="text-[13px] text-muted">{{ source.description }}</p>
            </div>

            <label class="flex flex-col gap-1.5 text-xs font-semibold text-gray-700">
                Amount paid in
                <span class="w-field"><span>£</span><input ref="input" v-model="amount" type="number" inputmode="numeric" step="1" required /></span>
                <span class="font-normal text-muted">Use a minus for money taken out.</span>
            </label>

            <p class="text-[13px] text-muted leading-snug">
                It is taken off the next balance update for this account, so that rise is not counted as growth. The balance itself is not changed.
            </p>

            <p v-if="error" class="text-[13px] text-down" role="alert">{{ error }}</p>

            <div class="grid grid-cols-[104px_minmax(0,1fr)] gap-2.5">
                <button type="button" class="w-btn h-12 rounded-[14px] text-[15px]" @click="dialog.close()">Cancel</button>
                <button type="submit" class="w-btn-primary" :disabled="saving || !valid">{{ saving ? 'Saving…' : 'Add deposit' }}</button>
            </div>
        </form>
    </dialog>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { addDeposit, errorMessage } from './store'

const props = defineProps({ source: { type: Object, required: true } })
const emit = defineEmits(['close', 'saved'])

const dialog = ref(null)
const input = ref(null)
const amount = ref('')
const saving = ref(false)
const error = ref('')

const valid = computed(() => Math.round(Number(amount.value)) !== 0 && !Number.isNaN(Number(amount.value)))

onMounted(() => {
    dialog.value.showModal()
    input.value.focus()
})

async function save() {
    saving.value = true
    error.value = ''

    try {
        await addDeposit(props.source.id, Math.round(Number(amount.value)))
        emit('saved')
        dialog.value.close()
    } catch (e) {
        error.value = errorMessage(e, 'Could not save the deposit. Try again.')
    } finally {
        saving.value = false
    }
}
</script>
