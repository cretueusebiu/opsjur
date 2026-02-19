<script setup lang="ts">
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert'
import { Button } from '@/Components/ui/button'
import { useClipboard } from '@vueuse/core'
import { Check, Copy, KeyRound } from 'lucide-vue-next'
import { toast } from 'vue-sonner'

const props = defineProps<{
  apiKey: string
}>()

const { copy, copied } = useClipboard()

function copyKey() {
  copy(props.apiKey)
  toast.success('API key copied to clipboard')
}
</script>

<template>
  <Alert class="border-yellow-200 bg-yellow-50">
    <KeyRound class="h-4 w-4" />
    <AlertTitle>API Key</AlertTitle>
    <AlertDescription>
      <p class="mb-2 text-sm text-yellow-800">
        Copy this key now. It will not be shown again.
      </p>
      <div class="flex items-center gap-2">
        <code class="flex-1 rounded bg-yellow-100 px-3 py-2 font-mono text-xs break-all">
          {{ props.apiKey }}
        </code>
        <Button variant="outline" size="sm" @click="copyKey">
          <Check v-if="copied" class="h-4 w-4" />
          <Copy v-else class="h-4 w-4" />
        </Button>
      </div>
    </AlertDescription>
  </Alert>
</template>
