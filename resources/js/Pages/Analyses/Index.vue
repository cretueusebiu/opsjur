<script setup lang="ts">
import type { Analysis } from '@/types'
import AnalysisCard from '@/Components/Analysis/AnalysisCard.vue'
import { Button } from '@/Components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, router } from '@inertiajs/vue3'
import { FileText } from 'lucide-vue-next'
import { ref } from 'vue'

interface PaginatedData<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  next_page_url: string | null
  prev_page_url: string | null
}

const props = defineProps<{
  analyses: PaginatedData<Analysis>
  filters: {
    type?: string
    severity?: string
  }
}>()

const typeFilter = ref(props.filters.type || '')
const severityFilter = ref(props.filters.severity || '')

function applyFilters() {
  const params: Record<string, string> = {}
  if (typeFilter.value) params.type = typeFilter.value
  if (severityFilter.value) params.severity = severityFilter.value

  router.get(route('analyses.index'), params, {
    preserveState: true,
    replace: true,
  })
}

function clearFilters() {
  typeFilter.value = ''
  severityFilter.value = ''
  router.get(route('analyses.index'), {}, {
    preserveState: true,
    replace: true,
  })
}
</script>

<template>
  <Head title="Analyses" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
        Analyses
      </h2>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
        <!-- Filters -->
        <div class="mb-6 flex items-center gap-4">
          <Select v-model="typeFilter" @update:model-value="applyFilters">
            <SelectTrigger class="w-[180px]">
              <SelectValue placeholder="All types" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="daily_digest">
                Daily Digest
              </SelectItem>
              <SelectItem value="anomaly_alert">
                Anomaly Alert
              </SelectItem>
            </SelectContent>
          </Select>

          <Select v-model="severityFilter" @update:model-value="applyFilters">
            <SelectTrigger class="w-[180px]">
              <SelectValue placeholder="All severities" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="info">
                Info
              </SelectItem>
              <SelectItem value="warning">
                Warning
              </SelectItem>
              <SelectItem value="critical">
                Critical
              </SelectItem>
            </SelectContent>
          </Select>

          <Button
            v-if="typeFilter || severityFilter"
            variant="ghost"
            size="sm"
            @click="clearFilters"
          >
            Clear filters
          </Button>
        </div>

        <!-- Analysis list -->
        <div v-if="analyses.data.length > 0" class="space-y-4">
          <AnalysisCard
            v-for="analysis in analyses.data"
            :key="analysis.id"
            :analysis="analysis"
          />

          <!-- Pagination -->
          <div v-if="analyses.last_page > 1" class="flex justify-center gap-2 pt-4">
            <Button
              v-if="analyses.prev_page_url"
              variant="outline"
              size="sm"
              @click="router.get(analyses.prev_page_url!)"
            >
              Previous
            </Button>
            <span class="flex items-center px-3 text-sm text-muted-foreground">
              Page {{ analyses.current_page }} of {{ analyses.last_page }}
            </span>
            <Button
              v-if="analyses.next_page_url"
              variant="outline"
              size="sm"
              @click="router.get(analyses.next_page_url!)"
            >
              Next
            </Button>
          </div>
        </div>

        <!-- Empty state -->
        <div v-else class="rounded-lg border border-dashed p-12 text-center">
          <FileText class="mx-auto h-12 w-12 text-muted-foreground" />
          <h3 class="mt-4 text-lg font-medium">
            No analyses yet
          </h3>
          <p class="mt-2 text-sm text-muted-foreground">
            Analyses will appear here after your servers start sending reports and the daily digest runs.
          </p>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
