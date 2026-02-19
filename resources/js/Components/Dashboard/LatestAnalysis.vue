<script setup lang="ts">
import type { Analysis } from '@/types'
import AnalysisCard from '@/Components/Analysis/AnalysisCard.vue'
import { Link } from '@inertiajs/vue3'

defineProps<{
  analysis: Analysis | null
}>()
</script>

<template>
  <div>
    <div class="mb-3 flex items-center justify-between">
      <h3 class="text-lg font-semibold">
        Latest Analysis
      </h3>
      <Link
        :href="route('analyses.index')"
        class="text-sm text-muted-foreground hover:underline"
      >
        View all
      </Link>
    </div>

    <AnalysisCard v-if="analysis" :analysis="analysis" />

    <div v-else class="rounded-lg border border-dashed p-8 text-center">
      <p class="text-sm text-muted-foreground">
        No analyses yet. They'll appear here after your first daily digest.
      </p>
    </div>
  </div>
</template>
