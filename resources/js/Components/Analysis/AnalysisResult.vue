<script setup lang="ts">
import type { Analysis } from '@/types'

defineProps<{
  analysis: Analysis
}>()

function formatResult(text: string): string {
  // Strip the SEVERITY line
  return text
    .split('\n')
    .filter(l => !l.startsWith('SEVERITY:'))
    .join('\n')
    .trim()
}
</script>

<template>
  <div class="prose prose-sm dark:prose-invert max-w-none">
    <pre class="whitespace-pre-wrap rounded-md bg-muted p-4 text-sm font-normal">{{ formatResult(analysis.result) }}</pre>
  </div>
</template>
